"""Updates a real older Mudah CMS site to a new build with one click, checks it, then undoes it.

The older site is installed from its published ZIP and runs its own, unchanged code. Only GitHub
is replaced: a stand-in on this computer offers the new build before it is published.

  Release:    python run.py --from-zip mudah-cms-1.1.8.zip --zip mudah-cms-1.1.9-upgrade.zip --sig mudah-cms-1.1.9-upgrade.zip.sig
  Rehearsal:  python run.py --from-zip mudah-cms-1.1.7.zip --zip any-upgrade.zip

Without --sig the build is offered as version 99.0.0, signed with a key made for this run only.
Needs Python 3, PHP and openssl. Exits with 1 when anything is wrong.
"""

import argparse
import hashlib
import html.parser
import http.client
import http.server
import json
import os
import re
import secrets
import signal
import socket
import sqlite3
import ssl
import struct
import subprocess
import sys
import tempfile
import threading
import time
import urllib.parse
import zipfile
import zlib
from pathlib import Path

HERE = Path(__file__).resolve().parent
REPO = 'dhiyafaris/MudahCMS'
REHEARSAL_VERSION = '99.0.0'
EMAIL = 'owner@example.test'
PASSWORD = 'T3st-' + secrets.token_urlsafe(12)
HOST_BLOCK = '# php -- BEGIN cPanel-generated handler, do not edit\n# test\n# php -- END cPanel-generated handler, do not edit\n'

# Change by themselves while a site is used, so they say nothing about lost content.
VOLATILE_TABLES = {'sessions', 'cache', 'cache_locks', 'security_logs', 'page_views', 'migrations', 'sqlite_sequence'}


class Failed(Exception):
    pass


def check(ok, message):
    if not ok:
        raise Failed(message)


def say(message):
    print(message, flush=True)


def openssl(*args):
    done = subprocess.run(['openssl', *map(str, args)], capture_output=True, text=True, stdin=subprocess.DEVNULL)
    check(done.returncode == 0, f'openssl {args[0]} failed: {done.stderr.strip()}')


def free_port():
    with socket.socket() as s:
        s.bind(('127.0.0.1', 0))
        return s.getsockname()[1]


def zip_version(path):
    with zipfile.ZipFile(path) as z:
        found = re.search(r"'version'\s*=>\s*'([0-9.]+)'", z.read('config/cms.php').decode())
    check(found, f'{path.name} has no version in config/cms.php')
    return found[1]


def make_rehearsal(source, target, key):
    """The same build with a higher version number, signed with this run's own key."""
    version = zip_version(source)
    with zipfile.ZipFile(source) as old, zipfile.ZipFile(target, 'w', zipfile.ZIP_DEFLATED, compresslevel=1) as new:
        for item in old.infolist():
            data = old.read(item)
            if item.filename == 'config/cms.php':
                data = data.replace(f"'{version}'".encode(), f"'{REHEARSAL_VERSION}'".encode(), 1)
            new.writestr(item, data)
    openssl('dgst', '-sha256', '-sign', key, '-out', f'{target}.sig', target)


