<?php

namespace App\Notifications;

use App\Models\Business;
use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrderAssignedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Order $order,
        public string $assignmentType = 'Automatic Assignment',
    ) {
        $this->order->loadMissing([
            'customer',
            'offer',
            'assignedTo',
            'salesAssignedBy',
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
                'Order Assigned to You: ' . $this->order->offer?->name ?? 'N/A'
            )
            ->greeting(
                'Hello ' . ($this->order->assignedTo?->name ?? 'there') . ','
            )
            ->line(
                'An order has been assigned to you in ' . $businessName . '.'
            )
            ->line(
                'Order number: ' . $this->order->order_number
            )
            ->line(
                'Customer: ' . ($this->order->customer?->name ?? 'N/A')
            )
            ->line(
                'Phone: ' . ($this->order->customer?->phone ?? 'N/A')
            )
            ->line(
                'Offer: ' . ($this->order->offer?->name ?? 'N/A')
            )
            ->line(
                'Amount: NGN ' . number_format(
                    (float) $this->order->total_amount,
                    2
                )
            )
            ->line(
                'Source: ' . (
                    $this->order->source
                        ? ucwords(
                            str_replace(
                                '_',
                                ' ',
                                $this->order->source
                            )
                        )
                        : 'N/A'
                )
            )
            ->line(
                'Assignment type: ' . $this->assignmentType
            )
            ->when(
                $this->order->salesAssignedBy,
                fn (MailMessage $mail) => $mail->line(
                    'Assigned by: ' .
                    $this->order->salesAssignedBy->name
                )
            )
            ->action(
                'Open Order',
                $orderUrl
            )
            ->line(
                'Please review the order in ' . $businessName . '.'
            )
            ->salutation(
                'Regards,' . "\n" . $businessName
            );
    }
}