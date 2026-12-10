# Mudah CMS

**Bahasa / Language:** [English](README.md) · **Bahasa Melayu**

**Mudah CMS** ialah Sistem Pengurusan Kandungan (CMS) **Laravel 13 + SQLite** yang ringan dan kalis kerosakan — dibina khas untuk laman web klien, *freelancer*, usahawan tempatan, dan *shared hosting* cPanel. Dikuasakan oleh **Pembina Halaman Visual All-in-One**, **Tema & Add-on Sifar-PHP dalam Sandbox**, **Studio Tema AI (BYOK / Salin-Tampal / MCP)**, **Notifikasi Emel & Bot Telegram**, serta **Keselamatan Admin & 2FA Terbina**.

Dibina sebagai alternatif yang lebih ringkas dan ringan berbanding platform CMS PHP tradisional — menjadikan pemasangan mudah, kos hosting berpatutan, dan suntingan harian bebas pening kepala.

---

## Kenapa Mudah CMS?

> *Direka untuk pasukan dan pencipta kandungan yang mahukan laman web pantas dan rendah penyelenggaraan — tanpa lambakan plugin berat, tetapan pangkalan data rumit, atau kod tema sisi-pelayan yang berisiko.*

| Ciri | CMS Tradisional Biasa | Mudah CMS |
| :--- | :--- | :--- |
| **Pengalaman Suntingan** | Pembina halaman pihak ketiga yang berat & lambat | **Pembina Halaman Visual All-in-One (`/admin/builder`)**: 23 seksyen modular (*Hero, Profil, Kad Ciri, Harga, Testimoni, Galeri + Lightbox, Produk + Troli, Link-in-Bio, FAQ, Borang Hubungi, Teks Berformat*), pratonton Desktop/Tablet/Mobile, heret susunan, Undo/Redo, suis Sembunyi Header/Footer & Pemilih Pautan Halaman |
| **Pelbagai Jenis Laman** | Terpaksa pasang & tukar tema berlainan setiap kali | **1 Tema Universal Kemas (`themes/starter`) + 6 Blueprint Pemula 1-Klik** (*Bisnes, Landing Page, Link-in-Bio, Galeri/Portfolio, Kedai Online, Blog*) + suis **Modul Laman Web Aktif** |
| **Sandbox Tema & Add-on** | Fail tema & plugin PHP bebas di pelayan | **Sandbox Deklaratif Sifar-PHP** — Tema hanya guna HTML selamat (`templates/*.html`) + JSON + CSS; Add-on pula **Sifar-PHP & Sifar-JS** sepenuhnya |
| **Keselamatan Sebelum Aktif** | Mengaktifkan kod muat naik tanpa semakan statik | **Pengimbas Keselamatan & Sintaks Terbina** menolak `.php`, `<?php`, `<script>` (dalam add-on), Zip Slip, dan tag rosak sebelum pasang/simpan |
| **Keselamatan Admin & 2FA** | Perlu pasang pelbagai plugin keselamatan luar | **2FA Terbina** (Aplikasi Authenticator QR tempatan + OTP 6-Digit Emel/Telegram + 8 Kod Pemulihan), **Sekatan Brute-Force 5 Cubaan + Amaran**, **URL Log Masuk Admin Tersuai**, **Log Audit Keselamatan**, **HTTP Security Headers**, dan **Log Keluar Semua Peranti Lain** |
| **Perlindungan Kerosakan** | Ralat PHP = Skrin Putih (*White Screen of Death*) | Add-on terasing (*fault-isolated*); tema tersuai yang rosak automatik kembali (*auto-fallback*) ke tema `starter` |
| **Pangkalan Data & Hosting** | Perlu setup MySQL + SSH / alat luar | **SQLite Satu Fail** (`database.sqlite`) + pemasangan **satu folder `public_html` cPanel** melalui File Manager / ZIP (sifar `npm`, sifar terminal) |
| **Notifikasi Pantas** | Perlu plugin SMTP pihak ketiga | **Notifikasi Emel (cPanel Auto Mail atau SMTP Tersuai) & Bot Telegram Terbina** untuk Borang Hubungi & Pesanan Kedai Baharu (kata laluan tersulit + butang ujian) |
| **Pemulihan & Upgrade** | Perlu plugin sandaran & migrasi luar | **Sejarah Versi Automatik** (20 salinan terakhir) dengan **Pulih 1-Klik** + **Sandaran SQLite 1-Klik** + **ZIP Upgrade Tanpa Terminal & Kemas Kini Pangkalan Data 1-Klik** |
| **Analitik & Antara Muka** | Penjejak luar + banner cookie + emoji berlebihan | **Analitik Privasi Tanpa Cookie** (sifar cookie, sifar simpanan IP) + rekaan **Ikon SVG Minimalis Sifar Emoji** |

