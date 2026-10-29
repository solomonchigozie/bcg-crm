<?php

namespace App\Notifications;

use App\Models\Business;
use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewOrderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Order $order
    ) {
        $this->order->loadMissing([
            'customer',
            'offer',
            'assignedTo',
        ]);
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $business = Business::query()->first();

        $businessName = $business?->name ?: config(
            'app.name',
            'Your Business'
        );

        $orderUrl = route('orders.show', $this->order);

        return (new MailMessage)
            ->subject(
                 'New Order - ' . $this->order->offer?->name ?? 'N/A'. ' | ' . $businessName
            )
            ->greeting('New Order Received')
            ->line(
                'A new order has been received in ' . $businessName . ' CRM.'
            )
            ->line(
                '**Order:** ' . $this->order->order_number
            )
            ->line(
                '**Customer:** ' . ($this->order->customer?->name ?? 'N/A')
            )
            ->line(
                '**Phone:** ' . ($this->order->customer?->phone ?? 'N/A')
            )
            ->line(
                '**Offer:** ' . ($this->order->offer?->name ?? 'N/A')
            )
            ->line(
                '**Amount:** ₦' . number_format(
                    (float) $this->order->total_amount,
                    2
                )
            )
            ->line(
                '**Source:** ' . (
                    $this->order->source
                    ? ucwords(str_replace('_', ' ', $this->order->source))
                    : 'N/A'
                )
            )
            ->line(
                '**Status:** ' . $this->statusLabel()
            )
            ->when(
                $this->order->assignedTo,
                fn(MailMessage $mail) => $mail->line(
                    '**Assigned To:** ' . $this->order->assignedTo->name
                )
            )
            ->action('View Order', $orderUrl)
            ->line('This is an automated notification from ' . $businessName . ' CRM.');
    }

    private function statusLabel(): string
    {
        $status = $this->order->status;

        if ($status instanceof \App\Enums\OrderStatus) {
            return $status->label();
        }

        $enum = \App\Enums\OrderStatus::tryFrom((string) $status);

        return $enum?->label()
            ?? ucwords(str_replace('_', ' ', (string) $status));
    }
}
