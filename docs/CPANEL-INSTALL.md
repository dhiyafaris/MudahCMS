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
   - `gd`, `fileinfo`, `mbstring`, `xml`, `zip`, `openssl`
4. Make sure **HTTPS / AutoSSL** is active for your domain (**SSL/TLS Status**).

---

### Method 1 (Recommended — Zero Terminal / File Manager Only)

> **Important:** Download **`mudah-cms-x.y.z.zip`** from the **[GitHub Releases](https://github.com/dhiyafaris/MudahCMS/releases)** page — **NOT** from the green `Code → Download ZIP` button. The green button only contains raw source code (without Laravel's `vendor/` packages), whereas the Release ZIP is pre-packaged and ready to run on cPanel immediately.

#### Step 1: Download the Ready-to-Upload ZIP
1. Open **[GitHub Releases](https://github.com/dhiyafaris/MudahCMS/releases)**.
2. Under the latest release (e.g. `v1.1.3`), click **`mudah-cms-x.y.z.zip`** under **Assets** to download it to your computer.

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
   - Enter your website name, confirm your **Website Address** (your real domain), add your WhatsApp number, and create your **Super Admin** email & password
   - Click **Complete Setup & Launch Website**
3. You are signed straight into `/admin`, and `/install` **permanently locks itself (`404`)** so nobody else can access it.

> **That's it — zero terminal commands, zero MySQL, zero `.env` editing!**

---

### Upgrading an Existing Site (Zero Terminal — Safe!)

Each GitHub Release provides **two ZIP files**:
- **`mudah-cms-x.y.z.zip`** — for **Fresh New Installs** (includes a clean `.env` with no key and an empty `database/database.sqlite`).
- **`mudah-cms-x.y.z-upgrade.zip`** — for **Upgrading Existing Sites** (excludes `.env`, `database/database.sqlite`, and `public/uploads/` so your data is never overwritten!).

#### Upgrade Steps:
1. Open **`/admin/system`** and click **Download SQLite Backup** first.
2. Download **`mudah-cms-x.y.z-upgrade.zip`** from **[GitHub Releases](https://github.com/dhiyafaris/MudahCMS/releases)**.
3. Upload and **Extract** it directly into your site folder in cPanel File Manager, then delete the `.zip`.
4. Open **`/admin/system`** → click **Run Database Updates** → click **Clear All Caches Now**. Done!

> **Upgraded from v1.1.2 or older?** If the Dashboard shows *"Security key needs replacing"*, run `php artisan cms:rotate-key` from the website folder. It gives your site its own key and re-encrypts saved secrets and 2FA data; everyone logs in again once.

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
   - `gd`, `fileinfo`, `mbstring`, `xml`, `zip`, `openssl`
4. Pastikan **HTTPS / AutoSSL** aktif untuk domain anda (**SSL/TLS Status**).

---

### Kaedah 1 (Disyorkan — Tanpa Kod / Guna File Manager cPanel Sahaja)

> **Penting:** Muat turun **`mudah-cms-x.y.z.zip`** daripada halaman **[GitHub Releases](https://github.com/dhiyafaris/MudahCMS/releases)** — **BUKAN** daripada butang hijau `Code → Download ZIP`. Butang hijau hanya memuat turun kod sumber mentah (tanpa folder `vendor/` Laravel), manakala fail ZIP di **Releases** sudah lengkap 100% dan boleh terus berjalan di cPanel.

#### Langkah 1: Muat Turun Fail ZIP Siap Pasang
1. Buka halaman **[GitHub Releases](https://github.com/dhiyafaris/MudahCMS/releases)**.
2. Pada keluaran terkini (cth: `v1.1.3`), klik **`mudah-cms-x.y.z.zip`** di bawah bahagian **Assets** untuk muat turun ke komputer anda.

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
   - Masukkan nama laman/bisnes, sahkan **Alamat Laman Web** (domain sebenar anda), nombor WhatsApp, serta e-mel & kata laluan **Super Admin** anda
   - Klik **Selesaikan Pemasangan & Lancarkan Web**
3. Anda akan terus dilog masuk ke `/admin`, dan laluan `/install` akan **dikunci secara kekal (`404`)** supaya orang luar tidak dapat mengaksesnya semula.

> **Selesai — sifar kod terminal, sifar MySQL, dan tidak perlu sunting `.env` secara manual!**

---

### Cara Naik Taraf / Upgrade Laman Sedia Ada (Tanpa Terminal — Selamat!)

Setiap keluaran di GitHub Releases menyediakan **2 fail ZIP**:
- **`mudah-cms-x.y.z.zip`** — khas untuk **Pemasangan Baharu** (*Fresh Install*, lengkap dengan `.env` & SQLite kosong).
- **`mudah-cms-x.y.z-upgrade.zip`** — khas untuk **Upgrade Sahaja** (TIDAK mengandungi `.env`, `database/database.sqlite`, atau `public/uploads/`, jadi data sedia ada anda kekal selamat!).

#### Langkah Upgrade:
1. Buka **`/admin/system`** dan klik **Muat Turun Sandaran SQLite** dahulu.
2. Muat turun **`mudah-cms-x.y.z-upgrade.zip`** daripada **[GitHub Releases](https://github.com/dhiyafaris/MudahCMS/releases)**.
3. Muat naik dan **Extract** terus ke dalam folder laman anda di cPanel File Manager, kemudian padam fail `.zip`.
4. Buka **`/admin/system`** → klik **Jalankan Kemas Kini Pangkalan Data** → klik **Kosongkan Semua Cache**. Selesai!

> **Naik taraf daripada v1.1.2 atau lebih lama?** Jika Papan Pemuka memaparkan *"Kunci keselamatan perlu diganti"*, jalankan `php artisan cms:rotate-key` dari folder laman web. Ia memberi laman anda kunci sendiri dan menyulitkan semula rahsia tersimpan serta data 2FA; semua pengguna perlu log masuk semula sekali.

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
