# Changelog / Log Perubahan

Jump to language / Pilih bahasa:
- [English](#english)
- [Bahasa Melayu](#bahasa-melayu)

Older releases: see [GitHub Releases](https://github.com/dhiyafaris/MudahCMS/releases).

---

<a id="english"></a>
## English

### v1.1.3 — Security & Reliability Release

A large security and bug-fix release. **Every site should upgrade.** Before you upgrade, read [Upgrading to v1.1.3](docs/CPANEL-INSTALL.md#upgrading-to-v113-read-first): a few things now behave differently.

#### Security fixes
- **Templates:** fixed a stored cross-site scripting (XSS) hole where post, page or builder content could be run as template code. Templates can now read only public site settings.
- **Themes & add-ons:** theme and add-on names and file paths are checked everywhere, so they can no longer reach files outside their own folder.
- **Uploads & links:**
  - Uploaded images are named after their real file type.
  - The uploads folder serves images only.
  - Links (builder, footer, bio links) refuse tricks such as `//other-site.com` and `java script:`. Bio links can no longer be used to send visitors to other sites.
- **Installs & releases:**
  - Each site now gets its own security key. Run `php artisan cms:rotate-key` on older sites when the Dashboard asks.
  - Demo accounts are never created on live sites.
  - `/install` stays locked once the site is set up.
  - Release ZIPs never contain a real `.env` or database.
- **Sign-in & 2FA:**
  - Failed sign-ins are limited per account as well as per IP.
  - 2FA codes work only once and expire after 10 minutes.
  - Recovery codes can't be used twice.
  - Changing your password signs out your other devices.
  - Changing 2FA or your email asks for your password.
  - Passwords need 8+ characters with letters and numbers.
- **Editor limits:**
  - The Client Structure Lock is now also enforced when restoring old versions.
  - Only Super Admins can switch modules on or add sample data.
  - Changes to bank or DuitNow payment details are logged, and a security alert is sent.
- **Backups:** downloading the database backup asks for your password and is logged.
- **AI Studio & AI API:**
  - Token permissions are checked on every action, and "Allow publishing" is off unless you tick it.
  - New tokens expire (30 days, 90 days, 1 year or never).
  - AI-made themes and add-ons contain no JavaScript and have size limits.
  - AI add-on overwrites keep a restorable version.
  - API keys no longer appear in error messages.
  - The MCP endpoint follows JSON-RPC 2.0.
- **Add-on sandbox:**
  - Add-on output now goes through a strict HTML filter.
  - Disguised `javascript:` links, redirects, forms that send data to other sites and stylesheets loaded from other sites are removed.
  - Disguised CSS and SVG tricks are caught.
- **Content Security Policy:** every page now tells the browser to run only this site's own scripts, so a script injected into content can't run.

#### Shop & forms
- Fixed a crash when changing an order's status in the admin.
- **Stock counts:**
  - A placed order reduces the stock count, and two buyers can't both get the last item.
  - Cancelling an order puts the items back.
  - Products without a stock count stay unlimited.
- **After checkout:** the cart now shows the bank / DuitNow details and a **Send my order on WhatsApp** button. Before, nothing opened.
- **WhatsApp checkout** is offered only when a WhatsApp number is set.
- **Cart and prices:**
  - The same product added twice becomes one order line.
  - Prices accept at most 2 decimals.
  - The spam trap now works.
- **Contact form:**
  - Number fields accept large values and decimals; before, values over 255 were refused.
  - Two fields with the same label no longer overwrite each other.

#### New
- **Forgot password?** Password reset by email, shown when site email is on. A reset never skips 2FA. Without email: `php artisan cms:reset-password you@example.com`.
- **SEO:**
  - `/sitemap.xml` lists the home page, published pages and blog posts.
  - `/robots.txt` points search engines to it.
  - Pages carry a canonical link.
- **Form message clean-up (PDPA):** in Settings > Security, a Super Admin can delete Form Inbox messages older than 6, 12 or 24 months. The default is Never, and orders are never deleted.
- **Cloudflare / proxy support:** set `TRUSTED_PROXIES=cloudflare` in `.env` so login limits see each visitor's real IP.

#### Speed & housekeeping
- **Faster pages:** themes and add-ons are security-scanned once per page load instead of up to 21 times, and the home page loads only what it shows.
- **No waiting on alerts:** email and Telegram alerts are sent after the page responds, so visitors never wait on them.
- **GitHub workflows** run with read-only access by default.

---

<a id="bahasa-melayu"></a>
## Bahasa Melayu

### v1.1.3 — Keluaran Keselamatan & Kebolehpercayaan

Keluaran besar untuk keselamatan dan pembaikan pepijat. **Semua laman patut naik taraf.** Sebelum naik taraf, baca [Naik Taraf ke v1.1.3](docs/CPANEL-INSTALL.md#naik-taraf-ke-v113-baca-dahulu): beberapa perkara kini berfungsi secara berbeza.

#### Pembaikan keselamatan
- **Templat:** menutup lubang XSS tersimpan di mana kandungan artikel, halaman atau pembina boleh dijalankan sebagai kod templat. Templat kini hanya boleh membaca tetapan awam laman.
- **Tema & add-on:** nama dan laluan fail tema serta add-on disemak di semua tempat, jadi tidak lagi boleh mencapai fail di luar folder sendiri.
- **Muat naik & pautan:**
  - Gambar yang dimuat naik dinamakan mengikut jenis fail sebenar.
  - Folder uploads hanya menghidangkan gambar.
  - Pautan (pembina, footer, pautan bio) menolak helah seperti `//laman-lain.com` dan `java script:`. Pautan bio tidak lagi boleh digunakan untuk menghantar pelawat ke laman lain.
- **Pemasangan & keluaran:**
  - Setiap laman kini mempunyai kunci keselamatan sendiri. Jalankan `php artisan cms:rotate-key` pada laman lama apabila Papan Pemuka meminta.
  - Akaun demo tidak pernah dicipta pada laman langsung.
  - `/install` kekal dikunci selepas laman disediakan.
  - ZIP keluaran tidak pernah mengandungi `.env` atau pangkalan data sebenar.
- **Log masuk & 2FA:**
  - Cubaan log masuk gagal dihadkan bagi setiap akaun, bukan hanya setiap IP.
  - Kod 2FA hanya berfungsi sekali dan tamat tempoh selepas 10 minit.
  - Kod pemulihan tidak boleh digunakan dua kali.
  - Menukar kata laluan akan melog keluar peranti lain.
  - Menukar 2FA atau e-mel memerlukan kata laluan.
  - Kata laluan perlu 8+ aksara dengan huruf dan nombor.
- **Had Editor:**
  - Kunci Struktur Klien kini turut dikuatkuasakan semasa memulihkan versi lama.
  - Hanya Super Admin boleh menghidupkan modul atau menambah data contoh.
  - Perubahan butiran bayaran bank atau DuitNow direkodkan, dan amaran keselamatan dihantar.
- **Sandaran:** memuat turun sandaran pangkalan data meminta kata laluan dan direkodkan.
- **Studio AI & API AI:**
  - Kebenaran token disemak bagi setiap tindakan, dan "Benarkan penerbitan" dimatikan kecuali anda tandakan.
  - Token baharu mempunyai tempoh tamat (30 hari, 90 hari, 1 tahun atau tiada).
  - Tema dan add-on buatan AI tidak mengandungi JavaScript dan mempunyai had saiz.
  - Add-on yang ditimpa oleh AI menyimpan versi yang boleh dipulihkan.
  - Kunci API tidak lagi muncul dalam mesej ralat.
  - Endpoint MCP mematuhi JSON-RPC 2.0.
- **Sandbox add-on:**
  - Output add-on kini melalui penapis HTML yang ketat.
  - Pautan `javascript:` tersamar, ubah hala, borang yang menghantar data ke laman lain dan stylesheet dari laman lain dibuang.
  - Helah CSS dan SVG tersamar dikesan.
- **Content Security Policy:** setiap halaman kini memberitahu pelayar supaya hanya menjalankan skrip laman ini sendiri, jadi skrip yang diselitkan ke dalam kandungan tidak boleh berjalan.

#### Kedai & borang
- Membaiki ralat semasa menukar status pesanan di admin.
- **Kiraan stok:**
  - Pesanan yang dibuat mengurangkan kiraan stok, dan dua pembeli tidak boleh sama-sama mendapat item terakhir.
  - Membatalkan pesanan mengembalikan item ke stok.
  - Produk tanpa kiraan stok kekal tanpa had.
- **Selepas checkout:** bakul kini memaparkan butiran bank / DuitNow dan butang **Hantar pesanan saya melalui WhatsApp**. Sebelum ini, tiada apa-apa yang dibuka.
- **Checkout WhatsApp** hanya ditawarkan apabila nombor WhatsApp telah ditetapkan.
- **Bakul dan harga:**
  - Produk yang sama ditambah dua kali menjadi satu baris pesanan.
  - Harga menerima paling banyak 2 titik perpuluhan.
  - Perangkap spam kini berfungsi.
- **Borang hubungi:**
  - Medan nombor menerima nilai besar dan perpuluhan; sebelum ini, nilai melebihi 255 ditolak.
  - Dua medan dengan label yang sama tidak lagi menimpa satu sama lain.

#### Baharu
- **Lupa kata laluan?** Tetapan semula kata laluan melalui e-mel, dipaparkan apabila e-mel laman dihidupkan. Tetapan semula tidak pernah melangkau 2FA. Tanpa e-mel: `php artisan cms:reset-password anda@contoh.com`.
- **SEO:**
  - `/sitemap.xml` menyenaraikan halaman utama, halaman yang diterbitkan dan artikel blog.
  - `/robots.txt` menunjukkan enjin carian kepadanya.
  - Halaman membawa pautan kanonik.
- **Pembersihan mesej borang (PDPA):** di Tetapan > Keselamatan, Super Admin boleh memadam mesej Peti Borang yang lebih lama daripada 6, 12 atau 24 bulan. Lalainya Jangan padam, dan pesanan tidak pernah dipadam.
- **Sokongan Cloudflare / proksi:** tetapkan `TRUSTED_PROXIES=cloudflare` dalam `.env` supaya had log masuk melihat IP sebenar setiap pelawat.

#### Kelajuan & penyelenggaraan
- **Halaman lebih pantas:** tema dan add-on diimbas keselamatan sekali bagi setiap muatan halaman, bukan sehingga 21 kali, dan halaman utama hanya memuatkan apa yang dipaparkan.
- **Tiada menunggu amaran:** amaran e-mel dan Telegram dihantar selepas halaman menjawab, jadi pelawat tidak perlu menunggu.
- **Aliran kerja GitHub** berjalan dengan akses baca sahaja secara lalai.
