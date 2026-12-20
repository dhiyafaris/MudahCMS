# Changelog / Log Perubahan

Jump to language / Pilih bahasa:
- [English](#english)
- [Bahasa Melayu](#bahasa-melayu)

Older releases: see [GitHub Releases](https://github.com/dhiyafaris/MudahCMS/releases).

---

<a id="english"></a>
## English

### Unreleased — Theme Check

- **Theme check:** Theme Studio now warns when a theme's blog list, article or page template will come out empty for visitors: a homepage-only list such as `other_blog_posts` on the blog page, `slot.content` outside `layout.html`, or a page that never shows `posts`, `post.body` or `page.body`. The warnings show for every installed theme on the Themes page, in the code editor, in AI Studio, and in the AI connector's reply. Nothing is blocked.
- **AI Studio guide:** the instructions given to the AI now list the names each page template receives, so AI-made themes use `{{#each posts}}` on the blog page and `{{{ post.body }}}` / `{{{ page.body }}}` on article and page templates.

### v1.1.5 — Safer Theme & Add-on Re-uploads

- **Confirm before replacing:** uploading a ZIP for a theme or add-on that is already installed no longer replaces it straight away. Theme Studio / Add-ons shows the installed and uploaded versions side by side, with a clear warning when the upload is older, and waits for **Replace** or **Cancel**.
- **Previous version kept:** replacing keeps the old version, and a **Restore vX** button puts it back in one click (themes also refresh their public files). Deleting a theme or add-on removes its kept copy.
- Replacements and restores are recorded in the security log.
- **Full backup any time:** System & Backup now always offers **Download full backup**, and says whether this hosting is ready for one-click updates (or why not), even when no update is out yet.
- **Fix: `/public` in addresses on sites in a subfolder.** An address ending in `/` (like `example.com/web/admin/`) could redirect to `.../web/public/admin` on some hosts, and the logo then failed to load there. The redirect now happens before the site is routed into `/public`, and images saved at either address load at both.
- **Fix: Undo after a one-click update** now also clears the cached page templates, so the admin never shows text codes from the version that was undone.
- **Fix: image previews in the admin** (pages, posts, products, gallery, logo, DuitNow QR) now load on sites in a subfolder.

### v1.1.4 — One-Click Updates

- **One-click updates:** System & Backup now shows when a new version is out (it checks GitHub twice a day) and can install it with one click. Before the Update button unlocks, you must download a **full backup**: the database, uploaded files, your themes and add-ons, and `.env`.
- **Safe by design:** the upgrade ZIP is installed only when its signature matches the release build. It is unpacked into a side folder first, visitors see an "Updating" page for about a minute, and the site checks the new version starts. If anything fails, the old files and database are put back automatically.
- **Undo last update:** goes back to the previous version, files and database, until the next update.
- If one-click is not possible on a host (no PHP zip extension, folders not writable, or the site cannot reach itself), the page says why and links the manual upgrade steps, which still work as before.
- The first update to v1.1.4 is done by hand (upload the upgrade ZIP); every update after that can be one click.

### v1.1.3 — Security, Reliability & Owner Tools

A large security and bug-fix release, plus tools for accounts, the shop, search engines and backups. **Every site should upgrade.** Before you upgrade, read [Upgrading to v1.1.3](docs/CPANEL-INSTALL.md#upgrading-to-v113-read-first): a few things now behave differently.

#### Security fixes
- **Templates:** fixed a stored cross-site scripting (XSS) hole where post, page or builder content could be run as template code. Templates can now read only public site settings.
- **Themes & add-ons:** theme and add-on names and file paths are checked everywhere, so they can no longer reach files outside their own folder.
- **Theme & add-on ZIPs:** banned files (such as `.php`) are refused from the ZIP's file list, before anything is unpacked, so they never touch the server's disk and can't set off the host's malware scanner. The Studio editor now also refuses names like `shell.php.css`.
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
- **Password reset & devices:**
  - Reset emails link to your site address (`APP_URL` in `.env`), never to an address taken from the visitor's request.
  - A password reset also lifts the sign-in lock on that account.
  - Signing out one device also ends its "remember me" cookie, and a restore ends all of them.
- **Restore:** a backup made with a different security key (before `cms:rotate-key`, or on another site) is refused, because it would lock 2FA users out. `cms:rotate-key` saves a fresh backup straight away. The database swap never leaves a half-written file.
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
- **Upgrade ZIP:** now also updates `public/uploads/.htaccess`, so upgraded sites get the images-only uploads rule. Your uploaded files are not touched.

#### Shop & forms
- Fixed a crash when changing an order's status in the admin.
- **Stock counts:**
  - A placed order reduces the stock count, and two buyers can't both get the last item.
  - Cancelling an order puts the items back.
  - Deleting an open order puts the items back. Reopening a cancelled order takes them again and marks low stock.
  - Orders placed before v1.1.3 never change stock counts.
  - Buyers checking out at the same moment no longer see an error.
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
- **Order status page for buyers:** after checkout the buyer gets a private link showing their items, total, order and payment status and, while unpaid, how to pay. It never shows their name, phone or address, and stops working after 90 days.
- **Email receipts:** when site email is on, the cart asks for an optional email and sends the buyer a receipt with that link.
- **Low-stock alerts:** set "Low stock at" in Site Settings > E-Commerce & Checkout (default 3). A product that drops to that count is marked Low Stock and you get one alert.
- **Export CSV** for Orders and the Form Inbox (Excel-safe; every export is logged).

#### New
- **Accounts:**
  - A Super Admin can reset another user's 2FA from Users > Edit (for a lost phone). It needs your password and signs that user out everywhere.
  - My Account lists your signed-in devices, and you can sign out any one of them.
- **AI tokens** can be limited to chosen theme slugs.
- **Backups & restore (System & Backup):** "Save backup now", an optional daily automatic backup (no cron needed, last 7 kept), and restore from a saved backup or an uploaded `.sqlite` file. A safety copy is always saved before a restore.
- **Forgot password?** Password reset by email, shown when site email is on. A reset never skips 2FA. Without email: `php artisan cms:reset-password you@example.com`.
- **SEO:**
  - `/sitemap.xml` lists the home page, published pages and blog posts.
  - `/robots.txt` points search engines to it.
  - Pages carry a canonical link plus Open Graph / Twitter share tags, so links shared on WhatsApp, Facebook and X show a title, description and image.
  - Published posts carry Article data for Google.
- **Form message clean-up (PDPA):** in Site Settings > Admin Security, a Super Admin can delete Form Inbox messages older than 6, 12 or 24 months. The default is Never, and orders are never deleted.
- **Cloudflare / proxy support:** set `TRUSTED_PROXIES=cloudflare` in `.env` so login limits see each visitor's real IP.

#### Speed & housekeeping
- **Faster pages:** themes and add-ons are security-scanned once per page load instead of up to 21 times, and the home page loads only what it shows.
- **No waiting on alerts:** email and Telegram alerts are sent after the page responds, so visitors never wait on them.
- **Smaller images on phones:** uploads get WebP copies (480, 960 and 1600 px) that browsers pick automatically. System & Backup has a button to create them for older images.
- **Accessibility:**
  - Uploads no longer use the file name as alt text. The Media Library marks images without alt text, and pages use the alt text you write there.
  - The cart and gallery viewer keep keyboard focus inside, close with Escape and return focus when closed.
- **GitHub workflows** run with read-only access by default.
- **Fixes found before release:**
  - Emails are saved in lowercase, so accounts saved with capital letters can sign in and reset their password.
  - Sites in a subfolder get correct share images, image sizes and alt text.
  - Very large images are skipped for smaller copies when the server is short of memory, instead of failing.
  - Theme and add-on names from ZIPs, AI Studio and the AI API always come out valid, so the theme can be opened and deleted again. The AI API keeps underscores in names, and a token limited to some themes lists only those.
  - AI Studio can refine the built-in theme again.

---

<a id="bahasa-melayu"></a>
## Bahasa Melayu

### Belum Dikeluarkan — Semakan Tema

- **Semakan tema:** Theme Studio kini memberi amaran apabila templat senarai blog, artikel atau halaman sesuatu tema akan kosong bagi pelawat: senarai khas halaman utama seperti `other_blog_posts` di halaman blog, `slot.content` di luar `layout.html`, atau halaman yang tidak pernah memaparkan `posts`, `post.body` atau `page.body`. Amaran dipaparkan untuk setiap tema yang dipasang di halaman Tema, dalam penyunting kod, dalam AI Studio, dan dalam jawapan penyambung AI. Tiada apa yang disekat.
- **Panduan AI Studio:** arahan kepada AI kini menyenaraikan nama yang diterima oleh setiap templat halaman, supaya tema buatan AI menggunakan `{{#each posts}}` di halaman blog dan `{{{ post.body }}}` / `{{{ page.body }}}` pada templat artikel dan halaman.

### v1.1.5 — Muat Naik Semula Tema & Add-on Lebih Selamat

- **Sahkan sebelum menggantikan:** memuat naik ZIP bagi tema atau add-on yang sudah dipasang tidak lagi menggantikannya serta-merta. Studio Tema / Add-on menunjukkan versi yang dipasang dan yang dimuat naik, dengan amaran jelas jika muat naik itu versi lebih lama, dan menunggu **Ganti** atau **Batal**.
- **Versi sebelumnya disimpan:** penggantian menyimpan versi lama, dan butang **Pulihkan vX** mengembalikannya dengan satu klik (tema turut menyegarkan fail awamnya). Memadam tema atau add-on turut membuang salinan simpanannya.
- Penggantian dan pemulihan direkodkan dalam log keselamatan.
- **Sandaran penuh pada bila-bila masa:** Sistem & Sandaran kini sentiasa menawarkan **Muat turun sandaran penuh**, dan memberitahu sama ada hosting ini sedia untuk kemas kini satu klik (atau sebabnya), walaupun belum ada kemas kini.
- **Pembaikan: `/public` dalam alamat bagi laman dalam subfolder.** Alamat yang berakhir dengan `/` (seperti `contoh.com/web/admin/`) boleh dialihkan ke `.../web/public/admin` pada sesetengah hos, dan logo gagal dimuatkan di situ. Pengalihan kini berlaku sebelum laman dihalakan ke `/public`, dan imej yang disimpan di mana-mana alamat dimuatkan di kedua-duanya.
- **Pembaikan: Batal selepas kemas kini satu klik** kini turut mengosongkan templat halaman yang disimpan, supaya admin tidak memaparkan kod teks daripada versi yang dibatalkan.
- **Pembaikan: pratonton imej dalam admin** (halaman, artikel, produk, galeri, logo, QR DuitNow) kini dimuatkan pada laman dalam subfolder.

### v1.1.4 — Kemas Kini Satu Klik

- **Kemas kini satu klik:** Sistem & Sandaran kini memaklumkan apabila versi baharu keluar (semakan ke GitHub dua kali sehari) dan boleh memasangnya dengan satu klik. Sebelum butang Kemas Kini dibuka, anda perlu memuat turun **sandaran penuh**: pangkalan data, fail yang dimuat naik, tema dan add-on anda, serta `.env`.
- **Selamat dari awal:** ZIP naik taraf hanya dipasang jika tandatangannya sepadan dengan binaan keluaran. Ia dibuka ke folder sampingan dahulu, pelawat melihat halaman "Sedang dikemas kini" selama kira-kira seminit, dan laman menyemak versi baharu bermula. Jika ada yang gagal, fail lama dan pangkalan data dipulihkan secara automatik.
- **Batalkan kemas kini terakhir:** kembali ke versi sebelumnya, fail dan pangkalan data, sehingga kemas kini seterusnya.
- Jika kemas kini satu klik tidak boleh dibuat di sesebuah hosting (tiada sambungan PHP zip, folder tidak boleh ditulis, atau laman tidak dapat menghubungi dirinya), halaman menerangkan sebabnya dan memautkan langkah naik taraf manual, yang masih berfungsi seperti biasa.
- Kemas kini pertama ke v1.1.4 dibuat secara manual (muat naik ZIP naik taraf); selepas itu, setiap kemas kini boleh dibuat dengan satu klik.

### v1.1.3 — Keselamatan, Kebolehpercayaan & Alat Pemilik

Keluaran besar untuk keselamatan dan pembaikan pepijat, serta alat untuk akaun, kedai, enjin carian dan sandaran. **Semua laman patut naik taraf.** Sebelum naik taraf, baca [Naik Taraf ke v1.1.3](docs/CPANEL-INSTALL.md#naik-taraf-ke-v113-baca-dahulu): beberapa perkara kini berfungsi secara berbeza.

#### Pembaikan keselamatan
- **Templat:** menutup lubang XSS tersimpan di mana kandungan artikel, halaman atau pembina boleh dijalankan sebagai kod templat. Templat kini hanya boleh membaca tetapan awam laman.
- **Tema & add-on:** nama dan laluan fail tema serta add-on disemak di semua tempat, jadi tidak lagi boleh mencapai fail di luar folder sendiri.
- **ZIP tema & add-on:** fail terlarang (seperti `.php`) ditolak daripada senarai fail ZIP, sebelum apa-apa diekstrak, jadi ia tidak pernah menyentuh cakera pelayan dan tidak mencetuskan pengimbas malware hosting. Editor Studio kini juga menolak nama seperti `shell.php.css`.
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
- **Set semula kata laluan & peranti:**
  - E-mel set semula memaut ke alamat laman anda (`APP_URL` dalam `.env`), tidak pernah ke alamat yang diambil daripada permintaan pelawat.
  - Set semula kata laluan turut membuka kunci log masuk akaun itu.
  - Log keluar satu peranti turut menamatkan kuki "ingat saya"nya, dan pemulihan sandaran menamatkan semuanya.
- **Pemulihan:** sandaran yang dibuat dengan kunci keselamatan berbeza (sebelum `cms:rotate-key`, atau di laman lain) ditolak kerana ia akan mengunci keluar pengguna 2FA. `cms:rotate-key` terus menyimpan sandaran baharu. Pertukaran pangkalan data tidak pernah meninggalkan fail separuh ditulis.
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
- **ZIP naik taraf:** kini turut mengemas kini `public/uploads/.htaccess`, jadi laman yang dinaik taraf mendapat peraturan folder muat naik (imej sahaja). Fail yang anda muat naik tidak disentuh.

#### Kedai & borang
- Membaiki ralat semasa menukar status pesanan di admin.
- **Kiraan stok:**
  - Pesanan yang dibuat mengurangkan kiraan stok, dan dua pembeli tidak boleh sama-sama mendapat item terakhir.
  - Membatalkan pesanan mengembalikan item ke stok.
  - Memadam pesanan yang masih dibuka mengembalikan item ke stok. Membuka semula pesanan yang dibatalkan mengambilnya semula dan menandakan stok rendah.
  - Pesanan yang dibuat sebelum v1.1.3 tidak pernah mengubah kiraan stok.
  - Pembeli yang membuat pembayaran pada saat yang sama tidak lagi melihat ralat.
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
- **Halaman status pesanan untuk pembeli:** selepas checkout, pembeli mendapat pautan peribadi yang menunjukkan item, jumlah, status pesanan dan bayaran, serta cara membayar selagi belum dibayar. Ia tidak pernah memaparkan nama, telefon atau alamat mereka, dan tamat selepas 90 hari.
- **Resit e-mel:** apabila e-mel laman dihidupkan, bakul meminta e-mel (pilihan) dan menghantar resit kepada pembeli bersama pautan tersebut.
- **Amaran stok rendah:** tetapkan "Stok rendah pada" di Tetapan Laman > E-Commerce & Checkout (lalai 3). Produk yang jatuh ke jumlah itu ditanda Stok Rendah dan anda menerima satu amaran.
- **Eksport CSV** untuk Pesanan dan Peti Borang (selamat untuk Excel; setiap eksport direkodkan).

#### Baharu
- **Akaun:**
  - Super Admin boleh menetapkan semula 2FA pengguna lain di Pengguna > Sunting (untuk telefon hilang). Ia memerlukan kata laluan anda dan melog keluar pengguna itu daripada semua peranti.
  - Akaun Saya menyenaraikan peranti yang sedang log masuk, dan anda boleh log keluar mana-mana satu.
- **Token AI** boleh dihadkan kepada slug tema yang dipilih.
- **Sandaran & pemulihan (Sistem & Sandaran):** "Simpan sandaran sekarang", sandaran automatik harian (pilihan, tanpa cron, 7 terakhir disimpan), dan pemulihan daripada sandaran tersimpan atau fail `.sqlite` yang dimuat naik. Salinan keselamatan sentiasa disimpan sebelum pemulihan.
- **Lupa kata laluan?** Tetapan semula kata laluan melalui e-mel, dipaparkan apabila e-mel laman dihidupkan. Tetapan semula tidak pernah melangkau 2FA. Tanpa e-mel: `php artisan cms:reset-password anda@contoh.com`.
- **SEO:**
  - `/sitemap.xml` menyenaraikan halaman utama, halaman yang diterbitkan dan artikel blog.
  - `/robots.txt` menunjukkan enjin carian kepadanya.
  - Halaman membawa pautan kanonik serta tag perkongsian Open Graph / Twitter, jadi pautan yang dikongsi di WhatsApp, Facebook dan X memaparkan tajuk, penerangan dan gambar.
  - Artikel yang diterbitkan membawa data Article untuk Google.
- **Pembersihan mesej borang (PDPA):** di Tetapan Laman > Keselamatan Admin, Super Admin boleh memadam mesej Peti Borang yang lebih lama daripada 6, 12 atau 24 bulan. Lalainya Jangan padam, dan pesanan tidak pernah dipadam.
- **Sokongan Cloudflare / proksi:** tetapkan `TRUSTED_PROXIES=cloudflare` dalam `.env` supaya had log masuk melihat IP sebenar setiap pelawat.

#### Kelajuan & penyelenggaraan
- **Halaman lebih pantas:** tema dan add-on diimbas keselamatan sekali bagi setiap muatan halaman, bukan sehingga 21 kali, dan halaman utama hanya memuatkan apa yang dipaparkan.
- **Tiada menunggu amaran:** amaran e-mel dan Telegram dihantar selepas halaman menjawab, jadi pelawat tidak perlu menunggu.
- **Gambar lebih kecil di telefon:** muat naik mendapat salinan WebP (480, 960 dan 1600 px) yang dipilih oleh pelayar secara automatik. Sistem & Sandaran mempunyai butang untuk menciptanya bagi gambar lama.
- **Kebolehcapaian:**
  - Muat naik tidak lagi menggunakan nama fail sebagai teks alt. Pustaka Media menanda gambar tanpa teks alt, dan halaman menggunakan teks alt yang anda tulis di situ.
  - Bakul dan paparan galeri mengekalkan fokus papan kekunci di dalamnya, ditutup dengan Escape dan memulangkan fokus apabila ditutup.
- **Aliran kerja GitHub** berjalan dengan akses baca sahaja secara lalai.
- **Pembaikan yang ditemui sebelum keluaran:**
  - E-mel disimpan dalam huruf kecil, jadi akaun yang disimpan dengan huruf besar boleh log masuk dan set semula kata laluan.
  - Laman dalam subfolder mendapat imej kongsi, saiz imej dan teks alt yang betul.
  - Imej yang sangat besar dilangkau untuk salinan lebih kecil apabila memori pelayan tidak mencukupi, bukannya gagal.
  - Nama tema dan add-on daripada ZIP, AI Studio dan API AI sentiasa sah, jadi tema boleh dibuka dan dipadam semula. API AI mengekalkan garis bawah dalam nama, dan token yang dihadkan kepada tema tertentu hanya menyenaraikan tema itu.
  - AI Studio boleh memperhalusi tema terbina dalam semula.
