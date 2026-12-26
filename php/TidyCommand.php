<?php

declare(strict_types=1);

namespace Signup;

use Illuminate\Console\Command;
use Pterodactyl\Facades\Activity;
use Symfony\Component\Console\Attribute\AsCommand;
use Throwable;

#[AsCommand('signup:tidy', 'Forgets people who never confirmed their address and tells administrators who waits.')]
final class TidyCommand extends Command
{
    /** How long a "no" stays on the list. */
    private const int REFUSED_DAYS = 30;

    /** Asked by the scheduler: is there somebody who has not become an account? */
    public static function waits(): bool
    {
        try {
            return Person::query()->where('state', '<>', Person::JOINED)->exists();
        } catch (Throwable) {
            // The tables are not there yet, or not any more.
            return false;
        }
    }

    /** Asked by the scheduler: did anybody ever sign up? */
    public static function knows(): bool
    {
        try {
            return Person::query()->exists();
        } catch (Throwable) {
            return false;
        }
    }

    public function handle(Desk $desk): int
    {
        self::orphans();
        $this->info(self::forget($desk).' removed.');

        return self::SUCCESS;
    }

    public static function now(): void
    {
        self::forget(app(Desk::class));
    }

    public static function orphans(): void
    {
        Person::query()->where('state', Person::JOINED)->whereDoesntHave('user')->delete();
    }

    private static function forget(Desk $desk): int
    {
        // Never while the link in the letter still works.
        $gone = Person::query()->where('state', Person::NEW)->where('created_at', '<', now()->subDays(Options::all()['keep_days']))->where('ends_at', '<', now())->delete();
        Person::query()->where('state', Person::REFUSED)->where('decided_at', '<', now()->subDays(self::REFUSED_DAYS))->delete();
        if ($gone > 0) {
            Activity::event('admin:signup.tidy')->property('count', $gone)->log();
        }
        $desk->tell();

        return $gone;
    }
}
