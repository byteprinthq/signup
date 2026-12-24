<?php
// The first server, for real, on the node of a test panel: php server.php <id of an egg>. Needs a running queue worker. Removes what it made.
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\{Server, User};
use Signup\{Desk, FirstServer, Options, Person};

$wrong = 0; $asked = 0;
$see = function (string $name, mixed $want, mixed $got) use (&$wrong, &$asked): void { $asked++; if ($want !== $got) { $wrong++; echo "WRONG $name: wanted ".json_encode($want).', got '.json_encode($got)."\n"; } };
$egg = (int) ($argv[1] ?? 0);
$settings = Extensions::settings('signup'); $before = $settings->get('options', []);
$set = fn (array $server) => $settings->set('options', ['way' => 'open', 'tell' => false, 'server' => $server + ['on' => true, 'egg' => $egg, 'memory' => 256, 'disk' => 512, 'cpu' => 50, 'limit' => FirstServer::made() + 1, 'name' => 'Home of :name'] + Options::defaults()['server']] + Options::defaults());
$join = function (string $name): Person {
    $person = Person::query()->create(['uuid' => (string) Str::uuid(), 'state' => 'new', 'username' => $name, 'email' => "$name@example.org", 'name_first' => 'Su', 'name_last' => 'Test', 'password' => Hash::make('correct horse 9'), 'language' => 'en', 'ends_at' => now()->addDay(), 'answers' => []]);
    app(Desk::class)->join($person);
    for ($n = 0; $n < 40 && $person->refresh()->server === null && $person->server_problem === null; $n++) usleep(500000);
    return $person;
};
$clean = function (): void {
    foreach (User::query()->where('username', 'like', 'supserver%')->get() as $user) {
        foreach (Server::query()->where('owner_id', $user->id)->get() as $server) app(Pterodactyl\Contracts\Servers\DeletesServers::class)->delete($server, true);
        $user->delete();
    }
    Person::query()->where('username', 'like', 'supserver%')->delete();
};
$clean();
try {
    $set([]);
    $see('template works', null, FirstServer::problem());
    $one = $join('supserver1');
    $server = Server::query()->where('uuid', $one->server)->first();
    echo 'state: '.json_encode([$server?->name, $server?->status, $one->server_problem])."\n";
    $see('server', ['Home of supserver1', $one->user_id, 256, 512, 50, $egg, 1], [$server?->name, $server?->owner_id, $server?->memory, $server?->disk, $server?->cpu, $server?->egg_id, $server?->backup_limit]);
    (new FirstServer($one->id))->handle(app(Pterodactyl\Contracts\Servers\CreatesServers::class));
    $see('never a second one', 1, Server::query()->where('owner_id', $one->user_id)->count());
    for ($n = 0; $n < 60 && $server?->refresh()->status !== null; $n++) sleep(1);
    $see('installed on the node', null, $server?->status);
    $two = $join('supserver2');
    $see('limit in all', [null, 'full', true], [$two->server, Str::contains((string) $two->server_problem, 'full') ? 'full' : $two->server_problem, $two->user_id !== null]);
    $set(['memory' => 1000000, 'limit' => 100]);
    $see('no room, still an account', ['no_room', true], (fn ($p) => [$p->server_problem, $p->user_id !== null])($join('supserver3')));
    $set(['on' => false]);
    $four = Person::query()->create(['uuid' => (string) Str::uuid(), 'state' => 'new', 'username' => 'supserver4', 'email' => 'supserver4@example.org', 'name_first' => 'Su', 'name_last' => 'Test', 'password' => Hash::make('correct horse 9'), 'language' => 'en', 'ends_at' => now()->addDay(), 'answers' => []]);
    app(Desk::class)->join($four); sleep(3);
    $see('off means none', [null, null], [$four->refresh()->server, $four->server_problem]);
} finally {
    $clean();
    $before === [] ? $settings->forget('options') : $settings->set('options', $before);
}
$see('nothing left', 0, Server::query()->where('name', 'like', 'Home of supserver%')->count());
echo "$asked asked, $wrong wrong\n";
exit($wrong ? 1 : 0);
