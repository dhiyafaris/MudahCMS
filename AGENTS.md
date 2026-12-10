# Mudah CMS — Agent & Contributor Guidelines

This repository contains **Mudah CMS**, a lightweight, crash-proof **Laravel 13 + SQLite** Content Management System designed for shared cPanel hosting (`public_html`), freelancers, and client websites.

## Core Architecture & Stack
- **Backend:** PHP 8.3+, Laravel 13, single-file SQLite (`database/database.sqlite`, zero MySQL required).
- **Frontend & Admin UI:** Pure HTML, CSS, and Vanilla JS — **no `npm` build step required**, zero heavy third-party JS/PHP plugin bloat, and **zero emojis** (always use minimal stroke SVGs via `App\Support\Icons` / `cms_icon()`).
- **Deployment:** Single-folder `public_html` shared cPanel hosting via root `.htaccess` and `php artisan cms:package-cpanel` (Fresh + `--upgrade` ZIPs automated via `.github/workflows/release-cpanel.yml`).
- **Localization:** Bilingual **English** (`lang/en/cms.php`, default) and **Bahasa Melayu** (`lang/ms/cms.php`). Keep both language files synchronized (`EN_ONLY=0`, `MS_ONLY=0`) when adding UI copy.

## Non-Negotiable Security & Sandbox Invariants
1. **Zero-PHP Themes (`themes/<slug>/`):** Themes contain ONLY `theme.json`, `templates/*.html`, and static `assets/` (`css/`, `js/`, `images/`). Never allow `.php` files or `<?php` / `<?=` / `<%` tags inside user themes.
2. **Zero-PHP & Zero-JS Add-ons (`addons/<slug>/`):** Add-ons contain ONLY `addon.json`, `template.html`, and `style.css`. Both PHP and JavaScript are strictly blocked.
3. **Central Security Chokepoint:** Every theme/add-on upload, in-browser edit, and AI-generated theme bundle MUST pass `App\Support\ExtensionSecurityScanner` and `App\Support\SafeTemplateEngine::validateSyntax()` before writing to disk or activating.
4. **Crash-Proof Fallback:** Built-in `themes/starter` (Mudah Universal Theme) is the protected fallback theme and MUST NOT be deleted or overwritten by AI endpoints.
5. **Role-Based Access Control (RBAC):**
   - **Client / Editor:** Visual Page Builder (content/image edits; structure locked if enabled by Super Admin), Pages, Posts, Media, Bio Links, Gallery, Products, Orders, Form Inbox, Visitor Stats, Design Tokens/Mood Presets/Fonts, Add-on toggles/settings, own Profile & 2FA.
   - **Super Admin / Developer ONLY:** Active Website Modules, Client Structure Lock, Theme Studio, AI Theme Studio & API Tokens, Draft Live Preview (`/?preview_theme=`), Add-on code/upload, Users, Email/SMTP & Telegram Bot Notifications, Admin Security & Custom Login URL, Security Audit Log, SQLite Backup, Run Database Updates, and Clear Cache.
6. **Secrets Hygiene:** BYOK AI API keys, SMTP passwords, Telegram Bot Tokens, and 2FA TOTP secrets/recovery codes MUST be encrypted with Laravel `Crypt::encryptString()`. External AI Bearer tokens (`ai_api_tokens`) MUST store only SHA-256 hashes. Never leak TOTP secrets to external QR APIs (use local `App\Support\Security\QrCodeSvg`). Never track `.env`, `database/database.sqlite`, or `vendor/` in Git.

## Key Subsystems
- **All-in-One Visual Section Page Builder (`App\Support\PageBuilder\SectionRegistry`, `SectionRenderer`, `PageBuilderController`):** 1 universal theme (`themes/starter`) + 23 modular sections + 6 one-click Starter Blueprints + per-page `hide_header`/`hide_footer` toggles + Page/Section Link Picker + Active Website Modules (`shop`, `gallery`, `bio_links`, `blog`).
- **Dual Installer:** Web Setup Wizard (`/install`, auto-locks `404` once completed) and CLI `php artisan cms:install`.
- **AI Theme Connector:** `App\Support\Ai\AiThemeSpec` (supports both `=== FILE: ... ===` copy-paste format and JSON), `App\Support\Ai\AiThemeClient`, `App\Http\Controllers\Admin\AiThemeStudioController`, and `App\Http\Controllers\Api\AiThemeApiController` (REST + MCP JSON-RPC 2.0 at `/api/ai/v1/mcp`).
- **Notifications (`App\Support\NotificationService`):** Crash-proof Email (cPanel `sendmail` or Custom SMTP) & Telegram Bot alerts for Contact Form submissions, New Shop Orders, 2FA OTPs, and Brute-Force lockouts.
- **Security Hardening & 2FA (`App\Support\Security\TotpService`, `QrCodeSvg`, `SecurityService`, `App\Models\SecurityLog`, `SecurityHeaders`, `EnsureTwoFactorSetup`):** Pure-PHP RFC 6238 TOTP + local SVG QR, Email/Telegram 6-digit OTP, 8 one-time recovery codes, 5-attempt brute-force lockout, custom admin URL (`MUDAH_ADMIN_PATH` / `cms:reset-admin-path`), rolling Security Audit Log, HTTP security headers, and session revocation.
- **Modular Payments:** `App\Support\Payments\PaymentDriverInterface` & `PaymentManager` (WhatsApp Checkout + DuitNow QR / Bank Transfer built-in, ready for future gateway drivers).

## Verification & Attribution
- Run `php artisan test` before committing any change and ensure all PHPUnit tests pass.
- License: **Apache-2.0**. Keep copyright attribution (`Mudah CMS (DhiyaFaris)`) in `LICENSE` and `NOTICE`; use `Mudah CMS` in the web UI.
