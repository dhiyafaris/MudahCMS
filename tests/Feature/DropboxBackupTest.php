<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use App\Support\Backup\BackupManager;
use App\Support\Backup\DropboxClient;
use App\Support\Backup\DropboxPlace;
use App\Support\Backup\OffsiteBackup;
use App\Support\Backup\OffsitePhotos;
use App\Support\Cms;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Against a pretend Dropbox with the answers of the real one's published API specification. */
class DropboxBackupTest extends TestCase
{
    private const PIXEL = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    private string $dir;

    private User $admin;

    /** @var array<string, array{path: string, body: string, time: int}> by path in small letters */
    private array $files = [];

    /** @var array<string, string> */
    private array $sessions = [];

    /** @var list<string> */
    private array $calls = [];

    private string $scope = 'account_info.read files.content.read files.content.write files.metadata.read';

    /** @var array<string, mixed> call => status, error or 'down' */
    private array $broken = [];

    private string $publicPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->dir = str_replace('\\', '/', storage_path('framework/testing/dropbox-'.uniqid()));
        File::ensureDirectoryExists($this->dir.'/public/uploads/2026/12');
        touch($this->dir.'/site.sqlite');
        config(['database.connections.sqlite.database' => $this->dir.'/site.sqlite', 'cms.dropbox_app_key' => 'test-key']);
        DB::purge('sqlite');
        Artisan::call('migrate:fresh', ['--force' => true, '--seed' => true]);
        Cms::flushMemoryCache();
        File::deleteDirectory(BackupManager::directory());
        $this->publicPath = public_path();
        app()->usePublicPath($this->dir.'/public');
        $this->admin = User::where('email', 'admin@example.com')->firstOrFail();
        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => $this->dropbox($request));
    }

    protected function tearDown(): void
    {
        app()->usePublicPath($this->publicPath);
        DB::disconnect('sqlite');
        File::deleteDirectory($this->dir);
        File::deleteDirectory(BackupManager::directory());
        parent::tearDown();
    }

    private function dropbox(Request $request)
    {
        $call = preg_replace('#^https://(api|content)\.dropboxapi\.com/(2/)?#', '', $request->url());
        $this->calls[] = $call;
        $problem = $this->broken[$call] ?? null;
        if ($problem === 'down') {
            throw new ConnectionException('timed out');
        }
        if (is_int($problem)) {
            return Http::response('Internal', $problem);
        }
        if (is_string($problem) && str_starts_with($problem, 'only:')) {
            $problem = str_contains($request->header('Dropbox-API-Arg')[0], substr($problem, 5)) ? 'path/disallowed_name/..' : null;
        }
        if (is_string($problem)) {
            return Http::response(['error_summary' => $problem], 409);
        }
        if ($call === 'oauth2/token') {
            $this->assertSame('test-key', $request['client_id']);
            if ($request['grant_type'] === 'refresh_token') {
                return $request['refresh_token'] === 'lasting' ? Http::response(['access_token' => 'short', 'expires_in' => 14400]) : Http::response(['error' => 'invalid_grant'], 400);
            }
            $this->assertMatchesRegularExpression('/^[0-9A-Za-z._~-]{43,128}$/', $request['code_verifier']);

            return $request['code'] === 'good' ? Http::response(['access_token' => 'short', 'refresh_token' => 'lasting', 'scope' => $this->scope]) : Http::response(['error' => 'invalid_grant'], 400);
        }

        $this->assertSame(['Bearer short'], $request->header('Authorization'));
        $isContent = str_contains($request->url(), '//content.');
        $about = json_decode($isContent ? $request->header('Dropbox-API-Arg')[0] : $request->body(), true);
        $save = function (array $commit, string $body) {
            $this->files[strtolower($commit['path'])] = ['path' => $commit['path'], 'body' => $body, 'time' => now()->getTimestamp()];

            return Http::response(['name' => basename($commit['path'])]);
        };

        return match ($call) {
            'files/upload' => $save($about, $request->body()),
            'files/upload_session/start' => [$this->sessions['s1'] = $request->body(), Http::response(['session_id' => 's1'])][1],
            'files/upload_session/append_v2' => [$this->append($about['cursor'], $request->body()), Http::response('null')][1],
            'files/upload_session/finish' => [$this->append($about['cursor'], $request->body()), $save($about['commit'], $this->sessions['s1'])][1],
            'files/download' => isset($this->files[strtolower($about['path'])]) ? Http::response($this->files[strtolower($about['path'])]['body']) : Http::response(['error_summary' => 'path/not_found/..'], 409),
            'files/delete_v2' => [$this->forget($about['path']), Http::response([])][1],
            'files/list_folder' => $this->listing($about['path'], $about['recursive'], 0),
            'files/list_folder/continue' => $this->listing(...json_decode($about['cursor'], true)),
            'auth/token/revoke' => $request->body() === 'null' ? Http::response('null') : Http::response('bad', 400),
        };
    }

    private function append(array $cursor, string $body): void
    {
        $this->assertSame(strlen($this->sessions[$cursor['session_id']]), $cursor['offset']);
        $this->sessions[$cursor['session_id']] .= $body;
    }

    private function forget(string $path): void
    {
        unset($this->files[strtolower($path)]);
    }

    /** Three entries a page, so more than one page is normal. */
    private function listing(string $folder, bool $recursive, int $from)
    {
        $entries = [];
        foreach ($this->files as $key => $file) {
            if ($folder !== '' && ! str_starts_with($key, strtolower($folder).'/')) {
                continue;
            }
            $rest = explode('/', ltrim(substr($file['path'], strlen($folder)), '/'));
            if ($recursive || count($rest) === 1) {
                $entries[$key] = ['.tag' => 'file', 'name' => basename($file['path']), 'path_display' => $file['path'], 'size' => strlen($file['body']), 'server_modified' => gmdate('Y-m-d\TH:i:s\Z', $file['time'])];
            } else {
                $entries[$rest[0]] = ['.tag' => 'folder', 'name' => $rest[0], 'path_display' => $folder.'/'.$rest[0]];
            }
        }
        if ($entries === [] && $folder !== '') {
            return Http::response(['error_summary' => 'path/not_found/...'], 409);
        }

        return Http::response(['entries' => array_slice(array_values($entries), $from, 3), 'has_more' => count($entries) > $from + 3, 'cursor' => json_encode([$folder, $recursive, $from + 3])]);
    }

    private function turnOn(): string
    {
        DropboxPlace::connect('lasting');
        $code = OffsiteBackup::makeCode();
        OffsiteBackup::all()['dropbox']->turn(true);

        return $code;
    }

    private function photo(string $name, string $extra = ''): string
    {
        $path = public_path('uploads/'.$name);
        File::ensureDirectoryExists(dirname($path));
        File::put($path, base64_decode(self::PIXEL).$extra);
        touch($path, now()->getTimestamp() - 60);

        return $path;
    }

    private function visit(): void
    {
        Cms::flushMemoryCache();
        $this->get('/')->assertOk();
    }

    /** @return list<string> paths in Dropbox below the site's folder */
    private function stored(string $folder): array
    {
        $root = '/'.DropboxPlace::folder().'/'.$folder.'/';

        return array_values(array_map(fn ($file) => substr($file['path'], strlen($root)), array_filter($this->files, fn ($file) => str_starts_with($file['path'], $root))));
    }

    public function test_connecting_with_a_pasted_code(): void
    {
        $this->actingAs($this->admin);
        $this->get(route('admin.system.index'))->assertOk()->assertSee(route('admin.system.dropbox.connect'));
        $page = $this->get(route('admin.system.dropbox.connect'))->assertOk()->getContent();
        preg_match('/code_challenge=([^&"]+)/', $page, $first);
        preg_match('/code_challenge=([^&"]+)/', $this->get(route('admin.system.dropbox.connect'))->getContent(), $again);
        $this->assertSame($first[1], $again[1]);
        $verifier = session('dropbox_verifier');
        $this->assertStringNotContainsString($verifier, $page);
        $this->assertSame(rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), $first[1]);

        $this->post(route('admin.system.dropbox.connect.save'), ['code' => 'bad'])->assertSessionHasErrors(['code' => __('cms.offsite.dropbox_bad_code')]);
        $this->broken['oauth2/token'] = 'down';
        $this->post(route('admin.system.dropbox.connect.save'), ['code' => 'good'])->assertSessionHasErrors(['code' => __('cms.offsite.dropbox_unreachable')]);
        $this->broken = [];
        $this->assertSame($verifier, session('dropbox_verifier'));
        $this->scope = 'files.content.write';
        $this->post(route('admin.system.dropbox.connect.save'), ['code' => 'good'])->assertSessionHasErrors('code');
        $this->assertFalse((new DropboxPlace)->connected());

        $this->scope = 'files.content.read files.content.write files.metadata.read';
        $this->post(route('admin.system.dropbox.connect.save'), ['code' => ' good '])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertTrue((new DropboxPlace)->connected());
        // A code without a visit to Dropbox's page first.
        $this->assertNull(session('dropbox_verifier'));
        $this->post(route('admin.system.dropbox.connect.save'), ['code' => 'good'])->assertSessionHasErrors('code');
        $this->assertStringNotContainsString('lasting', DB::table('settings')->pluck('value')->implode(' '));

        $this->get(route('admin.system.index'))->assertOk()->assertSee(__('cms.offsite.turn_on', ['place' => 'Dropbox']));
        $this->post(route('admin.system.offsite.code'), ['place' => 'dropbox', 'current_password' => 'password'])->assertOk()->assertSee(route('admin.system.offsite.on', 'dropbox'));
        $this->post(route('admin.system.offsite.on', 'dropbox'), ['code_saved' => '1'])->assertSessionHas('success');
        $this->assertCount(1, $this->stored('Backups'));

        // Another account must not start receiving copies without the password.
        $this->get(route('admin.system.dropbox.connect'));
        $this->post(route('admin.system.dropbox.connect.save'), ['code' => 'good']);
        $this->assertFalse(OffsiteBackup::all()['dropbox']->isOn());

        $this->broken['auth/token/revoke'] = 'down';
        $this->post(route('admin.system.dropbox.disconnect'))->assertSessionHas('success');
        $this->assertFalse((new DropboxPlace)->connected());
    }

    public function test_only_a_super_admin_can_use_it_and_an_empty_key_hides_it(): void
    {
        $editor = User::factory()->create(['role' => 'editor']);
        foreach ([['get', 'connect'], ['post', 'connect.save'], ['post', 'disconnect'], ['get', 'copies'], ['post', 'fetch'], ['post', 'photos']] as [$method, $name]) {
            $this->assertContains($this->actingAs($editor)->$method(route('admin.system.dropbox.'.$name))->status(), [302, 403], $name);
        }
        $this->assertSame([], $this->calls);
        config(['cms.dropbox_app_key' => '']);
        $this->actingAs($this->admin)->get(route('admin.system.index'))->assertOk()->assertDontSee('Dropbox');
        $this->get(route('admin.system.dropbox.connect'))->assertNotFound();
        $this->visit();
    }

    public function test_visits_send_the_data_and_only_new_or_changed_photos(): void
    {
        $this->freezeSecond();
        $this->turnOn();
        $this->photo('2026/12/a.gif');
        $this->photo('2026/12/b.gif');
        $this->photo('2026/12/b-480w.webp');
        $this->photo('2026/12/.hidden.gif');
        File::put(public_path('uploads/.htaccess'), 'x');
        File::put(public_path('uploads/shell.php'), 'x');
        $this->visit();
        $this->assertCount(1, $this->stored('Backups'));
        $this->assertEqualsCanonicalizing(['2026/12/a.gif', '2026/12/b.gif'], $this->stored('Photos'));
        $this->assertSame(['at' => now()->getTimestamp(), 'total' => 2, 'left' => 0, 'error' => '', 'last' => '2026/12/b.gif'], OffsitePhotos::state());

        $before = count($this->calls);
        $this->visit();
        $this->assertCount($before, $this->calls);

        $this->travel(1)->days();
        $this->photo('2026/12/a.gif', 'changed');
        $this->photo('2026/12/c.gif');
        File::delete(public_path('uploads/2026/12/b.gif'));
        $before = count($this->calls);
        $this->visit();
        $this->assertCount(2, $this->stored('Backups'));
        // One more upload for the data.
        $this->assertSame(3, count(array_keys(array_slice($this->calls, $before), 'files/upload', true)));
        $this->assertCount(3, $this->stored('Photos'));
        $this->assertNull(OffsiteBackup::all()['dropbox']->problem());
        $this->actingAs($this->admin)->get(route('admin.system.index'))->assertSee(__('cms.offsite.photos_all', ['total' => 2]));
    }

    public function test_send_a_copy_now_also_sends_new_photos(): void
    {
        $this->turnOn();
        $this->visit();
        $this->photo('new.gif');
        $this->visit();
        $this->assertSame([], $this->stored('Photos'));
        $this->actingAs($this->admin)->post(route('admin.system.offsite.send', 'dropbox'))->assertSessionHas('success', __('cms.offsite.sent', ['place' => 'Dropbox']).' '.__('cms.offsite.sent_photos'));
        $this->visit();
        $this->assertSame(['new.gif'], $this->stored('Photos'));
    }

    public function test_a_copy_can_be_sent_right_after_a_restore(): void
    {
        config(['cache.default' => 'database']);
        $code = $this->turnOn();
        // The copy is made while the site is marked as busy sending it, so the mark is in the copy.
        OffsiteBackup::all()['dropbox']->sendNow();
        $form = ['site' => DropboxPlace::folder(), 'saved_backup' => $this->stored('Backups')[0], 'recovery_code' => $code, 'current_password' => 'password'];
        $this->actingAs($this->admin)->postJson(route('admin.system.dropbox.fetch'), $form)->assertOk();
        $this->post(route('admin.system.backups.restore'), $form)->assertRedirect(route('login'));
        Cms::flushMemoryCache();
        $this->actingAs($this->admin->fresh())->post(route('admin.system.offsite.send', 'dropbox'))->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    public function test_the_restore_page_starts_with_this_sites_newest_copy(): void
    {
        $this->turnOn();
        $own = DropboxPlace::folder();
        foreach (['another-site' => 5, $own => 50] as $site => $age) {
            foreach ([$age, $age + 10] as $minutes) {
                $path = "/{$site}/Backups/{$site}-{$minutes}.locked";
                $this->files[strtolower($path)] = ['path' => $path, 'body' => 'x', 'time' => now()->getTimestamp() - $minutes * 60];
            }
        }
        $this->actingAs($this->admin)->get(route('admin.system.dropbox.copies'))->assertOk()
            ->assertSeeInOrder(["value=\"{$own}-50.locked\"", __('cms.offsite.dropbox_latest'), "value=\"{$own}-60.locked\""], false)
            ->assertDontSee('another-site-5.locked');
        $this->get(route('admin.system.dropbox.copies', ['site' => 'another-site']))->assertSee('another-site-5.locked')->assertDontSee("{$own}-50.locked");
        $this->get(route('admin.system.dropbox.copies').'?site[]=x')->assertOk();
    }

    public function test_one_photo_dropbox_refuses_does_not_hold_up_the_others(): void
    {
        $this->turnOn();
        array_map($this->photo(...), ['a.gif', 'b.gif', 'c.gif']);
        $this->broken = ['files/upload' => 'only:a.gif'];
        $this->visit();
        $this->assertEqualsCanonicalizing(['b.gif', 'c.gif'], $this->stored('Photos'));
        $this->assertSame(1, OffsitePhotos::state()['left']);
        $this->assertStringContainsString('disallowed_name', (string) OffsiteBackup::all()['dropbox']->problem());

        File::deleteDirectory(public_path('uploads'));
        $this->broken = ['files/download' => 'only:b.gif'];
        $this->assertSame(['left' => 1, 'total' => 2], (new OffsitePhotos(new DropboxPlace))->fetch(DropboxPlace::folder(), 10));
        $this->assertFileExists(public_path('uploads/c.gif'));
        $this->broken = ['files/download' => 500];
        array_map($this->photo(...), ['d.gif', 'e.gif', 'f.gif']);
        $this->travel(1)->days();
        $this->visit();
        File::deleteDirectory(public_path('uploads'));
        $this->expectExceptionMessage(__('cms.offsite.dropbox_busy'));
        (new OffsitePhotos(new DropboxPlace))->fetch(DropboxPlace::folder(), 10);
    }

    public function test_big_files_go_up_in_pieces(): void
    {
        foreach ([0, 1000, 1001, 2000, 2500] as $size) {
            $body = $size > 0 ? random_bytes($size) : '';
            File::put($this->dir.'/big', $body);
            (new DropboxClient('lasting', 1000))->upload($this->dir.'/big', '/x/big');
            $this->assertSame($body, $this->files['/x/big']['body']);
        }
        $this->assertSame(2, count(array_keys($this->calls, 'files/upload', true)));
        $this->assertSame(1, count(array_keys($this->calls, 'files/upload_session/append_v2', true)));
    }

    public function test_only_the_last_30_copies_stay_and_other_files_are_left_alone(): void
    {
        $this->turnOn();
        $root = '/'.DropboxPlace::folder().'/Backups/';
        for ($i = 1; $i <= 33; $i++) {
            $this->files[strtolower($root)."old-{$i}.locked"] = ['path' => $root."old-{$i}.locked", 'body' => 'x', 'time' => now()->getTimestamp() - $i * 86400];
        }
        $this->files[strtolower($root).'mine.txt'] = ['path' => $root.'mine.txt', 'body' => 'x', 'time' => 1];
        OffsiteBackup::all()['dropbox']->sendNow();
        $stored = $this->stored('Backups');
        $this->assertCount(31, $stored);
        $this->assertContains('mine.txt', $stored);
        $this->assertContains('old-29.locked', $stored);
        $this->assertNotContains('old-30.locked', $stored);
    }

    public function test_problems_are_explained_and_tried_again(): void
    {
        $this->turnOn();
        $this->photo('a.gif');
        $problems = [['files/upload', 'path/insufficient_space/..', 'dropbox_full'], ['files/upload', 429, 'dropbox_busy'], ['files/upload', 500, 'dropbox_busy'],
            ['files/upload', 401, 'dropbox_reconnect'], ['oauth2/token', 400, 'dropbox_reconnect'], ['files/upload', 'down', 'dropbox_unreachable']];
        foreach ($problems as [$call, $answer, $message]) {
            $this->broken = [$call => $answer];
            $this->actingAs($this->admin)->post(route('admin.system.offsite.send', 'dropbox'))->assertSessionHasErrors(['offsite' => __('cms.offsite.'.$message)]);
        }
        auth()->logout();
        $this->broken = [];
        $this->travel(1)->days();
        $this->broken = ['files/list_folder' => 500];
        $this->visit();
        $this->assertStringContainsString(__('cms.offsite.dropbox_busy'), (string) OffsiteBackup::all()['dropbox']->problem());
        $this->broken = [];
        $this->travel(121)->minutes();
        $this->visit();
        $this->assertSame(['a.gif'], $this->stored('Photos'));
        $this->assertNull(OffsiteBackup::all()['dropbox']->problem());
    }

    public function test_everything_comes_back_on_an_empty_site(): void
    {
        $code = $this->turnOn();
        $this->photo('2026/12/Kedai Saya.gif');
        $this->photo('2026/12/b.gif', 'original');
        Post::query()->firstOrFail()->forceFill(['title' => 'Only in the backup'])->save();
        $this->visit();
        $site = DropboxPlace::folder();
        $name = $this->stored('Backups')[0];
        $photos = '/'.$site.'/Photos/';
        foreach (['../../evil.gif' => self::PIXEL, 'bad.gif' => base64_encode('<?php'), 'x.php' => self::PIXEL, 'x.php.gif' => self::PIXEL, '.htaccess' => 'eA=='] as $bad => $body) {
            $this->files[strtolower($photos.$bad)] = ['path' => $photos.$bad, 'body' => base64_decode($body), 'time' => 1];
        }

        // A new site: other content, no photos but one with the same name, and only just connected.
        Post::query()->update(['title' => 'New site']);
        File::deleteDirectory(public_path('uploads'));
        $this->photo('2026/12/b.gif', 'mine');
        DB::table('settings')->where('key', 'like', 'offsite%')->delete();
        Cms::flushMemoryCache();
        DropboxPlace::connect('lasting');

        $this->actingAs($this->admin);
        $this->get(route('admin.system.dropbox.copies'))->assertOk()->assertSee($name);
        $form = ['site' => $site, 'saved_backup' => $name, 'recovery_code' => $code, 'current_password' => 'password'];
        $check = fn (array $changes = []) => $this->postJson(route('admin.system.dropbox.fetch'), $changes + $form);
        $before = count($this->calls);
        $check(['current_password' => 'wrong'])->assertStatus(422)->assertJson(['error' => __('cms.auth.invalid_credentials')]);
        $check(['recovery_code' => ''])->assertStatus(422);
        $check(['site' => ['x']])->assertStatus(422);
        $this->assertCount($before, $this->calls);
        $check(['saved_backup' => 'other.locked'])->assertStatus(422)->assertJson(['error' => __('cms.offsite.copy_gone')]);
        $check(['saved_backup' => '../'.$name])->assertStatus(422)->assertJson(['error' => __('cms.offsite.copy_gone')]);
        $check(['site' => '../x'])->assertStatus(422)->assertJson(['error' => __('cms.offsite.copy_gone')]);
        $check(['recovery_code' => 'AAAA-BBBB'])->assertStatus(422)->assertJson(['error' => __('cms.offsite.wrong_code')]);
        $this->broken['files/download'] = 'down';
        $check()->assertStatus(422)->assertJson(['error' => __('cms.offsite.dropbox_unreachable')]);
        $this->broken = [];
        $this->assertSame(0, Post::query()->where('title', 'Only in the backup')->count());
        $check()->assertOk()->assertExactJson(['ok' => true]);
        $this->assertSame([$name], array_column(BackupManager::list(), 'name'));
        $this->assertSame([], glob(BackupManager::workFolder().'/open-*'));

        // The token in the backup may have been revoked: the one connected now is kept.
        Cms::setSetting(DropboxPlace::TOKEN, Crypt::encryptString('newer'), 'technical');
        $this->post(route('admin.system.backups.restore'), $form)->assertRedirect(route('login'));
        Cms::flushMemoryCache();
        $this->assertSame('newer', Crypt::decryptString(Cms::setting(DropboxPlace::TOKEN)));
        $this->assertSame($site, DropboxPlace::folder());
        $this->assertSame(1, Post::query()->where('title', 'Only in the backup')->count());
        Cms::setSetting(DropboxPlace::TOKEN, Crypt::encryptString('lasting'), 'technical');

        $this->actingAs($this->admin->fresh())->postJson(route('admin.system.dropbox.photos'), ['site' => $site])->assertOk()->assertJson(['left' => 1, 'total' => 3]);
        $this->assertSame(base64_decode(self::PIXEL), File::get(public_path('uploads/2026/12/Kedai Saya.gif')));
        $this->assertStringEndsWith('mine', File::get(public_path('uploads/2026/12/b.gif')));
        $this->assertCount(2, File::allFiles(public_path('uploads'), true));
        $this->assertFileDoesNotExist($this->dir.'/evil.gif');
        $this->assertSame([], glob(public_path('uploads/*.php*')) ?: []);
        $this->assertSame([], glob(BackupManager::workFolder().'/photo-*'));
        $this->postJson(route('admin.system.dropbox.photos'), ['site' => 'nope'])->assertStatus(422);
        $this->broken['files/list_folder'] = 500;
        $this->postJson(route('admin.system.dropbox.photos'), ['site' => $site])->assertStatus(422)->assertJson(['error' => __('cms.offsite.dropbox_busy')]);
        $this->get(route('admin.system.dropbox.copies'))->assertSessionHasErrors('offsite');
    }

    public function test_a_site_restored_at_another_address_stops_sending_until_turned_on_there(): void
    {
        $this->app->instance('request', \Illuminate\Http\Request::create('http://kedai.example.com/admin'));
        $code = $this->turnOn();
        $this->visit();
        $folder = DropboxPlace::folder();
        $name = $this->stored('Backups')[0];
        $restore = function (string $address) use ($name, $code): void {
            $this->actingAs($this->admin->fresh())->post($address.'/admin/system/backups/restore', ['saved_backup' => $name, 'recovery_code' => $code, 'current_password' => 'password'])->assertSessionHasNoErrors();
            Cms::flushMemoryCache();
        };
        $dropbox = OffsiteBackup::all()['dropbox'];
        (new DropboxPlace)->fetch($folder, $name);
        $this->travel(2)->days();

        // The same address, with or without www: carry on in the same folder.
        foreach (['http://kedai.example.com', 'https://www.Kedai.example.com'] as $same) {
            $restore($same);
            $this->assertTrue($dropbox->isOn(), $same);
            $this->assertNull($dropbox->problem());
            $this->assertSame($folder, DropboxPlace::folder());
        }

        $restore('https://test.example.com');
        $this->assertFalse($dropbox->isOn());
        $before = $this->files;
        $this->visit();
        $this->assertSame($before, $this->files);
        $this->actingAs($this->admin->fresh())->get('https://test.example.com/admin/system')->assertSee(__('cms.offsite.moved', ['place' => 'Dropbox']));
        $this->get('https://test.example.com/admin')->assertSee(__('cms.offsite.moved', ['place' => 'Dropbox']));

        $this->post('https://test.example.com/admin/system/offsite/dropbox/on', ['code_saved' => '1'])->assertSessionHas('success');
        $this->assertNull($dropbox->problem());
        $this->assertNotSame($folder, DropboxPlace::folder());
        $this->assertCount(1, $this->stored('Backups'));
        $this->assertSame($before, array_intersect_key($this->files, $before));
    }

    public function test_a_download_that_was_cut_short_leaves_nothing_behind(): void
    {
        $this->files['/x/a.gif'] = ['path' => '/x/a.gif', 'body' => 'short', 'time' => 1];
        try {
            (new DropboxClient('lasting'))->download('/x/a.gif', $this->dir.'/got', 500);
            $this->fail('It should have noticed.');
        } catch (\RuntimeException $e) {
            $this->assertSame(__('cms.offsite.dropbox_unreachable'), $e->getMessage());
        }
        $this->assertFileDoesNotExist($this->dir.'/got');
    }

    public function test_many_refused_photos_do_not_hold_up_the_others(): void
    {
        $this->turnOn();
        array_map($this->photo(...), ['bad1.gif', 'bad2.gif', 'bad3.gif', 'bad4.gif', 'good.gif']);
        $this->broken = ['files/upload' => 'only:bad'];
        $this->visit();
        $this->assertSame(['good.gif'], $this->stored('Photos'));
        $this->assertSame(4, OffsitePhotos::state()['left']);

        // A run that ended early goes on with the next photo, not with the refused ones again.
        $this->photo('c.gif');
        Cms::setSetting('offsite_photos_state', json_encode(['last' => 'bad4.gif'] + OffsitePhotos::state()), 'technical');
        $this->broken = ['files/upload' => 500];
        $this->calls = [];
        $this->travel(1)->days();
        $this->visit();
        $this->assertSame('bad2.gif', OffsitePhotos::state()['last']);
        $this->assertSame(['good.gif'], $this->stored('Photos'));
        $this->broken = [];
        $this->travel(1)->days();
        $this->visit();
        $this->assertCount(6, $this->stored('Photos'));
        $this->assertSame('', OffsitePhotos::state()['error']);
    }

    public function test_a_copy_of_the_site_at_another_address_sends_nothing_and_leaves_the_connection_alone(): void
    {
        $this->app->instance('request', \Illuminate\Http\Request::create('http://kedai.example.com/admin'));
        $this->turnOn();
        $this->get('http://kedai.example.com/')->assertOk();
        $folder = DropboxPlace::folder();
        $before = $this->files;
        $this->assertNotSame([], $before);
        $this->travel(2)->days();

        // A copy of all files and the database, opened at a test address. A made-up address must not turn anything off.
        Cms::flushMemoryCache();
        $this->get('http://test.example.com/')->assertOk();
        $this->assertSame($before, $this->files);
        $this->actingAs($this->admin->fresh())->get('http://test.example.com/admin/system')->assertSee(__('cms.offsite.moved', ['place' => 'Dropbox']));
        $this->post('http://test.example.com/admin/system/offsite/dropbox/send')->assertNotFound();
        $this->assertTrue(OffsiteBackup::all()['dropbox']->isOn());

        // Visits at the real address still send.
        Cms::flushMemoryCache();
        $this->get('http://www.kedai.example.com/')->assertOk();
        $this->assertGreaterThan(count($before), count($this->files));
        $before = $this->files;

        // Turned on at the test address: a folder of its own. Disconnecting there must not end the real site's connection.
        $this->post('http://test.example.com/admin/system/offsite/dropbox/on', ['code_saved' => '1'])->assertSessionHas('success');
        $this->assertNotSame($folder, DropboxPlace::folder());
        $this->assertSame($before, array_intersect_key($this->files, $before));
        $this->calls = [];
        $this->post('http://test.example.com/admin/system/dropbox/disconnect')->assertSessionHas('success');
        $this->assertNotContains('auth/token/revoke', $this->calls);
        $this->assertFalse((new DropboxPlace)->connected());

        DropboxPlace::connect('lasting');
        $this->post('http://test.example.com/admin/system/dropbox/disconnect');
        $this->assertContains('auth/token/revoke', $this->calls);
    }

    public function test_a_dropbox_that_came_with_a_backup_is_not_ended_by_disconnecting(): void
    {
        $this->turnOn();
        OffsiteBackup::all()['dropbox']->turn(false);
        OffsiteBackup::whileRestoring(function (): void {
            // The site had none of its own when the restore began.
        });
        $this->assertSame('0', Cms::setting(DropboxPlace::SHARED));
        $token = Cms::setting(DropboxPlace::TOKEN);
        Cms::setSetting(DropboxPlace::TOKEN, '', 'technical');
        OffsiteBackup::whileRestoring(fn () => Cms::setSetting(DropboxPlace::TOKEN, $token, 'technical'));
        $this->calls = [];
        (new DropboxPlace)->disconnect();
        $this->assertNotContains('auth/token/revoke', $this->calls);
    }

    public function test_restoring_an_older_backup_keeps_the_copies_and_the_code_in_use(): void
    {
        // From before copies were on, with another recovery code.
        OffsiteBackup::makeCode();
        $old = BackupManager::create('manual');
        $code = OffsiteBackup::makeCode(OffsiteBackup::codeVersion());
        DropboxPlace::connect('lasting');
        OffsiteBackup::all()['dropbox']->turn(true);
        $this->visit();
        $folder = DropboxPlace::folder();
        $sent = OffsiteBackup::all()['dropbox']->state()['sent'];

        $this->actingAs($this->admin)->post(route('admin.system.backups.restore'), ['saved_backup' => $old, 'current_password' => 'password'])->assertSessionHasNoErrors();
        Cms::flushMemoryCache();
        $dropbox = OffsiteBackup::all()['dropbox'];
        $this->assertTrue($dropbox->isOnHere());
        $this->assertNull($dropbox->problem());
        $this->assertSame([$code, $folder, $sent], [OffsiteBackup::code(), DropboxPlace::folder(), $dropbox->state()['sent']]);
    }

    public function test_photos_with_names_dropbox_cannot_keep_are_left_out(): void
    {
        $names = ['a.gif', "caf\xE9.gif", 'Kedai.gif', 'kedai.gif', '新.gif', 'x/KEDAI.gif'];
        $this->assertSame(["caf\xE9.gif", 'kedai.gif'], OffsitePhotos::cannotBeSent($names));
        $this->assertSame([], OffsitePhotos::cannotBeSent([]));

        $this->photo('Kedai.gif');
        $this->photo('kedai.gif');
        if (count(File::files(public_path('uploads'))) === 1) {
            $this->markTestSkipped('On this computer the two names are the same file.');
        }
        $this->photo("caf\xE9.gif");
        $this->photo('z.gif');
        $this->turnOn();
        $this->visit();
        $state = OffsitePhotos::state();
        $this->assertSame([4, 2], [$state['total'], $state['left']]);
        $this->assertStringContainsString('kedai.gif', $state['error']);
        $this->assertSame(['Kedai.gif', 'z.gif'], $this->stored('Photos'));
    }
}
