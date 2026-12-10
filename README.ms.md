# Mudah CMS

**Bahasa / Language:** [English](README.md) · **Bahasa Melayu**

**Mudah CMS** ialah Sistem Pengurusan Kandungan (CMS) **Laravel + SQLite** yang ringan dan kalis kerosakan — dibina khas untuk laman web klien, *freelancer*, usahawan tempatan, dan *shared hosting* cPanel. Dilengkapi **6 Konsep Laman Web Terbina**, **Tema & Add-on Sifar-PHP dalam Sandbox**, **Suntingan Visual Klik-untuk-Edit (*Inline Editing*)**, **Sejarah Versi Automatik**, dan **Analitik Pelawat Tanpa Cookie**.

Dibina sebagai alternatif yang lebih ringkas dan ringan berbanding platform CMS PHP tradisional — menjadikan pemasangan mudah, kos hosting berpatutan, dan suntingan harian bebas pening kepala.

---

## Kenapa Mudah CMS?

> *Direka untuk pasukan dan pencipta kandungan yang mahukan laman web pantas dan rendah penyelenggaraan — tanpa lambakan plugin berat, tetapan pangkalan data rumit, atau kod tema sisi-pelayan yang berisiko.*

| Ciri | CMS Tradisional Biasa | Mudah CMS |
| :--- | :--- | :--- |
| **Konsep Laman Web** | Terhad kepada satu gaya blog/bisnes & perlukan tema berat | **6 Konsep Laman Web Terbina** (Web Bisnes, Landing Page, Link-in-Bio, Galeri, E-Commerce Basic, Blog) — boleh tukar bila-bila masa di Tetapan |
| **Pelaksanaan Tema & Plugin** | Fail tema & plugin PHP bebas di pelayan | **Sandbox Deklaratif Sifar-PHP** — Tema hanya guna HTML selamat (`templates/*.html`) + JSON + CSS; Add-on pula **Sifar-PHP & Sifar-JS** sepenuhnya |
| **Keselamatan Sebelum Aktif** | Mengaktifkan kod muat naik tanpa semakan statik | **Pengimbas Keselamatan & Sintaks Terbina** menolak `.php`, `<?php`, `<script>` (dalam add-on), Zip Slip, dan tag rosak sebelum pasang/simpan |
| **Perlindungan Kerosakan** | Ralat PHP = Skrin Putih (*White Screen of Death*) | Add-on terasing (*fault-isolated*); tema tersuai yang rosak automatik kembali (*auto-fallback*) ke tema `starter` |
| **Pangkalan Data & Hosting** | Perlu setup MySQL + SSH / alat luar | **SQLite Satu Fail** (`database.sqlite`) + pemasangan **satu folder `public_html` cPanel** melalui File Manager / ZIP |
| **Pengalaman Suntingan** | Pembina halaman (*page builder*) yang berat | **Pembina Halaman Visual All-in-One (`/admin/builder`)**: 23 seksyen modular (*Hero, Profil, Kolum, Harga, Galeri + Lightbox, Produk + Troli, Link-in-Bio, FAQ, Borang Hubungi, Teks Berformat*), pratonton Desktop/Tablet/Mobile, heret susunan, Undo/Redo + **Auto-Import Google Fonts** & **6 Preset Gaya Penuh** |
| **Pemulihan & Upgrade** | Perlu plugin sandaran (*backup*) pihak ketiga | **Sejarah Versi Automatik** (20 salinan terakhir) dengan **Pulih 1-Klik** + **Sandaran SQLite 1-Klik** + **ZIP Upgrade Tanpa Terminal & Kemas Kini Pangkalan Data 1-Klik** |
| **Borang Hubungi** | Plugin borang pihak ketiga yang berat | **Borang Deklaratif Sifar-PHP** (`addon.json`) dengan CSRF, anti-spam *honeypot*, *rate limiting* & Peti Masuk Borang SQLite |
| **Analitik Pelawat** | Penjejak luar + banner cookie | **Analitik Privasi Tanpa Cookie Terbina** (kiraan harian dalam SQLite, tiada simpanan IP, tiada cookie) |

---

## Sesuai untuk Freelancer, Pereka Web & Syarikat (Dual Login)

