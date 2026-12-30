<?php

use App\Http\Controllers\AddonFormController;
use App\Http\Controllers\Admin\AddonStudioController;
use App\Http\Controllers\Admin\AiThemeStudioController;
use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\BioLinkController;
use App\Http\Controllers\Admin\ContentBlockController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DropboxController;
use App\Http\Controllers\Admin\ExtensionReplaceController;
use App\Http\Controllers\Admin\GalleryController;
use App\Http\Controllers\Admin\GuideController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\OffsiteBackupController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\PageBuilderController;
use App\Http\Controllers\Admin\PageController;
use App\Http\Controllers\Admin\PostController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\RevisionController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\SubmissionController;
use App\Http\Controllers\Admin\SystemController;
use App\Http\Controllers\Admin\ThemeStudioController;
use App\Http\Controllers\Admin\TrashController;
use App\Http\Controllers\Admin\TwoFactorController;
use App\Http\Controllers\Admin\UpdateController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\FrontController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\OrderStatusController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ShopCheckoutController;
use App\Http\Controllers\SitemapController;
use App\Support\Cms;
use App\Support\ExtensionSlug;
use App\Support\Security\SecurityService;
use App\Support\Trash;
use Illuminate\Support\Facades\Route;

$adminPrefix = SecurityService::resolveAdminPrefix();
$isCustomAdminPath = $adminPrefix !== SecurityService::DEFAULT_ADMIN_PREFIX;
$blogSlug = Cms::resolveBlogSlugForRoutes();

/*
|--------------------------------------------------------------------------
| First-Run Web Setup Wizard (Auto-locked 404 after installation completes)
|--------------------------------------------------------------------------
*/
Route::get('/install', [InstallController::class, 'show'])->name('install.show');
Route::post('/install', [InstallController::class, 'store'])->middleware('throttle:10,1,install')->name('install.store');

