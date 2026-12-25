<?php

namespace App\Support;

use App\Models\FormSubmission;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\Security\SecretScrubber;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Support\Testing\Fakes\MailFake;
use RuntimeException;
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
            'notify_on_update' => Cms::setting('notify_on_update', '1') !== '0',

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
     * True when the mail server would change while the saved password stays: that password would then
     * be sent to a server it was never meant for.
     *
     * @param  array<string, mixed>  $input
     */
    public static function needsSmtpPasswordAgain(array $input): bool
    {
        $saved = self::configSummary();
        if (! $saved['has_smtp_password'] || ! empty($input['notify_clear_smtp_password']) || trim((string) ($input['notify_smtp_password'] ?? '')) !== '') {
            return false;
        }
        [$host, $port, $enc] = self::smtpServer($input);

        return strcasecmp($host, (string) $saved['smtp_host']) !== 0 || $port !== (int) $saved['smtp_port'] || $enc !== $saved['smtp_encryption'];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: string, 1: int, 2: string} host, port and encryption as they are saved
     */
    private static function smtpServer(array $input): array
    {
        $enc = strtolower(trim((string) ($input['notify_smtp_encryption'] ?? 'ssl')));
        // Saved as a word: an empty setting reads back as its default, SSL.
        if ($enc === '') {
            $enc = 'none';
        }
        if (! in_array($enc, ['ssl', 'tls', 'none'], true)) {
            $enc = 'ssl';
        }

        $port = (int) ($input['notify_smtp_port'] ?? 465);
        if ($port < 1 || $port > 65535) {
            $port = $enc === 'tls' ? 587 : 465;
        }

        return [trim((string) ($input['notify_smtp_host'] ?? '')), $port, $enc];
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

        [$host, $port, $enc] = self::smtpServer($input);
        $forgetPassword = ! empty($input['notify_clear_smtp_password']) || self::needsSmtpPasswordAgain($input);

        Cms::setSetting('notify_on_contact', ! empty($input['notify_on_contact']) ? '1' : '0', 'notifications');
        Cms::setSetting('notify_on_order', ! empty($input['notify_on_order']) ? '1' : '0', 'notifications');
        Cms::setSetting('notify_on_update', ! empty($input['notify_on_update']) ? '1' : '0', 'notifications');

        Cms::setSetting('notify_email_mode', $mode, 'notifications');
        Cms::setSetting('notify_email_to', trim((string) ($input['notify_email_to'] ?? '')), 'notifications');
        Cms::setSetting('notify_email_from', trim((string) ($input['notify_email_from'] ?? '')), 'notifications');
        Cms::setSetting('notify_email_from_name', trim((string) ($input['notify_email_from_name'] ?? '')), 'notifications');
        Cms::setSetting('notify_smtp_host', $host, 'notifications');
        Cms::setSetting('notify_smtp_port', (string) $port, 'notifications');
        Cms::setSetting('notify_smtp_encryption', $enc, 'notifications');
        Cms::setSetting('notify_smtp_username', trim((string) ($input['notify_smtp_username'] ?? '')), 'notifications');

        if ($forgetPassword) {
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
                Crypt::encryptString(TelegramConnect::cleanToken((string) $input['notify_telegram_token'])),
                'notifications'
            );
        }
    }

    /** Saves a bot and chat that Telegram has just confirmed, and turns the alerts on. */
    public static function saveTelegram(string $token, string $chatId): void
    {
        // Kept as it is when it's the same one: encrypting it again would look like a change.
        if ($token !== self::decryptedTelegramToken()) {
            Cms::setSetting('notify_telegram_token_enc', Crypt::encryptString($token), 'notifications');
        }
        Cms::setSetting('notify_telegram_chat_id', $chatId, 'notifications');
        Cms::setSetting('notify_telegram_enabled', '1', 'notifications');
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

        $siteTitle = self::siteName();
        $formTitle = (string) ($submission->form_title ?: __('cms.mail.contact_form'));
        $subject = '['.$siteTitle.'] '.__('cms.mail.form_subject', ['form' => $formTitle]);

        $lines = [
            __('cms.mail.form_intro', ['site' => $siteTitle]),
            __('cms.mail.form_name', ['form' => $formTitle]),
            '----------------------------------------',
        ];

        $replyTo = null;
        foreach ((array) $submission->data as $label => $value) {
            $cleanVal = trim((string) $value);
            if ($cleanVal === '') {
                continue;
            }
            $lines[] = "{$label}: ".self::indented($cleanVal);
            if ($replyTo === null && filter_var($cleanVal, FILTER_VALIDATE_EMAIL)) {
                $replyTo = $cleanVal;
            }
        }

        $lines[] = '----------------------------------------';
        if (! empty($submission->page_url)) {
            $lines[] = __('cms.mail.form_page', ['url' => $submission->page_url]);
        }
        $lines[] = __('cms.mail.manage_inbox').' '.Cms::siteLink(fn () => route('admin.submissions.index'));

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

        $siteTitle = self::siteName();
        $currency = $order->currencySymbol();
        $totalFormatted = $order->formattedTotal();
        $subject = '['.$siteTitle.'] '.__('cms.mail.order_subject', ['number' => $order->order_number, 'total' => $totalFormatted]);
        $method = (string) $order->payment_method;
        $methodLabel = __('cms.shop.pay_'.($method === 'duitnow_qr' ? 'duitnow' : $method));

        $lines = [
            __('cms.mail.order_intro', ['site' => $siteTitle]),
            __('cms.mail.order_number', ['number' => $order->order_number]),
            __('cms.mail.order_total', ['total' => $totalFormatted]),
            __('cms.mail.order_method', ['method' => str_starts_with($methodLabel, 'cms.') ? $method : $methodLabel]),
            '----------------------------------------',
            __('cms.mail.order_customer', ['name' => Str::squish((string) $order->customer_name)]),
            __('cms.mail.order_phone', ['phone' => Str::squish((string) $order->customer_phone)]),
        ];

        if (! empty($order->customer_email)) {
            $lines[] = __('cms.mail.order_email', ['email' => $order->customer_email]);
        }
        if (! empty($order->customer_address)) {
            $lines[] = __('cms.mail.order_address', ['address' => self::indented($order->customer_address)]);
        }
        if (! empty($order->notes)) {
            $lines[] = __('cms.mail.order_notes', ['notes' => self::indented($order->notes)]);
        }

        $lines[] = '----------------------------------------';
        $lines[] = __('cms.mail.order_items');
        foreach ((array) $order->items_json as $item) {
            $qty = (int) ($item['qty'] ?? 1);
            $name = (string) ($item['name'] ?? 'Item');
            $sub = number_format(((int) ($item['subtotal_sen'] ?? 0)) / 100, 2);
            $lines[] = "- {$qty}x {$name} ({$currency} {$sub})";
        }
        $lines[] = '----------------------------------------';
        $lines[] = __('cms.mail.manage_orders').' '.Cms::siteLink(fn () => route('admin.orders.index'));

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

        $siteTitle = self::siteName();
        $currency = $order->currencySymbol();
        $lines = [
            // Without the buyer's name: anyone can type any address and any "name", so it would let a
            // stranger write their own text in an email from this site.
            __('cms.shop.receipt_intro', ['site' => $siteTitle]),
            '',
            __('cms.shop.receipt_order', ['number' => $order->order_number]),
        ];
        foreach ((array) $order->items_json as $item) {
            $sub = number_format(((int) ($item['subtotal_sen'] ?? 0)) / 100, 2);
            $lines[] = '- '.(int) ($item['qty'] ?? 1).'x '.(string) ($item['name'] ?? '').' ('.$currency.' '.$sub.')';
        }
        $lines[] = __('cms.shop.receipt_total', ['total' => $order->formattedTotal()]);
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
                Log::error('Mudah CMS order receipt email failed: '.self::errorText($e));
            }
        });
    }

    /**
     * Tell the owner (email/Telegram) that products are running low. Follows the "new order"
     * notification switch, since it is part of the same shop flow.
     *
     * @param  list<Product>  $products
     */
    public static function notifyLowStock(array $products): void
    {
        if ($products === [] || ! self::configSummary()['notify_on_order']) {
            return;
        }

        $siteTitle = self::siteName();
        $lines = [__('cms.mail.low_stock_intro', ['site' => $siteTitle])];
        foreach ($products as $product) {
            $lines[] = '- '.__('cms.mail.low_stock_item', ['name' => $product->name, 'qty' => $product->stock_qty]);
        }
        $lines[] = '----------------------------------------';
        $lines[] = __('cms.mail.manage_products').' '.Cms::siteLink(fn () => route('admin.products.index'));

        self::dispatchSafe('['.$siteTitle.'] '.__('cms.mail.low_stock_subject', ['count' => count($products)]), implode("\n", $lines));
    }

    /** Whether alerts have somewhere to go: email with a recipient, or Telegram. */
    public static function alertsConfigured(): bool
    {
        $cfg = self::configSummary();

        return ($cfg['email_mode'] !== self::EMAIL_MODE_OFF && self::resolveRecipients($cfg) !== [])
            || ($cfg['telegram_enabled'] && $cfg['has_telegram_token'] && trim($cfg['telegram_chat_id']) !== '');
    }

    /** Sends at once, not after the response: the caller already runs there. True when email or Telegram took it. */
    public static function notifyNewVersion(string $version, string $notesUrl): bool
    {
        $siteTitle = self::siteName();
        $body = implode("\n", [
            __('cms.mail.update_intro', ['site' => $siteTitle, 'version' => $version]),
            __('cms.mail.update_current', ['version' => config('cms.version')]),
            '',
            __('cms.mail.update_notes').' '.$notesUrl,
            __('cms.mail.update_open').' '.Cms::siteLink(fn () => route('admin.system.index')).'#updates',
        ]);

        return self::sendAlertNow('['.$siteTitle.'] '.__('cms.mail.update_subject', ['version' => $version]), $body, null);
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

        $siteTitle = self::siteName();
        $subject = '['.$siteTitle.'] '.__('cms.mail.test_subject');
        $body = implode("\n", [
            __('cms.mail.test_hello', ['site' => $siteTitle]),
            '',
            __('cms.mail.test_email_ok'),
            __('cms.mail.test_mode', ['mode' => strtoupper((string) $cfg['email_mode'])]),
            __('cms.mail.sent_at', ['time' => self::localNow()]),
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

        $siteTitle = self::siteName();
        $text = implode("\n", [
            '['.$siteTitle.'] '.__('cms.mail.test_telegram_subject'),
            __('cms.mail.test_telegram_ok'),
            __('cms.mail.sent_at', ['time' => self::localNow()]),
        ]);

        try {
            self::sendTelegramNow($token, $chatId, $text);

            return ['ok' => true, 'message' => __('cms.notifications.test_telegram_sent')];
        } catch (Throwable $e) {
            Log::warning('Mudah CMS test Telegram failed: '.self::errorText($e));

            return ['ok' => false, 'message' => self::telegramProblem($e)];
        }
    }

    /** What went wrong with Telegram, for the owner. */
    private static function telegramProblem(Throwable $e): string
    {
        return $e instanceof ConnectionException
            ? __('cms.notifications.err_telegram_unreachable')
            : TelegramConnect::explain($e->getMessage()) ?? __('cms.notifications.test_telegram_failed', ['error' => self::errorText($e)]);
    }

    /** Whether a bot and a chat are saved, even with the alerts turned off. */
    public static function telegramConnected(): bool
    {
        return self::decryptedTelegramToken() !== '' && trim((string) Cms::setting('notify_telegram_chat_id', '')) !== '';
    }

    /**
     * Sends a file to the same chat as the alerts.
     *
     * @throws RuntimeException with a message for the owner
     */
    public static function sendTelegramFile(string $path, string $name, string $caption, bool $silent): void
    {
        if (! self::telegramConnected()) {
            throw new RuntimeException(__('cms.notifications.err_telegram_missing'));
        }

        $file = fopen($path, 'rb');
        try {
            self::checkTelegram(Http::connectTimeout(10)->timeout(240)
                ->attach('document', $file, $name)
                ->post('https://api.telegram.org/bot'.self::decryptedTelegramToken().'/sendDocument', [
                    'chat_id' => trim((string) Cms::setting('notify_telegram_chat_id', '')),
                    'caption' => mb_substr($caption, 0, 1000),
                    'disable_notification' => $silent ? 'true' : 'false',
                ]));
        } catch (Throwable $e) {
            Log::warning('Mudah CMS could not send a file to Telegram: '.self::errorText($e));
            throw new RuntimeException(self::telegramProblem($e), 0, $e);
        } finally {
            is_resource($file) && fclose($file);
        }
    }

    /** The bot's first message, so the owner sees in Telegram that it worked. */
    public static function sendTelegramConnected(): void
    {
        try {
            self::sendTelegramNow(
                self::decryptedTelegramToken(),
                (string) self::configSummary()['telegram_chat_id'],
                __('cms.notifications.connect_message', ['site' => self::siteName()])
            );
        } catch (Throwable $e) {
            Log::warning('Mudah CMS Telegram welcome message failed: '.self::errorText($e));
        }
    }

    /**
     * Send a 6-digit 2FA OTP code via Email or Telegram Bot.
     *
     * @return array{ok: bool, error?: string}
     */
    public static function sendLoginOtp(User $user, string $channel, string $code): array
    {
        $cfg = self::configSummary();
        $siteTitle = self::siteName();
        // The code stays out of the subject: subjects show on lock screens and in inbox previews.
        $subject = '['.$siteTitle.'] '.__('cms.mail.otp_subject');
        $body = implode("\n", [
            __('cms.mail.otp_code', ['code' => $code]),
            '',
            __('cms.mail.otp_account', ['email' => $user->email]),
            __('cms.mail.otp_site', ['site' => $siteTitle]),
            __('cms.mail.otp_valid', ['minutes' => 5]),
            '',
            __('cms.mail.otp_not_you'),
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
     * Reset links need a known site address: taken from the request, a forged Host header would send
     * the owner a link to someone else's site. On this computer (localhost) there is nobody to fool.
     */
    public static function passwordResetAvailable(): bool
    {
        return self::emailEnabled()
            && (Cms::siteAddress() !== null || in_array(request()->getHost(), ['localhost', '127.0.0.1'], true));
    }

    /**
     * Email a password reset link to the account owner. Failures are logged, never shown,
     * so the page cannot reveal which emails have accounts.
     */
    public static function sendPasswordResetLink(User $user, string $url): bool
    {
        if (! self::emailEnabled()) {
            return false;
        }

        $siteTitle = self::siteName();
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
            Log::error('Mudah CMS password reset email failed: '.self::errorText($e));

            return false;
        }
    }

    /**
     * Send a non-blocking Security Alert (e.g. Brute-Force Lockout) to Super Admin's Email & Telegram.
     *
     * @param  list<array<string, mixed>>  $routes  alertRoute() results to send through instead of the saved settings
     */
    public static function notifySecurityAlert(string $title, string $details, array $routes = []): void
    {
        $siteTitle = self::siteName();
        $subject = '['.$siteTitle.'] '.__('cms.mail.security_subject', ['title' => $title]);
        $body = implode("\n", [
            __('cms.mail.security_intro', ['site' => $siteTitle]),
            __('cms.mail.security_event', ['title' => $title]),
            '----------------------------------------',
            $details,
            '----------------------------------------',
            __('cms.mail.sent_at', ['time' => self::localNow()]),
        ]);

        self::dispatchSafe($subject, $body, routes: $routes);
    }

    /** Later lines are indented, so what a visitor typed cannot pass itself off as another field. */
    private static function indented(string $text): string
    {
        return (string) preg_replace('/\R/u', "\n    ", trim(mb_scrub($text)));
    }

    /** The site's own name for subjects and greetings: never the CMS's name on a client's site. */
    public static function siteName(): string
    {
        return trim((string) Cms::setting('site_title', '')) ?: (parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'Website');
    }

    private static function localNow(): string
    {
        return Cms::localNow()->format('d M Y, H:i').' ('.Cms::siteTimezone().')';
    }

    /** @param  list<array<string, mixed>>  $routes */
    private static function dispatchSafe(string $subject, string $body, ?string $replyTo = null, array $routes = []): void
    {
        // Send after the response: a visitor's checkout or form submit never waits on SMTP or Telegram.
        defer(fn () => self::sendAlertNow($subject, $body, $replyTo, $routes));
    }

    /**
     * Where alerts go right now and how, secrets included: keep it in memory only. Taken before a save,
     * it still reaches the owner when that save sends the alerts elsewhere or turns them off.
     *
     * @return array<string, mixed>
     */
    public static function alertRoute(): array
    {
        $cfg = self::configSummary();

        return $cfg + [
            'recipients' => self::resolveRecipients($cfg),
            'smtp_password' => self::decryptedSmtpPassword(),
            'telegram_token' => self::decryptedTelegramToken(),
        ];
    }

    /**
     * True when at least one channel took the message. With several routes, nobody gets it twice.
     *
     * @param  list<array<string, mixed>>  $routes
     */
    private static function sendAlertNow(string $subject, string $body, ?string $replyTo, array $routes = []): bool
    {
        $reached = [];
        foreach ($routes ?: [self::alertRoute()] as $route) {
            // 1. Email channel (non-blocking)
            $recipients = array_values(array_diff($route['recipients'], $reached));
            if ($route['email_mode'] !== self::EMAIL_MODE_OFF && $recipients !== []) {
                try {
                    self::sendEmailNow($route, $recipients, $subject, $body, $replyTo);
                    $reached = [...$reached, ...$recipients];
                } catch (Throwable $e) {
                    Log::error('Mudah CMS email notification failed: '.self::errorText($e, $route));
                }
            }

            // 2. Telegram channel (non-blocking)
            $chatId = trim((string) $route['telegram_chat_id']);
            if ($route['telegram_enabled'] && $route['telegram_token'] !== '' && $chatId !== '' && ! in_array('telegram:'.$chatId, $reached, true)) {
                try {
                    self::sendTelegramNow($route['telegram_token'], $chatId, $subject."\n\n".$body);
                    $reached[] = 'telegram:'.$chatId;
                } catch (Throwable $e) {
                    Log::error('Mudah CMS Telegram notification failed: '.self::errorText($e, $route));
                }
            }
        }

        return $reached !== [];
    }

    /**
     * @param  array<string, mixed>  $cfg
     * @param  list<string>  $recipients
     */
    private static function sendEmailNow(array $cfg, array $recipients, string $subject, string $body, ?string $replyTo = null): void
    {
        $siteTitle = self::siteName();
        $password = $cfg['smtp_password'] ?? self::decryptedSmtpPassword();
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
                        'password' => $password !== '' ? $password : null,
                        // Without this the password goes out unencrypted when someone on the way hides
                        // STARTTLS. Mail to the same machine never leaves it.
                        'require_tls' => $enc === 'tls' && ! in_array(strtolower((string) $cfg['smtp_host']), ['localhost', '127.0.0.1', '::1'], true),
                        'timeout' => 10,
                        'local_domain' => $host,
                    ],
                ]);
            } else {
                // The server's own mail program (zero SMTP credentials required). Some hosts turn off
                // proc_open(), which the sendmail transport can't do without.
                Mail::extend('php-mail', fn () => new PhpMailTransport);
                config([
                    'mail.mailers.mudah_dynamic' => [
                        'transport' => function_exists('proc_open') ? 'sendmail' : 'php-mail',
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
    private static function errorText(Throwable $e, array $route = []): string
    {
        if (str_starts_with($e->getMessage(), 'TLS required')) {
            return __('cms.notifications.smtp_no_starttls');
        }

        return SecretScrubber::clean($e->getMessage(), [
            $route['telegram_token'] ?? self::decryptedTelegramToken(),
            $route['smtp_password'] ?? self::decryptedSmtpPassword(),
        ]);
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

        self::checkTelegram($response);
    }

    private static function checkTelegram(Response $response): void
    {
        if (! $response->successful() || $response->json('ok') !== true) {
            throw new RuntimeException((string) ($response->json('description') ?: 'HTTP '.$response->status()));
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
