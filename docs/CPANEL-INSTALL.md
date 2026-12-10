# cPanel Shared Hosting Installation Guide / Panduan Pemasangan cPanel

> *Crafted to make launching and maintaining client websites effortless — combining single-file SQLite simplicity, sandboxed themes, and an intuitive editing workflow.*

Jump to language / Pilih bahasa:
- [English Guide](#english-guide)
- [Panduan Bahasa Melayu](#panduan-bahasa-melayu)

---

<a id="english-guide"></a>
## English Guide

Deploy **Mudah CMS** to any standard shared cPanel hosting (`public_html`) **without SSH, MySQL setup, or Node.js builds**.

### Prerequisites (Check in cPanel First)
1. Open **Select PHP Version** (or **MultiPHP Manager**) in cPanel and choose **PHP 8.3** (or newer).
2. Under **Extensions**, ensure these PHP extensions are enabled:
   - `pdo_sqlite` and `sqlite3`
   - `gd`
   - `fileinfo`
   - `mbstring`
   - `xml`
   - `zip`
   - `openssl`
3. Make sure **HTTPS / AutoSSL** is enabled for your domain in cPanel (**SSL/TLS Status**).

### Step 1: Build Your Deployment ZIP Locally
On your computer (where PHP 8.3+ and Composer are installed):

```bash
git clone https://github.com/dhiyafaris/MudahCMS.git
cd MudahCMS
composer install --no-dev --optimize-autoloader
```

Choose how you want to initialize the database:
- **Option A — Use the Web Setup Wizard on cPanel (Recommended for fresh sites):**
  Create an empty SQLite file and run migrations without seeding:
  ```bash
  cp .env.example .env
  php artisan key:generate
  touch database/database.sqlite
  php artisan migrate --force
  php artisan cms:package-cpanel
  ```
- **Option B — Pre-configure locally before uploading:**
  Run `php artisan cms:install` (to choose your Website Concept & admin login) or `composer run mudah:install` (demo accounts), then run:
  ```bash
  php artisan cms:package-cpanel
  ```

This generates a clean, ready-to-upload archive at `storage/app/cpanel-deploy-YYYYMMDD-HHMMSS.zip` (all `vendor/` dependencies included, tests and `.git` automatically excluded).

### Step 2: Upload & Extract to `public_html`
1. Log in to **cPanel → File Manager** and open `public_html` (or your subdomain/addon domain folder).
2. Remove any default placeholder files (e.g. `index.html`, `cgi-bin` can stay).
3. Click **Upload** and select your `cpanel-deploy-*.zip` file.
4. Once uploaded, right-click the ZIP file → **Extract** directly into `public_html`.
5. Delete the `.zip` file after extraction to keep your hosting clean.

> **Tip:** Click **Settings** (top-right in cPanel File Manager) and tick **Show Hidden Files (dotfiles)** so you can see `.env` and `.htaccess`.

### Step 3: Configure `.env`
Right-click `.env` inside `public_html` → **Edit**, and update these production values:

```env
APP_NAME="Mudah CMS"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://yourdomain.com

DB_CONNECTION=sqlite
```

Make sure `APP_KEY=` already has a `base64:...` key generated from Step 1. Save changes.

### Step 4: Verify Folder Permissions
In cPanel File Manager, confirm these folders have **`755`** permissions (and `database/database.sqlite` is **`644`** or **`664`** so PHP can write to it):
- `database/`
- `storage/` (including `storage/framework/` and `storage/logs/`)
- `bootstrap/cache/`
- `public/uploads/`

### Step 5: Launch & Complete Setup
1. Open `https://yourdomain.com` in your browser.
2. If you chose **Option A**, the **Web Setup Wizard (`/install`)** will open automatically:
   - Choose your language (**English** or **Bahasa Melayu**)
   - Pick 1 of the **6 Website Concepts** (*Business, Landing Page, Link-in-Bio, Gallery, Basic E-Commerce, or Blog*)
   - Enter your site name, WhatsApp number, and create your **Super Admin** email & password
   - Click **Complete Setup & Launch Website** — `/install` automatically locks itself (`404`) immediately after completion.
3. Visit `https://yourdomain.com/admin` anytime to manage content, switch website concepts, customize colors, or click **Edit Website Live**.

### Step 6: Quick Security Check
The included root `.htaccess` automatically routes all web requests to `public/` and blocks direct browser access (`403 Forbidden`) to sensitive files. Verify by visiting:
- `https://yourdomain.com/.env` → should return **403 Forbidden**
- `https://yourdomain.com/database/database.sqlite` → should return **403 Forbidden**

### Troubleshooting (English)
- **500 Internal Server Error:** Confirm cPanel PHP version is **8.3+** and `APP_KEY` is set in `.env`. Check `storage/logs/laravel.log` in File Manager for the exact message.
- **SQLite "readonly database" error:** Ensure BOTH `database/` folder (`755`) and `database/database.sqlite` file (`644` / `664`) are writable by the cPanel user.
- **Images/CSS not loading:** Verify `.htaccess` was extracted inside `public_html` (enable *Show Hidden Files* in File Manager).

---

<a id="panduan-bahasa-melayu"></a>
## Panduan Bahasa Melayu

Pasang **Mudah CMS** pada mana-mana shared hosting cPanel biasa (`public_html`) **tanpa perlukan SSH, tanpa setup MySQL, dan tanpa build Node.js**.

### Persediaan Awal (Semak dalam cPanel Dahulu)
1. Buka menu **Select PHP Version** (atau **MultiPHP Manager**) dalam cPanel dan pilih **PHP 8.3** (atau lebih baharu).
2. Di bahagian **Extensions**, pastikan sambungan PHP berikut ditandakan aktif:
   - `pdo_sqlite` dan `sqlite3`
   - `gd`
   - `fileinfo`
   - `mbstring`
   - `xml`
   - `zip`
   - `openssl`
3. Pastikan **HTTPS / AutoSSL** sudah aktif untuk domain anda dalam cPanel (**SSL/TLS Status**).

### Langkah 1: Jana Fail ZIP Pemasangan di Komputer Anda
Di komputer anda (yang mempunyai PHP 8.3+ dan Composer):

```bash
git clone https://github.com/dhiyafaris/MudahCMS.git
cd MudahCMS
composer install --no-dev --optimize-autoloader
```

Pilih cara penyediaan pangkalan data:
- **Pilihan A — Guna Web Setup Wizard di cPanel (Disyorkan untuk laman baharu):**
  Cipta fail SQLite kosong dan jalankan migrasi tanpa data demo:
  ```bash
  cp .env.example .env
  php artisan key:generate
  touch database/database.sqlite
  php artisan migrate --force
  php artisan cms:package-cpanel
  ```
- **Pilihan B — Konfigurasi siap-siap di komputer sebelum muat naik:**
  Jalankan `php artisan cms:install` (untuk pilih Konsep Web & akaun admin) atau `composer run mudah:install` (akaun demo), kemudian jalankan:
  ```bash
  php artisan cms:package-cpanel
  ```

Arahan ini akan menjana fail ZIP siap pasang di `storage/app/cpanel-deploy-YYYYMMDD-HHMMSS.zip` (lengkap dengan `vendor/`, manakala `.git` dan `tests/` dikecualikan automatik).

### Langkah 2: Muat Naik & Ekstrak ke `public_html`
1. Log masuk ke **cPanel → File Manager** dan buka folder `public_html` (atau folder subdomain / addon domain anda).
2. Padam fail contoh asal jika ada (seperti `index.html`).
3. Klik **Upload** dan muat naik fail `cpanel-deploy-*.zip` tadi.
4. Selepas selesai, klik kanan pada fail ZIP tersebut → pilih **Extract** terus ke dalam `public_html`.
5. Padam fail `.zip` selepas selesai ekstrak supaya ruang hosting kekal kemas.

> **Tip:** Klik **Settings** (bahagian atas kanan File Manager cPanel) dan tandakan **Show Hidden Files (dotfiles)** supaya fail `.env` dan `.htaccess` dapat dilihat.

### Langkah 3: Kemas Kini Fail `.env`
Klik kanan pada `.env` dalam `public_html` → **Edit**, dan pastikan tetapan produksi berikut dikemas kini:

```env
APP_NAME="Mudah CMS"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://domainanda.com

DB_CONNECTION=sqlite
```

Pastikan baris `APP_KEY=` sudah mempunyai kunci `base64:...` daripada Langkah 1. Klik **Save Changes**.

### Langkah 4: Semak Kebenaran (Permissions) Folder
Dalam File Manager cPanel, pastikan folder berikut mempunyai kebenaran **`755`** (dan fail `database/database.sqlite` adalah **`644`** atau **`664`** supaya PHP boleh menulis data):
- `database/`
- `storage/` (termasuk `storage/framework/` dan `storage/logs/`)
- `bootstrap/cache/`
- `public/uploads/`

### Langkah 5: Lancarkan Web & Lengkapkan Pemasangan
1. Buka `https://domainanda.com` di pelayar web anda.
2. Jika anda memilih **Pilihan A**, halaman **Web Setup Wizard (`/install`)** akan dibuka secara automatik:
   - Pilih bahasa (**English** atau **Bahasa Melayu**)
   - Pilih 1 daripada **6 Konsep Laman Web** (*Web Bisnes, Landing Page, Link-in-Bio, Galeri, E-Commerce Basic, atau Blog*)
   - Isi nama laman/bisnes, nombor WhatsApp, serta e-mel & kata laluan **Super Admin** anda sendiri
   - Klik **Selesaikan Pemasangan & Lancarkan Web** — laluan `/install` akan **dikunci automatik (`404`)** sebaik sahaja selesai.
3. Log masuk ke `https://domainanda.com/admin` bila-bila masa untuk urus kandungan, tukar konsep laman web, ubah warna/preset, atau sunting terus di skrin (**Edit Website Live**).

### Langkah 6: Semakan Keselamatan Pantas
Fail `.htaccess` di root `public_html` automatik menghalakan trafik ke `public/` dan menyekat akses pelayar luar (`403 Forbidden`) ke fail sensitif. Uji dengan membuka pautan berikut:
- `https://domainanda.com/.env` → mesti memaparkan **403 Forbidden**
- `https://domainanda.com/database/database.sqlite` → mesti memaparkan **403 Forbidden**

### Penyelesaian Masalah Ringkas (Bahasa Melayu)
- **Ralat 500 Internal Server Error:** Pastikan versi PHP dalam cPanel adalah **8.3+** dan `APP_KEY` sudah diisi dalam `.env`. Semak `storage/logs/laravel.log` dalam File Manager untuk melihat punca tepat.
- **Ralat SQLite "readonly database":** Pastikan kedua-dua folder `database/` (`755`) dan fail `database/database.sqlite` (`644` / `664`) boleh ditulis oleh akaun cPanel anda.
- **Gambar/CSS tidak muncul:** Pastikan fail `.htaccess` turut diekstrak ke dalam `public_html` (aktifkan *Show Hidden Files* dalam File Manager untuk menyemaknya).
