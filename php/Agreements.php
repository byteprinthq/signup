<?php

declare(strict_types=1);

namespace Signup;

use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionRepository;

/**
 * The pages of the extension Pages that new people have to agree to. Without that extension, or with it switched off, there are none.
 * A fault there never stops a sign-up: Pages asks by itself at the first visit of whoever has not agreed.
 */
final class Agreements
{
    /** @return list<array{id: int, kind: string, title: string, url: string, version: int}> */
    public static function required(string $language): array
    {
        return self::there() ? rescue(fn (): array => \Pages\Pages::required($language), []) : [];
    }

    /** @param list<array{id: int, version: int}> $agreed what was ticked on the form, with the version that was shown */
    public static function keep(User $user, array $agreed, string $language): void
    {
        if ($agreed !== [] && self::there()) {
            rescue(fn () => \Pages\Pages::agree($user, $agreed, 'signup', $language));
        }
    }

    private static function there(): bool
    {
        return class_exists(\Pages\Pages::class) && app(ExtensionRepository::class)->enabled()->has('pages');
    }
}
