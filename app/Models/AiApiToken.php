<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AiApiToken extends Model
{
    public const DEFAULT_ABILITIES = [
        'themes:read',
        'themes:write',
        'themes:publish',
    ];

    protected $fillable = [
        'name',
        'token_hash',
        'token_prefix',
        'abilities',
        'user_id',
        'last_used_at',
        'expires_at',
        'revoked_at',
    ];

    protected $hidden = [
        'token_hash',
    ];

    protected function casts(): array
    {
        return [
            'abilities' => 'array',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isValid(): bool
    {
        if ($this->revoked_at !== null) {
            return false;
        }

        if ($this->expires_at !== null && $this->expires_at->isPast()) {
            return false;
        }

        return $this->user !== null
            && $this->user->is_active
            && $this->user->isSuperAdmin();
    }

    public function hasAbility(string $ability): bool
    {
        $list = is_array($this->abilities) ? $this->abilities : [];

        return in_array('*', $list, true) || in_array($ability, $list, true);
    }

    /**
     * Issue a new scoped API token and return both the model and the one-time plaintext token.
     *
     * @param  list<string>  $abilities
     * @return array{model: self, plain_text: string}
     */
    public static function issue(User $user, string $name, array $abilities = self::DEFAULT_ABILITIES): array
    {
        $raw = 'mcms_'.Str::random(40);
        $hash = hash('sha256', $raw);

        $model = self::create([
            'name' => trim($name),
            'token_hash' => $hash,
            'token_prefix' => substr($raw, 0, 12).'...',
            'abilities' => $abilities,
            'user_id' => $user->id,
        ]);

        return [
            'model' => $model,
            'plain_text' => $raw,
        ];
    }

    public static function findByPlainText(string $plainText): ?self
    {
        $plainText = trim($plainText);
        if ($plainText === '') {
            return null;
        }

        $hash = hash('sha256', $plainText);

        return self::query()
            ->with('user')
            ->where('token_hash', $hash)
            ->first();
    }
}