Mudah CMS direka khas untuk **pereka web bebas (*freelancer*), pembangun, dan syarikat / agensi** yang membina laman web untuk klien:

- **1. Akaun Super Admin (Pembangun / Freelancer):** Memegang kawalan teknikal penuh ke atas Studio Tema, Studio Tema AI & Token API, kod/muat naik ZIP Add-on, Pengguna, Sandaran SQLite, **Kemas Kini Pangkalan Data 1-Klik**, serta **Kunci Struktur Seksyen untuk Klien**.
- **2. Akaun Pemilik Laman / Klien (`Editor`):** Membolehkan klien mengemas kini teks, perenggan, gambar, artikel berita, produk, galeri, pautan bio, warna jenama, Google Fonts, media sosial, dan peti masuk borang sendiri **tanpa mengganggu tetapan teknikal Super Admin**. Apabila **Kunci Struktur Seksyen** diaktifkan, klien hanya boleh menyunting teks & gambar tanpa mengubah susunan seksyen rekaan freelancer.
- **Panel Klien Kemas & Profesional:** Maklumat versi kecil Mudah CMS di bahagian bawah papan pemuka hanya dipaparkan kepada Super Admin — menjadikan papan pemuka klien lebih bersih dan kemas.

---

## 6 Konsep Laman Web Terbina (Mod Laman)

Pilih konsep laman web anda semasa pemasangan (**Web Setup Wizard `/install`** atau **CLI `php artisan cms:install`**) dan tukar bila-bila masa melalui **Panel Admin → Tetapan Laman** (Super Admin sahaja). Data SQLite sedia ada kekal selamat apabila anda bertukar konsep.

| Konsep (`site_mode`) | Tema Sifar-PHP Terbina | Sesuai Untuk |
| :--- | :--- | :--- |
| **Web Bisnes / Syarikat** (`business`) | `themes/starter` | Profil syarikat, agensi, klinik, perniagaan servis |
| **Landing Page** (`landing`) | `themes/landing` | Halaman jualan satu muka, kempen promosi, pelancaran produk |
| **Link-in-Bio** (`link-in-bio`) | `themes/link-in-bio` | Pencipta kandungan, peniaga TikTok/IG, *freelancer* (dengan kiraan klik) |
| **Galeri / Portfolio** (`gallery`) | `themes/gallery` | Jurugambar, pereka, katering, perancang majlis (dilengkapi Lightbox Vanilla JS) |
| **E-Commerce Basic** (`ecommerce`) | `themes/shop-basic` | Kedai online ringkas dengan bakul belian, checkout WhatsApp, DuitNow QR / Pindahan Bank & Peti Masuk Pesanan |
| **Blog & Editorial** (`blog`) | `themes/blog` | Penulis, majalah digital, panduan & hab artikel dengan kategori serta carian |

---

## Mula Pantas (Pembangunan Tempatan / Local)

Memerlukan **PHP 8.3+** dengan sambungan `pdo_sqlite`, `gd`, `fileinfo`, `mbstring`, `xml`, dan `zip`. Tiada langkah build `npm` diperlukan.

```bash
git clone https://github.com/dhiyafaris/MudahCMS.git
cd MudahCMS
composer run mudah:install
php artisan serve
```

Atau jalankan **Pemasang CLI Interaktif** untuk memilih Konsep Laman Web, bahasa, dan akaun admin anda sendiri terus dari terminal:

```bash
php artisan cms:install --force
```

> Pada pangkalan data kosong yang baharu, membuka `/` di pelayar web akan terus memaparkan **Web Setup Wizard (`/install`)**, yang akan mengunci dirinya secara automatik (`404`) sebaik pemasangan selesai.

### Akaun Demo Lalai (jika dipasang melalui `composer run mudah:install`)
> **Penting:** Tukar kata laluan atau padam akaun demo Klien sebelum melancarkan laman ke produksi.

| Peranan | E-mel | Kata Laluan |
| :--- | :--- | :--- |
| Super Admin / Pembangun | `admin@example.com` | `password` |
| Klien / Editor | `client@example.com` | `password` |

- **Panel Admin:** `/admin`
- **Suntingan Visual Secara Langsung:** `/?edit=1` (semasa log masuk)

---

## Kawalan Akses Mengikut Peranan

