<?php

declare(strict_types=1);

namespace Signup;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pterodactyl\Models\User;

/** Somebody who asked for an account. There is no account before the state is JOINED, so nobody can do anything with a half finished one. */
final class Person extends Model
{
    public const string NEW = 'new';           // has not confirmed the address yet

    public const string WAITING = 'waiting';   // confirmed, an administrator decides

    public const string JOINED = 'joined';

    public const string REFUSED = 'refused';

    protected $table = 'signup_people';

    protected $guarded = [];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return ['answers' => 'array', 'agreed' => 'array', 'user_id' => 'integer', 'ends_at' => 'datetime', 'confirmed_at' => 'datetime', 'decided_at' => 'datetime', 'told_at' => 'datetime', 'welcomed_at' => 'datetime'];
    }

    /** @return BelongsTo<Invite, $this> */
    public function invite(): BelongsTo
    {
        return $this->belongsTo(Invite::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** What the link in the mail carries. Made from the panel's own key, so it is stored nowhere and nobody can guess it. */
    public function token(): string
    {
        return hash_hmac('sha256', "signup|{$this->uuid}|{$this->email}", (string) config('app.key'));
    }

    public function link(): string
    {
        return Desk::address("confirm/{$this->uuid}/{$this->token()}");
    }
}