---

## Sesuai untuk Freelancer, Pereka Web & Syarikat (Dual Login)

Mudah CMS direka khas untuk **pereka web bebas (*freelancer*), pembangun, dan syarikat / agensi** yang membina laman web untuk klien:

- **1. Akaun Super Admin (Pembangun / Freelancer):** Kawalan teknikal penuh ke atas Modul Aktif, Studio Tema, Studio Tema AI & Token API, kod/muat naik ZIP Add-on, Pengguna, Notifikasi Emel/SMTP & Bot Telegram, Keselamatan Admin & URL Admin Tersuai, Log Audit Keselamatan, Sandaran SQLite, **Kemas Kini Pangkalan Data 1-Klik**, serta **Kunci Struktur Seksyen untuk Klien**.
- **2. Akaun Pemilik Laman / Klien (`Editor`):** Membolehkan klien mengemas kini teks, perenggan, gambar, artikel berita, produk, pesanan, galeri, pautan bio, warna jenama, dwi Google Fonts, media sosial, dan peti masuk borang sendiri **tanpa mengganggu tetapan teknikal Super Admin**. Apabila **Kunci Struktur Seksyen** diaktifkan, klien hanya boleh menyunting teks & gambar tanpa mengubah susunan seksyen rekaan freelancer.
- **Panel Klien Kemas & Profesional:** Maklumat versi kecil Mudah CMS di bahagian bawah papan pemuka hanya dipaparkan kepada Super Admin — menjadikan papan pemuka klien lebih bersih dan kemas.

---

## Pembina Halaman Visual All-in-One & 6 Blueprint Pemula

Daripada memeningkan pengguna dengan pelbagai tema yang berlainan cara suntingan, Mudah CMS menggunakan **1 Tema Universal yang sangat fleksibel (`themes/starter`)** bersama **Pembina Halaman Visual All-in-One (`/admin/builder`)**:

- **23 Seksyen Modular:** Hero, Gambar & Teks Berbelah, Profil / Header Bio, Kad Ciri, Grid Ikon, Statistik, Jadual Harga, Testimoni, Akordion FAQ, Banner CTA, Teks Berformat (*Rich Text*), Banner Gambar, Video Embed, Pembahagi, Senarai Pautan Bio, Grid Galeri (dengan Lightbox), Grid Produk Kedai (dengan Bakul Belian & Checkout WhatsApp / DuitNow QR), Artikel Blog Terkini, Borang Hubungi, dan banyak lagi.
- **6 Blueprint Pemula 1-Klik:** Muatkan susun atur lengkap dalam 1 klik (*Web Bisnes, Landing Page, Link-in-Bio, Galeri/Portfolio, Kedai Online, Blog*) — automatik mengaktifkan modul yang sepadan tanpa memadam data sedia ada.
- **Suis Sembunyi Header & Footer Per-Halaman:** Sembunyikan header dan/atau footer pada mana-mana halaman terus dalam Visual Page Builder (sangat sesuai untuk halaman Link-in-Bio dan Landing Page jualan).
- **Pemilih Pautan Halaman & Seksyen Pantas:** Setiap ruangan pautan butang disertakan senarai pilih pantas untuk halaman laman web, `/news`, atau seksyen `#anchor` dengan URL mesra subfolder.
- **Reka Bentuk & Warna:** 6 Preset Suasana Penuh, Auto-Import Dwi Google Fonts (Tajuk + Teks), gaya header/kad/butang, dan jajaran halaman.

---

## Keselamatan Admin & Pengesahan 2-Faktor (2FA)

Dibina terus dalam teras Mudah CMS dengan **sifar pakej Composer luaran yang berat**:

- **Pengesahan 2-Faktor (Profil Saya → 2FA):**
  - **Aplikasi Authenticator (RFC 6238 TOTP):** Serasi dengan Google Authenticator, Authy, 1Password, dan Apple Passwords. Kod QR dijana **100% secara tempatan dalam SVG PHP tulen** (kunci rahsia tidak pernah dihantar ke API QR luar).
  - **OTP 6 Digit Emel & Bot Telegram:** Pilihan kod log masuk 6 digit (sah 5 minit).
  - **8 Kod Pemulihan Sekali Guna:** Dihash dengan Bcrypt & disulitkan supaya pengguna tidak terkunci jika telefon hilang.
  - **Pilihan Wajib 2FA:** Super Admin boleh mewajibkan 2FA untuk semua akaun Admin & Editor di **Tetapan Laman → Keselamatan Admin**.
