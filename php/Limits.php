<?php

declare(strict_types=1);

namespace Signup;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/** How often. Every limit counts on its own, kept in the panel's cache. */
final class Limits
{
    /** One home has one IPv4 address, but a whole network of IPv6 addresses. */
    public static function address(?string $ip): string
    {
        $raw = $ip === null ? false : @inet_pton($ip);

        return $raw !== false && strlen($raw) === 16 ? bin2hex(substr($raw, 0, 8)) : (string) $ip;
    }

    /** Takes one of the tries. False when there is none left. */
    public static function take(string $what, string $who, int $times, int $seconds): bool
    {
        return RateLimiter::attempt("signup:$what:".sha1($who), $times, fn (): bool => true, $seconds) !== false;
    }

    public static function left(string $what, string $who, int $times): bool
    {
        return ! RateLimiter::tooManyAttempts("signup:$what:".sha1($who), $times);
    }

    public static function wait(string $what, string $who): int
    {
        return RateLimiter::availableIn("signup:$what:".sha1($who));
    }

    /** Asking and guessing from one address. */
    public static function tries(Request $request): void
    {
        abort_unless(self::take('tries', self::address($request->ip()), 40, 600), 429, Words::say('too_often'));
    }

    /** Nobody's letter box is filled from here, whether there is an account or not. */
    public static function mail(string $email): bool
    {
        return self::take('mail-hour', $email, 4, 3600) && self::take('mail-day', $email, 8, 86400);
    }
}
