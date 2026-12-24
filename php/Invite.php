<?php

declare(strict_types=1);

namespace Signup;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A code that lets people in: as often and as long as its maker says. */
final class Invite extends Model
{
    // No 0, O, 1, I and L: people read codes out to each other.
    private const string LETTERS = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    private const string BARE = "REPLACE(REPLACE(code, '-', ''), '_', '')";

    protected $table = 'signup_invites';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['uses' => 'integer', 'used' => 'integer', 'ends_at' => 'datetime'];
    }

    public static function code(): string
    {
        $code = '';
        for ($n = 0; $n < 12; $n++) {
            $code .= ($n && $n % 4 === 0 ? '-' : '').self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)];
        }

        return $code;
    }

    /** How a code is kept. */
    public static function clean(string $code): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', $code));
    }

    /** @param Builder<self> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('uses')->orWhereColumn('used', '<', 'uses'))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    public function isOpen(): bool
    {
        return ($this->uses === null || $this->used < $this->uses) && ($this->ends_at === null || $this->ends_at->isFuture());
    }

    public static function find(string $code): ?self
    {
        if (self::bare($code) === '') {
            return null;
        }

        return self::query()->open()->whereRaw(self::BARE.' = ?', [self::bare($code)])->first();
    }

    /** Only letters and numbers count. How people part them, with dashes, blanks or not at all, does not. */
    public static function bare(string $code): string
    {
        return (string) preg_replace('/[^A-Z0-9]+/', '', strtoupper($code));
    }

    public static function exists(string $code): bool
    {
        return self::query()->whereRaw(self::BARE.' = ?', [self::bare($code)])->exists();
    }
}
