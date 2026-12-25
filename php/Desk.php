<?php

declare(strict_types=1);

namespace Signup;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Contracts\Users\CreatesUsers;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Activity\ActivityLogService;

/** The way from "I would like an account" to an account. */
final readonly class Desk
{
    public function __construct(private CreatesUsers $users) {}

    /** Links in mails start with the address in the panel's own settings, never with one a visitor sent. */
    public static function address(string $path = ''): string
    {
        return rtrim((string) config('app.url'), '/').'/signup'.($path === '' ? '' : "/$path");
    }

    /**
     * Puts somebody on the list and writes to the address. The caller tells everybody the same, whether the address
     * is known here or not; only the letter differs, and only the owner of the address reads it.
     *
     * @param  array{ip: string|null, useragent: string|null}  $from
     * @param  array{username: string, email: string, name_first: string, name_last: string, password: string, language: string, answers: list<array<string, mixed>>}  $who  the password as a hash
     */
    public function ask(string $uuid, array $who, ?Invite $invite, array $from): void
    {
        $email = $who['email'];
        $user = User::query()->where('email', $email)->first();
        if ($user !== null || Person::query()->where('email', $email)->where('state', Person::WAITING)->exists()) {
            $this->remind($email, $who['language']);
            $this->note(Activity::event('admin:signup.again')->subject($user)->property(['email' => $email]), $from);

            return;
        }

        $options = Options::all();
        // Asked twice, or somebody else used the address: each try has its own link, the first one confirmed counts.
        Person::query()->where('email', $email)->where('state', Person::NEW)->latest('id')->skip(2)->take(50)->get()->each->delete();
        $person = Person::query()->firstOrCreate(['uuid' => $uuid], $who + [
            'state' => Person::NEW,
            'invite_id' => $invite?->id,
            'invite_code' => $invite?->code,
            'ends_at' => now()->addHours($options['link_hours']),
        ]);
        // Tried a second time after a break: the row is there already, the letter may not be.
        if ($person->wasRecentlyCreated) {
            $this->note(Activity::event('admin:signup.ask')->property(['email' => $email, 'username' => $who['username']]), $from);
        }
        $this->write($person, 'confirm');
    }

    /**
     * After the answer there is no request any more, so who asked is written down by hand.
     *
     * @param  array{ip: string|null, useragent: string|null}  $from
     */
    private function note(ActivityLogService $log, array $from): void
    {
        $entry = $log->property($from)->log();
        if ($entry->exists && $from['ip'] !== null) {
            $entry->forceFill(['ip' => $from['ip']])->save();
        }
    }

    /** The link once more. It starts to count from the beginning. */
    public function again(?Person $person, string $email, string $language): void
    {
        if ($person?->state === Person::NEW) {
            $person->update(['ends_at' => now()->addHours(Options::all()['link_hours'])]);
            $this->write($person, 'confirm');
        } elseif ($person === null) {
            $this->remind($email, $language);
        }
    }

    /** The address is right. Now the person is in, or waits for an administrator. */
    public function confirmed(Person $person): Person
    {
        $way = Options::all()['way'];
        $free = in_array($way, ['open', 'domains'], true);
        if ($way === 'approval' && $person->invite?->isOpen() !== true) {
            $person->update(['state' => Person::WAITING, 'confirmed_at' => now(), 'ends_at' => null]);
            Person::query()->where('email', $person->email)->where('state', Person::NEW)->delete();
            Activity::event('admin:signup.wait')->withRequestMetadata()->property(['email' => $person->email, 'username' => $person->username])->log();
            Zrzur::event('arrived', null, ['name' => $person->username, 'panel' => (string) config('app.name')], rtrim((string) config('app.url'), '/').'/panel/sign-up');
            $this->tell();

            return $person;
        }

        return $this->join($person, needsInvite: ! $free);
    }

    /**
     * Makes the account. Twice at the same time gives one account: the row is locked.
     *
     * @throws ValidationException when the name is taken by now, or the invite used up
     */
    public function join(Person $person, ?User $by = null, bool $needsInvite = false): Person
    {
        $person = DB::transaction(function () use ($person, $by, $needsInvite): Person {
            $person = Person::query()->lockForUpdate()->findOrFail($person->id);
            if ($person->state === Person::JOINED) {
                return $person;
            }
            $invite = $person->invite_id === null ? null : Invite::query()->lockForUpdate()->find($person->invite_id);
            if ($invite?->isOpen() !== true) {
                throw_if($needsInvite, ValidationException::withMessages(['invite' => Words::say('invite_over')]));
                $invite = null;
            }

            // The panel may call Chinese "zh", and it may not have the language of the form at all.
            $language = array_find(array_keys((new User)->getAvailableLanguages()), fn (int|string $one): bool => substr((string) $one, 0, 2) === substr($person->language, 0, 2));

            // Nothing but these: nobody makes an administrator of himself. The password was checked and hashed when the
            // person chose it, so the panel gets one nobody knows and the hash takes its place.
            $user = $this->users->create([
                'username' => $person->username,
                'email' => $person->email,
                'name_first' => $person->name_first,
                'name_last' => $person->name_last,
                'password' => 'Aa1!'.Str::password(40),
                'root_admin' => false,
            ] + ($language === null ? [] : ['language' => (string) $language]));
            DB::table('users')->where('id', $user->id)->update(['password' => $person->password]);
            // Let in by hand before the address was confirmed: the ticks could be a stranger's, so Pages asks the owner instead.
            if ($by === null || $person->confirmed_at !== null) {
                Agreements::keep($user, $person->agreed ?? [], $person->language);
            }

            $invite?->increment('used');
            $person->update([
                'state' => Person::JOINED, 'user_id' => $user->id, 'password' => null, 'ends_at' => null, 'confirmed_at' => $person->confirmed_at ?? now(),
                'decided_at' => $by === null ? null : now(), 'decided_by' => $by?->username,
            ]);
            Person::query()->where('email', $person->email)->where('state', Person::NEW)->delete();

            $log = Activity::event('admin:signup.'.($by === null ? 'join' : 'yes'))->withRequestMetadata()->subject($user)->actor($by ?? $user)->property(['username' => $user->username, 'email' => $user->email]);
            ($invite === null ? $log : $log->property('invite', $invite->note !== '' ? $invite->note : $invite->code))->log();

            return $person;
        });

        if ($person->wasChanged('state')) {
            if ($by !== null) {
                $this->write($person, 'yes');
            }
            if (Options::all()['server']['on']) {
                FirstServer::dispatch($person->id);
            }
        }

        return $person;
    }

    public function refuse(Person $person, User $by, string $reason): void
    {
        $was = $person->state;
        $person->update(['state' => Person::REFUSED, 'password' => null, 'ends_at' => null, 'decided_at' => now(), 'decided_by' => $by->username]);
        Activity::event('admin:signup.no')->withRequestMetadata()->property(['email' => $person->email, 'username' => $person->username])->log();
        // Somebody who never confirmed the address may not even know that it was used.
        if ($was === Person::WAITING) {
            $this->write($person, 'no', ['reason' => $reason]);
        }
    }

    /** Tells the administrators that people wait: at once, then at most every 15 minutes. */
    public function tell(): void
    {
        if (! Options::all()['tell'] || ! Person::query()->where('state', Person::WAITING)->whereNull('told_at')->exists()) {
            return;
        }
        RateLimiter::attempt('signup:tell', 1, function (): void {
            $waiting = Person::query()->where('state', Person::WAITING)->latest('id')->get();
            Person::query()->where('state', Person::WAITING)->whereNull('told_at')->update(['told_at' => now()]);
            $page = rtrim((string) config('app.url'), '/').'/panel/sign-up';
            foreach (User::query()->where('root_admin', true)->get() as $admin) {
                if (Zrzur::person($admin, 'waiting', ['panel' => (string) config('app.name'), 'count' => $waiting->count(), 'who' => $waiting->take(5)->pluck('username')->join(', ')], $page)) {
                    continue;
                }
                Notification::route('mail', $admin->email)->notify(new Letter('tell', Words::known($admin->language), ['name' => $admin->username, 'count' => $waiting->count(), 'who' => $waiting->take(5)->pluck('username')->join(', ')], url: $page));
            }
        }, 900);
    }

    /** Somebody used an address that has an account, or waits already. The owner of the address learns it, nobody else. */
    private function remind(string $email, string $language): void
    {
        if (! Limits::mail($email)) {
            return;
        }
        $user = User::query()->where('email', $email)->first();
        $waiting = $user === null ? Person::query()->where('email', $email)->where('state', Person::WAITING)->first() : null;
        if ($user !== null) {
            $person = Person::query()->where('user_id', $user->id)->first();
            Notification::route('mail', $email)->notify(new Letter('known', $person->language ?? $language, ['name' => $user->username], url: rtrim((string) config('app.url'), '/').'/auth/login'));
        } elseif ($waiting !== null) {
            Notification::route('mail', $email)->notify(new Letter('still', $waiting->language, ['name' => $waiting->username]));
        }
    }

    /** @param array<string, string> $more */
    private function write(Person $person, string $kind, array $more = []): void
    {
        // Without this limit "send again" would be a way to fill somebody's letter box. An answer from an administrator always goes out.
        if ($kind === 'confirm' && ! Limits::mail($person->email)) {
            return;
        }
        $url = match ($kind) {
            'confirm' => $person->link(),
            'yes' => rtrim((string) config('app.url'), '/').'/auth/login',
            default => null,
        };
        Notification::route('mail', $person->email)->notify(new Letter($kind, $person->language, ['name' => $person->username, 'hours' => Options::all()['link_hours']] + $more, url: $url));
    }
}
