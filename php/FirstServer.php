<?php

declare(strict_types=1);

namespace Signup;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Contracts\Servers\CreatesServers;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Throwable;

/** A server for somebody new, from the owner's template. Once per person, and only as many in all as the owner allows. */
final class FirstServer implements ShouldQueue
{
    use Queueable;

    // Never twice: a second try could make a second server.
    public int $tries = 1;

    public function __construct(public int $person)
    {
        $this->afterCommit();
    }

    public function handle(CreatesServers $servers): void
    {
        $lock = Cache::lock('signup:server', 55);
        if (! $lock->get()) {
            self::dispatch($this->person)->delay(5);

            return;
        }
        try {
            $person = Person::query()->with('user')->find($this->person);
            $options = Options::all()['server'];
            if ($person?->user === null || $person->server !== null || ! $options['on']) {
                return;
            }
            try {
                $server = $servers->create(['name' => mb_substr(str_replace(':name', $person->username, $options['name']), 0, 191), 'owner_id' => $person->user_id] + self::plan($options));
                $person->update(['server' => $server->uuid, 'server_problem' => null]);
                Activity::event('admin:signup.server')->subject($person->user, $server)->property('name', $server->name)->log();
            } catch (Throwable $problem) {
                $person->update(['server_problem' => mb_substr(self::human($problem), 0, 300)]);
                Activity::event('admin:signup.no-server')->subject($person->user)->property('username', $person->username)->log();
                if (! $problem instanceof DisplayException && ! $problem instanceof ValidationException) {
                    report($problem);
                }
            }
        } finally {
            $lock->release();
        }
    }

    /** How many of the servers made here are still there. */
    public static function made(): int
    {
        return Server::query()->whereIn('uuid', Person::query()->whereNotNull('server')->select('server'))->count();
    }

    /** Why no server can be made at the moment, or null. */
    public static function problem(): ?string
    {
        $options = Options::all()['server'];
        if (! $options['on']) {
            return null;
        }
        try {
            $input = self::plan($options);
            app(\Pterodactyl\Services\Servers\VariableValidatorService::class)->validate(Egg::query()->findOrFail($input['egg_id']), $input['environment'], \Pterodactyl\Models\User::USER_LEVEL_ADMIN);

            return null;
        } catch (Throwable $problem) {
            return self::human($problem);
        }
    }

    /**
     * What the panel is asked for. The panel checks it again, and the room on the node.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private static function plan(array $options): array
    {
        throw_if(self::made() >= $options['limit'], DisplayException::class, 'full');
        $egg = Egg::query()->with(['variables', 'tags'])->find($options['egg']) ?? throw new DisplayException('no_egg');
        $image = array_values((array) $egg->docker_images)[0] ?? throw new DisplayException('no_image');
        // A server without limits is never given away, whatever is stored.
        $input = [
            'egg_id' => $egg->id, 'image' => $image, 'startup' => $egg->startup, 'environment' => $egg->variables->pluck('default_value', 'env_variable')->all(),
            'memory' => max(64, $options['memory']), 'disk' => max(64, $options['disk']), 'cpu' => max(1, $options['cpu']), 'swap' => 0, 'io' => 500, 'oom_disabled' => false,
            'database_limit' => $options['databases'], 'backup_limit' => $options['backups'], 'allocation_limit' => $options['allocations'],
        ];

        // Like the panel when it chooses itself: public nodes with room, and only those meant for this template. Never one in maintenance.
        $nodes = Node::query()->viableFor($input['memory'], $input['disk'])
            ->when($options['node'] !== null, fn ($query) => $query->where('nodes.id', $options['node']), fn ($query) => $query->forEggTags($egg->tagSlugs())->forDeployTags([]))
            ->get()->where('maintenance_mode', false)->pluck('id');
        throw_if($nodes->isEmpty(), DisplayException::class, 'no_room');
        $free = Allocation::query()->whereNull('server_id')->whereIn('node_id', $nodes)->inRandomOrder()->first() ?? throw new DisplayException('no_port');

        return $input + ['allocation_id' => $free->id];
    }

    /** A word the page knows (`problem.…` in ui.php), or the panel's own sentence about a variable of the template. */
    private static function human(Throwable $problem): string
    {
        return match (true) {
            $problem instanceof ValidationException => implode(' ', $problem->validator->errors()->all()),
            $problem instanceof DisplayException => $problem->getMessage(),
            default => 'node',
        };
    }
}