class GitHub:
    """Answers for github.com and api.github.com over HTTPS, as a proxy. Every other address is refused."""

    def __init__(self, work, version, zip_path, sig_path):
        name = f'mudah-cms-{version}-upgrade.zip'
        base = f'https://github.com/{REPO}/releases/download/v{version}/'
        files = {name: zip_path.read_bytes(), name + '.sig': sig_path.read_bytes()}
        answers = {'/' + (base + n).split('/', 3)[3]: data for n, data in files.items()}
        answers[f'/repos/{REPO}/releases/latest'] = json.dumps({
            'tag_name': f'v{version}', 'draft': False, 'prerelease': False,
            'assets': [{'name': n, 'size': len(d), 'browser_download_url': base + n} for n, d in files.items()],
        }).encode()

        self.cert = work / 'github.pem'
        openssl('req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '2', '-subj', '/CN=github.com',
                '-addext', 'subjectAltName=DNS:github.com,DNS:api.github.com', '-keyout', work / 'github.key', '-out', self.cert)
        tls = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
        tls.load_cert_chain(self.cert, work / 'github.key')

        class Handler(http.server.BaseHTTPRequestHandler):
            def log_message(self, *args):
                pass

            def do_CONNECT(self):
                if self.path not in ('github.com:443', 'api.github.com:443'):
                    return self.send_error(403)
                self.send_response(200)
                self.end_headers()
                self.connection = tls.wrap_socket(self.connection, server_side=True)
                self.rfile, self.wfile = self.connection.makefile('rb'), self.connection.makefile('wb')
                self.close_connection = False

            def do_GET(self):
                data = answers.get(self.path)
                self.send_response(404 if data is None else 200)
                self.send_header('Content-Length', str(len(data or b'')))
                self.send_header('Connection', 'close')
                self.end_headers()
                self.wfile.write(data or b'')
                self.wfile.flush()
                self.close_connection = True

        self.server = http.server.ThreadingHTTPServer(('127.0.0.1', 0), Handler)
        self.address = f'http://127.0.0.1:{self.server.server_port}'
        threading.Thread(target=self.server.serve_forever, daemon=True).start()


class Site:
    def __init__(self, root, github):
        self.root = root
        self.github = github
        # The updater asks its own site whether it still works, so two requests must run at once.
        # Like on real hosting, PHP's workers share one memory of compiled code. PHP on Windows has
        # no workers: there, a second server at the address the site knows as its own answers.
        self.port = free_port()
        self.loopback_port = free_port() if os.name == 'nt' else self.port
        self.url = f'http://127.0.0.1:{self.loopback_port}'
        self.servers = []
        self.server_log = root.parent / 'server.log'

    def start(self):
        env = dict(os.environ, UPDATE_TEST_PROXY=self.github.address, PHP_CLI_SERVER_WORKERS='4')
        # Hosts keep compiled code in memory for a while; code the updater fails to clear would show.
        settings = {'curl.cainfo': self.github.cert, 'openssl.cafile': self.github.cert, 'opcache.enable_cli': 1, 'opcache.revalidate_freq': 60}
        with self.server_log.open('ab') as log:
            for port in {self.port, self.loopback_port}:
                self.servers.append(subprocess.Popen(
                    ['php', *(part for k, v in settings.items() for part in ('-d', f'{k}={v}')), '-S', f'127.0.0.1:{port}', str(HERE / 'router.php')],
                    cwd=self.root / 'public', env=env, start_new_session=True, stdin=subprocess.DEVNULL, stdout=log, stderr=log))
        for port in (self.port, self.loopback_port):
            for _ in range(100):
                try:
                    socket.create_connection(('127.0.0.1', port), 1).close()
                    break
                except OSError:
                    time.sleep(0.1)
            else:
                raise Failed('PHP\'s web server did not start')

    def stop(self):
        for server in self.servers:
            if os.name == 'nt':
                server.kill()
            else:
                try:
                    os.killpg(server.pid, signal.SIGKILL)  # the workers too
                except ProcessLookupError:
                    pass  # they all crashed already
            server.wait()

    def artisan(self, *args):
        done = subprocess.run(['php', 'artisan', *args], cwd=self.root, capture_output=True, text=True, stdin=subprocess.DEVNULL)
        check(done.returncode == 0, f'php artisan {args[0]} failed: {done.stdout[-300:]} {done.stderr[-300:]}')

    def version(self):
        return re.search(r"'version'\s*=>\s*'([0-9.]+)'", (self.root / 'config/cms.php').read_text(encoding='utf-8'))[1]

    def files(self):
        """Every file of the site except logs, caches, the updater's own copies and the database."""
        found = {}
        for folder, folders, names in os.walk(self.root):
            rel = Path(folder).relative_to(self.root).as_posix()
            if rel == '.':
                folders.remove('storage')
            if rel == 'bootstrap/cache':
                continue
            for name in names:
                if not name.startswith('database.sqlite'):
                    found[f'{rel}/{name}'.removeprefix('./')] = hashlib.sha256((Path(folder) / name).read_bytes()).hexdigest()
        return found

    def content(self):
        """Every row of every table that holds the owner's content or settings: {table: {rowid: {column: value}}}."""
        db = sqlite3.connect(self.root / 'database/database.sqlite', timeout=10)
        db.row_factory = sqlite3.Row
        try:
            tables = [r[0] for r in db.execute("select name from sqlite_master where type='table'")]
            return {t: {r['_rowid']: {k: r[k] for k in r.keys() if k != '_rowid'} for r in db.execute(f'select rowid as _rowid, * from "{t}"')}
                    for t in tables if t not in VOLATILE_TABLES}
        finally:
            db.close()

    def errors(self):
        log = self.root / 'storage/logs/laravel.log'
        lines = log.read_text(encoding='utf-8', errors='replace').splitlines() if log.exists() else []
        return [line[:400] for line in lines if re.search(r'\.(ERROR|CRITICAL|ALERT|EMERGENCY):', line)]

    def explain(self):
        """Prints what helps to find out why a run failed. Call it before stop()."""
        for line in self.errors()[-5:]:
            say('  log: ' + line)
        for server in self.servers:
            code = server.poll()
            say(f'  server {server.pid}: ' + ('running' if code is None else f'ended with code {code}'))
            if sys.platform == 'linux':
                # A worker that crashed stays in this list with state Z.
                done = subprocess.run(['ps', '-o', 'pid,ppid,stat,etime,comm', '--sid', str(server.pid)], capture_output=True, text=True, stdin=subprocess.DEVNULL, timeout=10)
                for line in done.stdout.splitlines():
                    say('  process: ' + line)
        lines = self.server_log.read_text(encoding='utf-8', errors='replace').splitlines() if self.server_log.exists() else []
        for line in lines[-60:]:
            say('  server: ' + line[:400])


