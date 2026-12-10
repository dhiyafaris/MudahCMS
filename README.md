# Mudah CMS

**Language / Bahasa:** **English** · [Bahasa Melayu](README.ms.md)

**Mudah CMS** is a lightweight, crash-proof **Laravel + SQLite** Content Management System designed for client websites, freelancers, and shared cPanel hosting — with **6 Built-in Website Concepts**, **Zero-PHP Sandboxed Themes & Add-ons**, **Visual Click-to-Edit Inline Editing**, **Auto Version History**, and **Cookie-Free Privacy Analytics**.

Built as a simpler, lighter alternative to traditional PHP CMS platforms — keeping setup effortless, hosting affordable, and everyday editing stress-free.

---

## Why Mudah CMS?

> *Designed for teams and creators who want a fast, low-maintenance website — without heavy plugin stacks, complex database setup, or risky server-side theme code.*

| Feature | Typical Traditional CMS | Mudah CMS |
| :--- | :--- | :--- |
| **Website Concepts** | Single blog/business layout requiring heavy templates | **6 Built-in Website Concepts** (Business, Landing Page, Link-in-Bio, Gallery, Basic E-Commerce, Blog) — switch anytime in Settings |
| **Themes & Plugins Execution** | Arbitrary PHP theme & plugin files on server | **Zero-PHP Declarative Sandbox** — Themes use safe HTML (`templates/*.html`) + JSON + CSS; Add-ons are strictly **Zero-PHP & Zero-JS** |
| **Pre-Activation Security** | Activates uploaded code without static checks | **Built-in Security & Syntax Scanner** rejects `.php`, `<?php`, `<script>` (in add-ons), Zip Slip, and invalid tags before install/save |
| **Crash Protection** | Fatal PHP error = White Screen of Death | Add-ons render in fault-isolated boundaries; broken custom themes auto-fallback to `starter` |
| **Database & Hosting** | MySQL setup + SSH/external tools | **Single-file SQLite** (`database.sqlite`) + **Single-folder cPanel `public_html`** deployment via File Manager / ZIP |
| **Editing Experience** | Heavy visual page builders | **All-in-One Visual Section Page Builder (`/admin/builder`)**: 23 modular sections (*Hero, Profile, Columns, Pricing, Gallery + Lightbox, Products + Cart, Link-in-Bio, FAQ, Contact Form, Rich Text*), Desktop/Tablet/Mobile preview, drag-to-reorder, Undo/Redo + **Google Fonts Auto-Import** & **6 Mood Presets** |
| **Mistake Recovery** | External backup plugins | **Auto Version History** (last 20 snapshots) with **1-Click Rollback** + **One-Click SQLite Backup Download** + **Zero-Terminal Upgrade ZIP & Database Updater** |
| **Contact Forms** | Heavy third-party form plugins | **Zero-PHP Declarative Forms** (`addon.json`) with CSRF, honeypot anti-spam, rate limiting & SQLite Form Inbox |
| **Analytics** | External trackers + cookie banners | **Built-in Cookie-Free Privacy Analytics** (daily counts in SQLite, zero IP storage, zero cookies) |

---

## Built for Freelancers, Web Designers & Agencies (Dual Login)

Mudah CMS is built from day one for **freelance web designers, developers, and digital agencies** handing over websites to non-technical clients:

- **1. Super Admin / Developer Account:** Keeps full technical control over Theme Studio, AI Theme Studio & API Tokens, Add-on code/ZIP uploads, Users, SQLite Backups, **Run Database Updates**, and **Client Section Structure Lock** (`Lock Page Section Structure for Client / Editor`).
- **2. Client / Website Owner Account (`Editor`):** Gives your client a clean, uncluttered dashboard and Visual Builder to update text, paragraphs, images, news/blog posts, products, gallery photos, bio links, colors, Google Fonts, social links, and contact inbox **without ever touching or accidentally breaking technical Super Admin settings**. When **Structure Lock** is enabled, clients can safely edit content & images without adding, deleting, or rearranging sections.
- **White-Label Friendly Client Panel:** Even the subtle Mudah CMS version footer only appears in the Super Admin dashboard — keeping your client's admin area clean and distraction-free.

---

## 6 Built-in Website Concepts (Site Modes)

Choose your website style during installation (**Web Setup Wizard `/install`** or **CLI `php artisan cms:install`**) and switch anytime from **Admin Panel → Site Settings** (Super Admin only). Existing SQLite data is preserved safely when switching concepts.

| Concept (`site_mode`) | Built-in Zero-PHP Theme | Ideal For |
| :--- | :--- | :--- |
| **Business Website** (`business`) | `themes/starter` | Company profiles, agencies, clinics, service businesses |
| **Landing Page** (`landing`) | `themes/landing` | Single-page sales campaigns, promos, product launches |
| **Link-in-Bio** (`link-in-bio`) | `themes/link-in-bio` | Creators, TikTok/IG sellers, freelancers (with click tracking) |
| **Gallery / Portfolio** (`gallery`) | `themes/gallery` | Photographers, designers, caterers, wedding/event planners (built-in Vanilla JS Lightbox) |
| **Basic E-Commerce** (`ecommerce`) | `themes/shop-basic` | Small online shops with cart drawer, WhatsApp checkout, DuitNow QR / Bank Transfer & Order Inbox |
| **Blog & Editorial** (`blog`) | `themes/blog` | Writers, magazines, guides, and content hubs with categories & search |

---

## Quick Start (Local Development)

