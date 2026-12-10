# Contributing to Mudah CMS

Thank you for your interest in contributing to **Mudah CMS**!

## Core Principles

1. **Zero-Bloat:** Avoid adding heavy third-party PHP packages, JS frameworks, or external CDN dependencies. Keep both the Admin Panel and Starter Theme pure HTML/CSS/Vanilla JS.
2. **Zero-PHP Extension Sandbox:**
   - Themes (`themes/<slug>/`) must use declarative `templates/*.html`, `theme.json`, and `assets/` — never PHP.
   - Add-ons (`addons/<slug>/`) must be strictly **Zero-PHP and Zero-JS** (`addon.json`, `template.html`, `style.css`).
3. **Shared cPanel Friendly:** Never require SSH commands, MySQL, or symlinks (`storage:link`) for deployment.
4. **Localization Ready:** Put all user-facing UI strings inside `lang/en/cms.php` and `lang/ms/cms.php`.

## Local Setup & Running Tests

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan test
```

Make sure all PHPUnit tests pass (`php artisan test`) before opening a Pull Request.

## License

By contributing to Mudah CMS, you agree that your contributions will be licensed under the **Apache License 2.0** (see `LICENSE` and `NOTICE`).