class Forms(html.parser.HTMLParser):
    """Reads the forms of a page with the values a browser would send."""

    def __init__(self, page):
        super().__init__()
        self.forms, self.links = [], []
        self.select = self.textarea = None
        self.feed(page)

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == 'a' and a.get('href'):
            self.links.append(a['href'])
        if tag == 'form':
            self.forms.append({'action': a.get('action') or '', 'fields': {}})
        if not self.forms:
            return
        fields = self.forms[-1]['fields']
        name = a.get('name')
        if tag == 'input' and name and a.get('type') not in ('submit', 'button', 'file'):
            if a.get('type') not in ('checkbox', 'radio') or 'checked' in a:
                fields[name] = a.get('value') or ''
        elif tag == 'textarea' and name:
            self.textarea, fields[name] = name, ''
        elif tag == 'select' and name:
            self.select = name
        elif tag == 'option' and self.select and ('selected' in a or self.select not in fields):
            fields[self.select] = a.get('value') or ''

    def handle_endtag(self, tag):
        if tag == 'textarea':
            self.textarea = None
        elif tag == 'select':
            self.select = None

    def handle_data(self, data):
        if self.textarea:
            self.forms[-1]['fields'][self.textarea] += data


class Reply:
    def __init__(self, path, response):
        self.path, self.status, self.headers = path, response.status, response.headers
        self.body = response.read()

    @property
    def text(self):
        return self.body.decode('utf-8', 'replace')

    def json(self):
        try:
            return json.loads(self.body)
        except ValueError:
            return {}