/*
|--------------------------------------------------------------------------
| Public Frontend Routes (Zero-PHP Sandboxed Theme Engine)
|--------------------------------------------------------------------------
*/
Route::get('/', [FrontController::class, 'home'])->name('home');
Route::get('/sitemap.xml', [SitemapController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [SitemapController::class, 'robots'])->name('robots');
Route::get('/'.$blogSlug, [FrontController::class, 'posts'])->name('news.index');
Route::get('/'.$blogSlug.'/{slug}', [FrontController::class, 'showPost'])->name('news.show');
Route::get('/go/{bioLink}', [FrontController::class, 'goBioLink'])->name('bio.go');

// Declarative Zero-PHP Form Submissions (CSRF + Honeypot + Rate-Limited)
Route::post('/cms-forms/{slug}', [AddonFormController::class, 'submit'])
    ->where('slug', ExtensionSlug::PATTERN)
    ->middleware(['throttle:10,1,forms', 'guest.input:128'])
    ->name('cms.forms.submit');

// A fresh form token for pages left open longer than the session (cart, Page Builder)
Route::get('/cms-session/token', fn () => response()->json(['token' => csrf_token()])->header('Cache-Control', 'no-store'))
    ->middleware('throttle:30,1,session-token')
    ->name('cms.session.token');

// Basic E-Commerce Checkout API (CSRF + Rate-Limited + Server-Side Pricing)
Route::post('/cms-shop/checkout', [ShopCheckoutController::class, 'checkout'])
    ->middleware(['throttle:shop-checkout', 'guest.input:64'])
    ->name('cms.shop.checkout');
Route::get('/order/{number}/{token}', [OrderStatusController::class, 'show'])
    ->where(['number' => 'ORD-[0-9]{8}-[A-Z0-9]{4}', 'token' => '[A-Za-z0-9]{40}'])
    ->middleware('throttle:30,1,order-status')
    ->name('shop.order-status');

/*
|--------------------------------------------------------------------------
| Authentication & 2FA Challenge Routes
| (Automatically move under /<custom-admin-path>/login when Custom Admin URL is active)
|--------------------------------------------------------------------------
*/
$authLoginPath = $isCustomAdminPath ? '/'.$adminPrefix.'/login' : '/login';
$auth2faPath = $isCustomAdminPath ? '/'.$adminPrefix.'/2fa' : '/2fa';

Route::middleware(['guest', 'guest.input:16,text'])->group(function () use ($authLoginPath, $auth2faPath) {
    Route::get($authLoginPath, [AuthController::class, 'showLogin'])->name('login');
    Route::post($authLoginPath, [AuthController::class, 'login'])->middleware('throttle:30,1,login')->name('login.attempt');
    Route::get($auth2faPath, [AuthController::class, 'showTwoFactorChallenge'])->name('2fa.challenge');
    Route::post($auth2faPath, [AuthController::class, 'verifyTwoFactorChallenge'])->middleware('throttle:30,1,2fa')->name('2fa.verify');
    Route::post($auth2faPath.'/resend', [AuthController::class, 'resendTwoFactorOtp'])->middleware('throttle:10,1,2fa-resend')->name('2fa.resend');

    // Forgot password (only when site email is on; otherwise 404 and the CLI command cms:reset-password)
    Route::get($authLoginPath.'/forgot', [PasswordResetController::class, 'showRequest'])->name('password.request');
    Route::post($authLoginPath.'/forgot', [PasswordResetController::class, 'sendLink'])->middleware('throttle:5,1,reset-link')->name('password.email');
    Route::get($authLoginPath.'/reset/{token}', [PasswordResetController::class, 'showReset'])->name('password.reset');
    Route::post($authLoginPath.'/reset', [PasswordResetController::class, 'reset'])->middleware('throttle:5,1,reset-password')->name('password.update');
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

/*
|--------------------------------------------------------------------------
| Admin Panel (Default: /admin — Customizable by Super Admin)
|--------------------------------------------------------------------------
*/
Route::prefix($adminPrefix)
    ->name('admin.')
    ->middleware(['auth', 'active', '2fa.setup'])
    ->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('guide', [GuideController::class, 'index'])->name('guide.index');

        // Trash for pages, articles and products (before their own routes, which would take "trash" as an id)
        foreach (array_keys(Trash::TYPES) as $type) {
            Route::get($type.'/trash', [TrashController::class, 'index'])->defaults('type', $type)->name($type.'.trash');
            Route::patch($type.'/trash/{id}', [TrashController::class, 'putBack'])->whereNumber('id')->defaults('type', $type)->name($type.'.trash.put-back');
            Route::delete($type.'/trash/{id}', [TrashController::class, 'destroy'])->whereNumber('id')->defaults('type', $type)->middleware('role:super_admin')->name($type.'.trash.destroy');
        }

        // News & Blog
        Route::put('posts/blog-settings', [PostController::class, 'updateBlogSettings'])
            ->middleware('role:super_admin')
            ->name('posts.blog-settings');
        Route::resource('posts', PostController::class)->except(['show']);
        Route::patch('posts/{post}/toggle-status', [PostController::class, 'toggleStatus'])->name('posts.toggle-status');

        // All-in-One Visual Section Page Builder (Client/Editor & Super Admin)
        Route::get('builder', [PageBuilderController::class, 'home'])->name('builder.home');
        Route::post('builder/create-page', [PageBuilderController::class, 'createPage'])->name('builder.create-page');
        Route::get('builder/{page}', [PageBuilderController::class, 'edit'])->name('builder.edit');
        Route::post('builder/{page}/preview', [PageBuilderController::class, 'preview'])->name('builder.preview');
        Route::put('builder/{page}', [PageBuilderController::class, 'save'])->name('builder.save');
        Route::post('builder/{page}/blueprint', [PageBuilderController::class, 'applyBlueprint'])->name('builder.blueprint');

        // Custom Pages & Website Menu Controls
        Route::put('pages/menu-settings', [PageController::class, 'updateMenuSettings'])->name('pages.menu-settings');
        Route::patch('pages/{page}/toggle-nav', [PageController::class, 'toggleNav'])->name('pages.toggle-nav');
        Route::resource('pages', PageController::class)->except(['show']);

        // Link-in-Bio Manager
        Route::get('bio-links', [BioLinkController::class, 'index'])->name('bio-links.index');
        Route::post('bio-links', [BioLinkController::class, 'store'])->name('bio-links.store');
        Route::put('bio-links/{bioLink}', [BioLinkController::class, 'update'])->name('bio-links.update');
        Route::patch('bio-links/{bioLink}/toggle', [BioLinkController::class, 'toggle'])->name('bio-links.toggle');
        Route::delete('bio-links/{bioLink}', [BioLinkController::class, 'destroy'])->name('bio-links.destroy');

        // Gallery / Portfolio Manager
        Route::get('gallery', [GalleryController::class, 'index'])->name('gallery.index');
        Route::put('gallery/settings', [GalleryController::class, 'updateSettings'])->name('gallery.settings');
        Route::post('gallery', [GalleryController::class, 'store'])->name('gallery.store');
        Route::put('gallery/{galleryItem}', [GalleryController::class, 'update'])->name('gallery.update');
        Route::delete('gallery/{galleryItem}', [GalleryController::class, 'destroy'])->name('gallery.destroy');

        // Basic E-Commerce Products & Orders
        Route::resource('products', ProductController::class)->except(['show']);
        Route::patch('products/{product}/toggle', [ProductController::class, 'toggle'])->name('products.toggle');

        Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('orders/export', [OrderController::class, 'export'])->middleware('throttle:10,1,orders-export')->name('orders.export');
        Route::patch('orders/{order}/status', [OrderController::class, 'updateStatus'])->name('orders.update-status');
        Route::delete('orders/{order}', [OrderController::class, 'destroy'])->name('orders.destroy');

        // Media Library
        Route::get('media', [MediaController::class, 'index'])->name('media.index');
        Route::post('media', [MediaController::class, 'store'])->name('media.store');
        Route::patch('media/{medium}', [MediaController::class, 'update'])->name('media.update');
        Route::delete('media', [MediaController::class, 'destroySelected'])->name('media.destroy-selected');
        Route::delete('media/{medium}', [MediaController::class, 'destroy'])->name('media.destroy');
        Route::get('media-json', [MediaController::class, 'listJson'])->name('media.json');
        Route::post('media-upload-json', [MediaController::class, 'uploadJson'])->name('media.upload-json');

        // Visual Design Token Customizer & Vibe Presets (Client/Editor & Super Admin)
        Route::get('design', [ThemeStudioController::class, 'customize'])->name('design.customize');
        Route::put('design', [ThemeStudioController::class, 'updateTokens'])->name('design.update');
        Route::post('design/preset', [ThemeStudioController::class, 'applyPreset'])->name('design.preset');
        Route::post('design/reset', [ThemeStudioController::class, 'resetTokens'])->name('design.reset');

        // Add-ons Toggle & Safe Settings (Client/Editor & Super Admin)
        Route::get('addons', [AddonStudioController::class, 'index'])->name('addons.index');
        Route::post('addons/{slug}/toggle', [AddonStudioController::class, 'toggle'])->where('slug', ExtensionSlug::PATTERN)->name('addons.toggle');
        Route::get('addons/{slug}/settings', [AddonStudioController::class, 'settings'])->where('slug', ExtensionSlug::PATTERN)->name('addons.settings');
        Route::put('addons/{slug}/settings', [AddonStudioController::class, 'updateSettings'])->where('slug', ExtensionSlug::PATTERN)->name('addons.settings.update');

        // Form Inbox & Cookie-Free Privacy Analytics (Client/Editor & Super Admin)
        Route::get('submissions', [SubmissionController::class, 'index'])->name('submissions.index');
        Route::get('submissions/export', [SubmissionController::class, 'export'])->middleware('throttle:10,1,submissions-export')->name('submissions.export');
        Route::patch('submissions/{submission}/toggle-read', [SubmissionController::class, 'toggleRead'])->name('submissions.toggle-read');
        Route::delete('submissions/{submission}', [SubmissionController::class, 'destroy'])->name('submissions.destroy');

        Route::get('analytics', [AnalyticsController::class, 'index'])->name('analytics.index');

        // Auto Version History & 1-Click Rollback
        Route::get('revisions', [RevisionController::class, 'index'])->name('revisions.index');
        Route::post('revisions/{revision}/restore', [RevisionController::class, 'restore'])->name('revisions.restore');

        // Site Settings
        Route::get('settings', [SettingController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [SettingController::class, 'update'])->name('settings.update');

        // Own Profile & Personal 2FA / Active Sessions
        Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::post('profile/logout-other-devices', [ProfileController::class, 'logoutOtherDevices'])->name('profile.logout-other-devices');
        Route::delete('profile/sessions/{session}', [ProfileController::class, 'endSession'])->where('session', '[A-Za-z0-9]{1,128}')->name('profile.sessions.destroy');

        Route::post('profile/2fa/totp/start', [TwoFactorController::class, 'startTotp'])->name('2fa.totp.start');
        Route::post('profile/2fa/totp/confirm', [TwoFactorController::class, 'confirmTotp'])->name('2fa.totp.confirm');
        Route::post('profile/2fa/otp/start', [TwoFactorController::class, 'startOtp'])->name('2fa.otp.start');
        Route::post('profile/2fa/otp/confirm', [TwoFactorController::class, 'confirmOtp'])->name('2fa.otp.confirm');
        Route::post('profile/2fa/recovery/regenerate', [TwoFactorController::class, 'regenerateRecoveryCodes'])->name('2fa.recovery.regenerate');
        Route::post('profile/2fa/disable', [TwoFactorController::class, 'disable'])->name('2fa.disable');
        Route::post('profile/2fa/cancel', [TwoFactorController::class, 'cancelSetup'])->name('2fa.cancel');

        // Super Admin / Developer ONLY (Code, ZIP Uploads, AI Theme Studio, Theme Studio, Users, System)
        Route::middleware('role:super_admin')->group(function () {
            // AI Studio (Tab 1: AI Theme Studio + Tab 2: AI Add-on Studio)
            Route::get('ai-studio', [AiThemeStudioController::class, 'index'])->name('ai-themes.index');
            Route::put('ai-studio/provider', [AiThemeStudioController::class, 'saveProvider'])->name('ai-themes.provider');
            Route::post('ai-studio/models', [AiThemeStudioController::class, 'models'])->middleware('throttle:20,1,ai-models')->name('ai-themes.models');
            Route::post('ai-studio/generate', [AiThemeStudioController::class, 'generate'])->name('ai-themes.generate');
            Route::post('ai-studio/import-json', [AiThemeStudioController::class, 'importJson'])->name('ai-themes.import-json');
            Route::post('ai-studio/addons/generate', [AiThemeStudioController::class, 'generateAddon'])->name('ai-addons.generate');
            Route::post('ai-studio/addons/import', [AiThemeStudioController::class, 'importAddon'])->name('ai-addons.import');
            Route::post('ai-studio/tokens', [AiThemeStudioController::class, 'createToken'])->name('ai-themes.tokens.create');
            Route::delete('ai-studio/tokens/{token}', [AiThemeStudioController::class, 'revokeToken'])->name('ai-themes.tokens.revoke');
            Route::get('ai-themes', fn () => redirect()->route('admin.ai-themes.index', request()->query()));

            // Theme Studio (Zero-PHP Blueprints)
            Route::get('themes', [ThemeStudioController::class, 'index'])->name('themes.index');
            Route::post('themes/{slug}/activate', [ThemeStudioController::class, 'activate'])->where('slug', ExtensionSlug::PATTERN)->name('themes.activate');
            Route::post('themes/duplicate', [ThemeStudioController::class, 'duplicate'])->name('themes.duplicate');
            Route::post('themes/upload', [ThemeStudioController::class, 'uploadZip'])->name('themes.upload');
            Route::get('themes/{slug}/editor', [ThemeStudioController::class, 'editor'])->where('slug', ExtensionSlug::PATTERN)->name('themes.editor');
            Route::put('themes/{slug}/editor', [ThemeStudioController::class, 'saveFile'])->where('slug', ExtensionSlug::PATTERN)->name('themes.editor.save');
            Route::delete('themes/{slug}', [ThemeStudioController::class, 'destroy'])->where('slug', ExtensionSlug::PATTERN)->name('themes.destroy');

            // Add-on Studio Code/Create/Upload/Delete
            Route::post('addons/create', [AddonStudioController::class, 'store'])->name('addons.store');
            Route::post('addons/upload', [AddonStudioController::class, 'uploadZip'])->name('addons.upload');
            Route::get('addons/{slug}/editor', [AddonStudioController::class, 'editor'])->where('slug', ExtensionSlug::PATTERN)->name('addons.editor');
            Route::put('addons/{slug}/editor', [AddonStudioController::class, 'saveFile'])->where('slug', ExtensionSlug::PATTERN)->name('addons.editor.save');
            Route::delete('addons/{slug}', [AddonStudioController::class, 'destroy'])->where('slug', ExtensionSlug::PATTERN)->name('addons.destroy');

            // Re-uploading an installed theme/add-on: confirm, cancel, or put the previous version back.
            Route::post('extensions/{kind}/replace', [ExtensionReplaceController::class, 'confirm'])->whereIn('kind', ['theme', 'addon'])->name('extensions.replace.confirm');
            Route::post('extensions/{kind}/replace/cancel', [ExtensionReplaceController::class, 'cancel'])->whereIn('kind', ['theme', 'addon'])->name('extensions.replace.cancel');
            Route::post('extensions/{kind}/{slug}/restore', [ExtensionReplaceController::class, 'restore'])->whereIn('kind', ['theme', 'addon'])->where('slug', ExtensionSlug::PATTERN)->name('extensions.restore');

            // Analytics Admin Controls
            Route::post('analytics/toggle', [AnalyticsController::class, 'toggle'])->name('analytics.toggle');
            Route::post('analytics/reset', [AnalyticsController::class, 'reset'])->name('analytics.reset');

            Route::get('blocks', [ContentBlockController::class, 'index'])->name('blocks.index');
            Route::put('blocks/{block}', [ContentBlockController::class, 'update'])->name('blocks.update');
            Route::delete('blocks/{block}', [ContentBlockController::class, 'destroy'])->name('blocks.destroy');

            Route::resource('users', UserController::class)->except(['show']);
            Route::post('users/{user}/reset-2fa', [UserController::class, 'resetTwoFactor'])->middleware('throttle:5,1,user-2fa')->name('users.reset-2fa');

            Route::get('system', [SystemController::class, 'index'])->name('system.index');
            Route::post('system/backup', [SystemController::class, 'backupDatabase'])->middleware('throttle:5,1,backup')->name('system.backup');
            Route::post('system/backups', [SystemController::class, 'saveBackup'])->middleware('throttle:5,1,backup-save')->name('system.backups.save');
            Route::post('system/backups/auto', [SystemController::class, 'toggleAutoBackup'])->name('system.backups.auto');
            Route::post('system/backups/restore', [SystemController::class, 'restoreBackup'])->middleware('throttle:3,1,backup-restore')->name('system.backups.restore');
            Route::post('system/offsite/code', [OffsiteBackupController::class, 'code'])->middleware('throttle:10,1,offsite-code')->name('system.offsite.code');
            Route::post('system/offsite/{place}/on', [OffsiteBackupController::class, 'turnOn'])->middleware('throttle:5,1,offsite-on')->name('system.offsite.on');
            Route::post('system/offsite/{place}/off', [OffsiteBackupController::class, 'turnOff'])->name('system.offsite.off');
            Route::post('system/offsite/{place}/send', [OffsiteBackupController::class, 'send'])->middleware('throttle:5,1,offsite-send')->name('system.offsite.send');
            Route::get('system/dropbox', [DropboxController::class, 'connectForm'])->name('system.dropbox.connect');
            Route::post('system/dropbox', [DropboxController::class, 'connect'])->middleware('throttle:10,1,dropbox-connect')->name('system.dropbox.connect.save');
            Route::post('system/dropbox/disconnect', [DropboxController::class, 'disconnect'])->name('system.dropbox.disconnect');
            Route::get('system/dropbox/copies', [DropboxController::class, 'copies'])->middleware('throttle:20,1,dropbox-copies')->name('system.dropbox.copies');
            Route::post('system/dropbox/fetch', [DropboxController::class, 'fetch'])->middleware('throttle:10,1,dropbox-fetch')->name('system.dropbox.fetch');
            Route::post('system/dropbox/photos', [DropboxController::class, 'fetchPhotos'])->middleware('throttle:60,1,dropbox-photos')->name('system.dropbox.photos');
            Route::post('system/images', [SystemController::class, 'createImageCopies'])->middleware('throttle:10,1,images')->name('system.images');
            Route::delete('system/backups/{backup}', [SystemController::class, 'deleteSavedBackup'])->where('backup', '[^/]{1,200}')->name('system.backups.delete');
            Route::post('system/clear-cache', [SystemController::class, 'clearCache'])->name('system.clear-cache');
            Route::post('system/migrate', [SystemController::class, 'runMigrations'])->name('system.migrate');
            Route::post('system/update/check', [UpdateController::class, 'check'])->middleware('throttle:6,1,update-check')->name('system.update.check');
            Route::post('system/update/full-backup', [UpdateController::class, 'fullBackup'])->middleware('throttle:5,1,update-backup')->name('system.update.full-backup');
            Route::post('system/update/start', [UpdateController::class, 'start'])->middleware('throttle:5,1,update-start')->name('system.update.start');
            Route::post('system/update/step', [UpdateController::class, 'step'])->middleware('throttle:240,1,update-step')->name('system.update.step');
            Route::post('system/update/undo', [UpdateController::class, 'undo'])->middleware('throttle:3,1,update-undo')->name('system.update.undo');
            Route::post('system/security-logs/clear', [SystemController::class, 'clearSecurityLogs'])->name('system.security-logs.clear');

            // Notification Test Endpoints (Super Admin ONLY)
            Route::post('settings/test-email', [SettingController::class, 'testEmail'])->name('settings.test-email');
            Route::post('settings/telegram/connect', [SettingController::class, 'connectTelegram'])->middleware('throttle:10,1,telegram-connect')->name('settings.telegram.connect');
            Route::post('settings/telegram/check', [SettingController::class, 'checkTelegram'])->middleware('throttle:40,1,telegram-check')->name('settings.telegram.check');
            Route::post('settings/test-telegram', [SettingController::class, 'testTelegram'])->name('settings.test-telegram');
        });
    });

/*
|--------------------------------------------------------------------------
| Custom Pages & Dynamic Blog Post Fallback Routes (Must remain last)
|--------------------------------------------------------------------------
*/
Route::get('/{prefix}/{slug}', [FrontController::class, 'showDynamicPost'])
    ->where(['prefix' => '[a-z0-9-]+', 'slug' => '[a-z0-9-]+']);

Route::get('/{slug}', [FrontController::class, 'showPage'])
    ->where('slug', '[a-z0-9-]+')
    ->name('pages.show');
