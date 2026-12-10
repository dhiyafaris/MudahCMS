<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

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

    public static function generateOrderNumber(): string
    {
        do {
            $number = 'ORD-'.date('Ymd').'-'.strtoupper(Str::random(4));
        } while (static::query()->where('order_number', $number)->exists());

        return $number;
    }
}
