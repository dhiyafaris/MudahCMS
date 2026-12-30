<?php

namespace App\Support\Backup;

/** Somewhere outside the hosting where locked backups can go. */
interface OffsitePlace
{
    /** Short name used in settings and routes. */
    public function key(): string;

    public function label(): string;

    /** Whether the owner has connected it. */
    public function connected(): bool;

    /** Largest file it takes, in bytes. */
    public function maxBytes(): int;

    /**
     * @param  bool  $loud  this copy carries a reminder the owner should notice
     *
     * @throws \RuntimeException with a message for the owner
     */
    public function send(string $path, string $name, string $caption, bool $loud): void;
}
