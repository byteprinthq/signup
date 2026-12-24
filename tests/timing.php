<?php
// Can somebody tell from the time of the answer whether an address has an account? 30 questions each, in turns, over the real web server.
// docker cp tests/timing.php <panel>:/tmp/signup-timing.php && docker exec <panel> php /tmp/signup-timing.php
// It makes accounts called "suptime…" and removes them. The settings are put back at the end.
use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Contracts\Users\CreatesUsers;
use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\User;
use Signup\Limits;
use Signup\Options;
use Signup\Person;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['mail.default' => 'array', 'queue.default' => 'sync']);

$times = (int) ($argv[1] ?? 30);
$before = Extensions::settings('signup')->get('options');
$clean = function (): void {
    User::query()->where('username', 'like', 'suptime%')->get()->each->delete();
    Person::query()->where('email', 'like', '%@suptime.example')->delete();
};
$calm = function (): void {
    foreach (['127.0.0.1', bin2hex(substr(inet_pton('::1'), 0, 8))] as $who) {
        foreach (['tries', 'day'] as $what) {
            app(RateLimiter::class)->clear("signup:$what:".sha1($who));
        }
    }
};
$clean();
Extensions::settings('signup')->set('options', ['way' => 'approval', 'per_address' => 1000, 'tell' => false, 'names' => false] + Options::defaults());
$took = ['known' => [], 'waiting' => [], 'new' => []];
$bodies = [];
try {
    for ($n = 0; $n < $times; $n++) {
        app(CreatesUsers::class)->create(['username' => "suptime$n", 'email' => "known$n@suptime.example", 'name_first' => 'A', 'name_last' => 'B', 'password' => 'Aa1!'.Str::password(30), 'root_admin' => false]);
        Person::query()->create(['uuid' => (string) Str::uuid(), 'state' => Person::WAITING, 'username' => "suptimew$n", 'email' => "waiting$n@suptime.example", 'name_first' => 'A', 'name_last' => 'B', 'password' => 'x', 'language' => 'en', 'answers' => []]);
    }
    for ($n = 0; $n < $times; $n++) {
        $kinds = array_keys($took);
        shuffle($kinds);
        foreach ($kinds as $kind) {
            $calm();
            $jar = new CookieJar;
            $web = new Client(['base_uri' => 'http://localhost', 'cookies' => $jar, 'http_errors' => false]);
            do {
                $form = $web->get('/signup/form', ['headers' => ['Accept' => 'application/json']]);
                sleep((int) $form->getHeaderLine('Retry-After'));
            } while ($form->getStatusCode() === 429);
            usleep(3_100_000);
            $start = hrtime(true);
            $answer = $web->post('/signup/ask', ['headers' => ['Accept' => 'application/json', 'X-XSRF-TOKEN' => urldecode($jar->getCookieByName('XSRF-TOKEN')->getValue())],
                'json' => ['username' => "suptimex$n".substr($kind, 0, 1), 'email' => "$kind$n@suptime.example", 'password' => 'correct horse 9', 'ticket' => json_decode((string) $form->getBody(), true)['ticket']]]);
            if ($answer->getStatusCode() !== 202) {
                sleep((int) $answer->getHeaderLine('Retry-After'));
                echo "not counted, $kind $n: ", $answer->getStatusCode(), ' ', substr((string) $answer->getBody(), 0, 200), "\n";

                continue;
            }
            $took[$kind][] = (hrtime(true) - $start) / 1e6;
            $bodies[(string) $answer->getBody()] = true;
        }
    }
    foreach ($took as $kind => $all) {
        sort($all);
        $middle = $all[intdiv(count($all), 2)];
        printf("%-8s %d answers, middle %d ms, average %d ms, from %d to %d ms\n", $kind, count($all), $middle, array_sum($all) / count($all), $all[0], end($all));
        $took[$kind] = $all;
    }
    // How often a known address took longer than a new one, over all pairs. 0.5 is a coin.
    foreach (['known', 'waiting'] as $kind) {
        $longer = 0;
        foreach ($took[$kind] as $a) {
            foreach ($took['new'] as $b) {
                $longer += $a > $b ? 1 : ($a === $b ? 0.5 : 0);
            }
        }
        printf("%s took longer than new in %.2f of all pairs\n", $kind, $longer / max(1, count($took[$kind]) * count($took['new'])));
    }
    echo count($bodies), " different answers\n";
} finally {
    // The queue may still be at the last ones, and what it writes after the cleaning would stay.
    for ($n = 0; $n < 600 && Person::query()->where('email', 'like', 'new%@suptime.example')->count() < count($took['new']); $n++) {
        sleep(1);
    }
    sleep(15);
    $clean();
    $before === null ? Extensions::settings('signup')->forget('options') : Extensions::settings('signup')->set('options', $before);
}
