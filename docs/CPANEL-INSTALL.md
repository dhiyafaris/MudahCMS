# cPanel Shared Hosting Installation Guide / Panduan Pemasangan cPanel

> *Built for freelancers, agencies, and growing businesses — launch any website in minutes with one visual builder, zero MySQL, and built-in security.*
> *Dibina untuk freelancer, agensi, dan perniagaan — lancarkan sebarang laman web dalam beberapa minit dengan pembina visual all-in-one, sifar MySQL, dan keselamatan terbina.*

Jump to language / Pilih bahasa:
- [English Guide](#english-guide)
- [Panduan Bahasa Melayu](#panduan-bahasa-melayu)

---

<a id="english-guide"></a>
## English Guide

Deploy **Mudah CMS** to any shared cPanel hosting (`public_html`) **without SSH, without MySQL setup, and without typing a single terminal command**.

### Before You Start (Check PHP Version in cPanel)
1. Log in to **cPanel** and open **Select PHP Version** (or **MultiPHP Manager**).
2. Choose **PHP 8.3** (or newer).
3. Under **Extensions**, make sure these are enabled:
   - `pdo_sqlite` and `sqlite3`
   - `gd`, `fileinfo`, `mbstring`, `xml`, `openssl`
   - `zip` (recommended: needed for one-click updates and theme / add-on ZIP uploads)
4. Make sure **HTTPS / AutoSSL** is active for your domain (**SSL/TLS Status**).

---

### Method 1 (Recommended — Zero Terminal / File Manager Only)

> **Important:** Download **`mudah-cms-x.y.z.zip`** from the **[GitHub Releases](https://github.com/dhiyafaris/MudahCMS/releases)** page — **NOT** from the green `Code → Download ZIP` button. The green button only contains raw source code (without Laravel's `vendor/` packages), whereas the Release ZIP is pre-packaged and ready to run on cPanel immediately.

#### Step 1: Download the Ready-to-Upload ZIP
1. Open **[GitHub Releases](https://github.com/dhiyafaris/MudahCMS/releases)**.
2. Under the latest release (e.g. `v1.1.9`), click **`mudah-cms-x.y.z.zip`** under **Assets** to download it to your computer.

#### Step 2: Upload & Extract in cPanel File Manager
1. Open **cPanel → File Manager** and navigate into **`public_html`** (or your subdomain / addon domain folder).
2. Delete any default placeholder file (such as `index.html`).
3. Click **Upload** and select **`mudah-cms-x.y.z.zip`**.
4. Once uploaded, right-click the ZIP file → click **Extract** directly into `public_html`.
5. Delete the `.zip` file after extraction to save disk space.

#### Step 3: Check Folder Permissions (Usually Automatic)
In File Manager, verify these folders have **`755`** permissions (and `database/database.sqlite` is **`644`** or **`664`** so PHP can write to it):
- `database/`
- `storage/` (including `storage/framework/` and `storage/logs/`)
- `bootstrap/cache/`
- `public/uploads/`

#### Step 4: Open Your Domain & Complete Web Setup Wizard
1. Open `https://yourdomain.com` in your browser.
2. Mudah CMS automatically generates a **unique `APP_KEY`** for your site and opens the **Web Setup Wizard (`/install`)**. If you see *"Setup needs one more step"*, make `.env` writable (permission `644` or `664`) and reload:
   - Choose your language (**English** or **Bahasa Melayu**)
   - Pick 1 of the **6 Starter Blueprints** (*Business, Landing Page, Link-in-Bio, Gallery, Online Shop, or Blog*) for the **All-in-One Visual Page Builder**
   - Enter your website name, confirm your **Website Address** (your real domain), add your WhatsApp number, and create your **Super Admin** email & password. Visitors can see the **Contact Email**, so leave it blank if you don't want one shown
   - Click **Complete Setup & Launch Website**
3. You are signed straight into `/admin`, and `/install` **permanently locks itself (`404`)** so nobody else can access it.

> **That's it — zero terminal commands, zero MySQL, zero `.env` editing!**

---

<a id="upgrading"></a>
### Upgrading an Existing Site (Zero Terminal — Safe!)

#### One-click update (sites on v1.1.4 or newer)
1. Open **`/admin/system`**. When a new version is out, **Software updates** says so (from v1.1.8 the site checks about once a day by itself and also shows a notice on the dashboard; you can click **Check now** any time).
2. **Step 1:** enter your password and click **Download full backup**. The ZIP holds the database, uploaded files, your themes and add-ons, and `.env` (your site's secret key), so keep it private and away from the server. The Update button unlocks for 30 minutes.
3. **Step 2:** tick *I have saved the full backup*, enter your password and click **Update**. Keep the page open for about a minute.

What the site does: it downloads the upgrade ZIP from GitHub and refuses it unless its signature matches the release build; unpacks it into a side folder; shows visitors an "Updating" page; swaps the files; runs the database updates; and checks the new version starts. If any of that fails, it puts the old files and database back by itself. Afterwards, **Undo last update** goes back to the previous version (changes made since the update are lost).

If one-click is not possible on your hosting (no PHP zip extension, folders not writable, or the site cannot reach itself over the web), the card says why: use the steps below instead.

> **Stuck on the "Updating" page** (for example the browser was closed halfway)? Open `/admin/system` in the same browser and click **Continue the update**: it finishes the update, or puts the old files back if the server stopped it part-way. From another browser, delete `storage/framework/down` and `storage/framework/maintenance.php` in File Manager first, then do the same; the old files stay in `storage/app/private/update/rollback/files` until then.
>
> **Updating by hand with the ZIP** replaces `.htaccess`. If cPanel's MultiPHP Manager set your PHP version, open it again afterwards and click **Apply** for your domain (one-click updates from v1.1.6 keep that setting by themselves).
>
> **Full backup or one-click update stops with an error on v1.1.7 or older?** Your host may have turned off some PHP functions. Update by hand with the ZIP once; from v1.1.8, one-click updates work on those hosts too.

#### Update by hand (any version)

Each GitHub Release provides **two ZIP files**:
- **`mudah-cms-x.y.z.zip`** — for **Fresh New Installs** (includes a clean `.env` with no key and an empty `database/database.sqlite`).
- **`mudah-cms-x.y.z-upgrade.zip`** — for **Upgrading Existing Sites** (excludes `.env`, `database/database.sqlite`, and `public/uploads/` so your data is never overwritten!).

#### Upgrade Steps:
1. Open **`/admin/system`** and download a backup first (**Download full backup** on v1.1.4 and newer).
2. Download **`mudah-cms-x.y.z-upgrade.zip`** from **[GitHub Releases](https://github.com/dhiyafaris/MudahCMS/releases)**.
3. Upload and **Extract** it directly into your site folder in cPanel File Manager, then delete the `.zip`.
4. Open **`/admin/system`** → click **Run Database Updates** → click **Clear All Caches Now**. Done!

> **Upgrading from v1.1.2 or older?** Read [Upgrading to v1.1.3](#upgrading-to-v113-read-first) first.

<a id="upgrading-to-v113-read-first"></a>
### Upgrading to v1.1.3 (Read First)

v1.1.3 closes many security holes, so a few things now work differently. Go through this list once after the normal upgrade steps above.

1. **Run Database Updates.** This release adds two columns (theme limits for AI tokens, order status links) and saves every account email in lowercase. Until you run it, those two features stay off.
2. **Delete `public/robots.txt`.** The site now makes its own `/robots.txt` (with your sitemap). Extracting a ZIP never deletes old files, and the old file would win.
3. **Everyone signs in again once.** Sessions are now tied to each password.
4. **Security key.** If the Dashboard shows *"Security key needs replacing"*, run `php artisan cms:rotate-key` in cPanel **Terminal** from the website folder. It gives your site its own key and re-encrypts saved secrets and 2FA data. Backups saved before this can no longer be restored, so it saves a fresh backup for you.
5. **Edited the built-in files?** The upgrade ZIP replaces the built-in themes (`themes/starter`, and from v1.1.7 `themes/editorial`, `themes/storefront` and `themes/showcase`) and the built-in add-ons. Your own themes and add-ons (other folder names) are not touched. Built-in themes are read-only in the admin: duplicate one to make changes. **If you made your own theme in a folder named `editorial`, `storefront` or `showcase`**, rename that folder (for example to `editorial-custom`) *before* you extract the ZIP, then choose it again in **Theme Studio**, or the ZIP overwrites it. The one-click update in **System & Backup** does this for you.
6. **Custom themes with JavaScript.** Every page now has a Content Security Policy:
   - Inline handlers such as `onclick="..."` in theme templates no longer run. Move the code into a file in the theme's `assets/js/`.
   - Scripts loaded from other sites (CDNs) are blocked. Save a local copy in `assets/js/` instead.
   - Video embeds work for YouTube and Vimeo only.
   - Themes made by AI Studio or the AI API can no longer contain JavaScript.
7. **AI API tokens.** Tokens made before this version never expire. Consider revoking them and making new ones (they can now expire and be limited to chosen themes). "Allow publishing" is now off unless ticked.
8. **Behind Cloudflare?** Add `TRUSTED_PROXIES=cloudflare` to `.env` so sign-in limits see each visitor's real IP. Leave it empty otherwise.
9. **Forgot password** appears on the sign-in page only when site email is on (Site Settings > Notifications). Without email, a Super Admin can run `php artisan cms:reset-password user@example.com` in Terminal.
10. **Worth doing once:**
    - **System & Backup > Saved Backups:** tick the daily automatic backup.
    - **System & Backup > Copies Outside Your Hosting** (from v1.1.9): send a locked daily copy to your Telegram or Dropbox, and save the recovery code outside your website.
    - **System & Backup > Smaller images for phones:** click **Create smaller copies** until it reaches 0.
    - **Media:** add alt text to images marked *Alt text missing*.
    - **Site Settings > E-Commerce & Checkout:** check the **Low stock at** number (default 3).
    - **Site Settings > Admin Security:** choose whether old Form Inbox messages are deleted after 6, 12 or 24 months (default: never).

---

### Method 2 (For Developers — Build Your Own ZIP Locally)

If you modified the codebase locally or want to package your own custom build:

```bash
git clone https://github.com/dhiyafaris/MudahCMS.git
cd MudahCMS
composer install --no-dev --optimize-autoloader
cp .env.example .env
touch database/database.sqlite
php artisan migrate --force
php artisan cms:package-cpanel
```

Upload the generated `storage/app/cpanel-deploy-*.zip` to `public_html`, extract it, then visit your domain to run `/install`. The ZIP carries its own production `.env` with no `APP_KEY` (your site creates its own), never your local `.env`, and packaging stops if `database/database.sqlite` already has user accounts.

---

### Quick Security Verification
The included root `.htaccess` automatically routes traffic to `public/` and returns **403 Forbidden** for private files. Verify by opening:
- `https://yourdomain.com/.env` → **403 Forbidden**
- `https://yourdomain.com/database/database.sqlite` → **403 Forbidden**

### Troubleshooting (English)
- **Error `Failed to open required 'vendor/autoload.php'`:** You downloaded the source ZIP from `Code → Download ZIP`. Download **`mudah-cms-x.y.z.zip`** from **[GitHub Releases](https://github.com/dhiyafaris/MudahCMS/releases)** instead.
- **500 Internal Server Error:** Confirm cPanel PHP version is **8.3+** and check `storage/logs/laravel.log` in File Manager for the exact error line.
- **SQLite "readonly database" error:** Ensure BOTH `database/` (`755`) and `database/database.sqlite` (`644` / `664`) are writable.
- **Images/CSS not loading:** Verify `.htaccess` was extracted inside `public_html` (turn on *Settings → Show Hidden Files* in File Manager).
- **Forgot Custom Admin URL or locked out of 2FA:** Add `MUDAH_ADMIN_PATH=admin` to `.env` in cPanel File Manager (or run `php artisan cms:reset-admin-path`), or run `php artisan cms:reset-2fa your@email.com` to disable 2FA in an emergency.

---

<a id="panduan-bahasa-melayu"></a>
## Panduan Bahasa Melayu

Pasang **Mudah CMS** di mana-mana shared hosting cPanel (`public_html`) **tanpa SSH, tanpa setup MySQL, dan tanpa perlu taip satu baris kod terminal pun**.

### Persediaan Awal (Semak Versi PHP dalam cPanel)
1. Log masuk ke **cPanel** dan buka **Select PHP Version** (atau **MultiPHP Manager**).
2. Pilih **PHP 8.3** (atau lebih baharu).
3. Di bahagian **Extensions**, pastikan sambungan berikut ditandakan aktif:
   - `pdo_sqlite` dan `sqlite3`
   - `gd`, `fileinfo`, `mbstring`, `xml`, `openssl`
   - `zip` (disyorkan: diperlukan untuk kemas kini satu klik dan muat naik ZIP tema / add-on)
4. Pastikan **HTTPS / AutoSSL** aktif untuk domain anda (**SSL/TLS Status**).

---

### Kaedah 1 (Disyorkan — Tanpa Kod / Guna File Manager cPanel Sahaja)

> **Penting:** Muat turun **`mudah-cms-x.y.z.zip`** daripada halaman **[GitHub Releases](https://github.com/dhiyafaris/MudahCMS/releases)** — **BUKAN** daripada butang hijau `Code → Download ZIP`. Butang hijau hanya memuat turun kod sumber mentah (tanpa folder `vendor/` Laravel), manakala fail ZIP di **Releases** sudah lengkap 100% dan boleh terus berjalan di cPanel.

#### Langkah 1: Muat Turun Fail ZIP Siap Pasang
1. Buka halaman **[GitHub Releases](https://github.com/dhiyafaris/MudahCMS/releases)**.
2. Pada keluaran terkini (cth: `v1.1.9`), klik **`mudah-cms-x.y.z.zip`** di bawah bahagian **Assets** untuk muat turun ke komputer anda.

#### Langkah 2: Muat Naik & Ekstrak dalam File Manager cPanel
1. Buka **cPanel → File Manager** dan masuk ke folder **`public_html`** (atau folder subdomain / addon domain anda).
2. Padam fail contoh asal jika ada (seperti `index.html`).
3. Klik **Upload** dan pilih fail **`mudah-cms-x.y.z.zip`**.
4. Setelah selesai muat naik, klik kanan pada fail ZIP tersebut → klik **Extract** terus ke dalam `public_html`.
5. Padam fail `.zip` selepas selesai ekstrak supaya ruang hosting kekal kemas.

#### Langkah 3: Semak Kebenaran Folder (Biasanya Sudah Automatik)
Dalam File Manager, pastikan folder berikut mempunyai kebenaran **`755`** (dan fail `database/database.sqlite` ialah **`644`** atau **`664`** supaya PHP boleh menulis data):
- `database/`
- `storage/` (termasuk `storage/framework/` dan `storage/logs/`)
- `bootstrap/cache/`
- `public/uploads/`

#### Langkah 4: Buka Domain Anda & Lengkapkan Web Setup Wizard
1. Buka `https://domainanda.com` di pelayar web anda.
2. Mudah CMS akan automatik menjana **`APP_KEY` unik** khas untuk laman anda dan membuka **Web Setup Wizard (`/install`)**. Jika anda melihat *"Persediaan memerlukan satu langkah lagi"*, benarkan fail `.env` ditulis (kebenaran `644` atau `664`) dan muat semula:
   - Pilih bahasa (**Bahasa Melayu** atau **English**)
   - Pilih 1 daripada **6 Blueprint Pemula** (*Web Bisnes, Landing Page, Link-in-Bio, Galeri, Kedai Online, atau Blog*) untuk **Pembina Halaman Visual All-in-One**
   - Masukkan nama laman/bisnes, sahkan **Alamat Laman Web** (domain sebenar anda), nombor WhatsApp, serta e-mel & kata laluan **Super Admin** anda. Pelawat boleh melihat **E-mel Perhubungan**, jadi biarkan kosong jika tidak mahu memaparkannya
   - Klik **Selesaikan Pemasangan & Lancarkan Web**
3. Anda akan terus dilog masuk ke `/admin`, dan laluan `/install` akan **dikunci secara kekal (`404`)** supaya orang luar tidak dapat mengaksesnya semula.

> **Selesai — sifar kod terminal, sifar MySQL, dan tidak perlu sunting `.env` secara manual!**

---

<a id="naik-taraf"></a>
### Cara Naik Taraf / Upgrade Laman Sedia Ada (Tanpa Terminal — Selamat!)

#### Kemas kini satu klik (laman v1.1.4 atau lebih baharu)
1. Buka **`/admin/system`**. Apabila versi baharu keluar, **Kemas kini perisian** akan memaklumkannya (mulai v1.1.8 laman menyemak sendiri kira-kira sekali sehari dan turut memaparkan notis pada papan pemuka; anda boleh klik **Semak sekarang** pada bila-bila masa).
2. **Langkah 1:** masukkan kata laluan dan klik **Muat turun sandaran penuh**. ZIP ini mengandungi pangkalan data, fail yang dimuat naik, tema dan add-on anda, serta `.env` (kunci rahsia laman), jadi simpan secara peribadi dan bukan di pelayan. Butang Kemas Kini dibuka selama 30 minit.
3. **Langkah 2:** tandakan *Saya telah menyimpan sandaran penuh*, masukkan kata laluan dan klik **Kemas kini**. Biarkan halaman terbuka selama kira-kira seminit.

Apa yang laman lakukan: memuat turun ZIP naik taraf dari GitHub dan menolaknya jika tandatangannya tidak sepadan dengan binaan keluaran; membukanya ke folder sampingan; memaparkan halaman "Sedang dikemas kini" kepada pelawat; menukar fail; menjalankan kemas kini pangkalan data; dan menyemak versi baharu bermula. Jika mana-mana langkah gagal, ia memulihkan fail lama dan pangkalan data dengan sendirinya. Selepas itu, **Batalkan kemas kini terakhir** boleh kembali ke versi sebelumnya (perubahan sejak kemas kini akan hilang).

Jika kemas kini satu klik tidak boleh dibuat di hosting anda (tiada sambungan PHP zip, folder tidak boleh ditulis, atau laman tidak dapat menghubungi dirinya melalui web), kad itu akan menerangkan sebabnya: gunakan langkah di bawah.

> **Sandaran penuh atau kemas kini satu klik terhenti dengan ralat pada v1.1.7 atau lebih lama?** Hos anda mungkin menutup beberapa fungsi PHP. Kemas kini secara manual dengan ZIP sekali; mulai v1.1.8, kemas kini satu klik turut berfungsi pada hos seperti itu.

> **Tersekat pada halaman "Sedang dikemas kini"** (contohnya pelayar ditutup separuh jalan)? Buka `/admin/system` dalam pelayar yang sama dan klik **Teruskan kemas kini**. Dari pelayar lain, padam `storage/framework/down` dan `storage/framework/maintenance.php` dalam File Manager; fail lama disimpan dalam `storage/app/private/update/rollback/files`.

#### Kemas kini secara manual (semua versi)

Setiap keluaran di GitHub Releases menyediakan **2 fail ZIP**:
- **`mudah-cms-x.y.z.zip`** — khas untuk **Pemasangan Baharu** (*Fresh Install*, lengkap dengan `.env` & SQLite kosong).
- **`mudah-cms-x.y.z-upgrade.zip`** — khas untuk **Upgrade Sahaja** (TIDAK mengandungi `.env`, `database/database.sqlite`, atau `public/uploads/`, jadi data sedia ada anda kekal selamat!).

#### Langkah Upgrade:
1. Buka **`/admin/system`** dan klik **Muat Turun Sandaran SQLite** dahulu.
2. Muat turun **`mudah-cms-x.y.z-upgrade.zip`** daripada **[GitHub Releases](https://github.com/dhiyafaris/MudahCMS/releases)**.
3. Muat naik dan **Extract** terus ke dalam folder laman anda di cPanel File Manager, kemudian padam fail `.zip`.
4. Buka **`/admin/system`** → klik **Jalankan Kemas Kini Pangkalan Data** → klik **Kosongkan Semua Cache**. Selesai!

> **Naik taraf daripada v1.1.2 atau lebih lama?** Baca [Naik Taraf ke v1.1.3](#naik-taraf-ke-v113-baca-dahulu) dahulu.

<a id="naik-taraf-ke-v113-baca-dahulu"></a>
### Naik Taraf ke v1.1.3 (Baca Dahulu)

v1.1.3 menutup banyak lubang keselamatan, jadi beberapa perkara kini berfungsi secara berbeza. Semak senarai ini sekali selepas langkah upgrade biasa di atas.

1. **Jalankan Kemas Kini Pangkalan Data.** Keluaran ini menambah dua lajur (had tema untuk token AI, pautan status pesanan) dan menyimpan setiap e-mel akaun dalam huruf kecil. Selagi belum dijalankan, dua ciri itu kekal tidak aktif.
2. **Padam `public/robots.txt`.** Laman kini menjana `/robots.txt` sendiri (bersama sitemap anda). Ekstrak ZIP tidak pernah memadam fail lama, dan fail lama itu akan diutamakan.
3. **Semua pengguna perlu log masuk semula sekali.** Sesi kini terikat kepada kata laluan setiap akaun.
4. **Kunci keselamatan.** Jika Papan Pemuka memaparkan *"Kunci keselamatan perlu diganti"*, jalankan `php artisan cms:rotate-key` dalam **Terminal** cPanel dari folder laman web. Ia memberi laman anda kunci sendiri dan menyulitkan semula rahsia tersimpan serta data 2FA. Sandaran yang disimpan sebelum ini tidak lagi boleh dipulihkan, jadi ia terus menyimpan sandaran baharu untuk anda.
5. **Pernah mengubah fail terbina?** ZIP upgrade menggantikan tema terbina (`themes/starter`, dan mulai v1.1.7 `themes/editorial`, `themes/storefront` dan `themes/showcase`) serta add-on terbina. Tema dan add-on anda sendiri (nama folder lain) tidak terjejas. Tema terbina hanya boleh dibaca di admin: salin dahulu untuk membuat perubahan. **Jika anda membina tema sendiri dalam folder bernama `editorial`, `storefront` atau `showcase`**, namakan semula folder itu (contohnya `editorial-custom`) *sebelum* mengekstrak ZIP, kemudian pilih semula dalam **Studio Tema**, jika tidak ZIP akan menulis gantinya. Kemas kini satu klik dalam **Sistem & Sandaran** melakukannya untuk anda.
6. **Tema tersuai dengan JavaScript.** Setiap halaman kini mempunyai Content Security Policy:
   - Pengendali sebaris seperti `onclick="..."` dalam templat tema tidak lagi berjalan. Pindahkan kod ke fail dalam `assets/js/` tema.
   - Skrip yang dimuatkan dari laman lain (CDN) disekat. Simpan salinan tempatan dalam `assets/js/`.
   - Video embed hanya untuk YouTube dan Vimeo.
   - Tema yang dibuat oleh Studio AI atau API AI tidak lagi boleh mengandungi JavaScript.
7. **Token API AI.** Token yang dibuat sebelum versi ini tidak pernah tamat tempoh. Pertimbangkan untuk membatalkannya dan membuat yang baharu (kini boleh tamat tempoh dan dihadkan kepada tema tertentu). "Benarkan penerbitan" kini dimatikan kecuali ditandakan.
8. **Guna Cloudflare?** Tambah `TRUSTED_PROXIES=cloudflare` dalam `.env` supaya had log masuk melihat IP sebenar setiap pelawat. Biarkan kosong jika tidak.
9. **Lupa kata laluan** hanya dipaparkan di halaman log masuk apabila e-mel laman dihidupkan (Tetapan Laman > Notifikasi). Tanpa e-mel, Super Admin boleh menjalankan `php artisan cms:reset-password pengguna@contoh.com` dalam Terminal.
10. **Elok dibuat sekali:**
    - **Sistem & Sandaran > Sandaran Tersimpan:** tandakan sandaran automatik harian.
    - **Sistem & Sandaran > Salinan di Luar Hosting** (mulai v1.1.9): hantar salinan harian berkunci ke Telegram atau Dropbox anda, dan simpan kod pemulihan di luar laman web.
    - **Sistem & Sandaran > Gambar lebih kecil untuk telefon:** klik **Cipta salinan lebih kecil** sehingga berbaki 0.
    - **Media:** tambah teks alt pada gambar bertanda *Teks alt tiada*.
    - **Tetapan Laman > E-Commerce & Checkout:** semak nombor **Stok rendah pada** (lalai 3).
    - **Tetapan Laman > Keselamatan Admin:** pilih sama ada mesej lama Peti Borang dipadam selepas 6, 12 atau 24 bulan (lalai: jangan padam).

---

### Kaedah 2 (Untuk Pembangun — Bina ZIP Sendiri di Komputer)

Jika anda mengubah suai kod sumber sendiri di komputer dan mahu membungkus ZIP baharu:

```bash
git clone https://github.com/dhiyafaris/MudahCMS.git
cd MudahCMS
composer install --no-dev --optimize-autoloader
cp .env.example .env
touch database/database.sqlite
php artisan migrate --force
php artisan cms:package-cpanel
```

Muat naik fail `storage/app/cpanel-deploy-*.zip` ke `public_html`, ekstrak, kemudian buka domain anda untuk menjalankan `/install`. ZIP ini membawa `.env` produksi sendiri tanpa `APP_KEY` (laman anda menjana kuncinya sendiri), bukan `.env` tempatan anda, dan pembungkusan akan berhenti jika `database/database.sqlite` sudah mengandungi akaun pengguna.

---

### Semakan Keselamatan Pantas
Fail `.htaccess` di root `public_html` automatik menghalakan trafik ke `public/` dan menyekat akses terus (`403 Forbidden`) ke fail sensitif. Uji dengan membuka:
- `https://domainanda.com/.env` → **403 Forbidden**
- `https://domainanda.com/database/database.sqlite` → **403 Forbidden**

### Penyelesaian Masalah Ringkas (Bahasa Melayu)
- **Ralat `Failed to open required 'vendor/autoload.php'`:** Anda ter-muat turun fail kod sumber dari butang `Code → Download ZIP`. Sila muat turun **`mudah-cms-x.y.z.zip`** dari halaman **[GitHub Releases](https://github.com/dhiyafaris/MudahCMS/releases)**.
- **Ralat 500 Internal Server Error:** Pastikan versi PHP dalam cPanel ialah **8.3+** dan semak fail `storage/logs/laravel.log` melalui File Manager untuk melihat punca tepat.
- **Ralat SQLite "readonly database":** Pastikan kedua-dua folder `database/` (`755`) dan fail `database/database.sqlite` (`644` / `664`) boleh ditulis oleh akaun cPanel anda.
- **Gambar/CSS tidak muncul:** Pastikan fail `.htaccess` turut diekstrak dalam `public_html` (aktifkan *Settings → Show Hidden Files* dalam File Manager untuk menyemaknya).
- **Terlupa URL Admin Tersuai atau terkunci 2FA:** Tambah `MUDAH_ADMIN_PATH=admin` dalam fail `.env` melalui File Manager cPanel (atau jalankan `php artisan cms:reset-admin-path`), atau jalankan `php artisan cms:reset-2fa emel@anda.com` untuk reset 2FA secara kecemasan.
