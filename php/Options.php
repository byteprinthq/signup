<?php

declare(strict_types=1);

namespace Signup;

use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Pterodactyl\Facades\Extensions;
use Pterodactyl\Services\Extensions\ExtensionSettings;

/** What the owner has chosen. */
final class Options
{
    public const array LANGUAGES = ['en', 'ar', 'de', 'fr', 'es', 'ru', 'zh-Hans'];

    /** Well known givers of throw-away addresses, to start with. The owner changes the list. */
    private const array THROW_AWAY = [
        '10minutemail.com', '20minutemail.com', 'dispostable.com', 'emailondeck.com', 'fakeinbox.com', 'getairmail.com', 'getnada.com', 'grr.la',
        'guerrillamail.com', 'guerrillamail.net', 'guerrillamail.org', 'guerrillamailblock.com', 'mailcatch.com', 'maildrop.cc', 'mailinator.com', 'mailnesia.com',
        'mintemail.com', 'mohmal.com', 'mytemp.email', 'sharklasers.com', 'spamgourmet.com', 'temp-mail.org', 'tempail.com', 'tempmail.com', 'tempr.email',
        'throwawaymail.com', 'trashmail.com', 'yopmail.com', 'yopmail.fr', 'yopmail.net',
    ];

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return [
            'way' => 'approval',
            'domains' => [],
            'blocked' => self::THROW_AWAY,
            'names' => true,
            'fields' => [],
            'welcome' => '',
            'tell' => true,
            'link_hours' => 48,
            'keep_days' => 3,
            'per_address' => 5,
            'captcha' => 'none',
            'captcha_site' => '',
            'server' => ['on' => false, 'egg' => null, 'node' => null, 'memory' => 1024, 'disk' => 5120, 'cpu' => 100, 'databases' => 0, 'backups' => 1, 'allocations' => 0, 'limit' => 10, 'name' => ':name'],
        ];
    }

    /**
     * A queue worker lives for hours, and the panel reads the settings once per process. Outside of a request they are read fresh.
     *
     * @return array<string, mixed>
     */
    public static function all(): array
    {
        $kept = (app()->runningInConsole() ? new ExtensionSettings('signup') : Extensions::settings('signup'))->get('options', []);
        $kept = is_array($kept) ? array_intersect_key($kept, self::defaults()) : [];
        $all = $kept + self::defaults();
        $all['server'] = array_intersect_key((array) $all['server'], self::defaults()['server']) + self::defaults()['server'];

        return $all;
    }

    public static function captchaSecret(): string
    {
        return (string) Extensions::settings('signup')->get('captcha_secret', '');
    }

    /**
     * Checks everything and keeps it. A secret of null means: as it was.
     *
     * @param  array<string, mixed>  $input
     */
    public static function save(array $input): void
    {
        foreach (['domains', 'blocked'] as $list) {
            if (is_array($input[$list] ?? null)) {
                $input[$list] = array_values(array_unique(array_filter(array_map(fn ($one): string => is_string($one) ? ltrim(Str::lower(trim($one)), '@.') : '?', $input[$list]))));
            }
        }
        $domain = ['string', 'max:190', 'regex:/^(?=.{3,190}$)([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z0-9-]{2,}$/D'];
        $captcha = ($input['captcha'] ?? 'none') !== 'none';
        $server = (bool) ($input['server']['on'] ?? false);
        $values = Validator::make($input, [
            'way' => ['required', Rule::in(['open', 'domains', 'invite', 'approval', 'closed'])],
            'domains' => ['present', 'array', 'list', 'max:200', Rule::when(($input['way'] ?? '') === 'domains', ['min:1'])],
            'domains.*' => $domain,
            'blocked' => ['present', 'array', 'list', 'max:5000'],
            'blocked.*' => $domain,
            'names' => ['required', 'boolean:strict'],
            'fields' => ['present', 'array', 'list', 'max:10'],
            'fields.*' => ['array:key,kind,label,help,required,options,url'],
            'fields.*.key' => ['required', 'string', 'distinct:strict', 'regex:/^[a-z0-9]{4,16}$/D'],
            'fields.*.kind' => ['required', Rule::in(['text', 'choice', 'agree'])],
            'fields.*.label' => ['required', 'string', 'max:120'],
            'fields.*.help' => ['present', 'nullable', 'string', 'max:200'],
            'fields.*.required' => ['required', 'boolean:strict'],
            'fields.*.options' => ['present', 'array', 'list', 'max:30', 'required_if:fields.*.kind,choice'],
            'fields.*.options.*' => ['string', 'min:1', 'max:80', 'distinct:strict'],
            'fields.*.url' => ['present', 'nullable', 'string', 'max:500', 'regex:~^(https?://[^\s]+|/(?!/)[^\s\\\\]*)$~Di'],
            'welcome' => ['present', 'nullable', 'string', 'max:3000'],
            'tell' => ['required', 'boolean:strict'],
            'link_hours' => ['required', 'integer:strict', 'between:1,168'],
            'keep_days' => ['required', 'integer:strict', 'between:1,60'],
            'per_address' => ['required', 'integer:strict', 'between:1,1000'],
            'captcha' => ['required', Rule::in(['none', 'turnstile', 'hcaptcha'])],
            'captcha_site' => ['present', 'nullable', Rule::requiredIf($captcha), 'string', 'max:200', 'regex:/^[\w-]*$/D'],
            'captcha_secret' => ['nullable', Rule::requiredIf($captcha && self::captchaSecret() === ''), 'string', 'max:300', 'regex:/^[\w-]*$/D'],
            'server' => ['required', 'array:'.implode(',', array_keys(self::defaults()['server']))],
            'server.on' => ['required', 'boolean:strict'],
            'server.egg' => ['present', 'nullable', Rule::requiredIf($server), 'integer:strict', 'exists:eggs,id'],
            'server.node' => ['present', 'nullable', 'integer:strict', 'exists:nodes,id'],
            // 0 would mean "without a limit" to the panel. A gift has a limit.
            'server.memory' => ['required', 'integer:strict', 'between:64,1048576'],
            'server.disk' => ['required', 'integer:strict', 'between:64,10485760'],
            'server.cpu' => ['required', 'integer:strict', 'between:1,12800'],
            'server.databases' => ['required', 'integer:strict', 'between:0,50'],
            'server.backups' => ['required', 'integer:strict', 'between:0,50'],
            'server.allocations' => ['required', 'integer:strict', 'between:0,50'],
            'server.limit' => ['required', 'integer:strict', 'between:1,100000'],
            'server.name' => ['required', 'string', 'max:80'],
        ])->validate();

        $secret = $values['captcha_secret'] ?? null;
        unset($values['captcha_secret']);
        foreach (['welcome', 'captcha_site'] as $text) {
            $values[$text] = (string) $values[$text];
        }
        $settings = Extensions::settings('signup');
        $settings->set('options', $values);
        if ($secret !== null && $secret !== '') {
            $settings->setSecret('captcha_secret', $secret);
        }
    }

    /** Is this domain, or one it belongs to, on the list? */
    public static function listed(string $email, array $domains): bool
    {
        $host = Str::lower(Str::afterLast($email, '@'));
        foreach ($domains as $domain) {
            if ($host === $domain || str_ends_with($host, ".$domain")) {
                return true;
            }
        }

        return false;
    }
}
