<?php

// What runs on the schedule of the panel, and when: nothing while the extension is not set up, the right minute once it is.
// Everything happens inside one database transaction that is taken back at the end, on a test panel with the extension installed.
// Never point it at a panel people use: the queue and the mails are stand-ins, the rows are not touched for good.
declare(strict_types=1);

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event as Job;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Pterodactyl\Models\User;
use Signup\Person;

const PREFIX = 'signup:';

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
// Starts the console of the panel, which is where extensions hand in their jobs.
$app->make(Kernel::class)->all();
Queue::fake();
Notification::fake();

$wrong = $asked = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ", json_encode($want), ', got ', json_encode($got), "\n";
    }
};
$job = fn (string $name): Job => collect($app->make(Schedule::class)->events())->first(fn (Job $one): bool => $one->description === $name)
    ?? throw new RuntimeException("no job $name");
$at = function (string $time): void {
    Carbon::setTestNow(Carbon::parse($time, 'UTC'));
    CarbonImmutable::setTestNow(CarbonImmutable::parse($time, 'UTC'));
};
// What the schedule would do at this time: the jobs whose minute it is and whose question is answered with yes.
$runs = function (string $time) use ($app, $at): array {
    $at($time);
    $names = collect($app->make(Schedule::class)->events())->filter(fn (Job $one): bool => str_starts_with((string) $one->description, PREFIX) && $one->isDue($app) && $one->filtersPass($app))
        ->map(fn (Job $one): string => substr((string) $one->description, strlen(PREFIX)))->sort()->values()->all();
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();

    return $names;
};
$times = ['2026-12-27 00:00:00', '2026-12-27 01:20:00', '2026-12-27 03:47:00', '2026-12-27 04:20:00', '2026-12-27 04:35:00', '2026-12-27 12:00:00', '2026-12-27 12:01:00', '2026-12-27 12:23:00', '2026-12-27 12:47:00'];
$word = strtolower(Str::random(8));

DB::beginTransaction();
try {
    DB::table('signup_people')->delete();
    foreach ($times as $time) {
        $is("nothing set up, $time", [], $runs($time));
    }
    $person = fn (string $state, array $more = []): Person => Person::query()->create(['uuid' => (string) Str::uuid(), 'state' => $state, 'username' => "quiet$word".Str::lower(Str::random(3)), 'email' => Str::lower(Str::random(9)).'@example.test',
        'name_first' => 'Quiet', 'name_last' => 'Test', 'language' => 'en', 'answers' => []] + $more);
    $joined = $person(Person::JOINED, ['user_id' => User::query()->value('id')]);
    $is('only people who joined: no tidying every quarter', [], $runs('2026-12-27 12:00:00'));
    $is('once an hour their accounts are looked for', ['orphans'], $runs('2026-12-27 12:47:00'));
    $gone = $person(Person::JOINED, ['user_id' => 4000000000]);
    $job('signup:orphans')->run($app);
    $is('who joined and whose account is gone is forgotten, the other stays', [false, true], [Person::query()->whereKey($gone->id)->exists(), Person::query()->whereKey($joined->id)->exists()]);

    $old = $person(Person::NEW, ['ends_at' => now()->subDay()]);
    DB::table('signup_people')->where('id', $old->id)->update(['created_at' => now()->subYear()]);
    $new = $person(Person::NEW, ['ends_at' => now()->addDay()]);
    $is('somebody waits: every quarter', [['tidy'], ['tidy'], []], [$runs('2026-12-27 12:00:00'), $runs('2026-12-27 12:15:00'), $runs('2026-12-27 12:01:00')]);
    $job('signup:tidy')->run($app);
    $is('who never confirmed is forgotten, who still can stays', [false, true], [Person::query()->whereKey($old->id)->exists(), Person::query()->whereKey($new->id)->exists()]);
} finally {
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
}
echo "$asked checked, ", $wrong === 0 ? 'all right' : "$wrong wrong", "\n";
exit($wrong === 0 ? 0 : 1);
