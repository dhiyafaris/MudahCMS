<?php

namespace App\Support\Backup;

use App\Support\NotificationService;

/** The Telegram chat that already gets the site's alerts. */
final class TelegramPlace implements OffsitePlace
{
    public function key(): string
    {
        return 'telegram';
    }

    public function label(): string
    {
        return 'Telegram';
    }

    public function connected(): bool
    {
        return NotificationService::telegramConnected();
    }

    /** Bots may send 50 MB; a little less leaves room for the rest of the request. */
    public function maxBytes(): int
    {
        return 49_000_000;
    }

    public function send(string $path, string $name, string $caption, bool $loud): void
    {
        NotificationService::sendTelegramFile($path, $name, $caption, silent: ! $loud);
    }
}
