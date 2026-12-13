<?php

namespace App\Support\Security;

use Illuminate\Support\Facades\Cache;

/**
 * Pure-PHP RFC 6238 TOTP (Google Authenticator / Authy / 1Password / Apple Passwords)
 * and Recovery Code helper — zero external Composer dependencies.
 */
class TotpService
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /**
     * Generate a cryptographically secure 160-bit Base32 secret (32 chars).
     */
    public static function generateSecret(int $bytes = 20): string
    {
        return self::base32Encode(random_bytes($bytes));
    }

    /**
     * Format a standard otpauth:// URI for authenticator apps.
     */
    public static function otpauthUri(string $issuer, string $accountEmail, string $secret): string
    {
        $cleanIssuer = trim(preg_replace('/[:\r\n]+/', ' ', $issuer) ?? '') ?: 'Mudah CMS';
        $label = rawurlencode($cleanIssuer).':'.rawurlencode(trim($accountEmail));

        return sprintf(
            'otpauth://totp/%s?secret=%s&issuer=%s&digits=6&period=30',
            $label,
            rawurlencode(strtoupper(trim($secret))),
            rawurlencode($cleanIssuer)
        );
    }

    /**
     * Compute the 6-digit TOTP code for a given Base32 secret and Unix timestamp.
     */
    public static function codeForTimestamp(string $base32Secret, ?int $timestamp = null, int $period = 30, int $digits = 6): string
    {
        $secretBin = self::base32Decode($base32Secret);
        if ($secretBin === '') {
            return '';
        }

        $counter = (int) floor(($timestamp ?? time()) / $period);
        $counterBytes = pack('N2', ($counter >> 32) & 0xFFFFFFFF, $counter & 0xFFFFFFFF);
        $hash = hash_hmac('sha1', $counterBytes, $secretBin, true);

        $offset = ord($hash[19]) & 0x0F;
        $binary = (
            ((ord($hash[$offset]) & 0x7F) << 24) |
            ((ord($hash[$offset + 1]) & 0xFF) << 16) |
            ((ord($hash[$offset + 2]) & 0xFF) << 8) |
            (ord($hash[$offset + 3]) & 0xFF)
        );

        $otp = $binary % (10 ** $digits);

        return str_pad((string) $otp, $digits, '0', STR_PAD_LEFT);
    }

    /**
     * Constant-time TOTP verification allowing +/- $window 30-second clock drift steps.
     */
    public static function verifyCode(string $base32Secret, string $code, int $window = 1, ?int $timestamp = null): bool
    {
        return self::matchingTimeStep($base32Secret, $code, $window, $timestamp) !== null;
    }

    /**
     * Like verifyCode(), but each code works only once: a code seen for $replayKey
     * is refused until it expires, so an intercepted code can't be reused.
     */
    public static function verifyCodeOnce(string $base32Secret, string $code, string $replayKey, int $window = 1): bool
    {
        $step = self::matchingTimeStep($base32Secret, $code, $window);
        if ($step === null) {
            return false;
        }

        return Cache::add('mudah-totp-used:'.sha1($replayKey).':'.$step, true, (2 * $window + 2) * 30);
    }

    /** The 30-second time step the code belongs to, or null if it matches none in the window. */
    public static function matchingTimeStep(string $base32Secret, string $code, int $window = 1, ?int $timestamp = null): ?int
    {
        $normalized = preg_replace('/\s+|-/', '', trim($code)) ?? '';
        if (! preg_match('/^\d{6}$/', $normalized)) {
            return null;
        }

        $now = $timestamp ?? time();
        for ($i = -$window; $i <= $window; $i++) {
            $at = $now + ($i * 30);
            $expected = self::codeForTimestamp($base32Secret, $at);
            if ($expected !== '' && hash_equals($expected, $normalized)) {
                return intdiv($at, 30);
            }
        }

        return null;
    }

    /**
     * Generate human-friendly single-use backup recovery codes (XXXX-XXXX).
     *
     * @return list<string>
     */
    public static function generateRecoveryCodes(int $count = 8): array
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $max = strlen($alphabet) - 1;
        $codes = [];

        for ($i = 0; $i < $count; $i++) {
            $partA = '';
            $partB = '';
            for ($j = 0; $j < 4; $j++) {
                $partA .= $alphabet[random_int(0, $max)];
                $partB .= $alphabet[random_int(0, $max)];
            }
            $codes[] = $partA.'-'.$partB;
        }

        return $codes;
    }

    public static function base32Encode(string $binary): string
    {
        if ($binary === '') {
            return '';
        }

        $bits = '';
        $len = strlen($binary);
        for ($i = 0; $i < $len; $i++) {
            $bits .= str_pad(decbin(ord($binary[$i])), 8, '0', STR_PAD_LEFT);
        }

        $output = '';
        foreach (str_split($bits, 5) as $chunk) {
            if (strlen($chunk) < 5) {
                $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            }
            $output .= self::BASE32_ALPHABET[bindec($chunk)];
        }

        return $output;
    }

    public static function base32Decode(string $base32): string
    {
        $clean = strtoupper(preg_replace('/[^A-Z2-7]/', '', $base32) ?? '');
        if ($clean === '') {
            return '';
        }

        $bits = '';
        $len = strlen($clean);
        for ($i = 0; $i < $len; $i++) {
            $pos = strpos(self::BASE32_ALPHABET, $clean[$i]);
            if ($pos === false) {
                continue;
            }
            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }

        $binary = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $binary .= chr((int) bindec($byte));
            }
        }

        return $binary;
    }
}
