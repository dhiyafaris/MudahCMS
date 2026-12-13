<?php

namespace App\Support;

use App\Models\FormSubmission;
use App\Models\Order;
use App\Support\Security\SecretScrubber;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Testing\Fakes\MailFake;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Super Admin Email (cPanel Auto Mail / Custom SMTP) & Telegram Bot Notifications
 * for Contact Form submissions and New Shop Orders.
 *
 * All secrets (SMTP password, Telegram Bot Token) are stored encrypted via Laravel Crypt.
 * Dispatching alerts on public submissions is always non-blocking and crash-proof.
 */
class NotificationService
{
    public const EMAIL_MODE_OFF = 'off';
    public const EMAIL_MODE_CPANEL = 'cpanel';
    public const EMAIL_MODE_SMTP = 'smtp';

    /**
     * Safe configuration summary for the Super Admin Settings UI (never exposes raw secrets).
     *
     * @return array<string, mixed>
     */
    public static function configSummary(): array
    {
        return [
            'notify_on_contact' => Cms::setting('notify_on_contact', '1') !== '0',
            'notify_on_order' => Cms::setting('notify_on_order', '1') !== '0',

            'email_mode' => (string) Cms::setting('notify_email_mode', self::EMAIL_MODE_OFF),
            'email_to' => (string) Cms::setting('notify_email_to', ''),
            'email_from' => (string) Cms::setting('notify_email_from', ''),
            'email_from_name' => (string) Cms::setting('notify_email_from_name', ''),
            'smtp_host' => (string) Cms::setting('notify_smtp_host', ''),
            'smtp_port' => (string) Cms::setting('notify_smtp_port', '465'),
            'smtp_encryption' => (string) Cms::setting('notify_smtp_encryption', 'ssl'),
            'smtp_username' => (string) Cms::setting('notify_smtp_username', ''),
            'has_smtp_password' => Cms::setting('notify_smtp_password_enc', '') !== '',

            'telegram_enabled' => Cms::setting('notify_telegram_enabled', '0') === '1',
            'telegram_chat_id' => (string) Cms::setting('notify_telegram_chat_id', ''),
            'has_telegram_token' => Cms::setting('notify_telegram_token_enc', '') !== '',
        ];
    }

    /**
     * Persist Super Admin notification settings, encrypting sensitive credentials.
     *
     * @param  array<string, mixed>  $input
     */
    public static function saveConfig(array $input): void
    {
        $mode = (string) ($input['notify_email_mode'] ?? self::EMAIL_MODE_OFF);
        if (! in_array($mode, [self::EMAIL_MODE_OFF, self::EMAIL_MODE_CPANEL, self::EMAIL_MODE_SMTP], true)) {
            $mode = self::EMAIL_MODE_OFF;
        }

        $enc = strtolower(trim((string) ($input['notify_smtp_encryption'] ?? 'ssl')));
        if (! in_array($enc, ['ssl', 'tls', 'none', ''], true)) {
            $enc = 'ssl';
        }
        if ($enc === 'none') {
            $enc = '';
        }

        $port = (int) ($input['notify_smtp_port'] ?? 465);
        if ($port < 1 || $port > 65535) {
            $port = $enc === 'tls' ? 587 : 465;
        }

        Cms::setSetting('notify_on_contact', ! empty($input['notify_on_contact']) ? '1' : '0', 'notifications');
        Cms::setSetting('notify_on_order', ! empty($input['notify_on_order']) ? '1' : '0', 'notifications');

        Cms::setSetting('notify_email_mode', $mode, 'notifications');
        Cms::setSetting('notify_email_to', trim((string) ($input['notify_email_to'] ?? '')), 'notifications');
        Cms::setSetting('notify_email_from', trim((string) ($input['notify_email_from'] ?? '')), 'notifications');
        Cms::setSetting('notify_email_from_name', trim((string) ($input['notify_email_from_name'] ?? '')), 'notifications');
        Cms::setSetting('notify_smtp_host', trim((string) ($input['notify_smtp_host'] ?? '')), 'notifications');
        Cms::setSetting('notify_smtp_port', (string) $port, 'notifications');
        Cms::setSetting('notify_smtp_encryption', $enc, 'notifications');
        Cms::setSetting('notify_smtp_username', trim((string) ($input['notify_smtp_username'] ?? '')), 'notifications');

        if (! empty($input['notify_clear_smtp_password'])) {
            Cms::setSetting('notify_smtp_password_enc', '', 'notifications');
        } elseif (isset($input['notify_smtp_password']) && trim((string) $input['notify_smtp_password']) !== '') {
            Cms::setSetting(
                'notify_smtp_password_enc',
                Crypt::encryptString(trim((string) $input['notify_smtp_password'])),
                'notifications'
            );
        }

        Cms::setSetting('notify_telegram_enabled', ! empty($input['notify_telegram_enabled']) ? '1' : '0', 'notifications');
        Cms::setSetting('notify_telegram_chat_id', trim((string) ($input['notify_telegram_chat_id'] ?? '')), 'notifications');

        if (! empty($input['notify_clear_telegram_token'])) {
            Cms::setSetting('notify_telegram_token_enc', '', 'notifications');
        } elseif (isset($input['notify_telegram_token']) && trim((string) $input['notify_telegram_token']) !== '') {
            Cms::setSetting(
                'notify_telegram_token_enc',
                Crypt::encryptString(trim((string) $input['notify_telegram_token'])),
                'notifications'
            );
        }
    }

