<?php

namespace App\Console\Commands;

use App\Models\AiApiToken;
use App\Models\User;
use App\Support\Cms;
use App\Support\Installer;
use App\Support\Security\PasswordPolicy;
use App\Support\SiteMode;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Interactive & Non-Interactive CLI Setup Installer for Mudah CMS.
 */
class InstallCmsCommand extends Command
{
    protected $signature = 'cms:install
        {--mode= : Website concept (business, landing, link-in-bio, gallery, ecommerce, blog)}
        {--locale= : Admin & site locale (en, ms)}
        {--title= : Website or business name}
        {--tagline= : Short website tagline}
        {--whatsapp= : WhatsApp number (e.g. 60123456789)}
        {--admin-name= : Super Admin display name}
        {--admin-email= : Super Admin email address}
        {--admin-password= : Super Admin password (min 8 chars)}
        {--no-demo : Skip loading sample starter content for the chosen mode}
        {--force : Re-run setup even if already installed}';

    protected $description = 'Install & configure Mudah CMS with your preferred Website Concept (business, landing, link-in-bio, gallery, ecommerce, blog)';

    public function handle(): int
    {
        $alreadyInstalled = SiteMode::isSetupCompleted();
        if ($alreadyInstalled && ! $this->option('force')) {
            $this->warn('Mudah CMS is already installed. Pass --force to reconfigure.');

            return self::FAILURE;
        }

        // Before anything is encrypted: give the site its own key (a fresh checkout has none,
        // and older release ZIPs shipped a shared one).
        if (! Installer::ensureAppKey() || (! $alreadyInstalled && ! Installer::replacePendingReleaseKey())) {
            $this->error('Could not save a security key to '.Installer::envPath().'. Make the file writable and try again.');

            return self::FAILURE;
        }
        if ($alreadyInstalled && Installer::hasPendingReleaseKey()) {
            $this->warn('This site still uses the shared release key. Run "php artisan cms:rotate-key" afterwards.');
        }

        $this->info('Running database migrations...');
        Artisan::call('migrate', ['--force' => true]);

        $locales = array_keys(config('cms.locales', ['en' => 'English', 'ms' => 'Bahasa Melayu']));
        $locale = (string) ($this->option('locale') ?: '');
        if (! in_array($locale, $locales, true)) {
            $locale = $this->input->isInteractive()
                ? (string) $this->choice('Select language / Pilih bahasa', $locales, 0)
                : 'en';
        }

        $modeKeys = SiteMode::keys();
        $mode = (string) ($this->option('mode') ?: '');
        if (! in_array($mode, $modeKeys, true)) {
            $mode = $this->input->isInteractive()
                ? (string) $this->choice('Select website concept / Pilih konsep web', $modeKeys, 0)
                : SiteMode::MODE_BUSINESS;
        }

        $isWizardPrompt = $this->input->isInteractive() && ! $this->option('title') && ! $this->option('mode');

        $title = (string) ($this->option('title') ?: ($this->input->isInteractive()
            ? $this->ask('Website / Business Name', 'My Mudah Website')
            : 'My Mudah Website'));

        $tagline = (string) ($this->option('tagline') ?? ($isWizardPrompt
            ? $this->ask('Short tagline (optional)', 'Fast, simple website powered by Mudah CMS.')
            : 'Fast, simple website powered by Mudah CMS.'));

        $whatsapp = (string) ($this->option('whatsapp') ?? ($isWizardPrompt
            ? $this->ask('WhatsApp number (optional, e.g. 60123456789)', '')
            : ''));

        $adminName = (string) ($this->option('admin-name') ?: ($this->input->isInteractive()
            ? $this->ask('Super Admin Name', 'Super Admin')
            : 'Super Admin'));

        $adminEmail = strtolower(trim((string) ($this->option('admin-email') ?: ($this->input->isInteractive()
            ? $this->ask('Super Admin Email')
            : ''))));

        if (! filter_var($adminEmail, FILTER_VALIDATE_EMAIL) || in_array($adminEmail, Installer::DEMO_EMAILS, true)) {
            $this->error('Enter a real Super Admin email with --admin-email (the demo addresses are not allowed).');

            return self::FAILURE;
        }

        $adminPassword = (string) ($this->option('admin-password') ?: ($this->input->isInteractive()
            ? $this->secret('Super Admin Password (min 8 chars)')
            : ''));

        if (PasswordPolicy::isWeak($adminPassword)) {
            $this->error('Choose a stronger Super Admin password with --admin-password: at least 8 characters with letters and numbers, not a common one.');

            return self::FAILURE;
        }

        $loadDemo = ! $this->option('no-demo');

        Cms::setSetting('site_locale', $locale, 'technical');
        Cms::setSetting('site_title', $title, 'general');
        Cms::setSetting('site_tagline', $tagline, 'general');
        Cms::setSetting('footer_text', '© '.$title, 'general');
        Cms::setSetting('whatsapp', $whatsapp, 'contact');
        // Running setup again keeps the contact email, except the example one from the sample data.
        $contact = $alreadyInstalled ? trim((string) Cms::setting('email', '')) : '';
        Installer::saveContactEmail($contact === 'hello@example.com' ? '' : $contact, $adminEmail);
        Cms::setSetting('default_meta_title', $title, 'seo');
        Cms::setSetting('default_meta_description', $tagline, 'seo');
        Cms::setSetting('shop_currency', 'RM', 'shop');
        Cms::setSetting('shop_enable_whatsapp', '1', 'shop');

        $admin = DB::transaction(function () use ($adminEmail, $adminName, $adminPassword): User {
            $admin = User::updateOrCreate(
                ['email' => $adminEmail],
                [
                    'name' => $adminName,
                    'password' => $adminPassword,
                    'role' => User::ROLE_SUPER_ADMIN,
                    'is_active' => true,
                ]
            );
            AiApiToken::revokeAllFor($admin);

            return $admin;
        });

        $removedDemo = Installer::removeDemoAccounts($admin->id);

        $result = SiteMode::apply($mode, switchTheme: true, seedDemoIfEmpty: $loadDemo);
        Cms::setSetting('setup_completed', '1', 'technical');
        Cms::flushMemoryCache();
        Installer::markInstalled();

        if ($removedDemo > 0) {
            $this->info("Removed {$removedDemo} demo account(s) that used the default password.");
        }

        $this->newLine();
        $this->info('Mudah CMS installation completed!');
        $this->table(
            ['Setting', 'Value'],
            [
                ['Website Concept', $result['mode']],
                ['Active Theme', $result['theme']],
                ['Language', $locale],
                ['Site Title', $title],
                ['Super Admin', $adminEmail],
                ['Admin Panel', url('/admin')],
            ]
        );

        return self::SUCCESS;
    }
}
