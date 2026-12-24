<?php

// What Zrzur Bot hears about people who wait. See tests/zstand.php for how to run it.
declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Pterodactyl\Models\User;
use Signup\Desk;
use Signup\Letter;
use Signup\Person;

require __DIR__.'/zstand.php';

$admins = User::query()->where('root_admin', true)->get();
$desk = app(Desk::class);
Person::query()->delete();
$wait = fn (string $name) => Person::query()->create(['uuid' => (string) Illuminate\Support\Str::uuid(), 'username' => $name, 'email' => "$name@example.com", 'name_first' => 'A', 'name_last' => 'B',
    'password' => 'x', 'language' => 'en', 'answers' => [], 'state' => Person::WAITING]);
$tell = function () use ($desk): void {
    RateLimiter::clear('signup:tell');
    Notification::fake();
    $desk->tell();
};

$bot(false);
$wait('first-person');
$tell();
$is('without the bot: nothing handed over', [], $heard());
$is("letters", $admins->count(), $letters(Letter::class));

$bot(true);
$connect($admins[0]);
if ($mode === 'stand') {
    ZrzurBot\Hand::$takes['waiting'] = true;
} else {
    $connect($admins[0], ['signup.waiting' => ['zrzur' => true, 'mail' => false]]);
}
$wait('second-person');
$tell();
$got = $heard('ar');
$mine = array_values(array_filter($got, fn ($one) => $one[1] === $admins[0]->id));
$is('one message for an administrator', 1, count($mine));
$is('it says who, no address', true, isset($mine[0]) && str_contains($mine[0][2], 'second') && $clean($mine[0][2]));
// The stand-in takes it for everybody; the real bot only for the one who is connected.
$is("letters", $mode === 'stand' ? 0 : $admins->count() - 1, $letters(Letter::class));
$tell();
$is('nobody new: nothing', [], $heard());

Signup\Options::all();
Pterodactyl\Facades\Extensions::settings('signup')->set('way', 'approval');
$new = $wait('third-person');
$new->update(['state' => Person::NEW]);
if ($mode === 'stand') {
    $before = count(ZrzurBot\Hand::$heard);
    $desk->confirmed($new);
    $events = array_values(array_filter(array_slice(ZrzurBot\Hand::$heard, $before), fn ($one) => $one[0] === 'event'));
    $is('the team hears of the new one once', [['signup.arrived', 'third-person']], array_map(fn ($one) => [$one[1], $one[3]['name']], $events));
}
$end();