    public static function decryptedSmtpPassword(): string
    {
        return self::decryptSetting('notify_smtp_password_enc');
    }

    public static function decryptedTelegramToken(): string
    {
        return self::decryptSetting('notify_telegram_token_enc');
    }

    /**
     * Send crash-proof Email & Telegram alerts when a visitor submits a contact form.
     */
    public static function notifyFormSubmission(FormSubmission $submission): void
    {
        $cfg = self::configSummary();
        if (! $cfg['notify_on_contact']) {
            return;
        }

        $siteTitle = (string) Cms::setting('site_title', 'Mudah CMS');
        $formTitle = (string) ($submission->form_title ?: 'Contact Form');
        $subject = "[{$siteTitle}] New {$formTitle} Message";

        $lines = [
            "New message received on {$siteTitle}",
            "Form: {$formTitle}",
            '----------------------------------------',
        ];

        $replyTo = null;
        foreach ((array) $submission->data as $label => $value) {
            $cleanVal = trim((string) $value);
            if ($cleanVal === '') {
                continue;
            }
            $lines[] = "{$label}: {$cleanVal}";
            if ($replyTo === null && filter_var($cleanVal, FILTER_VALIDATE_EMAIL)) {
                $replyTo = $cleanVal;
            }
        }

        $lines[] = '----------------------------------------';
        if (! empty($submission->page_url)) {
            $lines[] = 'Page: '.$submission->page_url;
        }
        $lines[] = 'Admin Inbox: '.route('admin.submissions.index');

        $body = implode("\n", $lines);

        self::dispatchSafe($subject, $body, $replyTo);
    }

