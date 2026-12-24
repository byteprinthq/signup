<?php

declare(strict_types=1);

namespace Signup;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;

/** The administrator's page. The panel lets only administrators through to /api/admin. */
final class AdminController
{
    private const int PER_PAGE = 25;

    public function __construct(private readonly Desk $desk) {}

    public function overview(): JsonResponse
    {
        $options = Options::all();

        return new JsonResponse([
            'way' => $options['way'],
            'link' => Desk::address(),
            'joined' => Person::query()->where('state', Person::JOINED)->count(),
            'week' => Person::query()->where('state', Person::JOINED)->whereRaw('COALESCE(decided_at, confirmed_at) > ?', [now()->subDays(7)])->count(),
            'waiting' => Person::query()->where('state', Person::WAITING)->count(),
            'new' => Person::query()->where('state', Person::NEW)->count(),
            'refused' => Person::query()->where('state', Person::REFUSED)->count(),
            'invites' => Invite::query()->open()->count(),
            // "log" and "array" write letters into a file or nowhere.
            'mail' => ! in_array(config('mail.default'), ['log', 'array', null], true),
            'server' => $options['server']['on'] ? ['made' => FirstServer::made(), 'limit' => $options['server']['limit'], 'problem' => FirstServer::problem()] : null,
        ]);
    }

    public function count(): JsonResponse
    {
        return new JsonResponse(['waiting' => Person::query()->where('state', Person::WAITING)->count()]);
    }

