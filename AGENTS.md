# Mudah CMS — Agent & Contributor Guidelines

This repository contains **Mudah CMS**, a lightweight, crash-proof **Laravel 13 + SQLite** Content Management System designed for shared cPanel hosting (`public_html`), freelancers, and client websites.

## Core Architecture & Stack
- **Backend:** PHP 8.3+, Laravel 13, single-file SQLite (`database/database.sqlite`, zero MySQL required).
- **Frontend & Admin UI:** Pure HTML, CSS, and Vanilla JS — **no `npm` build step required** and no heavy third-party JS/PHP plugin bloat.
- **Deployment:** Single-folder `public_html` shared cPanel hosting via root `.htaccess` and `php artisan cms:package-cpanel` (automated via `.github/workflows/release-cpanel.yml`).
- **Localization:** Bilingual **English** (`lang/en/cms.php`, default) and **Bahasa Melayu** (`lang/ms/cms.php`). Keep both language files synchronized when adding UI copy.

## Non-Negotiable Security & Sandbox Invariants
1. **Zero-PHP Themes (`themes/<slug>/`):** Themes contain ONLY `theme.json`, `templates/*.html`, and static `assets/` (`css/`, `js/`, `images/`). Never allow `.php` files or `<?php` / `<?=` / `<%` tags inside user themes.
2. **Zero-PHP & Zero-JS Add-ons (`addons/<slug>/`):** Add-ons contain ONLY `addon.json`, `template.html`, and `style.css`. Both PHP and JavaScript are strictly blocked.
3. **Central Security Chokepoint:** Every theme/add-on upload, in-browser edit, and AI-generated theme bundle MUST pass `App\Support\ExtensionSecurityScanner` and `App\Support\SafeTemplateEngine::validateSyntax()` before writing to disk or activating.
4. **Crash-Proof Fallback:** Built-in `themes/starter` is the protected fallback theme and MUST NOT be deleted or overwritten by AI endpoints.
5. **Role-Based Access Control (RBAC):**
   - **Client / Editor:** Content, Media, Bio Links, Gallery, Products, Orders, Form Inbox, Visitor Stats, Design Tokens/Vibe Presets, and Add-on toggles/settings.
   - **Super Admin / Developer ONLY:** Website Concept (`site_mode`) switching, Theme Studio, AI Theme Studio & API Tokens, Draft Live Preview (`/?preview_theme=`), Add-on code/upload, Users, Content Blocks inspector, SQLite Backup, and Clear Cache.
6. **Secrets Hygiene:** BYOK AI API keys MUST be encrypted with Laravel `Crypt::encryptString()`. External AI Bearer tokens (`ai_api_tokens`) MUST store only SHA-256 hashes. Never track `.env`, `database/database.sqlite`, or `vendor/` in Git.

## Key Subsystems
- **6 Website Concepts (`App\Support\SiteMode`):** `business`, `landing`, `link-in-bio`, `gallery`, `ecommerce`, `blog`.
- **Dual Installer:** Web Setup Wizard (`/install`, auto-locks `404` once completed) and CLI `php artisan cms:install`.
- **AI Theme Connector:** `App\Support\Ai\AiThemeSpec`, `App\Support\Ai\AiThemeClient`, `App\Http\Controllers\Admin\AiThemeStudioController`, and `App\Http\Controllers\Api\AiThemeApiController` (REST + MCP JSON-RPC 2.0 at `/api/ai/v1/mcp`).
- **Modular Payments:** `App\Support\Payments\PaymentDriverInterface` & `PaymentManager` (WhatsApp Checkout + DuitNow QR / Bank Transfer built-in, ready for future gateway drivers).

## Verification & Attribution
- Run `php artisan test` before committing any change and ensure all PHPUnit tests pass.
- License: **Apache-2.0**. Keep copyright attribution (`Mudah CMS (DhiyaFaris)`) in `LICENSE` and `NOTICE`; use `Mudah CMS` in the web UI.
