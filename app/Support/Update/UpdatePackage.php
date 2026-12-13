<?php

namespace App\Support\Update;

use RuntimeException;
use ZipArchive;

/**
 * Checks a downloaded upgrade ZIP before a single file of it is unpacked: it must be signed by
 * the release build, be the version it claims to be, suit this server's PHP, and contain only
 * program files with safe names (never the site's .env, database or uploads).
 */
class UpdatePackage
{
    public const MAX_ENTRIES = 40000;

    public const MAX_UNPACKED_BYTES = 400 * 1024 * 1024;

    public static function publicKeyPath(): string
    {
        return (string) config('cms.update_public_key', resource_path('update-key.pem'));
    }

    public static function signingReady(): bool
    {
        return is_file(self::publicKeyPath()) && function_exists('openssl_verify');
    }

    public static function verifySignature(string $zipPath, string $signature): bool
    {
        $key = @openssl_pkey_get_public((string) @file_get_contents(self::publicKeyPath()));
        $data = @file_get_contents($zipPath);
        if ($key === false || $data === false || $signature === '') {
            return false;
        }

        return openssl_verify($data, $signature, $key, OPENSSL_ALGO_SHA256) === 1;
    }

    /**
     * Returns the list of files to install (relative paths). Throws with a plain reason when
     * anything about the ZIP is wrong.
     *
     * @return list<string>
     */
    public static function inspect(string $zipPath, string $expectedVersion): array
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('The downloaded file is not a valid ZIP.');
        }

        try {
            if ($zip->numFiles < 1 || $zip->numFiles > self::MAX_ENTRIES) {
                throw new RuntimeException('The ZIP has an unexpected number of files.');
            }

            $config = (string) $zip->getFromName('config/cms.php');
            if (! preg_match("/'version'\s*=>\s*'([0-9.]+)'/", $config, $m) || $m[1] !== $expectedVersion) {
                throw new RuntimeException("The ZIP is not Mudah CMS {$expectedVersion}.");
            }

            $composer = json_decode((string) $zip->getFromName('composer.json'), true);
            $needsPhp = self::minimumPhp((string) ($composer['require']['php'] ?? ''));
            if ($needsPhp !== null && version_compare(PHP_VERSION, $needsPhp, '<')) {
                throw new RuntimeException("This version needs PHP {$needsPhp} or newer; this server runs PHP ".PHP_VERSION.'.');
            }

            $files = [];
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = (string) ($stat['name'] ?? '');
                if (str_ends_with($name, '/')) {
                    self::assertSafeName(rtrim($name, '/'));

                    continue;
                }
                self::assertSafeName($name);
                if (self::isSymlink($zip, $i)) {
                    throw new RuntimeException("The ZIP contains a link ({$name}).");
                }
                if (self::isSiteData($name)) {
                    throw new RuntimeException("The ZIP would replace site data ({$name}).");
                }
                $total += (int) ($stat['size'] ?? 0);
                if ($total > self::MAX_UNPACKED_BYTES) {
                    throw new RuntimeException('The ZIP is too large once unpacked.');
                }
                $files[] = $name;
            }
            if (! in_array('vendor/autoload.php', $files, true) || ! in_array('public/index.php', $files, true)) {
                throw new RuntimeException('The ZIP is missing core program files.');
            }

            return $files;
        } finally {
            $zip->close();
        }
    }

    /** Total size of the files once unpacked, for the free-space check. */
    public static function unpackedBytes(string $zipPath): int
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::RDONLY) !== true) {
            return 0;
        }
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $total += (int) ($zip->statIndex($i)['size'] ?? 0);
        }
        $zip->close();

        return $total;
    }

    private static function assertSafeName(string $name): void
    {
        $bad = $name === ''
            || str_contains($name, '\\')
            || str_contains($name, "\0")
            || str_starts_with($name, '/')
            || preg_match('/^[A-Za-z]:/', $name)
            || in_array('..', explode('/', $name), true)
            || in_array('.', explode('/', $name), true)
            || in_array('', explode('/', $name), true);
        if ($bad) {
            throw new RuntimeException('The ZIP contains an unsafe file name.');
        }
    }

    /** The site's own data, which an upgrade must never overwrite. */
    private static function isSiteData(string $name): bool
    {
        return $name === '.env'
            || str_starts_with($name, '.env.') && $name !== '.env.example'
            || preg_match('#^database/[^/]+\.sqlite(-wal|-shm|-journal)?$#', $name) === 1
            || $name === 'storage/app/mudah-installed.lock'
            || (str_starts_with($name, 'public/uploads/') && $name !== 'public/uploads/.htaccess')
            || (str_starts_with($name, 'storage/') && ! str_ends_with($name, '.gitignore'));
    }

    private static function isSymlink(ZipArchive $zip, int $index): bool
    {
        $opsys = 0;
        $attr = 0;
        if (! $zip->getExternalAttributesIndex($index, $opsys, $attr) || $opsys !== ZipArchive::OPSYS_UNIX) {
            return false;
        }

        return (($attr >> 16) & 0170000) === 0120000;
    }

    /** "^8.3" / ">=8.3.0" / "~8.3" -> "8.3"; anything unusual -> null (no check). */
    private static function minimumPhp(string $constraint): ?string
    {
        return preg_match('/^\s*(?:\^|~|>=)?\s*(\d+\.\d+(?:\.\d+)?)/', $constraint, $m) ? $m[1] : null;
    }
}
