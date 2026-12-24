<?php

declare(strict_types=1);

namespace Signup;

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * What happens after somebody asked, or asked for the letter once more. It runs after the answer: whether the address is known here
 * is looked up only now, so neither the answer nor the time it takes can tell.
 */
final class Asked implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 10;

    /**
     * @param  array<string, mixed>|null  $who  what was filled in, the password as a hash; null: only the letter once more
     * @param  array{ip: string|null, useragent: string|null}|null  $from
     */
    public function __construct(public string $uuid, public string $email, public string $language, public ?array $who = null, public ?int $invite = null, public ?array $from = null) {}

    /** With a queue that runs inside the request, the answer goes out first all the same. */
    public function send(): void
    {
        config('queue.default') === 'sync' ? dispatch($this)->afterResponse() : dispatch($this);
    }

    public function handle(Desk $desk): void
    {
        if ($this->who === null) {
            $desk->again(Person::query()->where('uuid', $this->uuid)->first(), $this->email, $this->language);

            return;
        }
        $desk->ask($this->uuid, $this->who, $this->invite === null ? null : Invite::query()->find($this->invite), $this->from ?? ['ip' => null, 'useragent' => null]);
    }
}
