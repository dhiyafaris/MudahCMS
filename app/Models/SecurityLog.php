<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SecurityLog extends Model
{
    public const MAX_RECORDS = 200;

    /** Events anyone can cause without signing in. They have their own limit, so they never push out the rest. */
    public const GUEST_EVENTS = ['login_failed', 'login_locked', 'login_blocked_inactive', 'password_reset_requested', '2fa_failed'];

    public const MAX_GUEST_RECORDS = 100;

    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'user_email',
        'event',
        'severity',
        'ip_address',
        'user_agent',
        'details',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Crash-proof audit logger with automatic rolling pruning (keeps the latest entries of each kind).
     */
    public static function record(
        string $event,
        string $severity = 'info',
        ?User $user = null,
        ?string $email = null,
        string $details = ''
    ): void {
        try {
            if (! Schema::hasTable('security_logs')) {
                return;
            }

            $req = request();

            self::query()->create([
                'user_id' => $user?->id,
                'user_email' => $email ?: $user?->email,
                'event' => substr($event, 0, 60),
                'severity' => in_array($severity, ['info', 'warning', 'danger'], true) ? $severity : 'info',
                'ip_address' => $req ? substr((string) $req->ip(), 0, 45) : null,
                'user_agent' => $req ? substr((string) $req->userAgent(), 0, 250) : null,
                'details' => $details !== '' ? substr($details, 0, 1000) : null,
                'created_at' => now(),
            ]);

            $fromGuest = in_array($event, self::GUEST_EVENTS, true);
            $sameKind = self::query()->whereIn('event', self::GUEST_EVENTS, 'and', ! $fromGuest);
            $cutoffId = (clone $sameKind)
                ->orderByDesc('id')
                ->skip($fromGuest ? self::MAX_GUEST_RECORDS : self::MAX_RECORDS)
                ->value('id');
            if ($cutoffId) {
                $sameKind->where('id', '<=', $cutoffId)->delete();
            }
        } catch (Throwable) {
            // Never disrupt request flow if audit log write fails
        }
    }
}
