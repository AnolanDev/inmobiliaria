<?php

namespace App\Support;

use Illuminate\Support\Facades\RateLimiter;

/**
 * How many visit requests one visitor may send (config/leads.php). The
 * key is an HMAC of the IP with the application key, never the IP itself:
 * in production the cache may be the database, and the IP is personal data.
 */
final class VisitRequestLimiter
{
    private const WINDOWS = [
        'per_10_minutes' => 600,
        'per_day' => 86_400,
    ];

    public static function key(string $ip, string $window): string
    {
        return 'visit-requests:'.$window.':'.hash_hmac('sha256', $ip, config()->string('app.key'));
    }

    public static function tooMany(string $ip): bool
    {
        foreach (array_keys(self::WINDOWS) as $window) {
            if (RateLimiter::tooManyAttempts(self::key($ip, $window), config()->integer('leads.limits.'.$window))) {
                return true;
            }
        }

        return false;
    }

    public static function hit(string $ip): void
    {
        foreach (self::WINDOWS as $window => $seconds) {
            RateLimiter::hit(self::key($ip, $window), $seconds);
        }
    }
}