- **Sekatan Brute-Force & Amaran Pantas:** 5 cubaan log masuk gagal mengaktifkan **sekatan automatik 15 minit** dan menghantar amaran segera ke Emel & Telegram Super Admin.
- **URL Log Masuk Admin Tersuai:** Tukar `/admin` (dan `/login`) kepada laluan rahsia (cth. `/portal-studio`) supaya bot pengimbas yang mengakses `/admin` atau `/login` terus menerima `404`. Disertakan reset kecemasan melalui `.env` (`MUDAH_ADMIN_PATH=admin`) atau `php artisan cms:reset-admin-path`.
- **Log Audit Keselamatan:** Rekod automatik 200 aktiviti terkini di **Sistem & Sandaran** (log masuk, sekatan brute-force, 2FA, tukar kata laluan, pengurusan pengguna, muat naik/aktifkan tema, dan perubahan tetapan keselamatan).
- **HTTP Security Headers & Kawalan Sesi:** Header keselamatan automatik (`nosniff`, `SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy`, `HSTS` pada HTTPS) + butang **Log Keluar Semua Peranti Lain** di Profil Saya.

---

## Notifikasi Pantas (Emel & Bot Telegram)

Ditetapkan oleh **Super Admin** di **Panel Admin → Tetapan Laman → Notifikasi** untuk **Borang Hubungi** dan **Pesanan Kedai Baharu**:

- **Notifikasi Emel:** Pilih **cPanel Auto Mail** (tanpa perlu setting SMTP guna `sendmail` pelayan) atau **SMTP Tersuai** (Webmail cPanel, Gmail App Password, Brevo, dll.) dengan simpanan kata laluan tersulit & butang **Hantar Emel Ujian**.
- **Makluman Bot Telegram:** Percuma, segera (1 saat), dan sifar risiko masuk Spam melalui `@BotFather` (Bot Token tersulit + butang **Hantar Ujian Telegram**).
- **Kalis Kerosakan:** Penghantaran notifikasi diasingkan dengan selamat — mesej pelawat dan pesanan kedai sentiasa berjaya disimpan ke SQLite walaupun pelayan emel/Telegram tergendala.

---

## Studio Tema AI & Penyambung AI (Sambung AI Anda Sendiri)

Oleh kerana semua tema Mudah CMS adalah **Sifar-PHP** dan wajib lulus Pengimbas Keselamatan & Sintaks, Super Admin boleh mereka tema tersuai menggunakan AI di **Panel Admin → Studio Tema AI (`/admin/ai-themes`)**:

1. **Pereka Tema AI BYOK:** Sambungkan **Google Gemini**, **OpenAI**, **Anthropic Claude**, **OpenRouter**, atau mana-mana **endpoint OpenAI-compatible** (API key disimpan *encrypted* dalam SQLite). Dilengkapi *auto-retry* pembaikan sintaks, suntingan berulang, **Pratonton Langsung Draf (`/?preview_theme=<slug>`)**, **Terbit 1-Klik**, dan salinan **Sejarah Versi** automatik.
2. **Mod Salin-Tampal AI Percuma (Tanpa API Key):** Tetapkan sendiri **Slug Tema**, **Nama Pencipta Tema (Author)**, dan **Permintaan Rekaan** secara langsung, salin prompt rasmi (guna format `=== FILE: ... ===` anti-ralat JSON dengan peraturan kontras WCAG AA), tampal ke ChatGPT / Gemini / Claude web, kemudian import semula dengan 1 klik.
3. **Ejen AI Luar (REST API + MCP JSON-RPC 2.0):** Jana token Bearer SHA-256 yang boleh dibatalkan bila-bila masa supaya alat AI luar (**Claude Desktop, Cursor, Windsurf, Custom GPT, Antigravity**) boleh memanggil `GET /api/ai/v1/theme-spec`, `POST /api/ai/v1/themes`, `POST /api/ai/v1/themes/{slug}/publish`, atau sambung terus ke `POST /api/ai/v1/mcp`.

---

## Mula Pantas (Pembangunan Tempatan / Local)

Memerlukan **PHP 8.3+** dengan sambungan `pdo_sqlite`, `gd`, `fileinfo`, `mbstring`, `xml`, dan `zip`. Tiada langkah build `npm` diperlukan.

```bash
git clone https://github.com/dhiyafaris/MudahCMS.git
cd MudahCMS
composer run mudah:install
php artisan serve
```

Atau jalankan **Pemasang CLI Interaktif** untuk memilih Blueprint Pemula, bahasa, dan akaun Super Admin anda sendiri:

```bash
php artisan cms:install --force
```

