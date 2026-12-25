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

    /** Asked by the scheduler before it starts anything. Once an hour it runs in any case, for people whose account is gone. */
    public static function waits(): bool
    {
        try {
            return now()->minute === 0 || Person::query()->where('state', '<>', Person::JOINED)->exists();
        } catch (Throwable) {
            // The tables are not there yet, or not any more.
            return false;
        }
    }

    public function handle(Desk $desk): int
    {
        // Never while the link in the letter still works.
        $gone = Person::query()->where('state', Person::NEW)->where('created_at', '<', now()->subDays(Options::all()['keep_days']))->where('ends_at', '<', now())->delete();
        Person::query()->where('state', Person::REFUSED)->where('decided_at', '<', now()->subDays(self::REFUSED_DAYS))->delete();
        Person::query()->where('state', Person::JOINED)->whereDoesntHave('user')->delete();
        if ($gone > 0) {
            Activity::event('admin:signup.tidy')->property('count', $gone)->log();
        }
        $desk->tell();
        $this->info("$gone removed.");

        return self::SUCCESS;
    }
}
