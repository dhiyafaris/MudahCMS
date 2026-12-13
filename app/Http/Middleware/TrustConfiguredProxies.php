<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies;

/**
 * Trusts only the proxies named in TRUSTED_PROXIES (config cms.trusted_proxies), so the real
 * visitor IP reaches login lockouts and rate limits. Nothing is trusted by default.
 */
class TrustConfiguredProxies extends TrustProxies
{
    /** Cloudflare's published edge ranges (https://www.cloudflare.com/ips/). */
    public const CLOUDFLARE_RANGES = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
        '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
        '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
        '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    /**
     * @return array<int, string>|string|null
     */
    protected function proxies()
    {
        $configured = trim((string) config('cms.trusted_proxies', ''));
        if ($configured === '') {
            return null;
        }

        if ($configured === '*') {
            return '*';
        }

        $proxies = [];
        foreach (array_filter(array_map('trim', explode(',', $configured))) as $entry) {
            if (strtolower($entry) === 'cloudflare') {
                array_push($proxies, ...self::CLOUDFLARE_RANGES);
            } else {
                $proxies[] = $entry;
            }
        }

        return array_values(array_unique($proxies));
    }
}