> Pada pangkalan data kosong yang baharu, membuka `/` di pelayar web akan terus memaparkan **Web Setup Wizard (`/install`)**, yang akan mengunci dirinya secara kekal (`404`) sebaik pemasangan selesai.

### Akaun Demo Lalai (jika dipasang melalui `composer run mudah:install`)
> **Penting:** Tukar kata laluan atau padam akaun demo Klien sebelum melancarkan laman ke produksi.

| Peranan | E-mel | Kata Laluan |
| :--- | :--- | :--- |
| Super Admin / Pembangun | `admin@example.com` | `password` |
| Klien / Editor | `client@example.com` | `password` |

- **Panel Admin:** `/admin` (boleh ditukar di **Tetapan Laman → Keselamatan Admin**)
- **Pembina Halaman Visual:** `/admin/builder`

---

## Membina Tema Sifar-PHP & Add-on Sifar-JS

- **Cipta Tema:** Guna **Panel Admin → Studio Tema (`/admin/themes`)**, Studio Tema AI, muat naik `.zip` yang disahkan, atau jalankan `php artisan cms:make-theme tema-klien --name="Tema Klien Anda"`. Setiap tema dalam `themes/<slug>/` menggunakan tag selamat gaya Handlebars (`{{ site.title }}`, `{{{ slot.content }}}`, `{{#if show_header}}...{{/if}}`, `{{#each items}}...{{/each}}`) dan Design Tokens CSS (`--theme-bg`, `--theme-tint`, `--theme-text`, `--theme-accent`).
- **Cipta Add-on:** Guna **Panel Admin → Add-on**, muat naik `.zip`, atau jalankan `php artisan cms:make-addon kad-promo --name="Kad Promo" --slot=shortcode`. Add-on dalam `addons/<slug>/` hanya membenarkan `addon.json`, `template.html`, dan `style.css` (PHP dan JavaScript disekat automatik). Add-on pemula terbina: `announcement-bar`, `whatsapp-float`, `faq-accordion`, dan `contact-form`.

---

## Pemasangan cPanel & Naik Taraf (Upgrade) Tanpa Terminal

Setiap **[GitHub Release](https://github.com/dhiyafaris/MudahCMS/releases)** menyediakan dua fail ZIP sedia muat naik untuk cPanel:
- **`mudah-cms-1.1.1.zip`** — **Pemasangan Baharu (*Fresh Install*)** (lengkap dengan `vendor/`, `.env` bersih, `database.sqlite` kosong yang telah dimigrasi, dan root `.htaccess`).
- **`mudah-cms-1.1.1-upgrade.zip`** — **Naik Taraf Laman Sedia Ada (*Upgrade Only*)** (tidak mengandungi `.env`, `database/database.sqlite`, dan `public/uploads/` supaya data laman anda tidak tertimpa). Selepas ekstrak, buka **Admin → Sistem & Sandaran** dan klik **Jalankan Kemas Kini Pangkalan Data** + **Kosongkan Cache**.

Perlukan panduan langkah demi langkah? Baca panduan pemasangan & upgrade cPanel dwibahasa penuh:
- **Panduan Bahasa Melayu:** [docs/CPANEL-INSTALL.md](docs/CPANEL-INSTALL.md#panduan-bahasa-melayu)
- **English Guide:** [docs/CPANEL-INSTALL.md](docs/CPANEL-INSTALL.md#english-guide)

---

## Sokongan Dwibahasa & Sumbangan

- **Dwibahasa:** Bahasa lalai ialah **Bahasa Inggeris** (`lang/en/cms.php`) dengan sokongan penuh **Bahasa Melayu** (`lang/ms/cms.php`) — tukar bila-bila masa di **Panel Admin → Tetapan Laman**.
- **Sumbangan (*Contributing*):** Kami mengalu-alukan sumbangan untuk pembaikan pepijat, Tema Sifar-PHP, Add-on Sifar-PHP/Sifar-JS, pemandu pembayaran modular, dan terjemahan. Lihat [CONTRIBUTING.md](CONTRIBUTING.md#panduan-bahasa-melayu).

---

## Lesen & Atribusi

Hak Cipta 2026 **Mudah CMS (DhiyaFaris)**.

Dilesenkan di bawah **Lesen Apache, Versi 2.0** (lihat [LICENSE](LICENSE) dan [NOTICE](NOTICE)). Anda bebas menggunakan, mengubah suai, dan membina laman web komersial atau klien menggunakan Mudah CMS, dengan syarat mengekalkan atribusi hak cipta & fail `NOTICE` asal serta menyatakan sebarang pengubahsuaian yang dilakukan.
