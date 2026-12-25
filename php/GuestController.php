<?php

declare(strict_types=1);

namespace Signup;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Actions\Users\CreateUser;
use Pterodactyl\Contracts\Users\CompletesLogins;
use Pterodactyl\Models\User;
use Pterodactyl\Rules\Username;
use Throwable;

/** What people who are not signed in may ask. Everything here is open to the whole internet. */
final class GuestController
{
    /** Faster than this no person fills in the form. The page waits for it by itself. */
    private const int AT_LEAST = 3;

    /** How long a form can stay open. The page fetches a new one before that by itself. */
    private const int AT_MOST = 6 * 3600;

    public function __construct(private readonly Desk $desk) {}

    /** The short links /signup, /signup/invite/CODE and /signup/confirm/… lead to the sign-in page, where the form is shown. */
    public function open(string $rest = ''): RedirectResponse
    {
        return new RedirectResponse('/auth/login#signup'.($rest === '' ? '' : "/$rest"), headers: ['Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'no-store']);
    }

    public function invite(string $code): RedirectResponse
    {
        return $this->open('invite/'.rawurlencode($code));
    }

    public function confirmLink(string $uuid, string $token): RedirectResponse
    {
        return $this->open("confirm/$uuid/$token");
    }

    /** What the form has to ask. */
    public function form(Request $request): JsonResponse
    {
        $language = Words::from($request);
        $options = Options::all();
        $rules = Password::default()->appliedRules();

        return $this->say([
            'way' => $options['way'],
            'names' => $options['names'],
            'domains' => $options['way'] === 'domains' ? $options['domains'] : [],
            'fields' => $options['fields'],
            'pages' => Agreements::required($language),
            'captcha' => $options['captcha'] === 'none' ? null : ['kind' => $options['captcha'], 'site' => $options['captcha_site']],
            'password' => $this->passwordWords($rules),
            'language' => $language,
            'words' => Words::all($language),
            'ticket' => encrypt(['signup' => time(), 'id' => Str::random(24)]),
            'at_least' => self::AT_LEAST,
        ]);
    }

    public function ask(Request $request): JsonResponse
    {
        $language = $this->begin($request);
        $options = Options::all();
        // People never see this field. A program that fills in everything hears what everybody hears.
        if ($request->filled('website')) {
            return $this->sent();
        }
        $ticket = $this->checkTicket($request->input('ticket'));

        $invite = $this->findInvite($request, $options);
        $who = $this->checkPerson($request, $options, $invite) + ['language' => $language];

        if ($options['captcha'] !== 'none' && ! Captcha::passed($options['captcha'], $options['captcha_site'], $request->string('captcha')->toString())) {
            $this->wrong('captcha', 'bad_captcha');
        }
        // One form, one request. It is used up here and not before, so whoever corrects a mistake keeps it. The same person sending the
        // same form again, because no answer came, hears that it has arrived.
        if (! Cache::add("signup:ticket:$ticket", sha1($who['email']), self::AT_MOST)) {
            Cache::get("signup:ticket:$ticket") === sha1($who['email']) || $this->wrong('form', 'reload');

            return $this->sent();
        }
        abort_unless(Limits::take('day', Limits::address($request->ip()), $options['per_address'], 86400), 429, Words::say('too_many_today'));

        // Nothing up to the answer looks whether the address is known, so everybody waits equally long. The rest is done after it.
        $who['password'] = Hash::make($who['password']);
        $uuid = (string) Str::uuid();
        (new Asked($uuid, $who['email'], $language, $who, $invite?->id, ['ip' => $request->ip(), 'useragent' => mb_substr((string) $request->userAgent(), 0, 500)]))->send();
        Limits::take('wait', $who['email'], 1, 60);
        $request->session()->put('signup', ['uuid' => $uuid, 'email' => $who['email'], 'language' => $language]);

        return $this->sent();
    }

    /** The letter once more. Either for the browser that asked, or for somebody who holds an old link. */
    public function again(Request $request): JsonResponse
    {
        $language = $this->begin($request);
        $person = $request->filled('uuid') ? $this->fromLink($request) : null;
        $asked = $request->session()->get('signup');
        if ($person === null && ! is_array($asked)) {
            return $this->sent();
        }
        $email = $person->email ?? $asked['email'];
        if (! Limits::take('wait', $email, 1, 60)) {
            return $this->sent(Limits::wait('wait', $email));
        }
        (new Asked($person->uuid ?? $asked['uuid'], $email, $language))->send();

        return $this->sent();
    }

    /**
     * The link in the letter was opened and the button pressed. In the browser that asked, the link is enough. Anywhere else the
     * password is asked too: otherwise a stranger could sign up with your address, and your click would open his account.
     */
    public function confirm(Request $request, CompletesLogins $logins): JsonResponse
    {
        $this->begin($request);
        $person = $this->fromLink($request);
        if ($person === null) {
            return $this->say(['state' => 'gone']);
        }
        if ($person->state !== Person::NEW) {
            return $this->say(['state' => $person->state === Person::REFUSED ? 'gone' : $person->state]);
        }
        if ($person->ends_at?->isPast() !== false) {
            return $this->say(['state' => 'late']);
        }

        $asked = $request->session()->get('signup');
        if (! is_array($asked) || ($asked['uuid'] ?? null) !== $person->uuid) {
            if (! $request->filled('password')) {
                return $this->say(['state' => 'password', 'username' => $person->username]);
            }
            abort_unless(Limits::take('password', $person->uuid, 10, 3600), 429, Words::say('too_often'));
            if (! Hash::check($request->string('password')->toString(), (string) $person->password)) {
                $this->wrong('password', 'wrong_password');
            }
            $request->session()->put('signup', ['uuid' => $person->uuid, 'email' => $person->email, 'language' => $person->language]);
        }

        if ($request->filled('username')) {
            $name = Str::lower($request->string('username')->toString());
            $this->checkName($name);
            $person->update(['username' => $name]);
        }
        if ($request->filled('code')) {
            $invite = $this->findInvite($request, ['way' => 'invite']);
            $person->update(['invite_id' => $invite?->id, 'invite_code' => $invite?->code]);
        }

        // In the days between, somebody else can have taken the name, or an administrator made the account.
        if (User::query()->where('email', $person->email)->exists()) {
            $person->delete();

            return $this->say(['state' => 'gone']);
        }
        $this->checkName($person->username, $person);
        $person = $this->desk->confirmed($person);
        $request->session()->forget('signup');
        if ($person->state === Person::WAITING) {
            return $this->say(['state' => 'waiting']);
        }

        return $this->say(['state' => 'in', 'intended' => $logins->complete($person->user()->firstOrFail())->intended]);
    }

    private function begin(Request $request): string
    {
        $language = Words::from($request);
        abort_if($request->user() !== null, 409, Words::say('signed_in'));
        abort_if(Options::all()['way'] === 'closed', 403, Words::say('closed'));
        Limits::tries($request);

        return $language;
    }

    /** @return string the number of the form */
    private function checkTicket(mixed $ticket): string
    {
        try {
            $kept = is_string($ticket) ? decrypt($ticket) : [];
        } catch (Throwable) {
            $kept = [];
        }
        $age = time() - (int) ($kept['signup'] ?? 0);
        $id = (string) ($kept['id'] ?? '');
        if ($age < self::AT_LEAST) {
            $this->wrong('form', 'too_fast');
        }
        if ($age > self::AT_MOST || $id === '') {
            $this->wrong('form', 'reload');
        }

        return $id;
    }

    /** @param array<string, mixed> $options */
    private function findInvite(Request $request, array $options): ?Invite
    {
        $code = $request->input('code');
        if (! is_string($code) || trim($code) === '') {
            if ($options['way'] === 'invite') {
                $this->wrong('code', 'need_code');
            }

            return null;
        }
        $who = Limits::address($request->ip());
        abort_unless(Limits::left('code', $who, 10), 429, Words::say('too_often'));
        $invite = strlen($code) <= 80 ? Invite::find($code) : null;
        if ($invite === null) {
            Limits::take('code', $who, 10, 3600);
            $this->wrong('code', 'bad_code');
        }

        return $invite;
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function checkPerson(Request $request, array $options, ?Invite $invite): array
    {
        $rules = CreateUser::rules();
        $errors = [];
        $check = function (string $field, array $rule) use ($request, &$errors): string {
            $value = $request->input($field);
            if (is_string($value) && $field !== 'password') {
                $value = self::plain($value);
            }
            // One message per field, in the person's language. The panel's own rules decide.
            if (Validator::make([$field => $value], [$field => $rule])->fails()) {
                $errors[$field] = filled($value) ? Words::say("bad_$field") : Words::say('need');

                return '';
            }

            return (string) $value;
        };
        // Whether an address is known is not said here. The letter says it, to the owner of the address.
        $email = Str::lower($check('email', array_values(array_filter($rules['email'], fn ($rule): bool => ! $rule instanceof Unique))));
        $username = Str::lower($check('username', ['required', 'string', 'between:3,60', new Username]));
        $password = $check('password', ['required', 'max:191', ...CreateUser::passwordRules()]);
        if (isset($errors['password'])) {
            $errors['password'] = filled($request->input('password')) ? $this->passwordWords(Password::default()->appliedRules()) : Words::say('need');
        }
        $first = $options['names'] ? $check('name_first', ['required', 'string', 'between:1,80']) : $username;
        // The panel wants both names from everybody.
        $last = $options['names'] ? $check('name_last', ['required', 'string', 'between:1,80']) : '-';

        if ($username !== '' && $this->nameTaken($username)) {
            $errors['username'] = Words::say('name_taken');
        }
        if ($email !== '') {
            if ($options['way'] === 'domains' && $invite === null && ! Options::listed($email, $options['domains'])) {
                $errors['email'] = Words::say('other_domain');
            } elseif (Options::listed($email, $options['blocked'])) {
                $errors['email'] = Words::say('blocked_domain');
            }
        }
        $answers = $this->checkAnswers($request, $options['fields'], $errors);
        $agreed = $this->checkPages($request, $errors);
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return ['username' => $username, 'email' => $email, 'name_first' => $first, 'name_last' => $last, 'password' => $password, 'answers' => $answers, 'agreed' => $agreed];
    }

    /**
     * Every page that asks for agreement has to be ticked, in the version that is there now: whoever saw an older one reads it again.
     *
     * @param  array<string, string>  $errors
     * @return list<array{id: int, version: int}>
     */
    private function checkPages(Request $request, array &$errors): array
    {
        $given = $request->input('agreed');
        $ticked = [];
        foreach (is_array($given) ? $given : [] as $one) {
            if (is_array($one) && is_int($one['id'] ?? null) && is_int($one['version'] ?? null)) {
                $ticked[$one['id']] = $one['version'];
            }
        }
        $agreed = [];
        foreach (Agreements::required(Words::from($request)) as $page) {
            if (($ticked[$page['id']] ?? null) === $page['version']) {
                $agreed[] = ['id' => $page['id'], 'version' => $page['version']];
            } else {
                $errors["agreed.{$page['id']}"] = Words::say(isset($ticked[$page['id']]) ? 'page_changed' : 'need_agree');
            }
        }

        return $agreed;
    }

    /**
     * The answers with the question as it was asked, so they still make sense after the owner has changed the form.
     *
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, string>  $errors
     * @return list<array<string, mixed>>
     */
    private function checkAnswers(Request $request, array $fields, array &$errors): array
    {
        $given = $request->input('answers');
        $given = is_array($given) ? $given : [];
        $answers = [];
        foreach ($fields as $field) {
            $value = $given[$field['key']] ?? null;
            if ($field['kind'] === 'text' && is_string($value)) {
                $value = self::plain($value);
            }
            $name = "answers.{$field['key']}";
            if ($value === null || $value === '' || $value === false) {
                if ($field['required']) {
                    $errors[$name] = Words::say($field['kind'] === 'agree' ? 'need_agree' : 'need');
                }

                continue;
            }
            $fits = match ($field['kind']) {
                'agree' => $value === true,
                'choice' => is_string($value) && in_array($value, $field['options'], true),
                default => is_string($value) && mb_strlen($value) <= 500,
            };
            if (! $fits) {
                $errors[$name] = Words::say('bad_answer');

                continue;
            }
            $answers[] = ['key' => $field['key'], 'kind' => $field['kind'], 'label' => $field['label'], 'value' => is_string($value) ? $value : true] + ($field['kind'] === 'agree' ? ['url' => $field['url']] : []);
        }

        return $answers;
    }

    /** One line without signs nobody sees: line breaks, control signs, and those that turn the direction of everything after them. */
    public static function plain(string $text): string
    {
        $text = mb_scrub($text, 'UTF-8');
        $text = (string) preg_replace('/[\p{Cc}\p{Zl}\p{Zp}\s]+/u', ' ', $text);
        $text = trim((string) preg_replace('/[\x{061C}\x{200B}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2060}-\x{206F}\x{FEFF}]/u', '', $text));

        // Only joiners and the like left: that is nothing.
        return preg_match('/[^\p{C}\p{Z}\p{M}]/u', $text) === 1 ? $text : '';
    }

    private function checkName(string $name, ?Person $but = null): void
    {
        if (Validator::make(['username' => $name], ['username' => ['required', 'string', 'between:3,60', new Username]])->fails()) {
            $this->wrong('username', 'bad_username');
        }
        if ($this->nameTaken($name, $but)) {
            $this->wrong('username', 'name_taken');
        }
    }

    /** By an account, or by somebody who waits for an administrator. Who has not confirmed yet keeps no name away from others. */
    private function nameTaken(string $name, ?Person $but = null): bool
    {
        return User::query()->where('username', $name)->exists()
            || Person::query()->where('username', $name)->where('state', Person::WAITING)->when($but !== null, fn ($query) => $query->whereKeyNot($but->id))->exists();
    }

    private function fromLink(Request $request): ?Person
    {
        $uuid = $request->input('uuid');
        $token = $request->input('token');
        $person = is_string($uuid) && is_string($token) && Str::isUuid($uuid) ? Person::query()->where('uuid', $uuid)->first() : null;

        return $person !== null && hash_equals($person->token(), $token) ? $person : null;
    }

    /** @param array<string, mixed> $rules */
    private function passwordWords(array $rules): string
    {
        $words = [Words::say('pass_min', ['count' => $rules['min']])];
        foreach (['mixedCase' => 'pass_mixed', 'letters' => 'pass_letters', 'numbers' => 'pass_numbers', 'symbols' => 'pass_symbols', 'uncompromised' => 'pass_leaked'] as $rule => $word) {
            if ($rules[$rule] ?? false) {
                $words[] = Words::say($word);
            }
        }

        return implode(' ', $words);
    }

    private function wrong(string $field, string $word): never
    {
        throw ValidationException::withMessages([$field => Words::say($word)]);
    }

    private function sent(int $wait = 60): JsonResponse
    {
        return $this->say(['state' => 'sent', 'wait' => max(1, $wait)], 202);
    }

    /** @param array<string, mixed> $data */
    private function say(array $data, int $status = 200): JsonResponse
    {
        return new JsonResponse($data, $status, ['Cache-Control' => 'no-store']);
    }
}
