<?php

namespace App\Models;

use App\Support\Cms;
use App\Support\Shop\StockKeeper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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

    /** Default hours an unpaid, unconfirmed order keeps its stock before it is cancelled. */
    public const HOLD_HOURS_DEFAULT = 48;

    /** Open, unpaid orders one visitor may have at a time while they hold counted stock. */
    public const MAX_OPEN_HOLDS = 10;

    /** Without a cron job, page views look for expired holds at most this often. */
    private const HOLD_CHECK_SECONDS = 600;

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
        'checkout_key',
        'placed_by',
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

    /**
     * The currency the order was placed in, so changing the shop's currency later does not relabel
     * old orders. Orders from before v1.1.6 all hold "MYR" whatever the shop used: they show the
     * shop's current symbol, as they always did.
     */
    public function currencySymbol(): string
    {
        $stored = trim((string) $this->currency);

        return $stored !== '' && $stored !== 'MYR' ? $stored : (string) Cms::setting('shop_currency', 'RM');
    }

    public function formattedTotal(): string
    {
        return $this->currencySymbol().' '.number_format($this->total_sen / 100, 2);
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

        return Cms::siteLink(fn () => route('shop.order-status', ['number' => $this->order_number, 'token' => $token]));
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
            $number = 'ORD-'.Cms::localNow()->format('Ymd').'-'.strtoupper(Str::random(4));
        } while (static::query()->where('order_number', $number)->exists());

        return $number;
    }

    /**
     * Whether this visitor already holds stock with as many open, unpaid orders as allowed. Call it
     * inside the checkout transaction after stock was taken: the write lock keeps two orders sent at
     * the same moment from both passing.
     */
    public static function tooManyHolds(string $placedBy): bool
    {
        return self::query()
            ->where('placed_by', $placedBy)
            ->where('order_status', self::STATUS_NEW)
            ->whereIn('payment_status', [self::PAYMENT_UNPAID, self::PAYMENT_PENDING])
            ->count() >= self::MAX_OPEN_HOLDS;
    }

    /** For page views: the look itself is only worth doing now and then, and never breaks the page. */
    public static function releaseExpiredHoldsIfDue(): void
    {
        rescue(function (): void {
            // Read first: adding a cache entry writes to the database, too much for every page view.
            if (Cms::moduleEnabled('shop') && ! Cache::has('mudah-holds-checked') && Cache::add('mudah-holds-checked', 1, self::HOLD_CHECK_SECONDS)) {
                self::releaseExpiredHolds();
            }
        });
    }

    /**
     * Cancel orders nobody acted on, so their stock goes back on sale: still "new", still unpaid,
     * older than the shop's hold time. Without this, fake orders could hold every product
     * out of stock until the owner cancelled each one by hand. A hold time of 0 turns it off.
     */
    public static function releaseExpiredHolds(): int
    {
        try {
            $hours = (int) Cms::setting('shop_hold_hours', (string) self::HOLD_HOURS_DEFAULT);
            if ($hours <= 0 || ! Schema::hasTable('orders')) {
                return 0;
            }

            // A DuitNow / bank transfer buyer may really have paid and be waiting for the owner to
            // check: those orders get three times as long before their stock goes back on sale.
            $released = 0;
            $expired = self::query()
                ->where('order_status', self::STATUS_NEW)
                ->where(fn ($q) => $q
                    ->where(fn ($w) => $w->where('payment_status', self::PAYMENT_UNPAID)->where('created_at', '<', now()->subHours($hours)))
                    ->orWhere(fn ($w) => $w->where('payment_status', self::PAYMENT_PENDING)->where('created_at', '<', now()->subHours($hours * 3))))
                ->limit(200)
                ->get();

            foreach ($expired as $order) {
                DB::transaction(function () use ($order, &$released) {
                    $switched = self::query()->whereKey($order->id)
                        ->where('order_status', self::STATUS_NEW)
                        ->where('payment_status', $order->payment_status)
                        ->update(['order_status' => self::STATUS_CANCELLED]);
                    if ($switched === 1) {
                        StockKeeper::giveBack((array) $order->items_json);
                        $released++;
                    }
                }, 3);
            }

            return $released;
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }
}
