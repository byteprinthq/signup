<?php
// Asks every route as nobody, as a person and as an administrator, with right and wrong input, on a test panel.
// docker cp tests/rules.php <panel>:/tmp/signup-rules.php && docker exec <panel> php /tmp/signup-rules.php
// It makes accounts called "suptest…" and removes them. The settings are put back at the end.
use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Models\User;
use Signup\Invite;
use Signup\Limits;
use Signup\Options;
use Signup\Person;
use Signup\Words;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$app->bind(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, fn () => new class { public function handle($r, $n) { return $n($r); } });

$asked = $wrong = 0;
$see = function (string $name, mixed $want, mixed $got) use (&$asked, &$wrong): void {
    $asked++;
    if ($want !== $got) { $wrong++; echo "WRONG $name: wanted ".json_encode($want).', got '.json_encode($got)."\n"; }
};
$ask = function (?User $user, string $method, string $path, array $body = [], string $area = 'admin') use ($app, $kernel): array {
    $r = Request::create("/api/$area/extensions/signup$path", $method, server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], content: json_encode($body));
    $app->instance('request', $r); $app['auth']->forgetGuards(); if ($user) $app['auth']->guard('web')->setUser($user);
    $a = $kernel->handle($r);
    return [$a->getStatusCode(), json_decode((string) $a->getContent(), true)];
};
/** A browser of its own, with its own cookies. */
$browser = function (): Closure {
    $jar = new CookieJar; $web = new Client(['base_uri' => 'http://localhost', 'cookies' => $jar, 'http_errors' => false, 'allow_redirects' => false]);
    return function (string $method, string $path, array $body = []) use ($web, $jar): array {
        // Every form is good for one request, so each gets its own unless the test wants a certain one.
        if ($path === '/ask') $body += ['ticket' => encrypt(['signup' => time() - 10, 'id' => Str::random()])];
        $token = $jar->getCookieByName('XSRF-TOKEN')?->getValue();
        $send = fn () => $web->request($method, "/signup$path", ['headers' => array_filter(['Accept' => 'application/json', 'Accept-Language' => 'fr', 'X-XSRF-TOKEN' => $token === null ? null : urldecode($token)])] + ($method === 'GET' ? [] : ['json' => $body]));
        $a = $send();
        // The panel itself lets one address ask 120 times a minute, and says how long to wait. Our own limits do not.
        for ($n = 0; $n < 3 && ($wait = (int) $a->getHeaderLine('Retry-After')); $n++) { sleep($wait + 1); $a = $send(); }
        return [$a->getStatusCode(), json_decode((string) $a->getBody(), true), $a->getHeaderLine('Location')];
    };
};
$fields = fn (array $answer): array => array_column(array_column($answer[1]['errors'] ?? [], 'meta'), 'source_field');
$admin = User::query()->where('username', 'admin')->firstOrFail();
$friend = User::query()->where('username', 'friend')->firstOrFail();
// Stopped from outside (a time limit), the end below still runs and puts the settings back.
if (function_exists('pcntl_signal')) {
    pcntl_async_signals(true);
    pcntl_signal(SIGTERM, fn () => throw new RuntimeException('stopped'));
}
$before = Extensions::settings('signup')->get('options', []);
$secretBefore = Options::captchaSecret();
/** Every limit starts anew. */
$calm = function (array $emails = []): void {
    $limiter = app(\Illuminate\Cache\RateLimiter::class);
    foreach (['127.0.0.1', bin2hex(substr(inet_pton('::1'), 0, 8))] as $who) foreach (['tries', 'day', 'code'] as $what) $limiter->clear("signup:$what:".sha1($who));
    foreach ($emails as $who) foreach (['wait', 'mail-hour', 'mail-day'] as $what) $limiter->clear("signup:$what:".sha1($who));
};
$set = function (array $more) use ($ask, $admin): array {
    return $ask($admin, 'PUT', '/options', $more + ['way' => 'open', 'fields' => [], 'names' => true, 'per_address' => 1000, 'captcha' => 'none', 'captcha_site' => '', 'welcome' => '', 'tell' => false, 'domains' => []] + Options::defaults());
};
/** The rest happens in the queue. Waits until it has written down what became of the request for this address. */
$mark = (int) ActivityLog::query()->max('id');
$done = function (string $email) use (&$mark): ?ActivityLog {
    for ($n = 0; $n < 240; $n++) {
        $log = ActivityLog::query()->where('id', '>', $mark)->whereIn('event', ['admin:signup.ask', 'admin:signup.again'])->latest('id')->get()->first(fn ($one) => ($one->properties['email'] ?? '') === $email);
        if ($log !== null) return $log;
        usleep(250000);
    }
    echo "the queue did not get to $email in a minute\n";
    return null;
};
$clean = function (): void {
    foreach (User::query()->where('username', 'like', 'suptest%')->get() as $user) $user->delete();
    Person::query()->where('username', 'like', 'suptest%')->delete();
    Invite::query()->where('note', 'suptest')->delete();
};
$clean();

