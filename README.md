# Mudah CMS

**Language / Bahasa:** **English** · [Bahasa Melayu](README.ms.md)

**Mudah CMS** is a lightweight, crash-proof **Laravel 13 + SQLite** Content Management System designed for client websites, freelancers, and shared cPanel hosting — powered by an **All-in-One Visual Section Page Builder**, **Zero-PHP Sandboxed Themes & Add-ons**, **BYOK / Copy-Paste / MCP AI Theme Studio**, **Email & Telegram Instant Alerts**, and **Built-in 2FA & Admin Security Hardening**.

Built as a simpler, lighter alternative to traditional PHP CMS platforms — keeping setup effortless, hosting affordable, and everyday editing stress-free.

---

## Why Mudah CMS?

> *Designed for teams and creators who want a fast, low-maintenance website — without heavy plugin stacks, complex database setup, or risky server-side theme code.*

| Feature | Typical Traditional CMS | Mudah CMS |
| :--- | :--- | :--- |
| **Editing Experience** | Heavy third-party page builders & bloated shortcodes | **All-in-One Visual Section Page Builder (`/admin/builder`)**: 23 modular sections (*Hero, Profile, Feature Cards, Pricing, Testimonials, Gallery + Lightbox, Products + Cart, Link-in-Bio, FAQ, Contact Form, Rich Text*), Desktop/Tablet/Mobile live preview, drag-to-reorder, Undo/Redo, Hide Header/Footer toggles, and Page/Section Link Picker |
| **Multi-Purpose Layouts** | Separate rigid themes for every website type | **1 Clean Universal Theme (`themes/starter`) + 6 One-Click Starter Blueprints** (*Business, Landing Page, Link-in-Bio, Gallery/Portfolio, Online Shop, Blog*) + **Active Website Modules** toggle |
| **Themes & Add-ons Sandbox** | Arbitrary PHP theme & plugin files on server | **Zero-PHP Declarative Sandbox** — Themes use safe HTML (`templates/*.html`) + JSON + CSS; Add-ons are strictly **Zero-PHP & Zero-JS** |
| **Pre-Activation Security** | Activates uploaded code without static checks | **Built-in Security & Syntax Scanner** rejects `.php`, `<?php`, `<script>` (in add-ons), Zip Slip, and invalid tags before install/save |
| **Admin Hardening & 2FA** | Requires multiple external security plugins | **Built-in 2FA** (local-SVG QR Authenticator App + Email/Telegram 6-Digit OTP + 8 Recovery Codes), **5-Attempt Brute-Force Lockout + Alerts**, **Custom Admin Login URL**, **Security Audit Log**, **HTTP Security Headers**, and **Log Out All Other Devices** |
| **Crash Protection** | Fatal PHP error = White Screen of Death | Add-ons render in fault-isolated boundaries; broken custom themes auto-fallback to `starter` |
| **Database & Hosting** | MySQL setup + SSH/external tools | **Single-file SQLite** (`database.sqlite`) + **Single-folder cPanel `public_html`** deployment via File Manager / ZIP (zero `npm`, zero terminal) |
| **Notifications** | Requires third-party SMTP plugins | **Built-in Email (cPanel Auto Mail or Custom SMTP) & Telegram Bot Alerts** for Contact Form & New Shop Orders (encrypted credentials + test buttons) |
| **Mistake Recovery & Upgrades** | External backup & migration plugins | **Auto Version History** (last 20 snapshots) with **1-Click Rollback** + **One-Click SQLite Backup** + **Zero-Terminal Upgrade ZIP & 1-Click Database Updates** |
| **Analytics & UI** | External trackers + cookie banners + emoji clutter | **Cookie-Free Privacy Analytics** (zero cookies, zero IP tracking) + crisp **Zero-Emoji Minimal SVG UI** |

---

## Built for Freelancers, Web Designers & Agencies (Dual Login)

Mudah CMS is built from day one for **freelance web designers, developers, and digital agencies** handing over websites to non-technical clients:

- **1. Super Admin / Developer Account:** Full technical control over Active Website Modules, Theme Studio, AI Theme Studio & API Tokens, Add-on code/ZIP uploads, Users, Notifications (Email/SMTP & Telegram Bot), Admin Security & Custom Login URL, Security Audit Log, SQLite Backups, **Run Database Updates**, and **Client Section Structure Lock**.
- **2. Client / Website Owner Account (`Editor`):** Gives your client a clean, uncluttered dashboard and Visual Page Builder to update text, paragraphs, images, news/blog posts, products, orders, gallery photos, bio links, colors, dual Google Fonts, social links, and contact inbox **without ever touching or accidentally breaking technical Super Admin settings**. When **Structure Lock** is enabled, clients can safely edit text & images without adding, deleting, or rearranging sections.
- **White-Label Friendly Client Panel:** Even the subtle Mudah CMS version footer only appears in the Super Admin dashboard — keeping your client's admin area clean and distraction-free.

