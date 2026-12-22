# Contributing to Mudah CMS / Panduan Sumbangan Mudah CMS

> *All-in-one visual website building — fast to launch, safe to customize, and simple enough for anyone to manage.*
> *Pembina laman web visual serba lengkap — pantas dilancarkan, selamat diubah suai, dan cukup mudah diurus oleh sesiapa sahaja.*

Jump to language / Pilih bahasa:
- [English Contributor Guide](#english-guide)
- [Panduan Sumbangan (Bahasa Melayu)](#panduan-bahasa-melayu)

---

<a id="english-guide"></a>
## English Contributor Guide

Thank you for wanting to improve **Mudah CMS**! We welcome pull requests for **core improvements**, **Zero-PHP Themes**, **Zero-PHP / Zero-JS Add-ons**, **Payment Gateway Drivers**, **translations**, and **documentation**.

### 1. Core Principles (Please Read First)
1. **Zero-Bloat:** Avoid heavy third-party PHP packages, frontend build frameworks, or external CDN scripts. Keep Admin UI & built-in themes pure HTML, CSS, and Vanilla JS (zero `npm` build step).
2. **Zero-PHP Sandbox Integrity:**
   - **Themes (`themes/<slug>/`)** use ONLY `theme.json`, `templates/*.html`, and static `assets/` (`css/`, `js/`, `images/`). Never add `.php`, `<?php`, `<?=`, `<%`, or Blade syntax.
   - **Add-ons (`addons/<slug>/`)** are strictly **Zero-PHP AND Zero-JS** (`addon.json`, `template.html`, `style.css`).
3. **Shared cPanel Friendly:** Never require SSH, MySQL, or symlinks (`storage:link`) to run Mudah CMS.
4. **Bilingual Synchronization:** Keep `lang/en/cms.php` and `lang/ms/cms.php` in sync whenever adding UI copy.
5. **Security & Privacy First:** Respect Role-Based Access Control (Super Admin vs Client/Editor): new admin screens are Super Admin-only unless they are clearly meant for clients. Encrypt BYOK secrets, SMTP passwords and bot tokens with `Crypt::encryptString()`, hash API tokens with SHA-256, generate 2FA QR codes locally (`App\Support\Security\QrCodeSvg`, never an external QR service), and keep analytics cookie-free.
6. **One Security Gate for Extensions:** Any code that uploads, edits, imports or activates theme / add-on files (including AI-generated bundles) must pass `App\Support\ExtensionSecurityScanner` and `SafeTemplateEngine::validateSyntax()` before anything is written to disk.
7. **No Emojis in the UI:** Use the built-in stroke icons (`cms_icon('name')`, from `App\Support\Icons`) in admin screens, templates and themes.
8. **Content Security Policy:** Every page sends a nonce-based CSP. Never write inline event handlers (`onclick=`, `onsubmit=`); use `data-confirm`, `data-copy` / `data-copy-from` or `data-fill` (handled in `admin.js`), or a script file. Inline `<script>` blocks in Blade need `nonce="{{ cms_csp_nonce() }}"`; `<script>` tags in a theme's own templates get the nonce automatically.

---

### 2. Local Development Setup

Requires **PHP 8.3+** (`pdo_sqlite`, `gd`, `fileinfo`, `mbstring`, `xml`, `zip`) and **Composer**.

```bash
# 1. Fork the repository on GitHub, then clone your fork
git clone https://github.com/<your-username>/MudahCMS.git
cd MudahCMS

# 2. Install dependencies, generate key, migrate & seed SQLite
composer run mudah:install

# 3. Run the full test suite (all tests must pass)
php artisan test

# 4. Start local dev server
php artisan serve
```

Create a feature branch before making changes:
```bash
git checkout -b feat/my-contribution
```

---

### 3. Contributing a Theme (`themes/<slug>/`)

Themes in Mudah CMS are **100% Zero-PHP** declarative blueprints that work across all 6 Website Concepts (`business`, `landing`, `link-in-bio`, `gallery`, `ecommerce`, `blog`).

#### Step 1: Scaffold a New Theme
```bash
php artisan cms:make-theme my-theme-slug --name="My Theme Name"
```
*(Or duplicate an existing theme in **Admin Panel → Theme Studio**, or draft one via **Admin Panel → AI Theme Studio**!)*

#### Step 2: Required Theme Structure
```text
themes/<slug>/
├── theme.json                 # Manifest, Design Tokens & One-Click Vibe Presets
├── templates/
│   ├── layout.html            # Base HTML5 layout (MUST include all 5 {{{ slot.* }}} tags)
│   ├── home.html              # Homepage template
│   ├── posts-index.html       # Articles / News listing
│   ├── post-show.html         # Single article view
│   └── page-show.html         # Custom page view
└── assets/
    ├── css/style.css          # Responsive CSS using :root variables from theme.json
    ├── js/main.js             # Optional pure Vanilla JS (no external CDN bloat)
    └── images/                # Optional SVG/WebP/PNG static placeholders
```

#### Step 3: Theme Guidelines
- **Required Layout Slots in `templates/layout.html`:**
  - `{{{ slot.head }}}` inside `<head>` (injects Design Token CSS vars & Add-on CSS)
  - `{{{ slot.body_start }}}` right after `<body>` (injects Announcement Bar & Preview Banner)
  - `{{{ slot.content }}}` inside `<main>`
  - `{{{ slot.footer_top }}}` before `<footer>`
  - `{{{ slot.body_end }}}` right before `</body>` (injects Floating WhatsApp & the signed-in editing bar)
- **Front page text:** Clients build their own front page in the Page Builder. `templates/home.html` is what visitors see until then, so write its text as ordinary sample text. The old `cms.attr` tag does nothing any more; leave it out of new themes.
- **Design Tokens & Vibe Presets:** Declare `"tokens"` (colors, fonts, card radius) and at least 2–4 `"presets"` in `theme.json` so clients can switch color moods in 1 click under **Admin → Design & Colors**.
- **Don't edit the built-in themes** (`starter`, `editorial`, `storefront`, `showcase`): they are read-only and replaced by updates. `starter` is also the crash-proof fallback. To build on one, duplicate it in **Theme Studio** under a new slug.

#### Step 4: Validate Your Theme Before Submitting
```bash
php artisan tinker --execute="var_export(\App\Support\ExtensionSecurityScanner::validateThemeDirectory(base_path('themes/my-theme-slug')));"
```
Confirm `'valid' => true` and `'errors' => []`, then sync public assets with `ThemeManager::syncAssetsToPublic('my-theme-slug')` and test live in your browser (desktop + mobile)!

---

### 4. Contributing Add-ons & Plugins

Mudah CMS separates extensions into **two clear categories** so untrusted uploads can never execute PHP on a user's server:

#### A. Zero-PHP & Zero-JS Add-ons (`addons/<slug>/`) — UI Widgets, Banners & Declarative Forms
Use this for announcement bars, floating buttons, FAQ accordions, promo cards, badges, or declarative forms that save straight into SQLite **Form Inbox**.

1. Scaffold your add-on:
   ```bash
   php artisan cms:make-addon my-addon --name="My Add-on" --slot=shortcode
   ```
2. Keep strictly these 3 files inside `addons/<slug>/`:
   - `addon.json` — metadata (`name`, `version`, `author`, `description`), `slots` (`head_end`, `body_start`, `body_end`, `footer_top`, or `shortcode`), `settings` schema (auto-renders Client/Editor settings UI!), and optional declarative `form.fields` schema.
   - `template.html` — pure declarative HTML using `SafeTemplateEngine` tags (`{{ settings.heading }}`, `{{ site.whatsapp_url }}`, etc.). **Zero PHP and Zero `<script>` / `on*=` JS handlers!**
   - `style.css` — scoped CSS (prefix class names like `.cms-addon-my-addon-*` to avoid clashing with themes).
3. Validate with the Security Scanner:
   ```bash
   php artisan tinker --execute="var_export(\App\Support\ExtensionSecurityScanner::validateAddonDirectory(base_path('addons/my-addon')));"
   ```

#### B. Server-Side Modular Plugins (e.g. Payment Gateway Drivers)
Features that require server-side PHP, encrypted API secrets, or HTTPS webhooks (such as **ToyyibPay**, **Billplz**, **CHIP-IN**, or **Stripe**) **must NOT** be placed in `addons/`. Instead:
1. Implement [`App\Support\Payments\PaymentDriverInterface`](app/Support/Payments/PaymentDriverInterface.php) (`key()`, `label()`, `isEnabled()`, `initiate(Order $order, array $context)`).
2. Register the driver via `App\Support\Payments\PaymentManager::register($driver)` (either inside an optional Composer package's ServiceProvider or as an opt-in module toggled off by default in Settings).
3. Always store gateway secret keys encrypted with `Crypt::encryptString()`, verify webhook signatures strictly, and include PHPUnit feature tests using `Http::fake()`.

---

### 5. Contributing Translations
- Copy `lang/en/cms.php` to `lang/<code>/cms.php` (e.g. `lang/id/cms.php`).
- Register the locale in `config/cms.php` under `'locales'`.
- Verify admin pages and `/install` render cleanly without missing keys.

---

### 6. Pull Request Checklist
Before opening a Pull Request to `main`:
- [ ] All PHPUnit tests pass (`php artisan test`) — add new feature tests for new behavior!
- [ ] Any new Theme or Add-on passes `ExtensionSecurityScanner`.
- [ ] Both `lang/en/cms.php` and `lang/ms/cms.php` are updated for new UI strings.
- [ ] No emojis in UI text or templates (use `cms_icon()`).
- [ ] `.env`, `database/database.sqlite`, and `vendor/` are **NOT** included in your commit.
- [ ] Your work is on a feature branch (e.g. `feat/...` or `fix/...`), opened as a PR against `main`.
- [ ] Include a clear PR description (and screenshots if adding a Theme or UI feature!).

---

<a id="panduan-bahasa-melayu"></a>
## Panduan Sumbangan (Bahasa Melayu)

Terima kasih kerana berminat untuk menyumbang kepada **Mudah CMS**! Kami sangat mengalu-alukan *Pull Request* (PR) untuk **penambahbaikan teras**, **Tema Sifar-PHP**, **Add-on Sifar-PHP & Sifar-JS**, **Pemandu Gerbang Bayaran (Payment Driver)**, **terjemahan**, dan **dokumentasi**.

### 1. Prinsip Utama Projek
1. **Ringan & Tanpa Beban (*Zero-Bloat*):** Elakkan pakej PHP berat, framework JS berat, atau skrip CDN luar. Kekalkan Panel Admin & tema terbina menggunakan HTML, CSS, dan Vanilla JS tulen (tiada langkah build `npm`).
2. **Keselamatan Sandbox Sifar-PHP:**
   - **Tema (`themes/<slug>/`)** hanya mengandungi `theme.json`, `templates/*.html`, dan `assets/` (`css/`, `js/`, `images/`). Dilarang memasukkan `.php`, `<?php`, `<?=`, `<%`, atau sintaks Blade.
   - **Add-on (`addons/<slug>/`)** wajib **Sifar-PHP DAN Sifar-JS** (`addon.json`, `template.html`, `style.css`).
3. **Mesra cPanel Shared Hosting:** Jangan jadikan SSH, MySQL, atau symlink (`storage:link`) sebagai syarat wajib.
4. **Dwibahasa Selari:** Setiap teks antara muka baharu mesti dikemas kini dalam kedua-dua `lang/en/cms.php` dan `lang/ms/cms.php`.
5. **Keselamatan & Privasi:** Patuhi sempadan peranan (Super Admin vs Klien/Editor): skrin admin baharu hanya untuk Super Admin kecuali jelas ditujukan kepada klien. Sulitkan API key, kata laluan SMTP dan token bot dengan `Crypt::encryptString()`, simpan token API sebagai hash SHA-256, jana kod QR 2FA secara tempatan (`App\Support\Security\QrCodeSvg`, jangan guna perkhidmatan QR luar), dan kekalkan analitik tanpa cookie.
6. **Satu Pintu Keselamatan untuk Sambungan:** Sebarang kod yang memuat naik, menyunting, mengimport atau mengaktifkan fail tema / add-on (termasuk bundle jana AI) wajib melepasi `App\Support\ExtensionSecurityScanner` dan `SafeTemplateEngine::validateSyntax()` sebelum apa-apa ditulis ke cakera.
7. **Tiada Emoji dalam UI:** Gunakan ikon garisan terbina (`cms_icon('nama')`, daripada `App\Support\Icons`) dalam skrin admin, templat dan tema.
8. **Content Security Policy:** Setiap halaman menghantar CSP berasaskan nonce. Jangan tulis pengendali acara sebaris (`onclick=`, `onsubmit=`); guna `data-confirm`, `data-copy` / `data-copy-from` atau `data-fill` (dikendalikan dalam `admin.js`), atau fail skrip. Blok `<script>` sebaris dalam Blade perlu `nonce="{{ cms_csp_nonce() }}"`; tag `<script>` dalam templat tema sendiri menerima nonce secara automatik.

---

### 2. Persediaan Pembangunan Tempatan (Local)

Memerlukan **PHP 8.3+** (`pdo_sqlite`, `gd`, `fileinfo`, `mbstring`, `xml`, `zip`) dan **Composer**.

```bash
# 1. Fork repositori ini di GitHub, kemudian clone fork anda
git clone https://github.com/<nama-github-anda>/MudahCMS.git
cd MudahCMS

# 2. Pasang kebergantungan, jana kunci, migrasi & muat data demo SQLite
composer run mudah:install

# 3. Jalankan semua ujian PHPUnit (semua mesti lulus)
php artisan test

# 4. Jalankan pelayan tempatan
php artisan serve
```

Cipta branch baharu sebelum membuat perubahan:
```bash
git checkout -b feat/sumbangan-saya
```

---

### 3. Cara Menyumbang Tema Baharu (`themes/<slug>/`)

Semua tema dalam Mudah CMS adalah **100% Sifar-PHP** dan menyokong kesemua 6 Konsep Laman Web (`business`, `landing`, `link-in-bio`, `gallery`, `ecommerce`, `blog`).

1. **Jana rangka tema baharu:**
   ```bash
   php artisan cms:make-theme nama-tema --name="Nama Tema Anda"
   ```
   *(Anda juga boleh duplikasi tema sedia ada dalam **Panel Admin → Studio Tema**, atau bina draf menggunakan **Studio Tema AI**.)*
2. **Struktur fail wajib dalam `themes/<slug>/`:**
   - `theme.json` — maklumat tema, `"tokens"` (pemboleh ubah CSS warna/fon/bentuk kad), dan sekurang-kurangnya 2–4 `"presets"` warna 1-klik.
   - `templates/layout.html` — wajib mengandungi semua 5 slot: `{{{ slot.head }}}`, `{{{ slot.body_start }}}`, `{{{ slot.content }}}`, `{{{ slot.footer_top }}}`, dan `{{{ slot.body_end }}}`.
   - `templates/home.html`, `templates/posts-index.html`, `templates/post-show.html`, `templates/page-show.html`.
   - `assets/css/style.css` (+ pilihan `assets/js/main.js` Vanilla JS tulen).
3. **Teks laman utama:** Pengguna membina laman utama sendiri dalam Pembina Halaman. `templates/home.html` dipaparkan sebelum itu, jadi tulis teksnya sebagai contoh biasa. Tag lama `cms.attr` tidak lagi berfungsi; jangan guna dalam tema baharu.
4. **Jangan sunting tema terbina** (`starter`, `editorial`, `storefront`, `showcase`): ia hanya boleh dibaca dan diganti oleh kemas kini. `starter` juga tema sandaran (*auto-fallback*) perlindungan kerosakan. Untuk membina daripada salah satunya, salin dalam **Studio Tema** dengan slug baharu.
5. **Sahkan dengan Pengimbas Keselamatan:**
   ```bash
   php artisan tinker --execute="var_export(\App\Support\ExtensionSecurityScanner::validateThemeDirectory(base_path('themes/nama-tema')));"
   ```
   Pastikan `'valid' => true` dan `'errors' => []` sebelum membuka PR.

---

### 4. Cara Menyumbang Add-on & Plugin

Mudah CMS memisahkan sambungan kepada **2 kategori jelas** demi keselamatan:

#### A. Add-on Sifar-PHP & Sifar-JS (`addons/<slug>/`) — Widget UI, Banner & Borang Deklaratif
Sesuai untuk bar pengumuman, butang terapung, akordion FAQ, kad promosi, atau borang yang menyimpan mesej terus ke **Peti Masuk Borang** SQLite.
1. Jana rangka add-on:
   ```bash
   php artisan cms:make-addon nama-addon --name="Nama Add-on" --slot=shortcode
   ```
2. Hanya benarkan 3 fail: `addon.json` (metadata, `slots`, `settings`, dan pilihan `form.fields`), `template.html` (HTML deklaratif tanpa PHP & tanpa `<script>` / `on*=`), dan `style.css` (guna awalan kelas unik seperti `.cms-addon-nama-*`).
3. Uji dengan pengimbas keselamatan:
   ```bash
   php artisan tinker --execute="var_export(\App\Support\ExtensionSecurityScanner::validateAddonDirectory(base_path('addons/nama-addon')));"
   ```

#### B. Plugin Sisi-Pelayan Modular (cth: Gerbang Bayaran / Payment Gateway)
Ciri yang memerlukan PHP di pelayan, kunci API rahsia, atau *webhook* HTTPS (seperti **ToyyibPay**, **Billplz**, **CHIP-IN**, atau **Stripe**) **TIDAK boleh** diletakkan dalam folder `addons/`. Sebaliknya:
1. Laksanakan kontrak [`App\Support\Payments\PaymentDriverInterface`](app/Support/Payments/PaymentDriverInterface.php).
2. Daftar pemandu bayaran melalui `App\Support\Payments\PaymentManager::register($driver)` (sama ada sebagai pakej Composer pilihan atau modul *opt-in* yang dimatikan secara lalai dalam Tetapan).
3. Pastikan kunci rahsia disulitkan dengan `Crypt::encryptString()`, sahkan *signature webhook*, dan sertakan ujian PHPUnit menggunakan `Http::fake()`.

---

### 5. Senarai Semak Sebelum Hantar Pull Request
- [ ] Semua ujian PHPUnit lulus (`php artisan test`) — tambah ujian baharu untuk ciri baharu.
- [ ] Sebarang Tema atau Add-on baharu lulus `ExtensionSecurityScanner`.
- [ ] Kedua-dua `lang/en/cms.php` dan `lang/ms/cms.php` dikemas kini untuk teks baharu.
- [ ] Tiada emoji dalam teks UI atau templat (guna `cms_icon()`).
- [ ] Fail `.env`, `database/database.sqlite`, dan `vendor/` **TIDAK** dimasukkan dalam commit.
- [ ] Kerja anda berada dalam branch ciri (cth. `feat/...` atau `fix/...`) dan dibuka sebagai PR ke `main`.
- [ ] Sertakan penerangan PR yang jelas (dan tangkapan skrin jika menyumbang Tema atau rekaan UI).

---

## License / Lesen

By contributing to Mudah CMS, you agree that your contributions will be licensed under the **Apache License, Version 2.0** (see [LICENSE](LICENSE) and [NOTICE](NOTICE)). Please keep the `Mudah CMS (DhiyaFaris)` copyright attribution in `LICENSE` and `NOTICE`.

Dengan menyumbang kepada Mudah CMS, anda bersetuju bahawa sumbangan anda dilesenkan di bawah **Apache License, Version 2.0**. Sila kekalkan atribusi hak cipta `Mudah CMS (DhiyaFaris)` dalam `LICENSE` dan `NOTICE`.
