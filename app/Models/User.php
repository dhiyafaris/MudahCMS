<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_SUPER_ADMIN = 'super_admin';
    public const ROLE_EDITOR = 'editor';

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'is_active',
        'two_factor_method',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_confirmed_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function hasTwoFactorEnabled(): bool
    {
        return in_array($this->two_factor_method, ['totp', 'email', 'telegram'], true)
            && $this->two_factor_confirmed_at !== null;
    }

    public function decryptedTwoFactorSecret(): string
    {
        if (empty($this->two_factor_secret)) {
            return '';
        }

        try {
            return \Illuminate\Support\Facades\Crypt::decryptString((string) $this->two_factor_secret);
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * Store hashed single-use recovery codes encrypted in SQLite.
     *
     * @param  list<string>  $plainCodes
     */
    public function storeRecoveryCodes(array $plainCodes): void
    {
        $hashed = array_map(
            fn (string $code) => \Illuminate\Support\Facades\Hash::make(strtoupper(str_replace(['-', ' '], '', $code))),
            $plainCodes
        );

        $this->two_factor_recovery_codes = \Illuminate\Support\Facades\Crypt::encryptString(json_encode($hashed));
    }

    /**
     * Verify and burn a single-use recovery code. Returns true if matched.
     */
    public function consumeRecoveryCode(string $input): bool
    {
        if (empty($this->two_factor_recovery_codes)) {
            return false;
        }

        $normalized = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim($input)) ?? '');
        if (strlen($normalized) < 6) {
            return false;
        }

        try {
            $hashes = json_decode(\Illuminate\Support\Facades\Crypt::decryptString((string) $this->two_factor_recovery_codes), true);
        } catch (\Throwable) {
            return false;
        }

        if (! is_array($hashes)) {
            return false;
        }

        foreach ($hashes as $idx => $hash) {
            if (is_string($hash) && \Illuminate\Support\Facades\Hash::check($normalized, $hash)) {
                unset($hashes[$idx]);
                $this->two_factor_recovery_codes = \Illuminate\Support\Facades\Crypt::encryptString(
                    json_encode(array_values($hashes))
                );
                $this->save();

                return true;
            }
        }

        return false;
    }

    public function remainingRecoveryCodesCount(): int
    {
        if (empty($this->two_factor_recovery_codes)) {
            return 0;
        }

        try {
            $hashes = json_decode(\Illuminate\Support\Facades\Crypt::decryptString((string) $this->two_factor_recovery_codes), true);

            return is_array($hashes) ? count($hashes) : 0;
        } catch (\Throwable) {
            return 0;
        }
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPER_ADMIN;
    }

    public function isEditor(): bool
    {
        return $this->role === self::ROLE_EDITOR;
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function roleLabel(): string
    {
        return match ($this->role) {
            self::ROLE_SUPER_ADMIN => __('cms.roles.super_admin'),
            default => __('cms.roles.editor'),
        };
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class, 'author_id');
    }

    public function pages(): HasMany
    {
        return $this->hasMany(Page::class, 'author_id');
    }
}