    public function people(Request $request): JsonResponse
    {
        $input = $request->validate([
            'state' => ['required', Rule::in([Person::NEW, Person::WAITING, Person::JOINED, Person::REFUSED])],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $like = '%'.addcslashes((string) ($input['search'] ?? ''), '%_\\').'%';
        $page = Person::query()->with(['invite', 'user'])->where('state', $input['state'])
            ->when(filled($input['search'] ?? null), fn ($query) => $query->where(fn ($q) => $q->where('username', 'like', $like)->orWhere('email', 'like', $like)->orWhere('name_first', 'like', $like)->orWhere('name_last', 'like', $like)))
            // Who waits longest comes first. Everywhere else the newest does.
            ->orderBy('id', $input['state'] === Person::WAITING ? 'asc' : 'desc')
            ->paginate(self::PER_PAGE);

        return new JsonResponse(['people' => $page->getCollection()->map($this->person(...))->all(), 'total' => $page->total(), 'page' => $page->currentPage(), 'per_page' => self::PER_PAGE]);
    }

    public function yes(Request $request, int $person): JsonResponse
    {
        $person = Person::query()->findOrFail($person);
        abort_unless(in_array($person->state, [Person::WAITING, Person::NEW], true), 409, $this->words('decided'));
        try {
            $person = $this->desk->join($person, $request->user());
        } catch (ValidationException $problem) {
            // The name or the address belongs to an account by now.
            abort(409, $this->words(isset($problem->errors()['email']) ? 'email_taken' : 'username_taken'));
        }

        return new JsonResponse($this->person($person->load(['invite', 'user'])));
    }

    public function no(Request $request, int $person): Response
    {
        $reason = (string) ($request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? '');
        $person = Person::query()->findOrFail($person);
        abort_unless(in_array($person->state, [Person::WAITING, Person::NEW], true), 409, $this->words('decided'));
        $this->desk->refuse($person, $request->user(), $reason);

        return response()->noContent();
    }

    /** What somebody answered when signing up, for the page of the user. Null for everybody who came another way. */
    public function user(int $account): JsonResponse
    {
        $person = Person::query()->with(['invite', 'user'])->where('user_id', $account)->first();

        return new JsonResponse(['person' => $person === null ? null : $this->person($person)]);
    }

    public function invites(): JsonResponse
    {
        return new JsonResponse(['invites' => Invite::query()->latest('id')->limit(500)->get()->map($this->invite(...))->all()]);
    }

    public function addInvite(Request $request): JsonResponse
    {
        if (is_string($request->input('code'))) {
            $request->merge(['code' => Invite::clean($request->input('code'))]);
        }
        $input = $request->validate([
            'note' => ['nullable', 'string', 'max:120'],
            'uses' => ['nullable', 'integer:strict', 'between:1,1000000'],
            'ends_at' => ['nullable', 'date', 'after:now', 'before:+10 years'],
            // A code of one's own can be guessed more easily, so it is at least 8 long.
            'code' => ['nullable', 'string', 'between:8,40', 'regex:/^[A-Z0-9_-]+$/D', fn (string $field, string $code, Closure $fail) => strlen(Invite::bare($code)) < 8 ? $fail('unfit') : (Invite::exists($code) ? $fail('exists') : null)],
        ]);
        abort_if(Invite::query()->count() >= 500, 422, $this->words('invites_full'));
        $invite = Invite::query()->create([
            'code' => $input['code'] ?? Invite::code(),
            'note' => trim($input['note'] ?? ''),
            'uses' => $input['uses'] ?? null,
            'ends_at' => isset($input['ends_at']) ? Carbon::parse($input['ends_at'])->setTimezone(config('app.timezone')) : null,
        ])->refresh();
        Activity::event('admin:signup.invite')->withRequestMetadata()->property(['code' => $invite->code, 'note' => $invite->note])->log();

        return new JsonResponse($this->invite($invite), 201);
    }

    public function removeInvite(int $invite): Response
    {
        $invite = Invite::query()->findOrFail($invite);
        $invite->delete();
        Activity::event('admin:signup.invite-end')->withRequestMetadata()->property(['code' => $invite->code, 'note' => $invite->note])->log();

        return response()->noContent();
    }

    public function options(): JsonResponse
    {
        return new JsonResponse([
            'options' => Options::all(),
            // Whether there is one. The secret itself never leaves.
            'secret' => Options::captchaSecret() !== '',
            'eggs' => Egg::query()->orderBy('name')->get(['id', 'name'])->map(fn (Egg $egg): array => ['value' => $egg->id, 'label' => $egg->name])->all(),
            'nodes' => Node::query()->where('public', true)->orderBy('name')->get(['id', 'name'])->map(fn (Node $node): array => ['value' => $node->id, 'label' => $node->name])->all(),
            'blocked_start' => Options::defaults()['blocked'],
        ]);
    }

    public function saveOptions(Request $request): JsonResponse
    {
        $before = Options::all();
        Options::save($request->all());
        $after = Options::all();
        $changed = array_keys(array_filter($after, fn ($value, string $key): bool => $value != $before[$key], ARRAY_FILTER_USE_BOTH));
        Activity::event('admin:signup.options')->withRequestMetadata()->property('changed', implode(', ', $changed) ?: '-')->log();

        return $this->options();
    }

    /** @return array<string, mixed> */
    private function person(Person $person): array
    {
        return [
            'id' => $person->id,
            'state' => $person->state,
            'username' => $person->username,
            'email' => $person->email,
            'name' => $person->name_last === '-' ? '' : "{$person->name_first} {$person->name_last}",
            'language' => $person->language,
            'answers' => $person->answers,
            'invite' => $person->invite_code === null ? null : ['code' => $person->invite_code, 'note' => $person->invite->note ?? ''],
            'user' => $person->user === null ? null : ['id' => $person->user->id, 'username' => $person->user->username],
            'asked_at' => $person->created_at?->toAtomString(),
            'confirmed_at' => $person->confirmed_at?->toAtomString(),
            'decided_at' => $person->decided_at?->toAtomString(),
            'decided_by' => $person->decided_by,
            'server' => $person->server !== null,
            'server_problem' => $person->server_problem,
        ];
    }

    /** @return array<string, mixed> */
    private function invite(Invite $invite): array
    {
        return [
            'id' => $invite->id, 'code' => $invite->code, 'link' => Desk::address("invite/{$invite->code}"), 'note' => $invite->note,
            'uses' => $invite->uses, 'used' => $invite->used, 'ends_at' => $invite->ends_at?->toAtomString(), 'open' => $invite->isOpen(),
        ];
    }

    private function words(string $key): string
    {
        return Words::say($key, [], app()->getLocale(), 'ui');
    }
}