    /**
     * Send crash-proof Email & Telegram alerts when a customer places a new shop order.
     */
    public static function notifyNewOrder(Order $order): void
    {
        $cfg = self::configSummary();
        if (! $cfg['notify_on_order']) {
            return;
        }

        $siteTitle = (string) Cms::setting('site_title', 'Mudah CMS');
        $currency = (string) Cms::setting('shop_currency', 'RM');
        $totalFormatted = $order->formattedTotal($currency);
        $subject = "[{$siteTitle}] New Order {$order->order_number} ({$totalFormatted})";

        $lines = [
            "New order received on {$siteTitle}",
            "Order #: {$order->order_number}",
            "Total: {$totalFormatted}",
            'Payment Method: '.strtoupper(str_replace('_', ' ', (string) $order->payment_method)),
            '----------------------------------------',
            "Customer: {$order->customer_name}",
            "Phone: {$order->customer_phone}",
        ];

        if (! empty($order->customer_email)) {
            $lines[] = "Email: {$order->customer_email}";
        }
        if (! empty($order->customer_address)) {
            $lines[] = "Address: {$order->customer_address}";
        }
        if (! empty($order->notes)) {
            $lines[] = "Notes: {$order->notes}";
        }

        $lines[] = '----------------------------------------';
        $lines[] = 'Items:';
        foreach ((array) $order->items_json as $item) {
            $qty = (int) ($item['qty'] ?? 1);
            $name = (string) ($item['name'] ?? 'Item');
            $sub = number_format(((int) ($item['subtotal_sen'] ?? 0)) / 100, 2);
            $lines[] = "- {$qty}x {$name} ({$currency} {$sub})";
        }
        $lines[] = '----------------------------------------';
        $lines[] = 'Manage Orders: '.route('admin.orders.index');

        $body = implode("\n", $lines);
        $replyTo = filter_var((string) $order->customer_email, FILTER_VALIDATE_EMAIL)
            ? (string) $order->customer_email
            : null;

        self::dispatchSafe($subject, $body, $replyTo);
    }