Requires **PHP 8.3+** with `pdo_sqlite`, `gd`, `fileinfo`, `mbstring`, `xml`, and `zip`. No `npm` build step is required.

```bash
git clone https://github.com/dhiyafaris/MudahCMS.git
cd MudahCMS
composer run mudah:install
php artisan serve
```

Or run the interactive **CLI Installer** to pick your Website Concept, language, and custom admin account right away:

```bash
php artisan cms:install --force
```

> On a fresh empty database, visiting `/` in your browser automatically opens the **Web Setup Wizard (`/install`)**, which locks itself (`404`) once setup completes.

### Default Demo Accounts (when seeded via `composer run mudah:install`)
> **Important:** Change passwords or delete the demo Client account before deploying to production.

| Role | Email | Password |
| :--- | :--- | :--- |
| Super Admin / Developer | `admin@example.com` | `password` |
| Client / Editor | `client@example.com` | `password` |

- **Admin Panel:** `/admin`
- **Live Visual Inline Editing:** `/?edit=1` (while signed in)

---

## Role-Based Permissions

- **Client / Editor:** Manage News & Blog, Custom Pages, Bio Links, Gallery, Products & Orders, Media Library, Visual Inline Editing, Form Inbox, Visitor Stats, **Design & Colors (Visual Design Tokens & One-Click Vibe Presets)**, and **Toggle/Configure installed Add-ons** — without touching code or uploading ZIPs.
- **Super Admin / Developer:** Full control including **Website Concept Switcher**, **Theme Studio** (create/duplicate, upload `.zip`, safe HTML/CSS editor), **Add-on Code/Create/Upload**, Inline Content Blocks Inspector, Users & Roles, **One-Click SQLite Backup**, and **One-Click Clear Cache**.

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

Declare `"tokens"` and `"presets"` in `theme.json` so clients can customize brand colors, fonts, card roundness, and 1-click color moods in **Admin Panel → Design & Colors**.

---

## AI Theme Studio & Connector (Bring Your Own AI)

Because Mudah CMS themes are strictly **Zero-PHP** and validated by the built-in Security & Syntax Scanner, Super Admins can safely connect their own AI in **Admin Panel → AI Theme Studio (`/admin/ai-themes`)**:

1. **BYOK AI Theme Designer:** Connect **Google Gemini**, **OpenAI**, **Anthropic Claude**, **OpenRouter**, or any **OpenAI-compatible endpoint** (API keys stored encrypted in SQLite). Describe your design in English or Bahasa Melayu — includes automatic self-healing syntax retry, iterative refinement, **Draft Live Preview (`/?preview_theme=<slug>`)**, **1-Click Publish**, and automatic **Version History** snapshots before overwriting.
2. **Free Copy-Paste AI Mode (Zero API Key):** Copy the official Mudah CMS prompt into ChatGPT, Gemini, or Claude web, then paste the returned JSON bundle to validate, preview, and publish.
3. **External AI Agents (REST API + MCP JSON-RPC 2.0):** Issue revocable SHA-256 Bearer tokens so external AI tools (**Claude Desktop, Cursor, Windsurf, Custom GPT, Antigravity**) can call `GET /api/ai/v1/theme-spec`, `POST /api/ai/v1/themes`, `POST /api/ai/v1/themes/{slug}/publish`, or connect directly to `POST /api/ai/v1/mcp`.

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

## Shared cPanel Deployment (Single-Folder `public_html`, Zero Terminal)

1. Download the latest **`mudah-cms-x.y.z.zip`** (e.g. `mudah-cms-1.0.3.zip`) from **[GitHub Releases](https://github.com/dhiyafaris/MudahCMS/releases)** (or build locally with `php artisan cms:package-cpanel`).
2. In cPanel, set your domain's PHP version to **PHP 8.3+** with `pdo_sqlite`, `gd`, `fileinfo`, `mbstring`, `xml`, and `zip` enabled.
3. Upload the ZIP into `public_html` via **cPanel File Manager** and click **Extract**.
4. Open `https://yourdomain.com` in your browser — Mudah CMS automatically rotates a unique `APP_KEY` and launches the **Web Setup Wizard (`/install`)** to choose your Website Concept & Super Admin account.
5. Root `.htaccess` automatically routes traffic to `public/` and blocks direct web access (`403 Forbidden`) to `.env`, `database.sqlite`, `addons/`, `themes/`, `storage/`, and `vendor/`.

📖 **Need step-by-step instructions?** Read the full bilingual cPanel installation guide:
- **English Guide:** [docs/CPANEL-INSTALL.md](docs/CPANEL-INSTALL.md#english-guide)
- **Panduan Bahasa Melayu:** [docs/CPANEL-INSTALL.md](docs/CPANEL-INSTALL.md#panduan-bahasa-melayu)

---

## Localization

Default UI language is **English** (`lang/en/cms.php`) with full **Bahasa Melayu** (`lang/ms/cms.php`) included — switch anytime under **Admin Panel → Site Settings**.

---

## Contributing

We welcome contributions — including **bug fixes**, **Zero-PHP Themes**, **Zero-PHP/Zero-JS Add-ons**, **modular payment drivers**, and **translations**! Read the full bilingual contributor guide: [CONTRIBUTING.md](CONTRIBUTING.md).

---

## License & Attribution

Copyright 2026 **Mudah CMS (DhiyaFaris)**.

Licensed under the **Apache License, Version 2.0** (see [LICENSE](LICENSE) and [NOTICE](NOTICE)). You are free to use, modify, and build commercial or client websites with Mudah CMS, provided you retain the original copyright & `NOTICE` attribution and state any modifications made.