---

## All-in-One Visual Page Builder & 6 Starter Blueprints

Instead of juggling multiple incompatible themes, Mudah CMS uses **one clean, highly customizable Universal Theme (`themes/starter`)** paired with the **All-in-One Visual Section Page Builder (`/admin/builder`)**:

- **23 Modular Sections:** Hero, Split Image + Text, Profile / Bio Header, Feature Cards, Icon Grid, Stats Counter, Pricing Table, Testimonials, FAQ Accordion, Call-to-Action Banner, Rich Text, Image Banner, Video Embed, Spacer/Divider, Bio Links List, Gallery Grid (with Lightbox), Shop Products Grid (with Cart Drawer & WhatsApp / DuitNow QR Checkout), Latest Blog Posts, Contact Form, and more.
- **6 One-Click Starter Blueprints:** Load a full ready-made page layout in 1 click (*Business, Landing Page, Link-in-Bio, Gallery/Portfolio, Online Shop, Blog*) — automatically enables the matching module without deleting existing data.
- **Per-Page Header & Footer Toggles:** Hide the website header and/or footer on any page directly inside the Visual Page Builder (ideal for Link-in-Bio and focused sales Landing Pages).
- **Quick Page & Section Link Picker:** Every button/link field includes a dropdown to pick existing pages, `/news`, or in-page `#section` anchors with subfolder-safe URLs.
- **Design & Colors:** 6 full Mood Presets, Dual Google Fonts Auto-Import (Heading + Body), customizable header/card/button styles, and page alignment.

---

## Admin Security Hardening & Two-Factor Authentication (2FA)

Built directly into Mudah CMS with **zero external Composer packages**:

- **Two-Factor Authentication (My Profile → 2FA):**
  - **Authenticator App (RFC 6238 TOTP):** Works with Google Authenticator, Authy, 1Password, and Apple Passwords. QR codes are generated **100% locally in pure-PHP SVG** (your TOTP secret is never sent to external QR APIs).
  - **6-Digit Email OTP & Telegram Bot OTP:** Optional passwordless-style 2FA codes valid for 5 minutes.
  - **8 Single-Use Recovery Codes:** Bcrypt-hashed & encrypted so users never get locked out if they lose their phone.
  - **Optional Mandatory 2FA:** Super Admins can require 2FA for all Admin & Editor accounts in **Site Settings → Admin Security**.
- **Brute-Force Protection & Instant Alerts:** 5 failed login attempts trigger a **15-minute lockout** and automatically notify the Super Admin via Email & Telegram.
- **Custom Admin Login URL:** Change `/admin` (and `/login`) to a private path (e.g. `/portal-studio`) so automated bots scanning `/admin` or `/login` receive `404`. Includes emergency reset via `.env` (`MUDAH_ADMIN_PATH=admin`) or `php artisan cms:reset-admin-path`.
- **Security Audit Log:** Rolling 200-entry audit log in **System & Backup** recording logins, lockouts, 2FA events, password changes, user management, theme uploads/activations, and security config changes.
- **HTTP Security Headers & Session Control:** Automatic `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy`, `HSTS` (on HTTPS), plus **Log Out All Other Devices** in My Profile.

---

## Instant Notifications (Email & Telegram Bot)

Configured by **Super Admin** under **Admin Panel → Site Settings → Notifications** for both **Contact Form Submissions** and **New Shop Orders**:

- **Email Notification:** Choose **cPanel Auto Mail** (zero SMTP config using server `sendmail`) or **Custom SMTP** (cPanel Webmail, Gmail App Password, Brevo, etc.) with encrypted password storage and a 1-click **Send Test Email** button.
- **Telegram Bot Alerts:** Free, real-time, zero-spam alerts straight to your phone via `@BotFather` (encrypted Bot Token + 1-click **Send Test Telegram**).
- **Crash-Proof Dispatch:** Notifications run safely inside non-blocking guards — visitor form submissions and shop orders are always saved to SQLite even if an external mail/Telegram server is unreachable.

---

## AI Theme Studio & Connector (Bring Your Own AI)

Because Mudah CMS themes are strictly **Zero-PHP** and validated by the built-in Security & Syntax Scanner, Super Admins can safely design custom themes with AI in **Admin Panel → AI Theme Studio (`/admin/ai-themes`)**:

