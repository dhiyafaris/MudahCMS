<?php

namespace App\Support\Security;

use Illuminate\Cache\RateLimiter;
use Illuminate\Database\ConcurrencyErrorDetector;
use Illuminate\Database\QueryException;

/**
 * SQLite refuses at once ("database is locked") when two visitors are counted at the same moment.
 * Nothing was counted then, so wait a moment and count again instead of showing an error page.
 */
final class SteadyRateLimiter extends RateLimiter
{
    private const TRIES = 12;

    public function increment($key, $decaySeconds = 60, $amount = 1)
    {
        return retry(
            self::TRIES,
            fn () => parent::increment($key, $decaySeconds, $amount),
            fn (int $attempt) => random_int(5, 25 * $attempt),
            fn ($e) => $e instanceof QueryException && (new ConcurrencyErrorDetector)->causedByConcurrencyError($e),
        );
    }
}