- **Klien / Editor:** Mengurus Berita & Blog, Halaman Tersuai, Pautan Bio, Galeri, Produk & Pesanan, Pustaka Media, Suntingan Visual Inline, Peti Masuk Borang, Statistik Pelawat, **Reka Bentuk & Warna (*Design Tokens* & Preset Warna 1-Klik)**, serta **Hidup/Matikan & Tetapan Add-on** — tanpa perlu menyentuh kod atau memuat naik ZIP.
- **Super Admin / Pembangun:** Kawalan penuh termasuk **Penukar Konsep Laman Web**, **Studio Tema** (cipta/duplikasi, muat naik `.zip`, penyunting HTML/CSS selamat), **Kod/Cipta/Muat Naik Add-on**, Pemeriksa Blok Kandungan Inline, Pengguna & Peranan, **Sandaran SQLite 1-Klik**, dan **Kosongkan Cache 1-Klik**.

---

## Membina Tema Sifar-PHP Yang Selamat

Cipta tema baharu melalui **Panel Admin → Studio Tema (`/admin/themes`)**, muat naik fail `.zip` yang disahkan, atau jalankan:

```bash
php artisan cms:make-theme tema-klien --name="Tema Klien Anda"
```

Setiap tema disimpan dalam `themes/<slug>/` (`theme.json`, `templates/*.html`, `assets/`).

### Tag Templat Selamat (Sifar PHP)
- `{{ site.title }}`, `{{ site.phone }}`, `{{ site.whatsapp_url }}` — tetapan laman (*auto-escaped*)
- `{{ cms.text('home.hero_title', 'Teks Lalai') }}` — teks biasa boleh disunting terus di skrin
- `{{{ cms.richtext('home.about_body', '<p>Teks Lalai</p>') }}}` — teks berformat (*rich text*) yang dibersihkan
- `{{ cms.image('home.hero_image', 'images/hero-placeholder.svg') }}` — gambar klik-untuk-tukar
- `{{{ cms.attr('home.hero_title', 'text', 'Tajuk Hero', 'home') }}}` — mencetak atribut `data-cms` HANYA semasa log masuk
- `{{{ addon('contact-form') }}}` — memaparkan Add-on aktif secara selamat
- `{{#if var}} ... {{else}} ... {{/if}}` & `{{#each latest_posts}} ... {{/each}}` — syarat & gelung selamat

Isytiharkan `"tokens"` dan `"presets"` dalam `theme.json` supaya klien boleh menukar warna jenama, fon, bentuk kad, dan suasana warna 1-klik di **Panel Admin → Reka Bentuk & Warna**.

---

## Studio Tema AI & Penyambung AI (Sambung AI Anda Sendiri)

Oleh kerana semua tema Mudah CMS adalah **Sifar-PHP** dan wajib lulus Pengimbas Keselamatan & Sintaks, Super Admin boleh menyambungkan AI sendiri dengan selamat di **Panel Admin → Studio Tema AI (`/admin/ai-themes`)**:

1. **Pereka Tema AI BYOK:** Sambungkan **Google Gemini**, **OpenAI**, **Anthropic Claude**, **OpenRouter**, atau mana-mana **endpoint OpenAI-compatible** (API key disimpan *encrypted* dalam SQLite). Terangkan rekaan anda dalam Bahasa Melayu atau Inggeris — dilengkapi *auto-retry* pembaikan sintaks, suntingan berulang, **Pratonton Langsung Draf (`/?preview_theme=<slug>`)**, **Terbit 1-Klik**, dan salinan **Sejarah Versi** automatik sebelum timpa fail lama.
2. **Mod Salin-Tampal AI Percuma (Tanpa API Key):** Salin prompt rasmi Mudah CMS ke ChatGPT, Gemini, atau Claude versi web, kemudian tampal hasil JSON di sini untuk disahkan, dipratonton dan diterbitkan.
3. **Ejen AI Luar (REST API + MCP JSON-RPC 2.0):** Jana token Bearer SHA-256 yang boleh dibatalkan bila-bila masa supaya alat AI luar (**Claude Desktop, Cursor, Windsurf, Custom GPT, Antigravity**) boleh memanggil `GET /api/ai/v1/theme-spec`, `POST /api/ai/v1/themes`, `POST /api/ai/v1/themes/{slug}/publish`, atau sambung terus ke `POST /api/ai/v1/mcp`.

