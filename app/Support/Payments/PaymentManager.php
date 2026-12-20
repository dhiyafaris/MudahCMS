<?php

namespace App\Support\Payments;

use App\Models\Order;
use App\Support\Cms;

/**
 * Modular Payment Manager supporting WhatsApp Checkout & DuitNow QR / Bank Transfer
 * out of the box, with plug-in driver registration for future gateways (ToyyibPay, Billplz).
 */
class PaymentManager
{
    /** @var array<string, PaymentDriverInterface> */
    private static array $customDrivers = [];

    public static function register(PaymentDriverInterface $driver): void
    {
        self::$customDrivers[$driver->key()] = $driver;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function availableMethods(): array
    {
        $methods = [];

        // WhatsApp checkout needs a number to send the order to.
        $hasWhatsappNumber = Cms::whatsappUrl() !== null;
        $waEnabled = Cms::setting('shop_enable_whatsapp', '1') !== '0';
        if ($waEnabled && $hasWhatsappNumber) {
            $methods['whatsapp'] = [
                'key' => 'whatsapp',
                'label' => __('cms.shop.pay_whatsapp'),
                'description' => __('cms.shop.pay_whatsapp_desc'),
            ];
        }

        $qrEnabled = self::duitnowTicked() && self::hasDuitnowDetails();

        if ($qrEnabled) {
            $methods['duitnow_qr'] = [
                'key' => 'duitnow_qr',
                'label' => __('cms.shop.pay_duitnow'),
                'description' => __('cms.shop.pay_duitnow_desc'),
            ];
        }

        foreach (self::$customDrivers as $key => $driver) {
            if ($driver->isEnabled()) {
                $methods[$key] = [
                    'key' => $key,
                    'label' => $driver->label(),
                    'description' => '',
                ];
            }
        }

        // Nothing switched on: fall back to WhatsApp when a number is set, otherwise the shop takes no orders.
        if ($methods === [] && $hasWhatsappNumber) {
            $methods['whatsapp'] = [
                'key' => 'whatsapp',
                'label' => __('cms.shop.pay_whatsapp'),
                'description' => __('cms.shop.pay_whatsapp_desc'),
            ];
        }

        return $methods;
    }

    /**
     * Build post-checkout payment payload for an order.
     *
     * @return array<string, mixed>
     */
    public static function initiate(Order $order): array
    {
        $method = $order->payment_method;

        if (isset(self::$customDrivers[$method])) {
            return self::$customDrivers[$method]->initiate($order);
        }

        $currency = $order->currencySymbol();
        $lines = [
            'Hello '.Cms::setting('site_title', 'Shop').'!',
            'New Order: *'.$order->order_number.'*',
            'Name: '.$order->customer_name,
            'Phone: '.$order->customer_phone,
        ];
        if ($order->customer_address) {
            $lines[] = 'Address: '.$order->customer_address;
        }
        $lines[] = '';
        $lines[] = '*Items:*';
        foreach ((array) $order->items_json as $item) {
            $sub = $currency.' '.number_format(((int) ($item['subtotal_sen'] ?? 0)) / 100, 2);
            $lines[] = '- '.$item['name'].' x'.$item['qty'].' ('.$sub.')';
        }
        $lines[] = '';
        $lines[] = '*Total: '.$order->formattedTotal().'*';
        if ($order->notes) {
            $lines[] = 'Notes: '.$order->notes;
        }

        $whatsappMessage = implode("\n", $lines);
        $whatsappUrl = Cms::whatsappUrl(null, $whatsappMessage);

        if ($method === 'duitnow_qr') {
            return [
                'method' => 'duitnow_qr',
                'whatsapp_url' => $whatsappUrl,
                'duitnow_qr' => Cms::resolvePublicUrl((string) Cms::setting('shop_duitnow_qr', '')),
                'bank_name' => (string) Cms::setting('shop_bank_name', ''),
                'bank_account' => (string) Cms::setting('shop_bank_account', ''),
                'bank_holder' => (string) Cms::setting('shop_bank_holder', ''),
            ];
        }

        return [
            'method' => 'whatsapp',
            'whatsapp_url' => $whatsappUrl,
        ];
    }

    /** Whether a DuitNow QR or a bank account is saved for buyers to pay to. */
    public static function hasDuitnowDetails(): bool
    {
        return (string) Cms::setting('shop_duitnow_qr', '') !== ''
            || (string) Cms::setting('shop_bank_account', '') !== '';
    }

    /**
     * The owner's DuitNow / bank transfer tick. Sites from before the tick was honoured have none
     * saved: they keep offering it when payment details exist, as they did then.
     */
    public static function duitnowTicked(): bool
    {
        $tick = Cms::setting('shop_enable_duitnow', null);

        return $tick === null ? self::hasDuitnowDetails() : $tick === '1';
    }
}
