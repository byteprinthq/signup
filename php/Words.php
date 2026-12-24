<?php

declare(strict_types=1);

namespace Signup;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/** The words for people who are not signed in: in the language the page of the panel has, or the one they chose. Never that of the browser: a page has one language. */
final class Words
{
    private static ?string $language = null;

    public static function use(?string $language): string
    {
        return self::$language = in_array($language, Options::LANGUAGES, true) ? $language : 'en';
    }

    public static function from(Request $request): string
    {
        $asked = $request->input('language');

        return self::use(self::known(is_string($asked) && $asked !== '' ? $asked : app()->getLocale()));
    }

    /** @param array<string, string|int> $names */
    public static function say(string $key, array $names = [], ?string $language = null, string $group = 'join'): string
    {
        $language ??= self::$language ?? 'en';
        $text = (string) trans("ext-signup::$group.$key", [], $language);
        $number = $names['count'] ?? $names['hours'] ?? null;

        // "1 hour|:hours hours": as many forms as the language has.
        return is_int($number) && str_contains($text, '|') ? trans_choice("ext-signup::$group.$key", $number, $names, $language) : (string) trans("ext-signup::$group.$key", $names, $language);
    }

    /** @return array<string, string> */
    public static function all(string $language): array
    {
        return (array) trans('ext-signup::join', [], $language) + (array) trans('ext-signup::join', [], 'en');
    }

    /** Our name for a language. "zh", "zh-CN" and "zh-Hans" are the same to us. */
    public static function known(?string $language): string
    {
        return array_find(Options::LANGUAGES, fn (string $one): bool => substr($one, 0, 2) === strtolower(substr((string) $language, 0, 2))) ?? 'en';
    }

    /**
     * The words of our pages, flat: "set.way".
     *
     * @return array<string, string>
     */
    public static function ui(string $language): array
    {
        $known = self::known($language);

        return Arr::dot((array) trans('ext-signup::ui', [], $known)) + Arr::dot((array) trans('ext-signup::ui', [], 'en'));
    }
}