class Visitor:
    """A browser without a screen: keeps cookies, follows redirects and sends the page's own forms."""

    def __init__(self, site):
        self.site, self.cookies = site, {}

    def send(self, method, path, body=None, headers=None):
        for _ in range(6):
            c = http.client.HTTPConnection('127.0.0.1', self.site.port, timeout=300)
            try:
                c.request(method, path, body, {
                    'Host': self.site.url.split('//')[1], 'User-Agent': 'Mozilla/5.0 update test',
                    'Cookie': '; '.join(f'{k}={v}' for k, v in self.cookies.items()), **(headers or {})})
                reply = Reply(path, c.getresponse())
            except (OSError, http.client.HTTPException) as e:
                raise Failed(f'{method} {path} got no full answer: {type(e).__name__}: {e}') from e
            finally:
                c.close()
            for cookie in reply.headers.get_all('Set-Cookie') or []:
                name, value = cookie.split(';')[0].split('=', 1)
                self.cookies[name] = value
            if reply.status not in (301, 302, 303):
                return reply
            to = urllib.parse.urlsplit(urllib.parse.urljoin(self.site.url + path, reply.headers['Location']))
            check(f'{to.scheme}://{to.netloc}' == self.site.url, f'{path} redirects away from the site, to {to.geturl()}')
            method, path, body, headers = 'GET', to.path + ('?' + to.query if to.query else ''), None, None
        raise Failed(f'{path} keeps redirecting')

    def get(self, path, status=200):
        reply = self.send('GET', path)
        check(reply.status == status, f'{path} answered {reply.status}, expected {status}')
        return reply

    def post(self, path, fields, file=None, headers=None):
        """Sends fields as a form would; file is (field, name, type, bytes)."""
        boundary = secrets.token_hex(16)
        parts = [f'--{boundary}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode() for k, v in fields.items()]
        if file:
            parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{file[0]}"; filename="{file[1]}"\r\nContent-Type: {file[2]}\r\n\r\n'.encode() + file[3] + b'\r\n')
        body = b''.join(parts) + f'--{boundary}--\r\n'.encode()
        return self.send('POST', path, body, {'Content-Type': f'multipart/form-data; boundary={boundary}', **(headers or {})})

    def submit(self, page, action, changes, file=None):
        """Fills in the form on `page` that goes to `action`, sends it, and fails if the site refuses it."""
        forms = [f for f in Forms(self.get(page).text).forms if urllib.parse.urlsplit(f['action']).path == action]
        check(forms, f'{page} has no form for {action}')
        reply = self.post(action, {**forms[0]['fields'], **changes}, file)
        check(reply.status == 200, f'{action} answered {reply.status}')
        return reply

    def token(self, page):
        return re.search(r'name="_token" value="([^"]+)"', self.get(page).text)[1]

    def sign_in(self):
        reply = self.submit('/login', '/login', {'email': EMAIL, 'password': PASSWORD})
        check(reply.path.startswith('/admin'), 'signing in did not work')


def png():
    """A small real picture, so the upload goes through the normal image checks."""
    def chunk(kind, data):
        return struct.pack('>I', len(data)) + kind + data + struct.pack('>I', zlib.crc32(kind + data))
    rows = b''.join(b'\0' + b'\xb0\x40\x30' * 40 for _ in range(30))
    return b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', 40, 30, 8, 2, 0, 0, 0)) + chunk(b'IDAT', zlib.compress(rows)) + chunk(b'IEND', b'')


def set_up(site, visitor):
    """Installs the older version like an owner would and adds one of everything that must survive."""
    done = visitor.submit('/install', '/install', {
        'site_mode': 'ecommerce', 'site_title': 'Update test', 'site_url': site.url, 'whatsapp': '60123456789', 'load_demo': '1', 'admin_name': 'Owner',
        'admin_email': EMAIL, 'admin_password': PASSWORD, 'admin_password_confirmation': PASSWORD})
    check(done.path.startswith('/admin'), 'the setup page did not finish')

    visitor.submit('/admin/pages/create', '/admin/pages', {'title': 'My own page', 'slug': 'my-own-page', 'body': '<p>Written before the update</p>', 'status': 'published'})
    visitor.submit('/admin/products/create', '/admin/products', {'name': 'My own product', 'slug': 'my-own-product', 'price': '12.50'})
    visitor.submit('/admin/media', '/admin/media', {}, ('files[]', 'mine.png', 'image/png', png()))
    site.artisan('cms:make-theme', 'my-own-theme', '--name=My own theme')
    visitor.post('/admin/themes/my-own-theme/activate', {'_token': visitor.token('/admin/themes')})

    product = next(i for i, p in site.content()['products'].items() if p['name'] == 'My own product')
    order = visitor.post('/cms-shop/checkout', {
        'customer_name': 'Buyer', 'customer_phone': '0123456789', 'payment_method': 'whatsapp', 'items[0][product_id]': product, 'items[0][qty]': 2,
    }, headers={'Accept': 'application/json', 'X-CSRF-TOKEN': visitor.token('/admin/themes')})
    check(order.json().get('ok'), f'the test order was refused: {order.text[:300]}')

    # What cPanel adds to .htaccess by itself; losing it would change the site's PHP version.
    htaccess = site.root / '.htaccess'
    htaccess.write_text(HOST_BLOCK + '\n' + htaccess.read_text(encoding='utf-8'), encoding='utf-8', newline='\n')

    content = site.content()
    for table in ('pages', 'products', 'orders', 'media', 'users', 'settings'):
        check(content.get(table), f'the test site has nothing in "{table}" to protect')
    check(any(r['key'] == 'active_theme' and r['value'] == 'my-own-theme' for r in content['settings'].values()), 'the test theme was not switched on')
    check(any((site.root / 'public/uploads').rglob('*.*')), 'the test picture was not saved')


def update(site, visitor, version):
    token = visitor.token('/admin/system')
    visitor.post('/admin/system/update/check', {'_token': token})
    check(version in visitor.get('/admin/system').text, f'the site does not offer {version}')
    backup = visitor.post('/admin/system/update/full-backup', {'_token': token, 'current_password': PASSWORD})
    check(backup.status == 200 and backup.body[:2] == b'PK', 'the full backup is not a ZIP')

    before = site.content(), site.files()
    headers = {'Accept': 'application/json', 'X-CSRF-TOKEN': token}
    reply = visitor.post('/admin/system/update/start', {'current_password': PASSWORD, 'backup_saved': '1'}, headers=headers)
    check(reply.json().get('status'), f'the update did not start: {reply.text[:400]}')

    # Same as the page: ask for the next step until it is over, and allow a few dropped requests.
    state, dropped = reply.json(), 0
    deadline = time.time() + 300
    while state.get('status') not in ('done', 'failed'):
        check(time.time() < deadline, f'the update is stuck at "{state.get("status")}"')
        reply = visitor.post('/admin/system/update/step', {}, headers=headers)
        if reply.json().get('status'):
            state, dropped = reply.json(), 0
        else:
            dropped += 1
            check(dropped <= 4, f'the update stopped at "{state.get("status")}": the site answered {reply.status} {reply.text[:300]}')
            time.sleep(1)
    check(state['status'] == 'done', f'the update failed: {state.get("message")}')
    return before


def check_pages(site, visitor):
    check(not (site.root / 'storage/framework/down').exists(), 'the site still shows the "Updating" page')
    for path in ('/up', '/', '/my-own-page', '/sitemap.xml', '/login'):
        Visitor(site).get(path)
    check('Written before the update' in Visitor(site).get('/my-own-page').text, 'the page has lost its text')
    links = {urllib.parse.urlsplit(link).path for link in Forms(visitor.get('/admin').text).links}
    links = sorted(p for p in links if p.startswith('/admin') and 'logout' not in p)
    check(len(links) > 10, 'the dashboard menu is missing')
    for path in links:
        visitor.get(path)
    check(not site.errors(), 'errors in the log: ' + ' | '.join(site.errors()[:3]))
    return len(links)


def check_content_kept(before, after):
    """Every row from before is still there with the same values. New rows, columns and tables are fine."""
    lost = []
    for table, rows in before.items():
        for key, row in rows.items():
            now = after.get(table, {}).get(key)
            if now is None:
                lost.append(f'{table} row {key} is gone')
            else:
                lost += [f'{table} row {key}: "{c}" changed' for c, v in row.items() if c not in now or now[c] != v]
    check(not lost, f'the update lost or changed content ({len(lost)}): ' + '; '.join(lost[:8]))


def check_files(site, before, zip_path):
    after = site.files()
    # The rules file in uploads comes with the CMS. The last check here looks at it.
    own = [f for f in before if f != 'public/uploads/.htaccess' and (f == '.env' or f.startswith(('public/uploads/', 'themes/my-own-theme/')))]
    check(len(own) > 5, 'the test site has too few files of its own')
    changed = [f for f in own if after.get(f) != before[f]]
    check(not changed, f'the update changed the owner\'s files: {changed[:8]}')
    check((site.root / '.htaccess').read_text(encoding='utf-8').count(HOST_BLOCK) == 1, 'what the host added to .htaccess is gone or there twice')
    with zipfile.ZipFile(zip_path) as z:
        wrong = [n for n in z.namelist() if not n.endswith('/') and n not in ('.htaccess', 'public/.htaccess') and not n.startswith(('storage/', 'bootstrap/cache/'))
                 and after.get(n) != hashlib.sha256(z.read(n)).hexdigest()]
    check(not wrong, f'{len(wrong)} files of the new version were not installed: {wrong[:8]}')


def undo(site, visitor, old_version, before):
    visitor.post('/admin/system/update/undo', {'_token': visitor.token('/admin/system'), 'current_password': PASSWORD})
    check(site.version() == old_version, f'Undo left the site on {site.version()}')
    content, files = site.content(), site.files()
    different = [t for t in before[0].keys() | content.keys() if before[0].get(t) != content.get(t)]
    check(not different, f'Undo did not put these tables back: {sorted(different)}')
    different = sorted(f for f in before[1].keys() | files.keys() if before[1].get(f) != files.get(f))
    check(not different, f'Undo left {len(different)} files different: {different[:8]}')


def main():
    args = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    args.add_argument('--from-zip', type=Path, required=True, help='published fresh-install ZIP of the older version')
    args.add_argument('--zip', type=Path, required=True, help='upgrade ZIP of the new build')
    args.add_argument('--sig', type=Path, help='its signature; leave out to rehearse')
    args = args.parse_args()

    with tempfile.TemporaryDirectory(prefix='mudah-update-', ignore_cleanup_errors=True) as folder:
        work = Path(folder).resolve()
        root = work / 'site'
        with zipfile.ZipFile(args.from_zip) as z:
            z.extractall(root)
        old_version = zip_version(args.from_zip)

        new_zip, sig = args.zip, args.sig
        if sig is None:
            key, new_zip = work / 'test.pem', work / 'rehearsal.zip'
            openssl('genrsa', '-out', key, '2048')
            openssl('rsa', '-in', key, '-pubout', '-out', root / 'resources/update-key.pem')
            make_rehearsal(args.zip, new_zip, key)
            sig = Path(f'{new_zip}.sig')
        version = zip_version(new_zip)
        say(f'{old_version} -> {version}' + ('' if args.sig else ' (rehearsal)'))

        site = Site(root, GitHub(work, version, new_zip, sig))
        try:
            site.start()
            visitor = Visitor(site)
            set_up(site, visitor)
            say(f'  {old_version} installed, with a page, product, order, picture and theme of its own')
            before = update(site, visitor, version)
            check(site.version() == version, f'the site says it is {site.version()}')
            check_content_kept(before[0], site.content())
            check_files(site, before[1], new_zip)
            say(f'  updated to {version}, content and files are all there')
            say(f'  {check_pages(site, visitor)} dashboard pages and the public pages open')
            undo(site, visitor, old_version, before)
            visitor = Visitor(site)
            visitor.sign_in()
            check_pages(site, visitor)
            say(f'  Undo put {old_version} back exactly as it was')
        except Exception:
            site.explain()
            raise
        finally:
            site.stop()


if __name__ == '__main__':
    started = time.time()
    try:
        main()
    except Failed as problem:
        say(f'::error::Update test failed: {problem}')
        sys.exit(1)
    say(f'Passed in {time.time() - started:.0f} seconds')
