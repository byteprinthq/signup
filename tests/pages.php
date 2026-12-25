<?php
// Sign-up together with the extension Pages, both on, in a test panel that also has Sign-in. Everything runs inside this one process.
// As the web server's user: docker cp tests/pages.php <panel>:/tmp/signup-pages.php && docker exec -u nginx <panel> php /tmp/signup-pages.php
// It makes accounts called "supg…", a page "supg-…" and removes them. People who are there already are noted as agreed, so none of them is asked.
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pages\Pages;
use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionRepository;
use Signup\Invite;
use Signup\Options;
use Signup\Person;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$app->make(\Illuminate\Contracts\Console\Kernel::class)->all();
foreach ([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class, \Illuminate\Routing\Middleware\ThrottleRequests::class] as $skip) {
    $app->bind($skip, fn () => new class { public function handle($r, $n) { return $n($r); } });
}
config(['queue.default' => 'sync', 'mail.default' => 'array']);

$tag = bin2hex(random_bytes(3));
$asked = $wrong = 0;
$see = function (string $name, mixed $want, mixed $got) use (&$asked, &$wrong): void {
    $asked++;
    if ($want !== $got) { $wrong++; echo "WRONG $name: wanted ".json_encode($want, 320).', got '.substr((string) json_encode($got, 320), 0, 300)."\n"; }
};
$ask = function (?User $user, string $method, string $path, array $body = []) use ($app, $kernel): array {
    $r = Request::create($path, $method, server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT_LANGUAGE' => 'en'], content: json_encode($body));
    $app->instance('request', $r);
    $app['auth']->forgetGuards();
    // A request of the admin area leaves its guard behind in this one process.
    $app['auth']->shouldUse('web');
    // And whoever a confirmation signed in would stay so.
    $app['session']->driver()->flush();
    if ($user) $app['auth']->guard('web')->setUser($user);
    $a = $kernel->handle($r);
    $kernel->terminate($r, $a);

    return [$a->getStatusCode(), json_decode((string) $a->getContent(), true)];
};
$fields = fn (array $answer): array => array_column(array_column($answer[1]['errors'] ?? [], 'meta'), 'source_field');
$calm = function (): void {
    $limiter = app(\Illuminate\Cache\RateLimiter::class);
    foreach (['127.0.0.1'] as $who) foreach (['tries', 'day', 'code'] as $what) $limiter->clear("signup:$what:".sha1($who));
};

// Stopped from outside (a time limit), the end below still runs: a page left behind would hold everybody.
if (function_exists('pcntl_signal')) {
    pcntl_async_signals(true);
    pcntl_signal(SIGTERM, fn () => throw new RuntimeException('stopped'));
}

$admin = User::query()->where('root_admin', true)->orderBy('id')->firstOrFail();
$before = Extensions::settings('signup')->get('options', []);
$set = fn (array $more) => Options::save($more + ['way' => 'open', 'fields' => [], 'names' => false, 'per_address' => 1000, 'captcha' => 'none', 'captcha_site' => '', 'welcome' => '', 'tell' => false, 'domains' => []] + Options::defaults());
/** Fills in the form for one more person. */
$send = function (string $who, array $more = []) use ($ask, $calm, $tag): array {
    $calm();

    return $ask(null, 'POST', '/signup/ask', $more + ['ticket' => encrypt(['signup' => time() - 10, 'id' => Str::random()]), 'username' => "supg$who$tag", 'email' => "supg$who$tag@gmail.test", 'password' => 'correct horse 9', 'language' => 'en']);
};
$person = fn (string $who): ?Person => Person::query()->where('email', "supg$who$tag@gmail.test")->first();
$confirm = function (?Person $p) use ($ask): array { $a = $ask(null, 'POST', '/signup/confirm', ['uuid' => $p?->uuid, 'token' => $p?->token(), 'password' => 'correct horse 9']); if ($a[0] !== 200) echo 'WRONG confirm '.$a[0].' '.substr(json_encode($a[1]), 0, 200)."\n"; return $a; };
$account = fn (string $who): ?User => User::query()->where('username', "supg$who$tag")->first();
$a = '/api/admin/extensions/pages';
$page = null;
$provider = null;
try {
    $set([]);
    $new = $ask($admin, 'POST', "$a/pages", ['kind' => 'rules', 'slug' => "supg-$tag", 'title' => 'Rules of the test', 'language' => 'en']);
    $page = $new[1]['id'];
    $others = User::query()->where('root_admin', false)->pluck('id')->map(fn ($id): array => ['user_id' => $id, 'page_id' => $page, 'slug' => "supg-$tag", 'title' => 'test', 'version' => 4000000, 'language' => 'en', 'how' => 'signin', 'agreed_at' => now()])->all();
    DB::table('pagesx_agreements')->insert($others);
    $write = function (string $text, bool $again = false) use ($ask, $admin, $a, $page, $tag): void {
        $ask($admin, 'PUT', "$a/pages/$page", ['kind' => 'rules', 'slug' => "supg-$tag", 'main' => 'en', 'texts' => ['en' => ['title' => 'Rules of the test', 'body' => $text]],
            'audience' => 'all', 'footer' => false, 'menu' => false, 'signin' => false, 'noindex' => false, 'dated' => false, 'must' => true]);
        $ask($admin, 'POST', "$a/pages/$page/publish", ['ask' => $again]);
    };
    $write('Be kind.');
    $mine = fn (string $language = 'en'): ?array => array_find($ask(null, 'GET', "/signup/form?language=$language")[1]['pages'] ?? [], fn (array $one): bool => $one['id'] === $page);
    /** Every page that asks on this panel, ticked: others may have pages of their own at the same time. */
    $ticks = fn (): array => array_map(fn (array $one): array => ['id' => $one['id'], 'version' => $one['version']], Pages::required('en'));

    // The form names the page.
    $shown = $mine();
    $see('on the form', ['Rules of the test', 1], [$shown['title'] ?? null, $shown['version'] ?? null]);
    $see('no text in this language: the main one', 'Rules of the test', $mine('ru')['title'] ?? null);
    $see('and its address opens in that language', true, str_ends_with((string) ($mine('ru')['url'] ?? ''), "/pages/supg-$tag?lang=ru"));
    $see('the page opens', 200, $ask(null, 'GET', "/pages/supg-$tag?lang=ru")[0]);

    // Not ticked, ticked wrongly, changed meanwhile.
    $r = $send('a');
    $see('not ticked', [422, true], [$r[0], in_array("agreed.$page", $fields($r), true)]);
    foreach (['a word' => 'yes', 'no version' => [['id' => $page]], 'texts' => [['id' => (string) $page, 'version' => '1']]] as $name => $junk) {
        $see("ticked with $name", 422, $send('a', ['agreed' => $junk])[0]);
    }
    $old = $ticks();
    $write('Be very kind.');
    $r = $send('a', ['agreed' => $old]);
    $see('the page changed since the form was opened', [422, true], [$r[0], str_contains(json_encode($r[1]), 'has changed')]);
    $see('nothing is kept of these', null, $person('a'));

    // Ticked: kept with the request, written down when the account is made.
    $see('ticked', 202, $send('a', ['agreed' => $ticks()])[0]);
    $see('kept with the request', true, in_array(['id' => $page, 'version' => 2], $person('a')?->agreed ?? [], true));
    $see('nothing written down before the account', 0, DB::table('pagesx_agreements')->where('page_id', $page)->where('how', 'signup')->count());
    $see('confirmed', 'in', $confirm($person('a'))[1]['state'] ?? null);
    $see('has agreed', true, Pages::hasAgreed($account('a'), 'rules'));
    $see('written down as sign-up', [2, 'signup', 'en'], array_values((array) DB::table('pagesx_agreements')->where('user_id', $account('a')->id)->where('page_id', $page)->first(['version', 'how', 'language'])));

    // Waiting for an administrator: nothing changes meanwhile, and then the page is asked again meanwhile.
    $set(['way' => 'approval']);
    $send('b', ['agreed' => $ticks()]);
    $see('waits', 'waiting', $confirm($person('b'))[1]['state'] ?? null);
    $see('yes', 200, $ask($admin, 'POST', "/api/admin/extensions/signup/people/{$person('b')->id}/yes")[0]);
    $see('agreed after the yes', true, Pages::hasAgreed($account('b'), 'rules'));
    $send('c', ['agreed' => $ticks()]);
    $confirm($person('c'));
    $write('New rules.', true);
    $ask($admin, 'POST', "/api/admin/extensions/signup/people/{$person('c')->id}/yes");
    $see('asked again while waiting: the account is made', true, $account('c') !== null);
    $see('and Pages asks at the first visit', false, Pages::hasAgreed($account('c'), 'rules'));
    $send('d', ['agreed' => $ticks()]);
    $ask($admin, 'POST', "/api/admin/extensions/signup/people/{$person('d')->id}/yes");
    $see('let in unconfirmed: the ticks may be a stranger\'s', false, Pages::hasAgreed($account('d'), 'rules'));

    // With an invite.
    $set(['way' => 'invite']);
    Invite::query()->create(['code' => strtoupper("SUPG-$tag"), 'note' => 'supg test', 'uses' => 5]);
    $send('e', ['code' => "SUPG-$tag", 'agreed' => $ticks()]);
    $see('invite', 'in', $confirm($person('e'))[1]['state'] ?? null);
    $see('invite: agreed', true, Pages::hasAgreed($account('e'), 'rules'));

    // Pages switched off (the same way through the code as not installed): no tick box, and nothing is missing.
    $set([]);
    $repository = app(ExtensionRepository::class);
    $enabled = new ReflectionProperty(ExtensionRepository::class, 'enabled');
    $all = $repository->enabled();
    $enabled->setValue($repository, $all->except('pages'));
    $see('without Pages: no pages on the form', [], $ask(null, 'GET', '/signup/form')[1]['pages'] ?? null);
    $see('without Pages: no tick needed', 202, $send('f')[0]);
    $see('without Pages: in', 'in', $confirm($person('f'))[1]['state'] ?? null);
    // Ticked before it was switched off: nothing is written into it.
    $enabled->setValue($repository, $all);
    $send('g', ['agreed' => $ticks()]);
    $enabled->setValue($repository, $all->except('pages'));
    $see('switched off in between: in', 'in', $confirm($person('g'))[1]['state'] ?? null);
    $see('nothing written', 0, DB::table('pagesx_agreements')->where('user_id', $account('g')->id)->where('page_id', $page)->count());
    $enabled->setValue($repository, $all);

    // Accounts made through Sign-in never see this form: Pages asks them at their first visit.
    if (class_exists(\Signin\People::class)) {
        $provider = new \Signin\Provider(['slug' => "supg-$tag", 'kind' => 'oidc', 'label' => 'supg test', 'client_id' => 'x', 'enabled' => false, 'main' => false, 'addresses' => [], 'fields' => [], 'rules' => [], 'position' => 99]);
        $provider->save();
        $identity = new \Signin\Identity($tag, "supgs$tag", "supgs$tag", "supgs$tag@gmail.test", true);
        $create = new ReflectionMethod(\Signin\People::class, 'create');
        $user = $create->invoke(app(\Signin\People::class), $provider, $identity, $identity->email);
        $see('Sign-in makes the account', true, $user->exists);
        $see('and Pages asks', true, in_array($page, array_column($ask($user, 'GET', '/pages/links.json')[1]['agree'], 'id'), true));
    } else {
        echo "Sign-in is not installed: its way is not tried\n";
    }
} finally {
    if ($provider) {
        DB::table('signin_links')->where('provider_id', $provider->id)->delete();
        DB::table('signin_providers')->where('id', $provider->id)->delete();
    }
    foreach (User::query()->where('username', 'like', "supg%$tag%")->get() as $user) {
        DB::table('signin_accounts')->where('user_id', $user->id)->delete();
        $user->delete();
    }
    Person::query()->where('email', 'like', "supg%$tag%")->delete();
    Invite::query()->where('code', strtoupper("SUPG-$tag"))->delete();
    if ($page) {
        DB::table('pagesx_agreements')->where('page_id', $page)->delete();
        DB::table('pagesx_pages')->where('id', $page)->delete();
        Pages::changed();
    }
    $settings = Extensions::settings('signup');
    $before === [] ? $settings->forget('options') : $settings->set('options', $before);
    $calm();
}
echo "$asked asked, $wrong wrong\n";
exit($wrong ? 1 : 0);
