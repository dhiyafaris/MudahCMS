<p align="center">
  <img src=".github/banner.png" alt="Mudah CMS: satu CMS ringan untuk setiap laman web" width="620">
</p>

# Mudah CMS

**Bahasa / Language:** [English](README.md) · **Bahasa Melayu**

**Mudah CMS** ialah Sistem Pengurusan Kandungan (CMS) **Laravel 13 + SQLite** yang ringan dan kalis kerosakan untuk laman web klien, *freelancer*, dan *shared hosting* cPanel — sifar MySQL, sifar langkah build `npm`, dan sifar emoji.

> *Satu CMS ringan untuk semua jenis laman web — bina secara visual, serahkan dengan selamat kepada klien, dan jalankan dengan mudah di hosting cPanel.*

Dibina sebagai alternatif yang lebih ringkas dan ringan berbanding platform CMS PHP tradisional — menjadikan pemasangan mudah, kos hosting berpatutan, dan suntingan harian bebas pening kepala.

---

## Ciri Utama

- **Pembina Halaman Visual All-in-One (`/admin/builder`):** 4 tema terbina, 23 seksyen modular, 6 Blueprint Pemula 1-Klik (*Bisnes, Landing Page, Link-in-Bio, Galeri/Portfolio, Kedai Online, Blog*), suis Sembunyi Header/Footer per-halaman, dan Editor WYSIWYG Vanilla lengkap untuk Halaman & Artikel.
- **4 Tema Terbina:** **Starter** (serba guna), **Editorial** (buletin, persatuan, berita), **Storefront** (kedai kecil, dengan butang Tempah di WhatsApp) dan **Showcase** (jurugambar dan portfolio). Setiap satu ada set warna sendiri, berfungsi dengan semua modul, dan hanya boleh dibaca: salin satu untuk membuat tema anda sendiri.
- **Reka Bentuk, Footer, Galeri & Borang Tersuai:** 6 Preset Suasana, Auto-Import Dwi Google Fonts, Penyesuai Footer Lengkap, Tetapan Paparan Galeri & Lightbox Prev/Next papan kekunci, Nama & Slug URL Blog Tersuai, Kawalan Menu Header, serta Pembina Medan Borang Tersuai.
- **Tema Sifar-PHP & Add-on Sifar-JS:** Pengimbas Keselamatan & Sintaks menyekat `.php`, `<?php`, `<script>` (dalam add-on), dan tag rosak sebelum diaktifkan — lengkap dengan sandaran automatik ke `starter` dan Sejarah Versi 20 salinan.
- **Studio AI (`/admin/ai-studio`):** 2 tab (**Studio Tema AI** & **Studio Add-on AI**) dengan kunci API BYOK berkongsi tersulit (Gemini, OpenAI, Claude, OpenRouter, endpoint tersuai), Mod Salin-Tampal AI Percuma, serta penyambung REST / MCP JSON-RPC 2.0.
- **Keselamatan, 2FA & Notifikasi Terbina:** TOTP RFC 6238 (QR SVG tempatan), OTP 6-Digit Emel/Telegram, 8 Kod Pemulihan, Sekatan Brute-Force 5 cubaan, URL Admin Tersuai, Content Security Policy ketat berasaskan nonce, Lupa Kata Laluan melalui e-mel, senarai peranti log masuk, Log Audit Keselamatan, serta notifikasi Emel (cPanel Auto Mail / SMTP) & Bot Telegram.
- **Kedai, Pesanan & SEO:** Checkout WhatsApp dan DuitNow QR / Pindahan Bank, kiraan stok dengan amaran stok rendah, halaman status pesanan peribadi dan resit e-mel untuk pembeli, eksport CSV Pesanan dan Peti Borang, `sitemap.xml` / `robots.txt` automatik, dan tag perkongsian Open Graph.
- **SQLite Satu Fail & Sedia cPanel:** Pemasangan ZIP tanpa terminal, Sandaran SQLite 1-Klik serta sandaran automatik harian (tanpa cron), salinan harian berkunci ke Telegram atau Dropbox anda sendiri dan Pemulihan selamat, Tong Sampah 30 hari untuk halaman, artikel dan produk, Kemas Kini Pangkalan Data 1-Klik, salinan WebP lebih kecil untuk telefon, Analitik Privasi Tanpa Cookie, UI Dwibahasa (**English** & **Bahasa Melayu**), dan Panduan CMS 11-Bab terbina (`/admin/guide`).

