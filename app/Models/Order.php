<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class Order extends Model
{
    public const PAYMENT_UNPAID = 'unpaid';
    public const PAYMENT_PENDING = 'pending_verification';
    public const PAYMENT_PAID = 'paid';
    public const PAYMENT_FAILED = 'failed';
    public const PAYMENT_REFUNDED = 'refunded';

    public const STATUS_NEW = 'new';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    /** The buyer's status link works for this many days after the order. */
    public const STATUS_LINK_DAYS = 90;

    protected $fillable = [
        'order_number',
        'customer_name',
        'customer_phone',
        'customer_email',
        'customer_address',
        'notes',
        'items_json',
        'subtotal_sen',
        'total_sen',
        'currency',
        'payment_method',
        'payment_status',
        'order_status',
        'payment_reference',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'items_json' => 'array',
            'subtotal_sen' => 'integer',
            'total_sen' => 'integer',
            'paid_at' => 'datetime',
        ];
    }

    public function formattedTotal(?string $currencySymbol = null): string
    {
        $symbol = $currencySymbol ?: ($this->currency === 'MYR' ? 'RM' : $this->currency);

        return $symbol.' '.number_format($this->total_sen / 100, 2);
    }

    /**
     * Gives the order a secret status link and returns its URL. Only a hash is stored, so the
     * link can't be rebuilt from the database. Returns null on a site that hasn't run the
     * database update that adds the column.
     */
    public function issueStatusLink(): ?string
    {
        try {
            if (! Schema::hasColumn($this->getTable(), 'status_token_hash')) {
                return null;
            }
        } catch (Throwable) {
            return null;
        }

        $token = Str::random(40);
        $this->forceFill(['status_token_hash' => hash('sha256', $token)])->save();

        return route('shop.order-status', ['number' => $this->order_number, 'token' => $token]);
    }

    public function statusLinkMatches(string $token): bool
    {
        return is_string($this->status_token_hash)
            && $this->status_token_hash !== ''
            && hash_equals($this->status_token_hash, hash('sha256', $token))
            && $this->created_at !== null
            && $this->created_at->gt(now()->subDays(self::STATUS_LINK_DAYS));
    }

    public static function generateOrderNumber(): string
    {
        do {
            $number = 'ORD-'.date('Ymd').'-'.strtoupper(Str::random(4));
        } while (static::query()->where('order_number', $number)->exists());

        return $number;
    }
}
