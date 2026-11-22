<?php

namespace App\Services;

use App\Models\Order;

class OrderWhatsAppFormatter
{
    public function format(Order $order): string
    {
        $order->loadMissing([
            'customer',
            'items',
        ]);

        $customer = $order->customer;

        $lines = [
            '🚚 DELIVERY ORDER',
            '',
            'Order: ' . $order->order_number,
            '',
            // '👤 CUSTOMER',
            $this->line('Name', $customer?->name),
            $this->line('Phone', $customer?->phone),
            $this->line('Whatsapp', $order?->whatsapp_number),
            $this->line('Email', $customer?->email),
            '',
            // '📍 DELIVERY',
            $this->line('Address', $customer?->address),
            $this->line('City', $customer?->city),
            $this->line('State', $customer?->state),
            $this->line('Landmark', $customer?->landmark),
            '',
            // '📦 ITEMS',
        ];

        foreach ($order->items as $item) {
            $quantity = $item->quantity;
            $productName = $item->product_name;

            if ($item->isGift()) {
                $lines[] = "🎁 {$productName} × {$quantity} — FREE";
            } else {
                $price = '₦' . number_format((float) $item->total_price, 2);
                $lines[] = "Items: {$productName} × {$quantity} — {$price}";
                // $lines[] = "📦• {$productName} × {$quantity} — {$price}";
            }
        }

        $lines[] = '';

        $lines[] = '💰 TOTAL: ₦' . number_format(
            (float) $order->total_amount,
            2
        );

        $paymentMethod = $this->formatPaymentMethod($order->payment_method);

        //SHOWS PAYMENT ON DELIVERY-- NOT NEEDED FOR NOW
        // if ($paymentMethod) {
        //     $lines[] = 'Payment: ' . $paymentMethod;
        // }

        if ($order->delivery_fee > 0) {
            $lines[] = 'Delivery Fee: ₦' . number_format(
                (float) $order->delivery_fee,
                2
            );
        }

        if ($order->notes) {
            $lines[] = '';
            $lines[] = '📝 Note: ' . $order->notes;
        }

        $lines[] = '';
        $lines[] = 'Please proceed with delivery. Thank you!';

        return $this->cleanLines($lines);
    }

    private function line(string $label, ?string $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        return "{$label}: {$value}";
    }

    private function formatPaymentMethod(?string $method): ?string
    {
        $method = trim((string) $method);

        if ($method === '') {
            return null;
        }

        return ucwords(str_replace('_', ' ', $method));
    }

    private function cleanLines(array $lines): string
    {
        $cleaned = [];

        foreach ($lines as $line) {
            if ($line === null) {
                continue;
            }

            $cleaned[] = $line;
        }

        // Remove excessive blank lines.
        $result = implode("\n", $cleaned);

        return preg_replace("/\n{3,}/", "\n\n", trim($result));
    }
}