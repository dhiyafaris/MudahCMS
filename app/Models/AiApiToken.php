<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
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

    /** "Expires after" choices on the token form: days, or never. */
    public const EXPIRY_CHOICES = ['30', '90', '365', 'never'];

    public const DEFAULT_EXPIRY = '90';

    protected $fillable = [
        'name',
        'token_hash',
        'token_prefix',
        'abilities',
        'theme_slugs',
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
            'theme_slugs' => 'array',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isValid(): bool
    {
        if ($this->revoked_at !== null) {
            return false;
        }

        if ($this->isExpired()) {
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
     * A token can be limited to a list of theme slugs; an empty list means any theme.
     */
    public function allowsSlug(string $slug): bool
    {
        $list = is_array($this->theme_slugs) ? $this->theme_slugs : [];

        return $list === [] || in_array($slug, $list, true);
    }

    /**
     * Issue a new scoped API token and return both the model and the one-time plaintext token.
     *
     * @param  list<string>  $abilities
     * @param  list<string>  $themeSlugs  empty = any theme
     * @return array{model: self, plain_text: string}
     */
    public static function issue(User $user, string $name, array $abilities = self::DEFAULT_ABILITIES, ?CarbonInterface $expiresAt = null, array $themeSlugs = []): array
    {
        $raw = 'mcms_'.Str::random(40);
        $hash = hash('sha256', $raw);

        $model = self::create([
            'name' => trim($name),
            'token_hash' => $hash,
            'token_prefix' => substr($raw, 0, 12).'...',
            'abilities' => $abilities,
            'user_id' => $user->id,
            'expires_at' => $expiresAt,
        ] + ($themeSlugs === [] ? [] : ['theme_slugs' => array_values($themeSlugs)]));

        return [
            'model' => $model,
            'plain_text' => $raw,
        ];
    }

    /** @return Builder<self> tokens of this user that still work */
    public static function activeFor(User $user): Builder
    {
        return self::query()->where('user_id', $user->id)->whereNull('revoked_at')
            ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /** A new password ends every token too, or one made by someone else would keep working. */
    public static function revokeAllFor(User $user): int
    {
        return self::activeFor($user)->update(['revoked_at' => now()]);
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