try {
    // Rights: nobody and people without the administrator's right get nothing.
    foreach ([['GET', ''], ['GET', '/count'], ['GET', '/people?state=new'], ['POST', '/people/1/yes'], ['POST', '/people/1/no'], ['GET', '/users/1'], ['GET', '/invites'], ['POST', '/invites'], ['DELETE', '/invites/1'], ['GET', '/options'], ['PUT', '/options']] as [$method, $path]) {
        $see("nobody $method $path", 401, $ask(null, $method, $path)[0]);
        $see("person $method $path", 403, $ask($friend, $method, $path)[0]);
    }
    $see('welcome nobody', 401, $ask(null, 'GET', '/welcome', area: 'client')[0]);
    $see('welcome person', [200, ['text' => null]], $ask($friend, 'GET', '/welcome', area: 'client'));

    $see('words', ['التسجيل', '注册', 'Sign-up'], array_map(fn ($l) => $ask($friend, 'GET', "/words/$l", area: 'client')[1]['words']['title'] ?? null, ['ar', 'zh', 'xx']));
    $see('words nobody', 401, $ask(null, 'GET', '/words/ar', area: 'client')[0]);

    // Settings.
    $see('settings', 200, $set([])[0]);
    $field = ['key' => 'abcd', 'kind' => 'text', 'label' => 'From where?', 'help' => '', 'required' => true, 'options' => [], 'url' => ''];
    foreach ([
        'way' => ['way' => 'all'], 'no domain' => ['way' => 'domains'], 'bad domain' => ['way' => 'domains', 'domains' => ['no spaces.com']], 'domain deep' => ['domains' => [['a']]],
        'names' => ['names' => 'yes'], 'hours' => ['link_hours' => 0], 'days' => ['keep_days' => 100], 'text number' => ['per_address' => '5'], 'captcha without keys' => ['captcha' => 'turnstile'],
        'field kind' => ['fields' => [['kind' => 'html'] + $field]], 'field script' => ['fields' => [['kind' => 'agree', 'url' => 'javascript:alert(1)'] + $field]], 'field other host' => ['fields' => [['kind' => 'agree', 'url' => '//evil.example'] + $field]],
        'field twice' => ['fields' => [$field, $field]], 'field more' => ['fields' => [$field + ['root_admin' => true]]], 'field choice empty' => ['fields' => [['kind' => 'choice'] + $field]], 'many fields' => ['fields' => array_map(fn ($n) => ['key' => "abcd$n"] + $field, range(1, 11))],
        'server no egg' => ['server' => ['on' => true] + Options::defaults()['server']], 'server unlimited' => ['server' => ['memory' => 0] + Options::defaults()['server']], 'server more' => ['server' => ['owner_id' => 1] + Options::defaults()['server']], 'server egg' => ['server' => ['on' => true, 'egg' => 99999] + Options::defaults()['server']],
    ] as $name => $more) $see("settings $name", 422, $set($more)[0]);
    $see('secret', 200, $set(['captcha' => 'turnstile', 'captcha_site' => 'site', 'captcha_secret' => 'very-secret'])[0]);
    [, $shown] = $ask($admin, 'GET', '/options');
    $see('secret not shown', [true, false], [$shown['secret'], str_contains(json_encode($shown), 'very-secret')]);
    $see('secret encrypted', false, str_contains((string) DB::table('extension_settings')->where('extension', 'signup')->get()->toJson(), 'very-secret'));

    // The form and the short links.
    $set(['fields' => [$field, ['key' => 'pick', 'kind' => 'choice', 'required' => false, 'options' => ['a', 'b']] + $field, ['key' => 'terms', 'kind' => 'agree', 'url' => 'https://example.com/terms'] + $field]]);
    $calm();
    $one = $browser();
    [$status, $form] = $one('GET', '/form?language=ar');
    $see('form', [200, 'ar', 'إنشاء حساب'], [$status, $form['language'], $form['words']['title']]);
    // The browser of this test speaks French. A page has one language, and that is the panel's; with Languages it is the one of the browser.
    $page = is_dir('/app/extensions/languages') ? 'fr' : Words::known(config('app.locale'));
    $see('form without a language', $page, $one('GET', '/form')[1]['language']);
    $see('form other names', ['zh-Hans', 'de', 'en'], array_map(fn (string $as): string => $one('GET', "/form?language=$as")[1]['language'], ['zh', 'de-AT', 'it']));
    $see('form strange language', $page, $one('GET', '/form?language[]=x')[1]['language']);
    $see('link', '/auth/login#signup', strstr($one('GET', '')[2], '/auth'));
    $see('link invite', '/auth/login#signup/invite/ABCD', strstr($one('GET', '/invite/ABCD')[2], '/auth'));
    $see('link strange', '', $one('GET', '/invite/%3Cscript%3E')[2]);
    $see('no csrf', 419, (new Client(['base_uri' => 'http://localhost', 'http_errors' => false]))->post('/signup/ask', ['json' => ['x' => 1], 'headers' => ['Accept' => 'application/json']])->getStatusCode());

    // Asking.
    $mail = 'suptest1@gmail.test';
    $good = ['username' => 'SupTest1', 'email' => 'SupTest1@Gmail.test', 'name_first' => 'Sam', 'name_last' => 'Test', 'password' => 'correct horse 9', 'answers' => ['abcd' => 'A friend', 'terms' => true], 'language' => 'de'];
    foreach ([
        'username' => ['username' => 'a b'], 'username ' => ['username' => 'ad'], 'username  ' => ['username' => 'admin'], 'username   ' => ['username' => ['x']], 'email' => ['email' => 'nope'], 'email ' => ['email' => 'x@mailinator.com'], 'email  ' => ['email' => 'x@sub.mailinator.com'], 'email   ' => ['email' => ['a@b.de']], 'email    ' => ['email' => '-x@gmail.test'],
        'password' => ['password' => 'short'], 'password ' => ['password' => ['a']], 'name_first' => ['name_first' => ''], 'answers.abcd' => ['answers' => ['terms' => true]], 'answers.abcd ' => ['answers' => ['abcd' => ['x'], 'terms' => true]], 'answers.terms' => ['answers' => ['abcd' => 'x']], 'answers.terms ' => ['answers' => ['abcd' => 'x', 'terms' => 'yes']], 'answers.pick' => ['answers' => ['abcd' => 'x', 'terms' => true, 'pick' => 'c']],
        'form' => ['ticket' => encrypt(['signup' => time() + 3600, 'id' => 'a'])], 'form ' => ['ticket' => 'x'], 'form  ' => ['ticket' => encrypt(['signup' => time() - 30000, 'id' => 'a'])], 'form   ' => ['ticket' => encrypt(['signup' => time() - 10])], 'name_last' => ['name_last' => str_repeat('é', 81)], 'name_last ' => ['name_last' => "\u{202E}\u{200B}\n"], 'username    ' => ['username' => str_repeat('a', 61)], 'username     ' => ['username' => '<b>sam</b>'], 'answers.abcd  ' => ['answers' => ['abcd' => "\u{200B}", 'terms' => true]], 'answers.abcd   ' => ['answers' => ['abcd' => str_repeat('x', 501), 'terms' => true]], 'code' => ['code' => 'WRONG-CODE'],
    ] as $name => $more) { $calm(); $a = $one('POST', '/ask', $more + $good); $see("ask $name", [422, [trim($name)]], [$a[0], $fields($a)]); }
    $see('none of these is kept', 0, Person::query()->where('username', 'like', 'suptest%')->count());
    $calm([$mail]);
    $see('trap', [202, 0], [$one('POST', '/ask', ['website' => 'https://spam.example'] + $good)[0], Person::query()->where('email', $mail)->count()]);
    $calm([$mail]);
    $new = $one('POST', '/ask', ['root_admin' => true, 'state' => 'joined', 'user_id' => 1, 'external_id' => 'x', 'name_first' => "Sam\u{202E}\n <b>Zoë</b>", 'ticket' => $ticket = encrypt(['signup' => time() - 10, 'id' => Str::random()])] + $good);
    $log = $done($mail);
    $person = Person::query()->where('email', $mail)->first();
    $see('ask', [202, 'new', 'suptest1', 'de', null], [$new[0], $person?->state, $person?->username, $person?->language, $person?->user_id]);
    $see('written down from where', [true, true], [($log?->ip ?? '') !== '', ($log->properties['ip'] ?? null) === $log?->ip]);
    $see('no hidden signs in names', 'Sam <b>Zoë</b>', $person?->name_first);
    $calm([$mail]);
    $see('the same form again hears the same', [202, 1], [$one('POST', '/ask', ['ticket' => $ticket] + $good)[0], Person::query()->where('email', $mail)->count()]);
    $a = $one('POST', '/ask', ['ticket' => $ticket, 'email' => 'suptest1b@gmail.test'] + $good);
    $see('a form is good once', [422, ['form']], [$a[0], $fields($a)]);
    $other = $browser(); $other('GET', '/form');
    $ticket = encrypt(['signup' => time() - 10, 'id' => Str::random()]);
    $other('POST', '/ask', ['ticket' => $ticket, 'password' => 'short'] + $good);
    $see('but not used up by a mistake', 202, $other('POST', '/ask', ['ticket' => $ticket, 'username' => 'suptest1c', 'email' => 'suptest1c@gmail.test'] + $good)[0]);
    $done('suptest1c@gmail.test');
    $see('no account yet', false, User::query()->where('email', $mail)->exists());
    $see('no password in the open', [true, false], [Hash::check('correct horse 9', $person->password), str_contains(json_encode($ask($admin, 'GET', '/people?state=new')[1]), $person->password)]);
    $calm(['friend@example.test']);
    $known = $browser(); $known('GET', '/form');
    $began = microtime(true);
    $a = $known('POST', '/ask', ['email' => 'friend@example.test', 'username' => 'suptest9'] + $good);
    $see('a known address hears the same', [$new[0], $new[1]], [$a[0], $a[1]]);
    $done('friend@example.test');
    $see('and is not kept', 0, Person::query()->where('email', 'friend@example.test')->count());
    $see('again waits', [202, true], [$known('POST', '/again')[0], $known('POST', '/again')[1]['wait'] > 50 - (microtime(true) - $began)]);
    $stranger = $browser(); $stranger('GET', '/form');
    $see('again without asking', 202, $stranger('POST', '/again')[0]);

    // Confirming.
    $link = ['uuid' => $person->uuid, 'token' => $person->token()];
    $see('confirm wrong token', 'gone', $one('POST', '/confirm', ['token' => str_repeat('a', 64)] + $link)[1]['state']);
    $see('confirm nothing', 'gone', $one('POST', '/confirm', ['uuid' => ['x'], 'token' => ['y']])[1]['state']);
    $see('another browser', ['state' => 'password', 'username' => 'suptest1'], $stranger('POST', '/confirm', $link)[1]);
    $see('another browser, wrong password', [422, ['password']], (function () use ($stranger, $link, $fields) { $a = $stranger('POST', '/confirm', $link + ['password' => 'x']); return [$a[0], $fields($a)]; })());
    $person->update(['ends_at' => now()->subMinute()]);
    $see('late', 'late', $one('POST', '/confirm', $link)[1]['state']);
    $calm([$mail]);
    $see('late, again', 202, $one('POST', '/again', $link)[0]);
    for ($n = 0; $n < 240 && ! $person->refresh()->ends_at->isFuture(); $n++) usleep(250000);
    $see('late, again, works', true, $person->refresh()->ends_at->isFuture());
    $a = $stranger('POST', '/confirm', $link + ['password' => 'correct horse 9']);
    $user = User::query()->where('email', $mail)->first();
    $see('in', ['in', 'suptest1', false, null], [$a[1]['state'] ?? $a, $user?->username, $user?->root_admin, $user?->external_id]);
    $see('the password is the one chosen', true, Hash::check('correct horse 9', (string) $user?->password));
    $person->refresh();
    $see('joined', ['joined', null, $user?->id], [$person->state, $person->password, $person->user_id]);
    $see('answers', ['From where?', 'https://example.com/terms'], [$person->answers[0]['label'], $person->answers[1]['url']]);
    $see('signed in already', 409, $stranger('POST', '/ask', $good)[0]);
    $see('second click', 'joined', $one('POST', '/confirm', $link)[1]['state']);
    $see('the page of the user', 'A friend', $ask($admin, 'GET', "/users/{$user->id}")[1]['person']['answers'][0]['value'] ?? null);

    // The welcome is shown to this person only, once.
    $set(['welcome' => 'Hi there']);
    $see('welcome', 'Hi there', $ask($user, 'GET', '/welcome', area: 'client')[1]['text']);
    $see('welcome friend', null, $ask($friend, 'GET', '/welcome', area: 'client')[1]['text']);
    $ask($user, 'DELETE', '/welcome', area: 'client');
    $see('welcome closed', null, $ask($user, 'GET', '/welcome', area: 'client')[1]['text']);

    // Invites.
    $set(['way' => 'invite']);
    foreach (['short' => ['code' => 'abc'], 'signs' => ['code' => 'ABCDEFG<H>'], 'uses' => ['uses' => 0], 'past' => ['ends_at' => '2020-01-01'], 'long note' => ['note' => str_repeat('x', 200)]] as $name => $more) $see("invite $name", 422, $ask($admin, 'POST', '/invites', $more)[0]);
    [$status, $invite] = $ask($admin, 'POST', '/invites', ['note' => 'suptest', 'uses' => 1]);
    $see('invite', [201, 1, true], [$status, preg_match('/^[2-9A-Z]{4}(-[2-9A-Z]{4}){2}$/', $invite['code']), $invite['open']]);
    $see('own code', 'SUPTEST-CLUB', $ask($admin, 'POST', '/invites', ['note' => 'suptest', 'code' => 'suptest-club'])[1]['code']);
    $see('own code twice, written another way', 422, $ask($admin, 'POST', '/invites', ['note' => 'suptest', 'code' => 'SUPTESTCLUB'])[0]);
    $see('own code of dashes', 422, $ask($admin, 'POST', '/invites', ['note' => 'suptest', 'code' => '---------'])[0]);
    $see('own code twice', 422, $ask($admin, 'POST', '/invites', ['note' => 'suptest', 'code' => 'SUPTEST-CLUB'])[0]);
    // The end is read back in the panel's own zone, so it has to be stored in it: the moment stays the same wherever the panel stands.
    [$zone, $php] = [config('app.timezone'), date_default_timezone_get()];
    foreach (['UTC', 'Europe/Berlin', 'America/New_York'] as $other) {
        config(['app.timezone' => $other]); date_default_timezone_set($other);
        [, $until] = $ask($admin, 'POST', '/invites', ['note' => 'suptest', 'ends_at' => '2030-06-01T12:00:00+02:00']);
        $see("end of an invitation, $other", strtotime('2030-06-01T10:00:00Z'), Invite::query()->find($until['id'] ?? 0)?->ends_at?->getTimestamp());
        $ask($admin, 'DELETE', '/invites/'.($until['id'] ?? 0));
    }
    config(['app.timezone' => $zone]); date_default_timezone_set($php);
    $calm();
    $a = $one('POST', '/ask', ['username' => 'suptest2', 'email' => 'suptest2@gmail.test'] + $good);
    $see('needs a code', [422, ['code']], [$a[0], $fields($a)]);
    $join = function (string $n, array $more = []) use ($browser, $good, $calm, $done): array {
        $calm(["suptest$n@gmail.test"]); $b = $browser(); $b('GET', '/form');
        $a = $b('POST', '/ask', $more + ['username' => "suptest$n", 'email' => "suptest$n@gmail.test"] + $good);
        $email = strtolower($more['email'] ?? "suptest$n@gmail.test");
        if ($a[0] === 202) $done($email);
        $p = Person::query()->where('email', $email)->latest('id')->first();
        return [$a, $p, fn (array $x = []) => $b('POST', '/confirm', $x + ['uuid' => $p?->uuid, 'token' => $p?->token()])];
    };
    [, , $two] = $join('2', ['code' => strtolower($invite['code'])]);
    foreach (['with blanks' => str_replace('-', ' ', $invite['code']), 'without dashes' => str_replace('-', '', $invite['code']), 'long dashes' => ' '.str_replace('-', "\u{2013}", $invite['code']).' '] as $name => $code) $see("code $name", $invite['id'], Invite::find($code)?->id);
    $see('no code is no invite', null, Invite::find(' - '));
    [, , $three] = $join('3', ['code' => $invite['code']]);
    $see('invite opens', 'in', $two()[1]['state'] ?? null);
    $see('invite counted', 1, Invite::query()->find($invite['id'])->used);
    $a = $three(); $see('one use is one use', [422, ['invite']], [$a[0], $fields($a)]);
    $see('no account from it', false, User::query()->where('username', 'suptest3')->exists());
    $see('another invite helps', 'in', $three(['code' => 'SUPTEST-CLUB'])[1]['state'] ?? null);
    $calm(); for ($n = 0; $n < 10; $n++) $one('POST', '/ask', ['code' => "WRONG$n"] + $good);
    $see('guessing codes ends', 429, $one('POST', '/ask', ['code' => 'SUPTEST-CLUB'] + $good)[0]);
    $see('remove invite', 204, $ask($admin, 'DELETE', "/invites/{$invite['id']}")[0]);

    // Domains.
    $set(['way' => 'domains', 'domains' => ['@School.Example']]);
    [$a] = $join('4'); $see('other domain', [422, ['email']], [$a[0], $fields($a)]);
    [$a] = $join('4', ['email' => 'suptest4@mail.school.example']); $see('right domain', 202, $a[0]);
    [$a] = $join('4', ['email' => 'suptest4@notschool.example']); $see('looks like it', 422, $a[0]);
    [$a] = $join('5', ['code' => 'SUPTEST-CLUB']); $see('invite goes past domains', 202, $a[0]);

    // An administrator decides.
    $set(['way' => 'approval']);
    [, $p6, $six] = $join('6'); [, $p7, $seven] = $join('7'); [, $p8] = $join('8');
    $see('waits', [200, 'waiting'], [$six()[0], $p6->refresh()->state]); $seven();
    $see('no account while waiting', false, User::query()->where('username', 'suptest6')->exists());
    [$a] = $join('9', ['username' => 'suptest6']); $see('the name is kept for who waits', [422, ['username']], [$a[0], $fields($a)]);
    $see('yes', 200, $ask($admin, 'POST', "/people/{$p6->id}/yes")[0]);
    $see('yes twice', 409, $ask($admin, 'POST', "/people/{$p6->id}/yes")[0]);
    $see('account after yes', true, Hash::check('correct horse 9', (string) User::query()->where('username', 'suptest6')->value('password')));
    $see('no', 204, $ask($admin, 'POST', "/people/{$p7->id}/no", ['reason' => 'Full'])[0]);
    $see('no keeps no password', ['refused', null], [$p7->refresh()->state, $p7->password]);
    $see('refused link', 'gone', $seven()[1]['state']);
    $see('unconfirmed, let in by hand', 'joined', $ask($admin, 'POST', "/people/{$p8->id}/yes")[1]['state'] ?? null);
    $see('nobody there', 404, $ask($admin, 'POST', '/people/999999/yes')[0]);
    $see('people wrong state', 422, $ask($admin, 'GET', '/people?state=x')[0]);
    $see('search is no pattern', 0, $ask($admin, 'GET', '/people?state=joined&search=%25')[1]['total']);

    // The name was taken in between.
    $set([]);
    [, $pa, $ten] = $join('10'); $pa->update(['username' => 'admin']);
    $a = $ten(); $see('name taken since', [422, ['username']], [$a[0], $fields($a)]);
    $see('with another name', ['in', true], [$ten(['username' => 'suptest10b'])[1]['state'] ?? null, User::query()->where('username', 'suptest10b')->exists()]);

    // Closed, and limits.
    $set(['way' => 'closed']);
    $see('how many', ['3 أحرف على الأقل.', '12 حرفًا على الأقل.', 'Не меньше 8 символов.', 'Не меньше 21 символа.', 'At least 1 character.', '至少 8 个字符。'], [Words::say('pass_min', ['count' => 3], 'ar'), Words::say('pass_min', ['count' => 12], 'ar'), Words::say('pass_min', ['count' => 8], 'ru'), Words::say('pass_min', ['count' => 21], 'ru'), Words::say('pass_min', ['count' => 1], 'en'), Words::say('pass_min', ['count' => 8], 'zh-Hans')]);
    $see('how many hours', [true, true, true], [str_contains(Words::say('confirm.after', ['hours' => 1], 'en', 'mail'), '1 hour.'), str_contains(Words::say('confirm.after', ['hours' => 48], 'ru', 'mail'), '48 часов'), str_contains(Words::say('confirm.after', ['hours' => 5], 'ar', 'mail'), '5 ساعات')]);
    $see('closed', 403, $join('11')[0][0]);
    $set(['per_address' => 1]);
    $calm(); $b = $browser(); $b('GET', '/form');
    $see('first of the day', 202, $b('POST', '/ask', ['username' => 'suptest12', 'email' => 'suptest12@gmail.test'] + $good)[0]);
    $done('suptest12@gmail.test');
    $see('second of the day', 429, $b('POST', '/ask', ['username' => 'suptest13', 'email' => 'suptest13@gmail.test'] + $good)[0]);
    $calm(); $last = 0; for ($n = 0; $n < 41; $n++) $last = $b('POST', '/confirm', [])[0];
    $see('tries end', 429, $last);
    $see('same home, other IPv6', true, Limits::address('2001:db8:1:2::1') === Limits::address('2001:db8:1:2:ffff::9'));
    $see('other home', false, Limits::address('2001:db8:1:2::1') === Limits::address('2001:db8:1:3::1'));

    // Who never confirmed is forgotten, everybody else stays.
    $old = Person::query()->where('username', 'suptest12')->first(); $old->forceFill(['created_at' => now()->subDays(10), 'ends_at' => now()->subDays(8)])->save();
    \Illuminate\Support\Facades\Artisan::call('signup:tidy');
    $see('tidy', [0, true], [Person::query()->whereKey($old->id)->count(), Person::query()->where('username', 'suptest6')->exists()]);
    $id = User::query()->where('username', 'suptest6')->value('id'); User::query()->find($id)->delete();
    $see('answers go with the account', 0, Person::query()->where('user_id', $id)->count());
    $see('domain list', [true, true, false, false], [Options::listed('a@x.de', ['x.de']), Options::listed('a@b.x.de', ['x.de']), Options::listed('a@ax.de', ['x.de']), Options::listed('a@x.de.evil', ['x.de'])]);
} finally {
    $clean(); $calm();
    $settings = Extensions::settings('signup');
    $before === [] ? $settings->forget('options') : $settings->set('options', $before);
    $secretBefore === '' ? $settings->forget('captcha_secret') : $settings->setSecret('captcha_secret', $secretBefore);
}
echo "$asked asked, $wrong wrong\n";
exit($wrong ? 1 : 0);
