# Mudah CMS — Full Features & Architecture Guide / Panduan Ciri Lengkap

> *All-in-one visual website building — fast to launch, safe to customize, and simple enough for anyone to manage.*
> *Pembinaan laman web visual all-in-one — pantas dilancarkan, selamat diubah suai, dan mudah diurus oleh sesiapa sahaja.*

Jump to language / Pilih bahasa:
- [English Guide](#english-guide)
- [Panduan Bahasa Melayu](#panduan-bahasa-melayu)

---

<a id="english-guide"></a>
## English Guide

### Comparison vs Traditional PHP CMS Platforms

| Feature | Typical Traditional CMS | Mudah CMS |
| :--- | :--- | :--- |
| **Editing Experience** | Heavy third-party page builders & bloated shortcodes | **All-in-One Visual Section Page Builder (`/admin/builder`)**: 23 modular sections, Desktop/Tablet/Mobile live preview, drag-to-reorder, Undo/Redo, Hide Header/Footer toggles, Page/Section Link Picker, plus a **complete pure-Vanilla WYSIWYG Editor** for Pages & Articles |
| **Multi-Purpose Layouts** | Separate rigid themes for every website type | **4 Built-in Themes (Starter, Editorial, Storefront, Showcase) + 6 One-Click Starter Blueprints** (*Business, Landing Page, Link-in-Bio, Gallery/Portfolio, Online Shop, Blog*) + **Active Website Modules** + **Header Menu Controls** + **Custom Blog Name & URL Slug** |
| **Design, Footer & Gallery** | Hardcoded footers & basic image lists | **Complete Footer Customizer** (*mini logo + height, colors, compact/normal/spacious sizing, alignment, social icons, custom links*), **6 Mood Presets**, **Dual Google Fonts Auto-Import**, and **Gallery Display Settings & Lightbox** (*Prev/Next buttons, counter, keyboard arrows, swipe*) |
| **Themes & Add-ons Sandbox** | Arbitrary PHP theme & plugin files on server | **Zero-PHP Declarative Sandbox** — Themes use safe HTML (`templates/*.html`) + JSON + CSS; Add-ons are strictly **Zero-PHP & Zero-JS** with a visual **Custom Form Builder** for `Contact & Lead Form` |
| **Pre-Activation Security** | Activates uploaded code without static checks | **Built-in Security & Syntax Scanner** rejects `.php`, `<?php`, `<script>` (in add-ons), Zip Slip, and invalid tags before install/save |
| **Admin Hardening & 2FA** | Requires multiple external security plugins | **Built-in 2FA** (local-SVG QR TOTP + Email/Telegram 6-Digit OTP + 8 Recovery Codes), **5-Attempt Brute-Force Lockout + Alerts**, **Custom Admin Login URL**, **Security Audit Log**, **HTTP Security Headers**, and **Log Out All Other Devices** |
| **Crash Protection** | Fatal PHP error = White Screen of Death | Fault-isolated add-ons; broken custom themes auto-fallback to `starter`; stale `bootstrap/cache` manifests auto-heal after cPanel upgrades |
| **Database & Hosting** | MySQL setup + SSH/external tools | **Single-file SQLite** (`database.sqlite`) + **Single-folder cPanel `public_html`** deployment via ZIP (zero `npm`, zero terminal) |
| **Notifications & Guide** | External SMTP plugins & external manuals | **Built-in Email (cPanel Auto Mail or Custom SMTP) & Telegram Bot Alerts** + **Built-in 11-Chapter Bilingual CMS User Guide (`/admin/guide`)** |
| **Recovery & Analytics** | External backup plugins + cookie banners | **Auto Version History** (20 snapshots, 1-Click Rollback) + **One-Click SQLite Backup, Daily Auto-Backup (no cron) & Safe Restore** + **Locked Daily Copies to Your Own Telegram or Dropbox** + **30-Day Trash** + **Cookie-Free Privacy Analytics** + **Zero-Emoji Minimal SVG UI** |

### Visual Page Builder, Modules & Content Tools
- **23 Modular Sections:** Hero, Split Image + Text, Profile / Bio Header, Feature Cards, Icon Grid, Stats Counter, Pricing Table, Testimonials, FAQ Accordion, Call-to-Action Banner, Rich Text, Image Banner, Video Embed, Spacer/Divider, Bio Links List, Gallery Grid (configurable columns, aspect ratio, spacing, card style, sort order, hover zoom, Prev/Next keyboard Lightbox), Shop Products Grid (Cart Drawer + WhatsApp / DuitNow QR Checkout), Latest Blog Posts, Contact Form (customizable fields), and more.
- **Dual Role Separation:**
  - **Super Admin:** Active Website Modules, Custom Blog Label & URL Slug, Client Section Structure Lock, Theme Studio, AI Studio & API Tokens, Add-on code/ZIP/Display Placement, Users, Notifications, Admin Security & Custom Login URL, Audit Log, Backups, Run Database Updates, Clear Cache.
  - **Client / Editor:** Visual Page Builder, Pages & Header Menu Controls, Posts & WYSIWYG Editor, Media, Bio Links, Gallery & Display Settings, Products, Orders, Form Inbox & Custom Form Fields Builder, Visitor Stats, Design Tokens / Mood Presets / Google Fonts / Complete Footer Customizer, Add-on toggles/settings, Built-in Guide, own Profile & 2FA.

- **Shop & Orders:** Stock counts that drop on each order (no overselling) with **Low Stock alerts**, a private **Order Status page** for buyers (no personal details shown, 90-day link), optional **email receipts**, and **CSV export** of Orders and Form Inbox (Excel-safe, logged). Checkout is limited per visitor, and orders left unconfirmed give their stock back after a set time (**Site Settings > Cancel Unpaid Orders After (Hours)**). Each payment method (WhatsApp, DuitNow / bank transfer) has its own on/off tick, each order keeps the currency it was placed in, and admin pages warn when visitors can't order because no way to pay is set up.
- **Publishing & Version History:** A **site time zone** (default Asia/Kuala_Lumpur) for publish times and dates; articles with a future date show as **Scheduled** and stay hidden until then. Pages, articles, blocks, theme files and the design (colours, fonts, layout, footer) keep earlier versions, and restoring one saves the current version first, so a restore can be undone. Deleted pages, articles and products wait in a **Trash** for 30 days and come back as drafts. Changing the blog address redirects old article links.
- **Media Library:** The image picker searches and loads more. Tick several images to delete them together. Deleting an image still in use asks first and says where it is used.
- **Copies Outside Your Hosting:** A locked copy of the site’s data goes to your Telegram chat or your own Dropbox every day. Dropbox also gets the photos and keeps the last 30 copies. Only the recovery code opens a copy, and it can be restored on another hosting account. Restoring a site from Dropbox takes one page.
- **White-Label Touches:** Each site uses its own logo or initial as the browser tab icon, new sites don't say "Powered by", emails never name the CMS, and error pages (404, 500, ...) show the site's name in its language.
- **SEO & Sharing:** Automatic `/sitemap.xml` and `/robots.txt`, canonical links, **Open Graph / Twitter share tags**, and **Article JSON-LD** for blog posts.
- **Photo Size & Position:** Click a photo in any text editor to make it small, medium or full width, and to place it left, centre or right.
- **Fast, Accessible Images:** Uploads get **WebP copies (480 / 960 / 1600 px)** used through `srcset`; alt text written in the Media Library is used on every section; the cart and lightbox are keyboard-friendly (focus trap + Escape).

### AI Studio — Themes & Add-ons (`/admin/ai-studio`)
- **2-Tab Workspace (`AI Theme Studio` + `AI Add-on Studio`)** with a shared encrypted **BYOK AI Provider** bar supporting **Google Gemini**, **OpenAI**, **Anthropic Claude**, **OpenRouter**, and any **OpenAI-compatible endpoint**. **Show available models** lists what the provider offers today, and a retired model is switched to the default automatically (not for custom endpoints).
- **Live Loading Overlay:** Animated spinner, step-by-step progress status, elapsed timer, and double-submit protection during AI generation/scanning.
- **Free Copy-Paste AI Mode (Zero API Key):** Customize Slug, Author (*Theme Author* / *Add-on Author*), Display Placement, and Design Brief live, copy the official `=== FILE: ... ===` prompt (with WCAG AA contrast rules), paste into ChatGPT / Gemini / Claude web, and import in 1 click.
- **External AI Agents (REST + MCP JSON-RPC 2.0):** Issue revocable, expiring SHA-256 Bearer tokens (optionally limited to chosen theme slugs; publishing only when ticked) for `GET /api/ai/v1/theme-spec`, `POST /api/ai/v1/themes`, `POST /api/ai/v1/themes/{slug}/publish`, and `POST /api/ai/v1/mcp`.
- **Draft Live Preview:** Inspect draft themes privately via `/?preview_theme=<slug>` before publishing live.

### Admin Security Hardening & 2FA
- **Two-Factor Authentication (My Profile → 2FA):** RFC 6238 Authenticator App (100% local pure-PHP SVG QR), 6-Digit Email/Telegram OTP (5-minute expiry), 8 Bcrypt-hashed Recovery Codes, plus optional Mandatory 2FA policy for all admins.
- **Brute-Force Protection:** 5 failed logins trigger a 15-minute lockout + instant Email & Telegram alert + Security Audit Log entry. A browser that has signed in before can still sign in during a lockout, so strangers can't lock the owner out.
- **Custom Admin URL:** Change `/admin` (and `/login`) to any private path (returns `404` on `/admin`). Emergency recovery: `MUDAH_ADMIN_PATH=admin` in `.env`, `php artisan cms:reset-admin-path`, or `php artisan cms:reset-2fa user@email.com`.
- **HTTP Security Headers & Session Control:** Strict nonce-based **Content Security Policy**, `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy`, `HSTS` (on HTTPS), rolling 200-entry Audit Log, a **Signed-in Devices list** (sign out any one), and **Log Out All Other Devices**.
- **Account Recovery:** **Forgot Password** by email (when site email is on and the site's address is set as `APP_URL` in `.env`; never skips 2FA), Super Admin **Reset 2FA** for another user (password-confirmed, signs them out everywhere), and `php artisan cms:reset-password user@email.com`.

### Instant Notifications (Email & Telegram Bot)
- Triggers on **Contact Form Submissions**, **New Shop Orders**, **Low Stock**, **2FA OTPs**, **Payment Detail Changes**, **New Mudah CMS Versions**, and **Brute-Force Lockouts**. Alerts are sent after the page responds, so visitors never wait.
- **Email:** **cPanel Auto Mail** (zero SMTP config via server `sendmail`) or **Custom SMTP** (encrypted credentials + Test Email button).
- **Telegram Bot:** Instant free alerts. Paste the token from `@BotFather`, click **Connect Telegram** and tap Start in your bot: no chat ID to look up. The Bot Token is stored encrypted, and there's a Test Telegram button. Non-blocking dispatch guarantees visitor forms and orders never fail.

### Building Safe Zero-PHP Themes & Zero-JS Add-ons
- **Themes (`themes/<slug>/`):** Use Theme Studio, AI Studio, ZIP upload, or `php artisan cms:make-theme client-acme --name="Acme Corp"`. Uses safe Handlebars-style tags (`{{ site.title }}`, `{{{ slot.content }}}`, `{{#if show_header}}...{{/if}}`, `{{#each items}}...{{/each}}`) and CSS tokens. Theme JavaScript goes in `assets/js/` files: inline `on*=` handlers and scripts from other sites are blocked by the Content Security Policy, and AI-made themes carry no JavaScript.
- **Built-in Themes:** **Starter** (all-round), **Editorial** (newsletters, associations, news; Literata), **Storefront** (small shops; price hang tags and an Order on WhatsApp button; Gabarito) and **Showcase** (photographers and portfolios; side rail and photo walls; Schibsted Grotesk). Editorial, Storefront and Showcase each have 3 colour sets, a self-hosted font (SIL OFL) and styles for every Page Builder section; Starter has 6 colour sets. Built-in themes are read-only: **Duplicate to edit** makes your own copy. A one-click update keeps a site's own theme that used one of these folder names as `<name>-custom`.
- **Theme Check:** Theme Studio, the Themes page, the code editor and AI Studio warn when a template will come out empty for visitors (for example a blog page that never shows `posts`, or a `layout.html` missing `{{{ slot.content }}}`). Activating such a theme asks you to confirm first, and AI Studio and AI connectors save it as a draft instead of publishing it.
- **Add-ons (`addons/<slug>/`):** Strictly `addon.json`, `template.html`, and `style.css` (PHP & JS blocked). Create via AI Add-on Studio, Add-ons panel, ZIP upload, or `php artisan cms:make-addon promo-card --name="Promo Card" --slot=body_end`. Super Admins can switch any add-on's **Display Placement** (`body_end`, `body_start`, `footer_top`, `shortcode`, `head_end`) directly under **Add-ons → Settings**. Built-in add-ons: `announcement-bar`, `whatsapp-float`, and `contact-form`.

---

<a id="panduan-bahasa-melayu"></a>
## Panduan Bahasa Melayu

### Perbandingan vs Platform CMS PHP Tradisional

| Ciri | CMS Tradisional Biasa | Mudah CMS |
| :--- | :--- | :--- |
| **Pengalaman Suntingan** | Pembina halaman pihak ketiga yang berat & lambat | **Pembina Halaman Visual All-in-One (`/admin/builder`)**: 23 seksyen modular, pratonton Desktop/Tablet/Mobile, heret susunan, Undo/Redo, suis Sembunyi Header/Footer, Pemilih Pautan Halaman, serta **Editor WYSIWYG Vanilla Lengkap** untuk Halaman & Artikel |
| **Pelbagai Jenis Laman** | Terpaksa pasang tema berlainan setiap kali | **4 Tema Terbina (Starter, Editorial, Storefront, Showcase) + 6 Blueprint Pemula 1-Klik** (*Bisnes, Landing Page, Link-in-Bio, Galeri/Portfolio, Kedai Online, Blog*) + **Modul Laman Web Aktif** + **Kawalan Menu Header** + **Nama & Slug URL Blog Tersuai** |
| **Reka Bentuk, Footer & Galeri** | Footer kaku & senarai gambar asas | **Penyesuai Footer Lengkap** (*mini logo + ketinggian, warna, saiz padat/normal/luas, jajaran, ikon sosial, pautan tersuai*), **6 Preset Suasana**, **Auto-Import Dwi Google Fonts**, dan **Tetapan Paparan Galeri & Lightbox** (*butang Prev/Next, pembilang, anak panah kekunci, swipe*) |
| **Sandbox Tema & Add-on** | Fail tema & plugin PHP bebas di pelayan | **Sandbox Deklaratif Sifar-PHP** — Tema hanya guna HTML selamat + JSON + CSS; Add-on **Sifar-PHP & Sifar-JS** bersama **Pembina Medan Borang Tersuai** untuk `Borang Hubungi` |
| **Keselamatan Sebelum Aktif** | Mengaktifkan kod muat naik tanpa semakan statik | **Pengimbas Keselamatan & Sintaks Terbina** menolak `.php`, `<?php`, `<script>` (dalam add-on), Zip Slip, dan tag rosak sebelum pasang/simpan |
| **Keselamatan Admin & 2FA** | Perlu pasang pelbagai plugin keselamatan luar | **2FA Terbina** (TOTP QR SVG tempatan + OTP 6-Digit Emel/Telegram + 8 Kod Pemulihan), **Sekatan Brute-Force 5 Cubaan + Amaran**, **URL Admin Tersuai**, **Log Audit Keselamatan**, **HTTP Security Headers**, dan **Log Keluar Peranti Lain** |
| **Perlindungan Kerosakan** | Ralat PHP = Skrin Putih | Add-on terasing (*fault-isolated*); tema rosak automatik kembali ke `starter`; cache `bootstrap/cache` lapuk dibaiki automatik selepas naik taraf cPanel |
| **Pangkalan Data & Hosting** | Perlu setup MySQL + SSH / alat luar | **SQLite Satu Fail** (`database.sqlite`) + pemasangan **satu folder `public_html` cPanel** melalui ZIP (sifar `npm`, sifar terminal) |
| **Notifikasi & Panduan** | Plugin SMTP luar & manual luar | **Notifikasi Emel (cPanel Auto Mail / SMTP Tersuai) & Bot Telegram Terbina** + **Panduan Pengguna CMS 11-Bab Dwibahasa Terbina (`/admin/guide`)** |
| **Pemulihan & Analitik** | Plugin sandaran luar + banner cookie | **Sejarah Versi Automatik** (20 salinan, Pulih 1-Klik) + **Sandaran SQLite 1-Klik, Sandaran Automatik Harian (tanpa cron) & Pemulihan Selamat** + **Salinan Harian Berkunci ke Telegram atau Dropbox Sendiri** + **Tong Sampah 30 Hari** + **Analitik Privasi Tanpa Cookie** + **UI Ikon SVG Sifar Emoji** |

### Pembina Halaman Visual, Modul & Peranan Dual Login
- **23 Seksyen Modular:** Hero, Gambar & Teks Berbelah, Profil / Header Bio, Kad Ciri, Grid Ikon, Statistik, Jadual Harga, Testimoni, Akordion FAQ, Banner CTA, Teks Berformat, Banner Gambar, Video Embed, Pembahagi, Senarai Pautan Bio, Grid Galeri (lajur, nisbah gambar, gaya kad, zum hover, Lightbox Prev/Next papan kekunci), Grid Produk Kedai (Bakul Belian + Checkout WhatsApp / DuitNow QR), Artikel Blog Terkini, Borang Hubungi (medan tersuai), dan lain-lain.
- **Pemisahan Peranan:**
  - **Super Admin:** Modul Aktif, Nama & Slug URL Blog Tersuai, Kunci Struktur Seksyen Klien, Studio Tema, Studio AI & Token API, kod/ZIP/Lokasi Paparan Add-on, Pengguna, Notifikasi, Keselamatan & URL Admin Tersuai, Log Audit, Sandaran, Kemas Kini Pangkalan Data, Kosongkan Cache.
  - **Klien / Editor:** Visual Page Builder, Halaman & Kawalan Menu Header, Artikel & Editor WYSIWYG, Media, Pautan Bio, Galeri & Tetapan Paparan, Produk, Pesanan, Peti Masuk Borang & Pembina Medan Borang Tersuai, Statistik Pelawat, Reka Bentuk / Preset / Google Fonts / Penyesuai Footer Lengkap, suis & tetapan Add-on, Panduan CMS, Profil & 2FA sendiri.

- **Kedai & Pesanan:** Kiraan stok berkurang setiap pesanan (tiada terlebih jual) dengan **amaran Stok Rendah**, **Halaman Status Pesanan** peribadi untuk pembeli (tiada butiran peribadi, pautan 90 hari), **resit e-mel** pilihan, dan **eksport CSV** Pesanan serta Peti Borang (selamat untuk Excel, direkodkan). Checkout dihadkan bagi setiap pelawat, dan pesanan yang tidak disahkan memulangkan stok selepas tempoh yang ditetapkan (**Tetapan Laman > Batalkan Pesanan Belum Dibayar Selepas (Jam)**). Setiap cara bayaran (WhatsApp, DuitNow / pindahan bank) mempunyai tanda hidup/matinya sendiri, setiap pesanan menyimpan mata wang semasa ia dibuat, dan halaman admin memberi amaran apabila pelawat tidak boleh membuat pesanan kerana tiada cara bayaran disediakan.
- **Penerbitan & Sejarah Versi:** **Zon waktu laman** (lalai Asia/Kuala_Lumpur) untuk masa terbitan dan tarikh; artikel bertarikh akan datang ditanda **Dijadualkan** dan tersembunyi sehingga tarikh itu. Halaman, artikel, blok, fail tema dan reka bentuk (warna, fon, susun atur, footer) menyimpan versi terdahulu, dan memulihkan satu versi menyimpan versi semasa dahulu, jadi pemulihan boleh dibatalkan. Halaman, artikel dan produk yang dipadam disimpan dalam **Tong Sampah** selama 30 hari dan kembali sebagai draf. Menukar alamat blog mengalihkan pautan artikel lama.
- **Pustaka Media:** Pemilih gambar boleh mencari dan memuatkan lagi. Tandakan beberapa gambar untuk memadamnya sekali gus. Memadam gambar yang masih digunakan bertanya dahulu serta memberitahu di mana ia digunakan.
- **Salinan di Luar Hosting:** Salinan berkunci data laman dihantar ke chat Telegram atau Dropbox anda sendiri setiap hari. Dropbox turut menerima gambar dan menyimpan 30 salinan terakhir. Hanya kod pemulihan boleh membuka salinan itu, dan ia boleh dipulihkan di hosting lain. Memulihkan laman dari Dropbox hanya memerlukan satu halaman.
- **Sentuhan White-Label:** Setiap laman menggunakan logo atau huruf awalnya sendiri sebagai ikon tab pelayar, laman baharu tidak menulis "Powered by", e-mel tidak menyebut nama CMS, dan halaman ralat (404, 500, ...) memaparkan nama laman dalam bahasanya.
- **SEO & Perkongsian:** `/sitemap.xml` dan `/robots.txt` automatik, pautan kanonik, **tag perkongsian Open Graph / Twitter**, dan **Article JSON-LD** untuk artikel blog.
- **Saiz & Kedudukan Gambar:** Klik gambar dalam mana-mana editor teks untuk menjadikannya kecil, sederhana atau lebar penuh, dan untuk meletakkannya di kiri, tengah atau kanan.
- **Gambar Pantas & Mesra Akses:** Muat naik mendapat **salinan WebP (480 / 960 / 1600 px)** melalui `srcset`; teks alt dari Pustaka Media digunakan di setiap seksyen; bakul dan lightbox mesra papan kekunci (fokus terkunci + Escape).

### Studio AI — Tema & Add-on (`/admin/ai-studio`)
- **Ruang Kerja 2-Tab (`Studio Tema AI` + `Studio Add-on AI`)** dengan bar **Penyedia AI (BYOK)** berkongsi tersulit: **Google Gemini** (`gemini-3.5-flash-lite` + auto-pulih ralat HTTP 404), **OpenAI**, **Anthropic Claude**, **OpenRouter**, dan sebarang **endpoint OpenAI-compatible**.
- **Animasi Loading Langsung:** Spinner animasi, status langkah semasa, pemasa masa berlalu, dan perlindungan klik berganda semasa AI menjana & mengimbas keselamatan.
- **Mod Salin-Tampal AI Percuma (Tanpa API Key):** Tetapkan Slug, Pengarang (*Tema* / *Add-on*), Lokasi Paparan, dan Permintaan Rekaan, salin prompt `=== FILE: ... ===` (dengan piawai kontras WCAG AA), tampal ke ChatGPT / Gemini / Claude web, dan import dalam 1 klik.
- **Ejen AI Luar (REST + MCP JSON-RPC 2.0):** Jana token Bearer SHA-256 yang boleh dibatalkan dan tamat tempoh (boleh dihadkan kepada slug tema tertentu; penerbitan hanya jika ditandakan) untuk `/api/ai/v1/theme-spec`, `/api/ai/v1/themes`, `/api/ai/v1/themes/{slug}/publish`, dan `/api/ai/v1/mcp`.
- **Pratonton Langsung Draf:** Semak draf tema secara peribadi melalui `/?preview_theme=<slug>` sebelum diterbitkan.

### Keselamatan Admin, 2FA & Notifikasi Pantas
- **2FA (Profil Saya → 2FA):** Aplikasi Authenticator (QR SVG PHP tulen 100% tempatan), OTP 6-Digit Emel/Telegram, 8 Kod Pemulihan, serta pilihan Wajib 2FA untuk semua admin.
- **Pemulihan Akaun & Sesi:** **Lupa Kata Laluan** melalui e-mel (apabila e-mel laman dihidupkan dan alamat laman ditetapkan sebagai `APP_URL` dalam `.env`; tidak melangkau 2FA), **Tetap Semula 2FA** pengguna lain oleh Super Admin, `php artisan cms:reset-password emel@anda.com`, **Senarai Peranti Log Masuk** (log keluar mana-mana satu), dan **Content Security Policy** berasaskan nonce.
- **Sekatan Brute-Force & URL Admin Tersuai:** 5 cubaan gagal = sekatan 15 minit + amaran Emel/Telegram + Log Audit Keselamatan. Pelayar yang pernah log masuk masih boleh log masuk semasa sekatan, jadi orang luar tidak boleh menyekat pemilik. Reset kecemasan: `MUDAH_ADMIN_PATH=admin` dalam `.env`, `php artisan cms:reset-admin-path`, atau `php artisan cms:reset-2fa emel@anda.com`.
- **Notifikasi Emel & Bot Telegram:** Untuk Borang Hubungi, Pesanan Kedai Baharu, Stok Rendah, OTP 2FA, Perubahan Butiran Bayaran, Versi Baharu Mudah CMS, dan amaran Brute-Force. Amaran dihantar selepas halaman menjawab, jadi pelawat tidak menunggu. Menyokong **cPanel Auto Mail** (tanpa setting SMTP), **SMTP Tersuai**, dan **Bot Telegram** (tampal token daripada `@BotFather`, klik **Sambung Telegram** dan tekan Start dalam bot anda, tanpa perlu mencari Chat ID) dengan butang ujian & simpanan tersulit.

### Membina Tema Sifar-PHP & Add-on Sifar-JS
- **Tema (`themes/<slug>/`):** Guna Studio Tema, Studio AI, muat naik ZIP, atau `php artisan cms:make-theme tema-klien --name="Tema Klien"`. JavaScript tema diletakkan dalam fail `assets/js/`: pengendali sebaris `on*=` dan skrip dari laman lain disekat oleh Content Security Policy, dan tema buatan AI tidak membawa JavaScript.
- **Tema Terbina:** **Starter** (serba guna), **Editorial** (buletin, persatuan, berita; Literata), **Storefront** (kedai kecil; tag harga gantung dan butang Tempah di WhatsApp; Gabarito) dan **Showcase** (jurugambar dan portfolio; rel sisi dan dinding gambar; Schibsted Grotesk). Editorial, Storefront dan Showcase masing-masing ada 3 set warna, fon yang disimpan dalam laman sendiri (SIL OFL) dan gaya untuk setiap seksyen Pembina Halaman; Starter ada 6 set warna. Tema terbina hanya boleh dibaca: **Salin untuk disunting** membuat salinan anda sendiri. Kemas kini satu klik menyimpan tema sendiri yang menggunakan salah satu nama folder ini sebagai `<nama>-custom`.
- **Semakan Tema:** Studio Tema, halaman Tema, editor kod dan Studio AI memberi amaran apabila templat akan kosong kepada pelawat (contohnya halaman blog yang tidak memaparkan `posts`, atau `layout.html` tanpa `{{{ slot.content }}}`). Mengaktifkan tema sebegitu meminta pengesahan dahulu, dan Studio AI serta penyambung AI menyimpannya sebagai draf dan tidak menerbitkannya.
- **Add-on (`addons/<slug>/`):** Hanya `addon.json`, `template.html`, dan `style.css` (PHP & JS disekat). Cipta melalui Studio Add-on AI, panel Add-on, muat naik ZIP, atau `php artisan cms:make-addon kad-promo --name="Kad Promo" --slot=body_end`. Super Admin boleh tukar **Lokasi Paparan** (`body_end`, `body_start`, `footer_top`, `shortcode`, `head_end`) terus di **Add-on → Tetapan**. Add-on terbina: `announcement-bar`, `whatsapp-float`, dan `contact-form`.
