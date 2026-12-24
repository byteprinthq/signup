<?php
// Pretended people, to look at the pages. people.php in | people.php out. Only for a test panel.
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\User;
use Signup\{Desk, Invite, Options, Person};

$who = [['mara.lind', 'Mara', 'Lind', 'waiting', 'A friend plays here', 'Survival'], ['tomasz', 'Tomasz', 'Wrona', 'waiting', 'Found you on a list', 'Creative'], ['yusuf_k', 'Yusuf', 'Kaya', 'joined', 'School', 'Survival'], ['elenapetrova', 'Elena', 'Petrova', 'joined', 'Elias told me', 'Minigames'], ['noor', 'Noor', 'Haddad', 'joined', 'School', 'Creative'], ['oskar.berg', 'Oskar', 'Berg', 'new', 'A friend', 'Survival']];
foreach ($who as [$name]) { User::query()->where('username', $name)->get()->each->delete(); Person::query()->where('username', $name)->delete(); }
Invite::query()->whereIn('note', ['Class 7b', 'Elias', 'Summer party'])->delete();
Extensions::settings('signup')->forget('options');
if (($argv[1] ?? '') !== 'in') { exit; }
$fields = [['key' => 'howfound', 'kind' => 'text', 'label' => 'How did you find us?', 'help' => 'One line is enough.', 'required' => true, 'options' => [], 'url' => ''], ['key' => 'whatplay', 'kind' => 'choice', 'label' => 'What do you play?', 'help' => '', 'required' => false, 'options' => ['Survival', 'Creative', 'Minigames'], 'url' => ''], ['key' => 'ourrules', 'kind' => 'agree', 'label' => 'I have read the rules and agree.', 'help' => '', 'required' => true, 'options' => [], 'url' => 'https://example.com/rules']];
Extensions::settings('signup')->set('options', ['tell' => false, 'fields' => $fields, 'welcome' => "Good to have you here.\nAsk in the chat if you need anything."] + Options::defaults());
$class = Invite::query()->create(['code' => Invite::code(), 'note' => 'Class 7b', 'uses' => 30, 'used' => 12, 'ends_at' => now()->addDays(20)]);
Invite::query()->create(['code' => 'SUMMER-2026', 'note' => 'Summer party', 'uses' => null, 'used' => 41, 'ends_at' => now()->subDays(100)]);
Invite::query()->create(['code' => Invite::code(), 'note' => 'Elias', 'uses' => 1, 'used' => 0]);
config(['mail.default' => 'array']);
foreach ($who as $n => [$name, $first, $last, $state, $from, $play]) {
    $person = Person::query()->create(['uuid' => (string) Str::uuid(), 'state' => 'new', 'username' => $name, 'email' => "$name@example.org", 'name_first' => $first, 'name_last' => $last, 'password' => Hash::make('correct horse 9'), 'language' => ['de', 'en', 'en', 'ru', 'ar', 'en'][$n], 'invite_id' => $n === 2 ? $class->id : null, 'invite_code' => $n === 2 ? $class->code : null, 'ends_at' => now()->addDay(),
        'answers' => [['key' => 'howfound', 'kind' => 'text', 'label' => 'How did you find us?', 'value' => $from], ['key' => 'whatplay', 'kind' => 'choice', 'label' => 'What do you play?', 'value' => $play], ['key' => 'ourrules', 'kind' => 'agree', 'label' => 'I have read the rules and agree.', 'value' => true, 'url' => 'https://example.com/rules']]]);
    $person->forceFill(['created_at' => now()->subHours(7 * $n + 2)])->save();
    if ($state === 'waiting') { $person->update(['state' => 'waiting', 'confirmed_at' => now()]); }
    if ($state === 'joined') { app(Desk::class)->join($person, $n === 2 ? null : User::query()->where('username', 'admin')->first()); }
}
