<?php

namespace App\Support\Payments;

use App\Models\Order;

/**
 * Contract for Mudah CMS Payment Drivers (built-in WhatsApp / DuitNow QR,
 * and future Fasa 3 drivers such as ToyyibPay or Billplz).
 */
interface PaymentDriverInterface
{
    public function key(): string;

    public function label(): string;

    public function isEnabled(): bool;

    /**
     * Prepare checkout instructions/redirect payload after an Order is created.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function initiate(Order $order, array $context = []): array;
}
