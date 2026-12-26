<?php

declare(strict_types=1);

namespace Signup;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Events\Extensions\ExtensionRemoved;
use Pterodactyl\Extensions\ExtensionProvider;
use Pterodactyl\Models\User;
use Pterodactyl\Notifications\AccountCreated;

final class SignupProvider extends ExtensionProvider
{
    public function boot(): void
    {
        $this->loadExtensionTranslations();
        // What the activity log says about sign-ups. The panel reads its own words from files, so ours are files beside them.
        $this->app->make('translation.loader')->addPath($this->extensionPath('resources', 'activity'));

        // Only for our own addresses: routes nobody asks for make every page of the panel slower.
        if (OwnRoutes::needed($this->id())) {
            $this->registerApiRoutes();
        }
        $this->registerRootRoutes($this->extensionPath('routes', 'root.php'));
        $this->registerCommands([TidyCommand::class]);
        $this->registerSchedule(function (Schedule $schedule): void {
            // Inside the schedule, and only when somebody signed up: a command would start the whole panel.
            $schedule->call(TidyCommand::now(...))->everyFifteenMinutes()->name('signup:tidy')->withoutOverlapping(15)->when(TidyCommand::waits(...));
            // People whose account is gone without the panel saying so.
            $schedule->call(TidyCommand::orphans(...))->hourlyAt(47)->name('signup:orphans')->withoutOverlapping(15)->when(TidyCommand::knows(...));
        });

        // "An account has been created for you" is for accounts an administrator makes. Who signed up knows it.
        Event::listen(function (NotificationSending $sending): ?bool {
            $letter = $sending->notification;

            return $letter instanceof AccountCreated && $letter->token === null && Person::query()->where('user_id', $letter->user->id)->exists() ? false : null;
        });
        User::deleted(function (User $user): void {
            Person::query()->where('user_id', $user->id)->delete();
        });
        // The accounts stay. What people were asked goes with the extension.
        Event::listen(function (ExtensionRemoved $removed): void {
            if ($removed->identifier === 'signup') {
                Schema::dropIfExists('signup_people');
                Schema::dropIfExists('signup_invites');
                DB::table('migrations')->whereIn('migration', ['2026_12_22_000000_create_signup_tables', '2026_12_24_000000_add_agreed_to_signup_people'])->delete();
            }
        });
    }
}