1. **BYOK AI Theme Designer:** Connect **Google Gemini**, **OpenAI**, **Anthropic Claude**, **OpenRouter**, or any **OpenAI-compatible endpoint** (API keys stored encrypted in SQLite). Includes self-healing syntax retry, iterative refinement, **Draft Live Preview (`/?preview_theme=<slug>`)**, **1-Click Publish**, and automatic **Version History** snapshots.
2. **Free Copy-Paste AI Mode (Zero API Key):** Customize your **Theme Slug**, **Theme Author**, and **Design Request** live, copy the official Mudah CMS prompt (using the copy-paste-safe `=== FILE: ... ===` format with WCAG AA contrast rules), paste into ChatGPT / Gemini / Claude web, and import back with 1 click.
3. **External AI Agents (REST API + MCP JSON-RPC 2.0):** Issue revocable SHA-256 Bearer tokens so external AI tools (**Claude Desktop, Cursor, Windsurf, Custom GPT, Antigravity**) can call `GET /api/ai/v1/theme-spec`, `POST /api/ai/v1/themes`, `POST /api/ai/v1/themes/{slug}/publish`, or connect directly to `POST /api/ai/v1/mcp`.

---

## Quick Start (Local Development)

Requires **PHP 8.3+** with `pdo_sqlite`, `gd`, `fileinfo`, `mbstring`, `xml`, and `zip`. No `npm` build step is required.

```bash
git clone https://github.com/dhiyafaris/MudahCMS.git
cd MudahCMS
composer run mudah:install
php artisan serve
```

Or run the interactive **CLI Installer** to pick your Starter Blueprint, language, and custom Super Admin account:

```bash
php artisan cms:install --force
```

> On a fresh empty database, visiting `/` in your browser automatically opens the **Web Setup Wizard (`/install`)**, which permanently locks itself (`404`) once setup completes.

### Default Demo Accounts (when seeded via `composer run mudah:install`)
> **Important:** Change passwords or delete the demo Client account before deploying to production.

| Role | Email | Password |
| :--- | :--- | :--- |
| Super Admin / Developer | `admin@example.com` | `password` |
| Client / Editor | `client@example.com` | `password` |

- **Admin Panel:** `/admin` (customizable in **Site Settings → Admin Security**)
- **Visual Page Builder:** `/admin/builder`

---

## Building Safe Zero-PHP Themes & Zero-JS Add-ons

- **Create a Theme:** Use **Admin Panel → Theme Studio (`/admin/themes`)**, AI Theme Studio, upload a validated `.zip`, or run `php artisan cms:make-theme client-acme --name="Acme Corp Theme"`. Every theme in `themes/<slug>/` uses safe Handlebars-style tags (`{{ site.title }}`, `{{{ slot.content }}}`, `{{#if show_header}}...{{/if}}`, `{{#each items}}...{{/each}}`) and CSS Design Tokens (`--theme-bg`, `--theme-tint`, `--theme-text`, `--theme-accent`).
- **Create an Add-on:** Use **Admin Panel → Add-ons**, upload a validated `.zip`, or run `php artisan cms:make-addon promo-card --name="Promo Card" --slot=shortcode`. Add-ons in `addons/<slug>/` contain ONLY `addon.json`, `template.html`, and `style.css` (both PHP and JavaScript are strictly blocked). Built-in starter add-ons: `announcement-bar`, `whatsapp-float`, `faq-accordion`, and `contact-form`.

---

## Shared cPanel Deployment & Zero-Terminal Upgrades

Each **[GitHub Release](https://github.com/dhiyafaris/MudahCMS/releases)** ships two ready-to-upload cPanel ZIPs:
- **`mudah-cms-1.1.1.zip`** — **Fresh New Install** (includes production `vendor/`, clean `.env`, empty migrated `database.sqlite`, and root `.htaccess`).
- **`mudah-cms-1.1.1-upgrade.zip`** — **Upgrade Existing Site** (excludes `.env`, `database/database.sqlite`, and `public/uploads/` so your live data is never overwritten). After extracting, open **Admin → System & Backup** and click **Run Database Updates** + **Clear Cache**.

Need step-by-step screenshots & instructions? Read the full bilingual cPanel installation & upgrade guide:
- **English Guide:** [docs/CPANEL-INSTALL.md](docs/CPANEL-INSTALL.md#english-guide)
- **Panduan Bahasa Melayu:** [docs/CPANEL-INSTALL.md](docs/CPANEL-INSTALL.md#panduan-bahasa-melayu)

---

## Localization & Contributing

- **Bilingual UI:** Default **English** (`lang/en/cms.php`) with complete **Bahasa Melayu** (`lang/ms/cms.php`) included — switch anytime under **Admin Panel → Site Settings**.
- **Contributing:** We welcome pull requests for bug fixes, Zero-PHP Themes, Zero-PHP/Zero-JS Add-ons, payment drivers, and translations. See [CONTRIBUTING.md](CONTRIBUTING.md).

---

## License & Attribution

Copyright 2026 **Mudah CMS (DhiyaFaris)**.

Licensed under the **Apache License, Version 2.0** (see [LICENSE](LICENSE) and [NOTICE](NOTICE)). You are free to use, modify, and build commercial or client websites with Mudah CMS, provided you retain the original copyright & `NOTICE` attribution and state any modifications made.
