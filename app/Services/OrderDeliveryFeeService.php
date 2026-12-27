<?php

namespace App\Services;

use App\Models\FinanceCategory;
use App\Models\FinanceTransaction;
use App\Models\Order;
use DomainException;

class OrderDeliveryFeeService
{
    /**
     * Save an order's delivery fee and keep its linked finance expense in sync.
     * The caller is responsible for wrapping this operation in a transaction.
     */
    public function save(Order $order, float $amount, int $userId): void
    {
        $amount = round($amount, 2);

        if ($amount < 0 || $amount > (float) $order->total_amount) {
            throw new DomainException(
                'The delivery fee must be zero or more and cannot exceed the order amount.'
            );
        }

        $orderReference = 'ORDER-DELIVERY-FEE-' . $order->id;

        $transactions = FinanceTransaction::query()
            ->where('type', 'expense')
            ->where(function ($query) use ($orderReference) {
                $query->where('reference', $orderReference)
                    ->orWhere('reference', 'like', '% | ' . $orderReference);
            })
            ->lockForUpdate()
            ->get();

        $order->delivery_fee = $amount;
        $order->save();

        if ($amount <= 0) {
            foreach ($transactions as $transaction) {
                $transaction->delete();
            }

            return;
        }

        $category = FinanceCategory::query()
            ->whereRaw('LOWER(name) = ?', ['delivery'])
            ->where('type', 'expense')
            ->lockForUpdate()
            ->first();

        if ($category && ! $category->is_active) {
            throw new DomainException(
                'The Delivery expense category is inactive. Activate it in Finance Categories and try again.'
            );
        }

        if (! $category) {
            $category = FinanceCategory::create([
                'name' => 'Delivery',
                'type' => 'expense',
                'description' => 'Delivery and courier costs',
                'is_active' => true,
            ]);
        }

        $order->loadMissing('customer');

        $state = trim((string) ($order->customer?->state ?? ''));
        $address = trim((string) ($order->customer?->address ?? ''));

        $state = $state !== '' ? $state : 'Unknown state';
        $address = $address !== '' ? $address : 'Address not provided';

        $location = $state . ' - ' . $address;
        $suffix = ' | ' . $orderReference;
        $location = substr($location, 0, 255 - strlen($suffix));
        $reference = $location . $suffix;

        $transaction = $transactions->first();

        if (! $transaction) {
            $transaction = new FinanceTransaction();
            $transaction->created_by = $userId;
        }

        $transaction->category_id = $category->id;
        $transaction->type = 'expense';
        $transaction->amount = $amount;
        $transaction->transaction_date = now()->toDateString();
        $transaction->reference = $reference;
        $transaction->description = 'Delivery fee for order ' . $order->order_number;
        $transaction->notes = 'Automatically recorded from order details. Order ID: ' . $order->id;
        $transaction->save();

        foreach ($transactions->skip(1) as $duplicate) {
            $duplicate->delete();
        }
    }
}
