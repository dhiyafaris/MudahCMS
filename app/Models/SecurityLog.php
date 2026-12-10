<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SecurityLog extends Model
{
    public const MAX_RECORDS = 200;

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
     * Crash-proof audit logger with automatic rolling pruning (keeps latest 200 entries).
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

            $count = self::query()->count();
            if ($count > self::MAX_RECORDS) {
                $cutoffId = self::query()
                    ->orderByDesc('id')
                    ->skip(self::MAX_RECORDS)
                    ->value('id');
                if ($cutoffId) {
                    self::query()->where('id', '<=', $cutoffId)->delete();
                }
            }
        } catch (Throwable) {
            // Never disrupt request flow if audit log write fails
        }
    }
}
