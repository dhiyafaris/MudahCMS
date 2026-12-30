<p align="center">
  <img src=".github/banner.png" alt="Mudah CMS: one lightweight CMS for every website" width="620">
</p>

# Mudah CMS

**Language / Bahasa:** **English** · [Bahasa Melayu](README.ms.md)

**Mudah CMS** is a lightweight, crash-proof **Laravel 13 + SQLite** Content Management System for client websites, freelancers, and shared cPanel hosting — zero MySQL, zero `npm` build step, and zero emojis.

> *One lightweight CMS for every website — build visually, hand over safely to clients, and run effortlessly on shared cPanel hosting.*

Built as a simpler, lighter alternative to traditional PHP CMS platforms — keeping setup effortless, hosting affordable, and everyday editing stress-free.

---

## Highlights

- **All-in-One Visual Page Builder (`/admin/builder`):** 4 built-in themes, 23 modular sections, 6 One-Click Starter Blueprints (*Business, Landing Page, Link-in-Bio, Gallery/Portfolio, Online Shop, Blog*), per-page Hide Header/Footer toggles, and a complete pure-Vanilla WYSIWYG Editor for Pages & Articles.
- **4 Built-in Themes:** **Starter** (all-round), **Editorial** (newsletters, associations, news), **Storefront** (small shops, with an Order on WhatsApp button) and **Showcase** (photographers and portfolios). Each has its own colour sets, works with every module, and is read-only: duplicate one to make your own.
- **Design, Footer, Gallery & Custom Forms:** 6 Mood Presets, Dual Google Fonts Auto-Import, Complete Footer Customizer, Gallery Display Settings & Prev/Next Keyboard Lightbox, Custom Blog Name & URL Slug, Header Menu Controls, and visual Custom Form Fields Builder.
- **Zero-PHP Themes & Zero-JS Add-ons:** Strict pre-activation Security & Syntax Scanner blocks `.php`, `<?php`, `<script>` (in add-ons), and broken tags — with automatic `starter` fallback and 20-snapshot Version History rollback.
- **AI Studio (`/admin/ai-studio`):** 2-tab **AI Theme Studio** & **AI Add-on Studio** with shared encrypted BYOK API keys (Gemini, OpenAI, Claude, OpenRouter, custom endpoints), Free Copy-Paste AI Mode, and REST / MCP JSON-RPC 2.0 connector.
- **Built-in Security, 2FA & Alerts:** Pure-PHP RFC 6238 TOTP (local SVG QR), Email/Telegram 6-Digit OTP, 8 Recovery Codes, 5-attempt Brute-Force Lockout, Custom Admin URL, strict nonce-based Content Security Policy, Forgot Password by email, signed-in devices list, Security Audit Log, plus Email (cPanel Auto Mail / SMTP) & Telegram Bot notifications.
- **Shop, Orders & SEO:** WhatsApp Checkout and DuitNow QR / Bank Transfer, stock counts with low-stock alerts, a private order status page and email receipts for buyers, CSV export of Orders and Form Inbox, automatic `sitemap.xml` / `robots.txt`, and Open Graph share tags.
- **Single-File SQLite & cPanel Ready:** Zero-terminal ZIP deployment, 1-click SQLite Backup plus optional daily auto-backup (no cron), locked daily copies to your own Telegram or Dropbox, and safe Restore, a 30-day Trash for pages, articles and products, 1-click Database Updates, smaller WebP copies of uploads for phones, Cookie-Free Privacy Analytics, Bilingual UI (**English** & **Bahasa Melayu**), and Built-in 11-Chapter User Guide (`/admin/guide`).

## Built for Freelancers & Agencies (Dual Login)

- **Super Admin / Developer:** Full control over Modules, Theme Studio, AI Studio, Add-on code/placement, Users, Email/Telegram Alerts, 2FA/Security, Backups, **White-Label Client Brand Name**, and **Client Section Structure Lock**.
- **Client / Website Owner (`Editor`):** Clean, white-label workspace (displays your custom studio/agency brand name instead of Mudah CMS) to edit content, photos, blog posts, products, orders, gallery, colors, footer, and forms without ever breaking technical settings.

---

## Download & Quick Start

### Shared cPanel Hosting (Zero Terminal)
Download from **[GitHub Releases](https://github.com/dhiyafaris/MudahCMS/releases)**:
- **`mudah-cms-1.1.9.zip`** — **Fresh New Install** (`--no-dev`, ready to extract into `public_html` and launch `/install`).
- **`mudah-cms-1.1.9-upgrade.zip`** — **Upgrade Existing Site** (preserves `.env`, `database/database.sqlite`, and `public/uploads/`).

### Local Development (PHP 8.3+)
```bash
git clone https://github.com/dhiyafaris/MudahCMS.git
cd MudahCMS
composer run mudah:install
php artisan serve
```
*(Local demo login after `mudah:install`: Super Admin `admin@example.com` / `password`, Client `client@example.com` / `password`. These demo accounts are only created when `APP_ENV=local`, and `php artisan cms:install` removes them when it creates your real Super Admin.)*

---

## Documentation

- **User Guide & Tutorials (Wiki):** [step-by-step guide with screenshots](https://github.com/dhiyafaris/MudahCMS/wiki), from installing to building each type of site.
- **What's New (Changelog):** [CHANGELOG.md](CHANGELOG.md#english). Upgrading from v1.1.2 or older? Read [Upgrading to v1.1.3](docs/CPANEL-INSTALL.md#upgrading-to-v113-read-first) first.
- **Full Features, Comparison, AI Studio & Security Guide:** [docs/FEATURES.md](docs/FEATURES.md#english-guide)
- **cPanel Installation & Upgrade Guide (EN / BM):** [docs/CPANEL-INSTALL.md](docs/CPANEL-INSTALL.md#english-guide)
- **Contributing Themes, Add-ons & Code:** [CONTRIBUTING.md](CONTRIBUTING.md)

## License & Attribution

Copyright 2026 **Mudah CMS (DhiyaFaris)**. Licensed under the **Apache License, Version 2.0** ([LICENSE](LICENSE) · [NOTICE](NOTICE)).
