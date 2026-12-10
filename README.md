# Mudah CMS

**Mudah CMS** is a lightweight, crash-proof **Laravel + SQLite** Content Management System designed for client websites, freelancers, and shared cPanel hosting — with **Zero-PHP sandboxed Themes & Add-ons**, **Visual Click-to-Edit Inline Editing**, **Auto Version History**, and **Cookie-Free Privacy Analytics**.

Built to eliminate WordPress plugin bloat, MySQL configuration overhead, and server crashes caused by untrusted third-party PHP themes or plugins.

---

## Why Mudah CMS?

| Feature | Traditional CMS (e.g. WordPress) | Mudah CMS |
| :--- | :--- | :--- |
| **Themes & Plugins Execution** | Arbitrary PHP on server (`functions.php`, `.php` plugins) | **Zero-PHP Declarative Sandbox** — Themes use safe HTML (`templates/*.html`) + JSON + CSS; Add-ons are strictly **Zero-PHP & Zero-JS** |
| **Pre-Activation Security** | Activates code blindly | **Built-in Security & Syntax Scanner** rejects `.php`, `<?php`, `<script>` (in add-ons), Zip Slip, and invalid tags before install/save |
| **Crash Protection** | Fatal error = White Screen of Death | Add-ons render in fault-isolated boundaries; broken custom themes auto-fallback to `starter` |
| **Database & Hosting** | MySQL setup + SSH/plugins | **Single-file SQLite** (`database.sqlite`) + **Single-folder cPanel `public_html`** deployment via File Manager / ZIP |
| **Editing Experience** | Heavy page builders | **Hybrid Editing:** Accessible `/admin` panel (for all age groups) + **Click-to-Edit Visual Inline Editor** (`data-cms`) |
| **Mistake Recovery** | External backup plugins | **Auto Version History** (last 20 snapshots) with **1-Click Rollback** + **One-Click SQLite Backup Download** |
| **Contact Forms** | Heavy third-party form plugins | **Zero-PHP Declarative Forms** (`addon.json`) with CSRF, honeypot anti-spam, rate limiting & SQLite Form Inbox |
| **Analytics** | External trackers + cookie banners | **Built-in Cookie-Free Privacy Analytics** (daily counts in SQLite, zero IP storage, zero cookies) |

---

## Quick Start (Local Development)

Requires **PHP 8.3+** with `pdo_sqlite`, `gd`, `fileinfo`, `mbstring`, `xml`, and `zip`. No `npm` build step is required.

```bash
git clone https://github.com/dhiyafaris/MudahCMS.git
cd MudahCMS
composer run mudah:install
php artisan serve
```

### Default Demo Accounts
> **Important:** Change passwords or delete the demo Client account before deploying to production.

| Role | Email | Password |
| :--- | :--- | :--- |
| Super Admin / Developer | `admin@example.com` | `password` |
| Client / Editor | `client@example.com` | `password` |

- **Admin Panel:** `/admin`
- **Live Visual Inline Editing:** `/?edit=1` (while signed in)

---

## Role-Based Permissions

- **Client / Editor:** Manage News & Blog, Custom Pages, Media Library, Visual Inline Editing, Form Inbox, Visitor Stats, **Design & Colors (Visual Design Tokens)**, and **Toggle/Configure installed Add-ons** — without touching code or uploading ZIPs.
- **Super Admin / Developer:** Full control including **Theme Studio** (create/duplicate, upload `.zip`, safe HTML/CSS editor), **Add-on Code/Create/Upload**, Inline Content Blocks Inspector, Users & Roles, **One-Click SQLite Backup**, and **One-Click Clear Cache**.

---

## Building Safe Zero-PHP Themes

Create a new theme via **Admin Panel → Theme Studio (`/admin/themes`)**, upload a validated `.zip`, or run:

```bash
php artisan cms:make-theme client-acme --name="Acme Corp Theme"
```

Every theme lives in `themes/<slug>/` (`theme.json`, `templates/*.html`, `assets/`).

### Safe Template Tags (Zero PHP)
- `{{ site.title }}`, `{{ site.phone }}`, `{{ site.whatsapp_url }}` — auto-escaped site settings
- `{{ cms.text('home.hero_title', 'Default') }}` — inline-editable plain text
- `{{{ cms.richtext('home.about_body', '<p>Default</p>') }}}` — sanitized inline rich text
- `{{ cms.image('home.hero_image', 'images/hero-placeholder.svg') }}` — click-to-swap image
- `{{{ cms.attr('home.hero_title', 'text', 'Hero Title', 'home') }}}` — prints `data-cms` attributes ONLY when logged in
- `{{{ addon('contact-form') }}}` — renders an enabled Add-on safely
- `{{#if var}} ... {{else}} ... {{/if}}` & `{{#each latest_posts}} ... {{/each}}` — safe conditionals & loops

Declare `"tokens"` in `theme.json` so clients can customize brand colors, fonts, and card roundness visually in **Admin Panel → Design & Colors**.

---

## Building Safe Zero-PHP & Zero-JS Add-ons

Create an add-on via **Admin Panel → Add-ons**, upload a validated `.zip`, or run:

```bash
php artisan cms:make-addon promo-card --name="Promo Card" --slot=shortcode
```

Every add-on in `addons/<slug>/` contains ONLY `addon.json`, `template.html`, and `style.css` (PHP and JavaScript are strictly blocked). Embed shortcode add-ons inside any Post or Page using `[addon:slug]`.

### Included Starter Add-ons
- `announcement-bar` — Top notice banner (`body_start`)
- `whatsapp-float` — Floating WhatsApp button (`body_end`)
- `faq-accordion` — Pure HTML `<details>` accordion (`[addon:faq-accordion]`)
- `contact-form` — Declarative Zero-PHP contact form (`[addon:contact-form]`) saving straight to SQLite Form Inbox

---

## Shared cPanel Deployment (Single-Folder `public_html`, No SSH)

1. Generate a clean deployment ZIP locally:
   ```bash
   php artisan cms:package-cpanel
   ```
2. Upload the ZIP (`storage/app/cpanel-deploy-*.zip`) into your cPanel `public_html` directory via **File Manager** and click **Extract**.
3. Update `.env` inside `public_html` (`APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://yourdomain.com`).
4. Ensure `database/`, `storage/`, `bootstrap/cache/`, and `public/uploads/` are writable (`755`).
5. Root `.htaccess` automatically routes traffic to `public/` and returns **403 Forbidden** for `.env`, `database.sqlite`, `addons/`, `themes/`, `storage/`, and `vendor/`.

---

## Localization

Default UI language is **English** (`lang/en/cms.php`) with full **Bahasa Melayu** (`lang/ms/cms.php`) included — switch anytime under **Admin Panel → Site Settings**.

---

## License & Attribution

Copyright 2026 **Mudah CMS (DhiyaFaris)**.

Licensed under the **Apache License, Version 2.0** (see [LICENSE](LICENSE) and [NOTICE](NOTICE)). You are free to use, modify, and build commercial or client websites with Mudah CMS, provided you retain the original copyright & `NOTICE` attribution and state any modifications made.
