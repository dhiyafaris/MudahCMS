<?php

namespace App\Support\Backup;

use RuntimeException;

/**
 * A file only the recovery code can open, for backups kept where others may see them.
 *
 * AES-256-GCM in 1 MB pieces, so a large backup never has to fit in memory. Every file has its own
 * salt and so its own key. A piece's number and whether it is the last one are part of its nonce:
 * a file that was cut short, reordered or changed does not open.
 */
final class LockedFile
{
    public const EXTENSION = 'locked';

    private const MAGIC = "MUDAH-LOCKED-1\n";

    private const SALT = 32;

    private const CHECK = 16;

    private const TAG = 16;

    private const PIECE = 1024 * 1024;

    /** No 0/O or 1/I: people copy this by hand. 32 characters, so 30 of them are 150 random bits. */
    private const CODE_CHARS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const CODE_LENGTH = 30;

    /** A new recovery code, like ABCDE-FGHJK-... (six groups of five). */
    public static function newCode(): string
    {
        $code = '';
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $code .= self::CODE_CHARS[random_int(0, strlen(self::CODE_CHARS) - 1)];
        }

        return implode('-', str_split($code, 5));
    }

    public static function isLocked(string $path): bool
    {
        return @file_get_contents($path, false, null, 0, strlen(self::MAGIC)) === self::MAGIC;
    }

    public static function lock(string $from, string $to, string $code): void
    {
        $salt = random_bytes(self::SALT);
        [$key, $check] = self::keys($code, $salt);
        $left = (int) filesize($from);

        [$in, $out] = self::open($from, $to);
        try {
            self::write($out, self::MAGIC.$salt.$check);
            $number = 0;
            do {
                $piece = self::read($in, min(self::PIECE, $left));
                $left -= strlen($piece);
                $locked = openssl_encrypt($piece, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, self::nonce($number++, $left === 0), $tag, '', self::TAG);
                if ($locked === false) {
                    throw new RuntimeException('The backup could not be locked.');
                }
                self::write($out, $locked.$tag);
            } while ($left > 0);
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    /** @throws RuntimeException with a message for the owner */
    public static function unlock(string $from, string $to, string $code): void
    {
        $header = strlen(self::MAGIC) + self::SALT + self::CHECK;
        $left = (int) filesize($from) - $header;
        if (! self::isLocked($from) || $left < self::TAG) {
            throw new RuntimeException(__('cms.offsite.damaged'));
        }

        [$in, $out] = self::open($from, $to);
        try {
            self::read($in, strlen(self::MAGIC));
            [$key, $check] = self::keys($code, self::read($in, self::SALT));
            if (! hash_equals($check, self::read($in, self::CHECK))) {
                throw new RuntimeException(__('cms.offsite.wrong_code'));
            }
            for ($number = 0; $left > 0; $number++) {
                $size = min(self::PIECE + self::TAG, $left);
                $left -= $size;
                $piece = $size < self::TAG ? false : openssl_decrypt(
                    self::read($in, $size - self::TAG), 'aes-256-gcm', $key, OPENSSL_RAW_DATA,
                    self::nonce($number, $left === 0), self::read($in, self::TAG)
                );
                if ($piece === false) {
                    throw new RuntimeException(__('cms.offsite.damaged'));
                }
                self::write($out, $piece);
            }
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    /** The key for the contents, and a value that shows whether the code is right. */
    private static function keys(string $code, string $salt): array
    {
        // Typed codes may have spaces, small letters or no dashes. The empty one would lock nothing.
        $code = (string) preg_replace('/[^A-Z0-9]/', '', strtoupper($code));
        if (strlen($code) !== self::CODE_LENGTH) {
            throw new RuntimeException(__('cms.offsite.wrong_code'));
        }

        return [
            hash_hkdf('sha256', $code, 32, 'mudah-backup-contents', $salt),
            hash_hkdf('sha256', $code, self::CHECK, 'mudah-backup-check', $salt),
        ];
    }

    private static function nonce(int $number, bool $last): string
    {
        return pack('J', $number)."\0\0\0".($last ? "\1" : "\0");
    }

    /** @return array{resource, resource} */
    private static function open(string $from, string $to): array
    {
        $in = @fopen($from, 'rb');
        $out = $in ? @fopen($to, 'wb') : false;
        if (! $in || ! $out) {
            throw new RuntimeException(__('cms.system.backup_failed'));
        }

        return [$in, $out];
    }

    /** @param resource $file */
    private static function read($file, int $bytes): string
    {
        $data = $bytes === 0 ? '' : (string) stream_get_contents($file, $bytes);
        if (strlen($data) !== $bytes) {
            throw new RuntimeException(__('cms.offsite.damaged'));
        }

        return $data;
    }

    /** @param resource $file */
    private static function write($file, string $data): void
    {
        if (@fwrite($file, $data) !== strlen($data)) {
            throw new RuntimeException(__('cms.system.backup_no_space'));
        }
    }
}