    /**
     * Email the buyer a receipt with their status link, after the response. Only when site
     * email is on and the buyer gave an email address; failures are logged, never shown.
     */
    public static function sendOrderReceipt(Order $order, ?string $statusUrl): void
    {
        $email = (string) $order->customer_email;
        if (! self::emailEnabled() || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $siteTitle = (string) Cms::setting('site_title', 'Mudah CMS');
        $currency = (string) Cms::setting('shop_currency', 'RM');
        $lines = [
            __('cms.shop.receipt_intro', ['name' => $order->customer_name, 'site' => $siteTitle]),
            '',
            __('cms.shop.receipt_order', ['number' => $order->order_number]),
        ];
        foreach ((array) $order->items_json as $item) {
            $sub = number_format(((int) ($item['subtotal_sen'] ?? 0)) / 100, 2);
            $lines[] = '- '.(int) ($item['qty'] ?? 1).'x '.(string) ($item['name'] ?? '').' ('.$currency.' '.$sub.')';
        }
        $lines[] = __('cms.shop.receipt_total', ['total' => $order->formattedTotal($currency)]);
        if ($statusUrl !== null) {
            $lines[] = '';
            $lines[] = __('cms.shop.receipt_status_link', ['days' => Order::STATUS_LINK_DAYS]);
            $lines[] = $statusUrl;
        }

        $subject = __('cms.shop.receipt_subject', ['site' => $siteTitle, 'number' => $order->order_number]);
        $body = implode("\n", $lines);

        defer(function () use ($email, $subject, $body) {
            try {
                self::sendEmailNow(self::configSummary(), [$email], $subject, $body);
            } catch (Throwable $e) {
                Log::warning('Mudah CMS order receipt email failed: '.self::errorText($e));
            }
        });
    }

    /**
     * Tell the owner (email/Telegram) that products are running low. Follows the "new order"
     * notification switch, since it is part of the same shop flow.
     *
     * @param  list<\App\Models\Product>  $products
     */
    public static function notifyLowStock(array $products): void
    {
        if ($products === [] || ! self::configSummary()['notify_on_order']) {
            return;
        }

        $siteTitle = (string) Cms::setting('site_title', 'Mudah CMS');
        $lines = ["Products running low on {$siteTitle}:"];
        foreach ($products as $product) {
            $lines[] = "- {$product->name}: {$product->stock_qty} left";
        }
        $lines[] = '----------------------------------------';
        $lines[] = 'Manage Products: '.route('admin.products.index');

        self::dispatchSafe("[{$siteTitle}] Low stock (".count($products).')', implode("\n", $lines));
    }

    /**
     * Send a test email using saved Email Notification settings (returns status for Super Admin).
     *
     * @return array{ok: bool, message: string}
     */
    public static function sendTestEmail(): array
    {
        $cfg = self::configSummary();
        if ($cfg['email_mode'] === self::EMAIL_MODE_OFF) {
            return ['ok' => false, 'message' => __('cms.notifications.err_email_off')];
        }

        $recipients = self::resolveRecipients($cfg);
        if ($recipients === []) {
            return ['ok' => false, 'message' => __('cms.notifications.err_email_missing_to')];
        }

        if ($cfg['email_mode'] === self::EMAIL_MODE_SMTP && $cfg['smtp_host'] === '') {
            return ['ok' => false, 'message' => __('cms.notifications.err_smtp_missing_host')];
        }

        $siteTitle = (string) Cms::setting('site_title', 'Mudah CMS');
        $subject = "[{$siteTitle}] Test Notification Email";
        $body = implode("\n", [
            "Hello from {$siteTitle}!",
            '',
            'Your Mudah CMS email notification settings are working properly.',
            'Mode: '.strtoupper((string) $cfg['email_mode']),
            'Sent at: '.now()->toDateTimeString(),
        ]);

        try {
            self::sendEmailNow($cfg, $recipients, $subject, $body);

            return [
                'ok' => true,
                'message' => __('cms.notifications.test_email_sent', ['to' => implode(', ', $recipients)]),
            ];
        } catch (Throwable $e) {
            Log::warning('Mudah CMS test email failed: '.self::errorText($e));

            return [
                'ok' => false,
                'message' => __('cms.notifications.test_email_failed', ['error' => self::errorText($e)]),
            ];
        }
    }

    /**
     * Send a test Telegram message using saved Bot Token & Chat ID (returns status for Super Admin).
     *
     * @return array{ok: bool, message: string}
     */
    public static function sendTestTelegram(): array
    {
        $cfg = self::configSummary();
        $token = self::decryptedTelegramToken();
        $chatId = trim((string) $cfg['telegram_chat_id']);

        if ($token === '' || $chatId === '') {
            return ['ok' => false, 'message' => __('cms.notifications.err_telegram_missing')];
        }

        $siteTitle = (string) Cms::setting('site_title', 'Mudah CMS');
        $text = implode("\n", [
            "[{$siteTitle}] Test Telegram Notification",
            'Your Mudah CMS Telegram bot alert is connected and working properly.',
            'Sent at: '.now()->toDateTimeString(),
        ]);

        try {
            self::sendTelegramNow($token, $chatId, $text);

            return ['ok' => true, 'message' => __('cms.notifications.test_telegram_sent')];
        } catch (Throwable $e) {
            Log::warning('Mudah CMS test Telegram failed: '.self::errorText($e));

            return [
                'ok' => false,
                'message' => __('cms.notifications.test_telegram_failed', ['error' => self::errorText($e)]),
            ];
        }
    }

    /**
     * Send a 6-digit 2FA OTP code via Email or Telegram Bot.
     *
     * @return array{ok: bool, error?: string}
     */
    public static function sendLoginOtp(\App\Models\User $user, string $channel, string $code): array
    {
        $cfg = self::configSummary();
        $siteTitle = (string) Cms::setting('site_title', 'Mudah CMS');
        $subject = "[{$siteTitle}] Your 2FA Verification Code: {$code}";
        $body = implode("\n", [
            "Verification Code: {$code}",
            '',
            "Account: {$user->email}",
            "Website: {$siteTitle}",
            'Valid for: 5 minutes',
            '',
            'If you did not try to sign in, please change your password immediately.',
        ]);

        if ($channel === 'telegram') {
            $token = self::decryptedTelegramToken();
            $chatId = trim((string) $cfg['telegram_chat_id']);
            if ($token === '' || $chatId === '') {
                return ['ok' => false, 'error' => __('cms.notifications.err_telegram_missing')];
            }
            try {
                self::sendTelegramNow($token, $chatId, $subject."\n\n".$body);

                return ['ok' => true];
            } catch (Throwable $e) {
                Log::warning('Mudah CMS 2FA Telegram OTP failed: '.self::errorText($e));

                return ['ok' => false, 'error' => self::errorText($e)];
            }
        }

        // Email OTP
        if ($cfg['email_mode'] === self::EMAIL_MODE_OFF) {
            return ['ok' => false, 'error' => __('cms.notifications.err_email_off')];
        }
        try {
            self::sendEmailNow($cfg, [$user->email], $subject, $body);

            return ['ok' => true];
        } catch (Throwable $e) {
            Log::warning('Mudah CMS 2FA Email OTP failed: '.self::errorText($e));

            return ['ok' => false, 'error' => self::errorText($e)];
        }
    }

    /** Whether the site can send email at all (Settings > Notifications). */
    public static function emailEnabled(): bool
    {
        return self::configSummary()['email_mode'] !== self::EMAIL_MODE_OFF;
    }

    /**
     * Email a password reset link to the account owner. Failures are logged, never shown,
     * so the page cannot reveal which emails have accounts.
     */
    public static function sendPasswordResetLink(\App\Models\User $user, string $url): bool
    {
        if (! self::emailEnabled()) {
            return false;
        }

        $siteTitle = (string) Cms::setting('site_title', 'Mudah CMS');
        $minutes = (int) config('auth.passwords.users.expire', 60);

        try {
            self::sendEmailNow(
                self::configSummary(),
                [$user->email],
                __('cms.auth.reset_email_subject', ['site' => $siteTitle]),
                __('cms.auth.reset_email_body', ['site' => $siteTitle, 'email' => $user->email, 'url' => $url, 'minutes' => $minutes]),
            );

            return true;
        } catch (Throwable $e) {
            Log::warning('Mudah CMS password reset email failed: '.self::errorText($e));

            return false;
        }
    }

    /**
     * Send a non-blocking Security Alert (e.g. Brute-Force Lockout) to Super Admin's Email & Telegram.
     */
    public static function notifySecurityAlert(string $title, string $details): void
    {
        $siteTitle = (string) Cms::setting('site_title', 'Mudah CMS');
        $subject = "[{$siteTitle}] Security Alert: {$title}";
        $body = implode("\n", [
            "Security Alert on {$siteTitle}",
            "Event: {$title}",
            '----------------------------------------',
            $details,
            '----------------------------------------',
            'Time: '.now()->toDateTimeString(),
        ]);

        self::dispatchSafe($subject, $body);
    }

    private static function dispatchSafe(string $subject, string $body, ?string $replyTo = null): void
    {
        // Send after the response: a visitor's checkout or form submit never waits on SMTP or Telegram.
        defer(fn () => self::sendAlertNow($subject, $body, $replyTo));
    }

    private static function sendAlertNow(string $subject, string $body, ?string $replyTo): void
    {
        $cfg = self::configSummary();

        // 1. Email channel (non-blocking)
        if ($cfg['email_mode'] !== self::EMAIL_MODE_OFF) {
            $recipients = self::resolveRecipients($cfg);
            if ($recipients !== []) {
                try {
                    self::sendEmailNow($cfg, $recipients, $subject, $body, $replyTo);
                } catch (Throwable $e) {
                    Log::warning('Mudah CMS email notification failed: '.self::errorText($e));
                }
            }
        }

        // 2. Telegram channel (non-blocking)
        if ($cfg['telegram_enabled']) {
            $token = self::decryptedTelegramToken();
            $chatId = trim((string) $cfg['telegram_chat_id']);
            if ($token !== '' && $chatId !== '') {
                try {
                    self::sendTelegramNow($token, $chatId, $subject."\n\n".$body);
                } catch (Throwable $e) {
                    Log::warning('Mudah CMS Telegram notification failed: '.self::errorText($e));
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $cfg
     * @param  list<string>  $recipients
     */
    private static function sendEmailNow(array $cfg, array $recipients, string $subject, string $body, ?string $replyTo = null): void
    {
        $siteTitle = (string) Cms::setting('site_title', 'Mudah CMS');
        $host = parse_url((string) config('app.url', 'http://localhost'), PHP_URL_HOST) ?: 'localhost';
        $defaultFrom = $cfg['email_mode'] === self::EMAIL_MODE_SMTP && filter_var($cfg['smtp_username'], FILTER_VALIDATE_EMAIL)
            ? (string) $cfg['smtp_username']
            : 'noreply@'.preg_replace('/^www\./i', '', $host);

        $fromAddress = filter_var($cfg['email_from'], FILTER_VALIDATE_EMAIL)
            ? (string) $cfg['email_from']
            : $defaultFrom;
        $fromName = trim((string) $cfg['email_from_name']) !== ''
            ? trim((string) $cfg['email_from_name'])
            : $siteTitle;

        $mailerName = 'mudah_dynamic';

        if (! (Mail::getFacadeRoot() instanceof MailFake)) {
            if ($cfg['email_mode'] === self::EMAIL_MODE_SMTP) {
                $enc = (string) ($cfg['smtp_encryption'] ?? 'ssl');
                $scheme = $enc === 'ssl' ? 'smtps' : ($enc === 'tls' ? 'smtp' : null);

                config([
                    'mail.mailers.mudah_dynamic' => [
                        'transport' => 'smtp',
                        'scheme' => $scheme,
                        'host' => (string) $cfg['smtp_host'],
                        'port' => (int) ($cfg['smtp_port'] ?: 465),
                        'username' => $cfg['smtp_username'] !== '' ? (string) $cfg['smtp_username'] : null,
                        'password' => self::decryptedSmtpPassword() !== '' ? self::decryptedSmtpPassword() : null,
                        'timeout' => 10,
                        'local_domain' => $host,
                    ],
                ]);
            } else {
                // cPanel built-in sendmail transport (zero SMTP credentials required)
                config([
                    'mail.mailers.mudah_dynamic' => [
                        'transport' => 'sendmail',
                        'path' => (string) config('mail.mailers.sendmail.path', '/usr/sbin/sendmail -bs -i'),
                    ],
                ]);
            }

            Mail::purge($mailerName);
        }

        $mailer = Mail::getFacadeRoot() instanceof MailFake ? Mail::getFacadeRoot() : Mail::mailer($mailerName);

        $mailer->raw($body, function ($message) use ($recipients, $subject, $fromAddress, $fromName, $replyTo): void {
            $message->to($recipients)
                ->from($fromAddress, $fromName)
                ->subject($subject);

            if ($replyTo !== null) {
                $message->replyTo($replyTo);
            }
        });
    }

    /** Error text safe to show or log: the Telegram token sits in the request URL, so strip URLs and secrets. */
    private static function errorText(Throwable $e): string
    {
        return SecretScrubber::clean($e->getMessage(), [self::decryptedTelegramToken(), self::decryptedSmtpPassword()]);
    }

    private static function sendTelegramNow(string $token, string $chatId, string $text): void
    {
        // Telegram sendMessage max length is 4096 chars
        $safeText = mb_substr($text, 0, 3900);

        $response = Http::timeout(6)
            ->asJson()
            ->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id' => $chatId,
                'text' => $safeText,
                'disable_web_page_preview' => true,
            ]);

        if (! $response->successful() || ! ($response->json('ok') === true)) {
            $desc = (string) ($response->json('description') ?: 'HTTP '.$response->status());
            throw new \RuntimeException($desc);
        }
    }

    /**
     * Parse comma/semicolon-separated recipient emails, falling back to Site Contact Email.
     *
     * @param  array<string, mixed>  $cfg
     * @return list<string>
     */
    private static function resolveRecipients(array $cfg): array
    {
        $raw = trim((string) ($cfg['email_to'] ?? ''));
        if ($raw === '') {
            $raw = trim((string) Cms::setting('email', ''));
        }
        if ($raw === '') {
            return [];
        }

        $emails = [];
        foreach (preg_split('/[\s,;]+/', $raw) ?: [] as $candidate) {
            $candidate = trim($candidate);
            if ($candidate !== '' && filter_var($candidate, FILTER_VALIDATE_EMAIL)) {
                $emails[] = $candidate;
            }
        }

        return array_values(array_unique($emails));
    }

    private static function decryptSetting(string $key): string
    {
        $enc = (string) Cms::setting($key, '');
        if ($enc === '') {
            return '';
        }

        try {
            return Crypt::decryptString($enc);
        } catch (Throwable) {
            return '';
        }
    }
}
