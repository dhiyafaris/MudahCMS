<?php

namespace App\Models;

use App\Support\Cms;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Throwable;

class FormSubmission extends Model
{
    /** Months a form message is kept ("0" = keep forever). Super Admin setting "form_retention_months". */
    public const RETENTION_CHOICES = ['0', '6', '12', '24'];

    protected $fillable = [
        'addon_slug',
        'form_title',
        'data',
        'page_url',
        'is_read',
    ];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'is_read' => 'boolean',
        ];
    }

    public static function retentionMonths(): int
    {
        $months = (string) Cms::setting('form_retention_months', '0');

        return in_array($months, self::RETENTION_CHOICES, true) ? (int) $months : 0;
    }

    /**
     * Delete messages older than the retention period (PDPA). Orders are business records and are never touched.
     * Without $force it runs at most once a day, so admin pages can call it cheaply (shared hosts often have no cron).
     */
    public static function pruneExpired(bool $force = false): int
    {
        $months = self::retentionMonths();
        if ($months === 0) {
            return 0;
        }

        try {
            if (! $force && ! Cache::add('cms:form-retention-pruned', true, now()->addDay())) {
                return 0;
            }

            $deleted = self::query()->where('created_at', '<', now()->subMonths($months))->delete();
        } catch (Throwable) {
            return 0;
        }

        if ($deleted > 0) {
            SecurityLog::record('form_messages_pruned', 'info', null, null, "Deleted {$deleted} form message(s) older than {$months} months.");
        }

        return $deleted;
    }
}