## Sesuai untuk Freelancer & Agensi (Dual Login)

- **Super Admin / Pembangun:** Kawalan penuh ke atas Modul Aktif, Studio Tema, Studio AI, kod/lokasi paparan Add-on, Pengguna, Notifikasi Emel/Telegram, Keselamatan & 2FA, Sandaran, **Nama Jenama Panel Klien (White-Label)**, dan **Kunci Struktur Seksyen Klien**.
- **Pemilik Laman / Klien (`Editor`):** Papan pemuka bersih *white-label* (memaparkan nama jenama studio/agensi anda menggantikan Mudah CMS) untuk mengemas kini teks, gambar, artikel blog, produk, pesanan, galeri, warna, footer, dan borang tanpa mengganggu tetapan teknikal.

---

## Muat Turun & Mula Pantas

### Hosting cPanel (Tanpa Terminal)
Muat turun di **[GitHub Releases](https://github.com/dhiyafaris/MudahCMS/releases)**:
- **`mudah-cms-1.1.9.zip`** — **Pemasangan Baharu** (`--no-dev`, ekstrak terus ke `public_html` dan buka `/install`).
- **`mudah-cms-1.1.9-upgrade.zip`** — **Naik Taraf Laman Sedia Ada** (mengekalkan `.env`, `database/database.sqlite`, dan `public/uploads/`).

### Pembangunan Tempatan / Local (PHP 8.3+)
```bash
git clone https://github.com/dhiyafaris/MudahCMS.git
cd MudahCMS
composer run mudah:install
php artisan serve
```
*(Log masuk demo tempatan selepas `mudah:install`: Super Admin `admin@example.com` / `password`, Klien `client@example.com` / `password`. Akaun demo ini hanya dicipta apabila `APP_ENV=local`, dan `php artisan cms:install` memadamnya apabila mencipta Super Admin sebenar anda.)*

---

## Dokumentasi Penuh

- **Panduan Pengguna & Tutorial (Wiki):** [panduan langkah demi langkah dengan tangkapan skrin](https://github.com/dhiyafaris/MudahCMS/wiki/BM-Utama), daripada pemasangan hingga membina setiap jenis laman.
- **Apa Yang Baharu (Changelog):** [CHANGELOG.md](CHANGELOG.md#bahasa-melayu). Naik taraf daripada v1.1.2 atau lebih lama? Baca [Naik Taraf ke v1.1.3](docs/CPANEL-INSTALL.md#naik-taraf-ke-v113-baca-dahulu) dahulu.
- **Ciri Lengkap, Perbandingan, Studio AI & Keselamatan:** [docs/FEATURES.md](docs/FEATURES.md#panduan-bahasa-melayu)
- **Panduan Pemasangan & Naik Taraf cPanel (BM / EN):** [docs/CPANEL-INSTALL.md](docs/CPANEL-INSTALL.md#panduan-bahasa-melayu)
- **Panduan Sumbangan Tema, Add-on & Kod:** [CONTRIBUTING.md](CONTRIBUTING.md#panduan-bahasa-melayu)

## Lesen & Atribusi

Hak Cipta 2026 **Mudah CMS (DhiyaFaris)**. Dilesenkan di bawah **Lesen Apache, Versi 2.0** ([LICENSE](LICENSE) · [NOTICE](NOTICE)).