---

## Membina Add-on Sifar-PHP & Sifar-JS

Cipta add-on melalui **Panel Admin → Add-on**, muat naik `.zip` yang disahkan, atau jalankan:

```bash
php artisan cms:make-addon kad-promo --name="Kad Promo" --slot=shortcode
```

Setiap add-on dalam `addons/<slug>/` hanya boleh mengandungi `addon.json`, `template.html`, dan `style.css` (fail PHP dan JavaScript disekat automatik). Masukkan add-on jenis *shortcode* ke dalam mana-mana Artikel atau Halaman menggunakan `[addon:slug]`.

### Add-on Pemula Yang Disertakan
- `announcement-bar` — Bar pengumuman di bahagian atas (`body_start`)
- `whatsapp-float` — Butang terapung WhatsApp (`body_end`)
- `faq-accordion` — Akordion soalan lazim HTML `<details>` (`[addon:faq-accordion]`)
- `contact-form` — Borang hubungi deklaratif Sifar-PHP (`[addon:contact-form]`) yang menyimpan mesej terus ke Peti Masuk SQLite

---

## Pemasangan di Shared Hosting cPanel (Satu Folder `public_html`, Tanpa Kod Terminal)

1. Muat turun fail terkini **`mudah-cms-x.y.z.zip`** (cth: `mudah-cms-1.0.3.zip`) daripada **[GitHub Releases](https://github.com/dhiyafaris/MudahCMS/releases)** (atau bina sendiri di komputer dengan `php artisan cms:package-cpanel`).
2. Dalam cPanel, tetapkan versi PHP domain kepada **PHP 8.3+** dengan `pdo_sqlite`, `gd`, `fileinfo`, `mbstring`, `xml`, dan `zip` diaktifkan.
3. Muat naik fail ZIP tersebut ke dalam `public_html` melalui **File Manager cPanel** dan klik **Extract**.
4. Buka `https://domainanda.com` di pelayar web — Mudah CMS automatik menjana `APP_KEY` unik dan membuka **Web Setup Wizard (`/install`)** untuk memilih Konsep Laman Web & mencipta akaun Super Admin.
5. Fail `.htaccess` di root automatik menghalakan trafik ke `public/` dan menyekat akses terus (`403 Forbidden`) ke `.env`, `database.sqlite`, `addons/`, `themes/`, `storage/`, dan `vendor/`.

📖 **Perlukan tutorial langkah demi langkah?** Baca panduan pemasangan cPanel dwibahasa yang lengkap:
- **Panduan Bahasa Melayu:** [docs/CPANEL-INSTALL.md](docs/CPANEL-INSTALL.md#panduan-bahasa-melayu)
- **English Guide:** [docs/CPANEL-INSTALL.md](docs/CPANEL-INSTALL.md#english-guide)

---

## Sokongan Dwibahasa

Bahasa lalai antara muka ialah **Bahasa Inggeris** (`lang/en/cms.php`) dengan sokongan penuh **Bahasa Melayu** (`lang/ms/cms.php`) — tukar bila-bila masa di **Panel Admin → Tetapan Laman**.

---

## Sumbangan (Contributing)

Kami mengalu-alukan sumbangan komuniti — termasuk **pembaikan pepijat**, **Tema Sifar-PHP**, **Add-on Sifar-PHP/Sifar-JS**, **pemandu gerbang bayaran modular**, dan **terjemahan**! Baca panduan lengkap dwibahasa di [CONTRIBUTING.md](CONTRIBUTING.md#panduan-bahasa-melayu).

---

## Lesen & Atribusi

Hak Cipta 2026 **Mudah CMS (DhiyaFaris)**.

Dilesenkan di bawah **Lesen Apache, Versi 2.0** (lihat [LICENSE](LICENSE) dan [NOTICE](NOTICE)). Anda bebas menggunakan, mengubah suai, dan membina laman web komersial atau klien menggunakan Mudah CMS, dengan syarat mengekalkan atribusi hak cipta & fail `NOTICE` asal serta menyatakan sebarang pengubahsuaian yang dilakukan.
