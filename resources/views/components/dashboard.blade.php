<?php

use App\Enums\OrderStatus;
use App\Models\InventoryStock;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

new
#[Layout('layouts.app')]
class extends Component
{
    public string $period = 'today';

    public function updatedPeriod(): void
    {
        // Dashboard automatically refreshes when the period changes.
    }

    private function periodStart()
    {
        return match ($this->period) {
            '7_days' => now()->subDays(6)->startOfDay(),
            '30_days' => now()->subDays(29)->startOfDay(),
            'month' => now()->startOfMonth(),
            default => now()->startOfDay(),
        };
    }

    private function periodEnd()
    {
        return now()->endOfDay();
    }

    public function render()
    {
        $start = $this->periodStart();
        $end = $this->periodEnd();

        /*
         * Core order metrics
         */
        $ordersQuery = Order::query()
            ->whereBetween('created_at', [$start, $end]);

        $totalOrders = (clone $ordersQuery)->count();

        $totalOrderValue = (clone $ordersQuery)->sum('total_amount');

        $averageOrderValue = $totalOrders > 0
            ? $totalOrderValue / $totalOrders
            : 0;

        /*
         * Status counts
         */
        $statusCounts = Order::query()
            ->select('status', DB::raw('COUNT(*) as total'))
            ->whereBetween('created_at', [$start, $end])
            ->groupBy('status')
            ->pluck('total', 'status');

        $awaitingConfirmation = $statusCounts[
            OrderStatus::PENDING_CONFIRMATION->value
        ] ?? 0;

        $confirmed = $statusCounts[
            OrderStatus::CONFIRMED->value
        ] ?? 0;

        $processing = $statusCounts[
            OrderStatus::PROCESSING->value
        ] ?? 0;

        $assigned = $statusCounts[
            OrderStatus::ASSIGNED->value
        ] ?? 0;

        $outForDelivery = $statusCounts[
            OrderStatus::OUT_FOR_DELIVERY->value
        ] ?? 0;

        $delivered = $statusCounts[
            OrderStatus::DELIVERED->value
        ] ?? 0;

        $failed = $statusCounts[
            OrderStatus::FAILED_DELIVERY->value
        ] ?? 0;

        $returned = $statusCounts[
            OrderStatus::RETURNED->value
        ] ?? 0;

        $cancelled = $statusCounts[
            OrderStatus::CANCELLED->value
        ] ?? 0;

        /*
         * Revenue
         *
         * For POD, delivered orders are treated as realized revenue.
         */
        $deliveredRevenue = Order::query()
            ->where('status', OrderStatus::DELIVERED->value)
            ->whereBetween('created_at', [$start, $end])
            ->sum('total_amount');

        /*
         * Delivery metrics
         */
        $completedDeliveries = $delivered + $failed + $returned;

        $deliveryRate = $completedDeliveries > 0
            ? ($delivered / $completedDeliveries) * 100
            : 0;

        $failureRate = $completedDeliveries > 0
            ? ($failed / $completedDeliveries) * 100
            : 0;

        $returnRate = $completedDeliveries > 0
            ? ($returned / $completedDeliveries) * 100
            : 0;

        /*
         * Confirmation metric
         */
        $confirmationRate = $totalOrders > 0
            ? (($confirmed + $processing + $assigned + $outForDelivery + $delivered)
                / $totalOrders) * 100
            : 0;

        /*
         * Low stock
         *
         * InventoryStock is authoritative because inventory is
         * location-based in this CRM.
         */
        $lowStockProducts = Product::query()
            ->where('is_active', true)
            ->where(function (Builder $query) {
                $query->whereHas('inventoryStocks')
                    ->orWhereDoesntHave('inventoryStocks');
            })
            ->withSum('inventoryStocks as total_stock', 'quantity')
            ->withSum('inventoryStocks as total_reserved', 'reserved_quantity')
            ->orderBy('name')
            ->get()
            ->filter(function ($product) {
                $available = (int) ($product->total_stock ?? 0)
                    - (int) ($product->total_reserved ?? 0);

                return $available <= (int) $product->low_stock_threshold;
            })
            ->sortBy(function ($product) {
                return ((int) ($product->total_stock ?? 0))
                    - ((int) ($product->total_reserved ?? 0));
            })
            ->take(6);

        /*
         * Recent orders
         */
        $recentOrders = Order::query()
            ->with([
                'customer',
                'offer',
            ])
            ->latest()
            ->limit(8)
            ->get();

        /*
         * Current operational queues
         */
        $currentAwaitingConfirmation = Order::query()
            ->where(
                'status',
                OrderStatus::PENDING_CONFIRMATION->value
            )
            ->count();

        $currentDispatchQueue = Order::query()
            ->where(
                'status',
                OrderStatus::CONFIRMED->value
            )
            ->count();

        $currentFailedDeliveries = Order::query()
            ->where(
                'status',
                OrderStatus::FAILED_DELIVERY->value
            )
            ->count();

        return $this->view([
            'start' => $start,
            'end' => $end,

            'totalOrders' => $totalOrders,
            'totalOrderValue' => $totalOrderValue,
            'deliveredRevenue' => $deliveredRevenue,
            'averageOrderValue' => $averageOrderValue,

            'awaitingConfirmation' => $awaitingConfirmation,
            'confirmed' => $confirmed,
            'processing' => $processing,
            'assigned' => $assigned,
            'outForDelivery' => $outForDelivery,
            'delivered' => $delivered,
            'failed' => $failed,
            'returned' => $returned,
            'cancelled' => $cancelled,

            'deliveryRate' => $deliveryRate,
            'failureRate' => $failureRate,
            'returnRate' => $returnRate,
            'confirmationRate' => $confirmationRate,

            'currentAwaitingConfirmation' => $currentAwaitingConfirmation,
            'currentDispatchQueue' => $currentDispatchQueue,
            'currentFailedDeliveries' => $currentFailedDeliveries,

            'recentOrders' => $recentOrders,
            'lowStockProducts' => $lowStockProducts,
        ]);
    }
};
?>

<div class="space-y-8">

    {{-- Header --}}
    <div class="flex flex-col justify-between gap-4 lg:flex-row lg:items-end">

        <div>
            <p class="text-sm font-medium text-secondary">
                Welcome back, {{ auth()->user()->name }}.
            </p>

            <h1 class="mt-1 text-2xl font-extrabold tracking-tight text-accent sm:text-3xl">
                Here's what's happening today.
            </h1>

            <p class="mt-2 text-sm text-muted">
                Monitor orders, revenue, fulfillment and inventory from one place.
            </p>
        </div>

        <div class="flex flex-col gap-2 sm:flex-row sm:items-center">

            <select
                wire:model.live="period"
                class="rounded-lg border border-border bg-white px-4 py-2.5 text-sm font-semibold text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary/10"
            >
                <option value="today">Today</option>
                <option value="7_days">Last 7 Days</option>
                <option value="30_days">Last 30 Days</option>
                <option value="month">This Month</option>
            </select>

            <div class="text-sm text-muted">
                {{ now()->format('l, F j, Y') }}
            </div>

        </div>

    </div>


    {{-- Primary KPIs --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">

        {{-- Orders --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">
                Orders
            </p>

            <p class="mt-2 text-3xl font-extrabold text-accent">
                {{ number_format($totalOrders) }}
            </p>

            <p class="mt-2 text-xs text-muted">
                Orders received during selected period
            </p>
        </div>


        {{-- Revenue --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">
                Delivered Revenue
            </p>

            <p class="mt-2 text-3xl font-extrabold text-accent">
                ₦{{ number_format($deliveredRevenue, 2) }}
            </p>

            <p class="mt-2 text-xs text-muted">
                Revenue from delivered orders
            </p>
        </div>


        {{-- AOV --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">
                Average Order Value
            </p>

            <p class="mt-2 text-3xl font-extrabold text-accent">
                ₦{{ number_format($averageOrderValue, 2) }}
            </p>

            <p class="mt-2 text-xs text-muted">
                Average value per order
            </p>
        </div>


        {{-- Confirmation --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">
                Confirmation Rate
            </p>

            <p class="mt-2 text-3xl font-extrabold text-accent">
                {{ number_format($confirmationRate, 1) }}%
            </p>

            <p class="mt-2 text-xs text-muted">
                Orders that progressed beyond confirmation
            </p>
        </div>

    </div>


    {{-- Fulfillment Performance --}}
    <div>

        <div class="mb-4">
            <h2 class="text-lg font-bold text-accent">
                Fulfillment Performance
            </h2>

            <p class="mt-1 text-sm text-muted">
                See where orders are currently sitting in the fulfillment lifecycle.
            </p>
        </div>

        <div class="grid grid-cols-2 gap-4 md:grid-cols-4 xl:grid-cols-8">

            <div class="rounded-xl border border-border bg-white p-4">
                <p class="text-xs text-muted">Awaiting</p>
                <p class="mt-2 text-2xl font-bold text-accent">
                    {{ number_format($awaitingConfirmation) }}
                </p>
            </div>

            <div class="rounded-xl border border-border bg-white p-4">
                <p class="text-xs text-muted">Confirmed</p>
                <p class="mt-2 text-2xl font-bold text-accent">
                    {{ number_format($confirmed) }}
                </p>
            </div>

            <div class="rounded-xl border border-border bg-white p-4">
                <p class="text-xs text-muted">Processing</p>
                <p class="mt-2 text-2xl font-bold text-accent">
                    {{ number_format($processing) }}
                </p>
            </div>

            <div class="rounded-xl border border-border bg-white p-4">
                <p class="text-xs text-muted">Assigned</p>
                <p class="mt-2 text-2xl font-bold text-accent">
                    {{ number_format($assigned) }}
                </p>
            </div>

            <div class="rounded-xl border border-border bg-white p-4">
                <p class="text-xs text-muted">On Road</p>
                <p class="mt-2 text-2xl font-bold text-accent">
                    {{ number_format($outForDelivery) }}
                </p>
            </div>

            <div class="rounded-xl border border-border bg-white p-4">
                <p class="text-xs text-muted">Delivered</p>
                <p class="mt-2 text-2xl font-bold text-green-600">
                    {{ number_format($delivered) }}
                </p>
            </div>

            <div class="rounded-xl border border-border bg-white p-4">
                <p class="text-xs text-muted">Failed</p>
                <p class="mt-2 text-2xl font-bold text-red-600">
                    {{ number_format($failed) }}
                </p>
            </div>

            <div class="rounded-xl border border-border bg-white p-4">
                <p class="text-xs text-muted">Returned</p>
                <p class="mt-2 text-2xl font-bold text-orange-600">
                    {{ number_format($returned) }}
                </p>
            </div>

        </div>

    </div>


    {{-- Performance ratios --}}
    <div class="grid gap-6 md:grid-cols-3">

        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">
                Delivery Rate
            </p>

            <p class="mt-2 text-3xl font-extrabold text-green-600">
                {{ number_format($deliveryRate, 1) }}%
            </p>

            <p class="mt-2 text-xs text-muted">
                Delivered ÷ completed delivery outcomes
            </p>
        </div>

        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">
                Failed Delivery Rate
            </p>

            <p class="mt-2 text-3xl font-extrabold text-red-600">
                {{ number_format($failureRate, 1) }}%
            </p>

            <p class="mt-2 text-xs text-muted">
                Failed deliveries ÷ completed outcomes
            </p>
        </div>

        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">
                Return Rate
            </p>

            <p class="mt-2 text-3xl font-extrabold text-orange-600">
                {{ number_format($returnRate, 1) }}%
            </p>

            <p class="mt-2 text-xs text-muted">
                Returned orders ÷ completed outcomes
            </p>
        </div>

    </div>


    {{-- Attention queues --}}
    <div class="grid gap-6 md:grid-cols-3">

        <a
            href="{{ route('orders.index') }}"
            class="rounded-2xl border border-border bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md"
        >
            <p class="text-sm font-semibold text-muted">
                Confirmation Queue
            </p>

            <p class="mt-3 text-3xl font-extrabold text-accent">
                {{ number_format($currentAwaitingConfirmation) }}
            </p>

            <p class="mt-2 text-xs text-muted">
                Orders currently waiting for confirmation
            </p>
        </a>


        <a
            href="{{ route('orders.dispatch-queue') }}"
            class="rounded-2xl border border-border bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md"
        >
            <p class="text-sm font-semibold text-muted">
                Dispatch Queue
            </p>

            <p class="mt-3 text-3xl font-extrabold text-accent">
                {{ number_format($currentDispatchQueue) }}
            </p>

            <p class="mt-2 text-xs text-muted">
                Confirmed orders ready for fulfillment
            </p>
        </a>


        <a
            href="{{ route('orders.failed-deliveries') }}"
            class="rounded-2xl border border-border bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md"
        >
            <p class="text-sm font-semibold text-muted">
                Failed Deliveries
            </p>

            <p class="mt-3 text-3xl font-extrabold text-red-600">
                {{ number_format($currentFailedDeliveries) }}
            </p>

            <p class="mt-2 text-xs text-muted">
                Failed orders requiring attention
            </p>
        </a>

    </div>


    {{-- Recent Orders + Low Stock --}}
    <div class="grid gap-6 xl:grid-cols-3">

        {{-- Recent Orders --}}
        <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm xl:col-span-2">

            <div class="flex items-center justify-between border-b border-border px-5 py-4">

                <div>
                    <h3 class="font-bold text-accent">
                        Recent Orders
                    </h3>

                    <p class="mt-1 text-xs text-muted">
                        Latest orders received by the CRM
                    </p>
                </div>

                <a
                    href="{{ route('orders.index') }}"
                    class="text-sm font-bold text-primary hover:text-primary-dark"
                >
                    View all
                </a>

            </div>

            @if ($recentOrders->isNotEmpty())

                <div class="overflow-x-auto">

                    <table class="min-w-full">

                        <thead>
                            <tr class="border-b border-border bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-muted">
                                <th class="px-5 py-3">Order</th>
                                <th class="px-5 py-3">Customer</th>
                                <th class="px-5 py-3">Amount</th>
                                <th class="px-5 py-3">Status</th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-gray-100">

                            @foreach ($recentOrders as $order)

                                @php
                                    $statusValue = $order->status instanceof \BackedEnum
                                        ? $order->status->value
                                        : (string) $order->status;
                                @endphp

                                <tr class="hover:bg-gray-50">

                                    <td class="px-5 py-4">
                                        <a
                                            href="{{ route('orders.show', $order) }}"
                                            class="font-semibold text-primary hover:underline"
                                        >
                                            {{ $order->order_number }}
                                        </a>

                                        <div class="mt-1 text-xs text-muted">
                                            {{ $order->created_at?->format('d M, h:i A') }}
                                        </div>
                                    </td>

                                    <td class="px-5 py-4">
                                        <div class="font-medium text-accent">
                                            {{ $order->customer?->name ?? '—' }}
                                        </div>

                                        @if ($order->customer?->phone)
                                            <div class="mt-1 text-xs text-muted">
                                                {{ $order->customer->phone }}
                                            </div>
                                        @endif
                                    </td>

                                    <td class="px-5 py-4 font-semibold text-accent">
                                        ₦{{ number_format((float) $order->total_amount, 2) }}
                                    </td>

                                    <td class="px-5 py-4">
                                        <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold bg-gray-100 text-gray-700">
                                            {{ ucwords(strtolower($statusValue)) }}
                                        </span>
                                    </td>

                                </tr>

                            @endforeach

                        </tbody>

                    </table>

                </div>

            @else

                <div class="flex min-h-64 items-center justify-center px-6">
                    <div class="text-center">

                        <h4 class="text-sm font-bold text-accent">
                            No orders yet
                        </h4>

                        <p class="mt-1 text-sm text-muted">
                            Orders submitted through your sales pages will appear here.
                        </p>

                    </div>
                </div>

            @endif

        </div>


        {{-- Low Stock --}}
        <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

            <div class="flex items-center justify-between border-b border-border px-5 py-4">

                <div>
                    <h3 class="font-bold text-accent">
                        Low Stock
                    </h3>

                    <p class="mt-1 text-xs text-muted">
                        Available inventory at or below threshold
                    </p>
                </div>

                <a
                    href="{{ route('inventory.index') }}"
                    class="text-sm font-bold text-primary hover:text-primary-dark"
                >
                    View
                </a>

            </div>

            @if ($lowStockProducts->isNotEmpty())

                <div class="divide-y divide-gray-100">

                    @foreach ($lowStockProducts as $product)

                        @php
                            $availableStock = (int) ($product->total_stock ?? 0)
                                - (int) ($product->total_reserved ?? 0);
                        @endphp

                        <div class="flex items-center justify-between gap-4 px-5 py-4">

                            <div class="min-w-0">

                                <div class="truncate text-sm font-semibold text-accent">
                                    {{ $product->name }}
                                </div>

                                <div class="mt-1 text-xs text-muted">
                                    Threshold:
                                    {{ number_format((int) $product->low_stock_threshold) }}
                                </div>

                            </div>

                            <div class="shrink-0 text-right">

                                <div class="text-lg font-extrabold text-red-600">
                                    {{ number_format($availableStock) }}
                                </div>

                                <div class="text-xs text-muted">
                                    available
                                </div>

                            </div>

                        </div>

                    @endforeach

                </div>

            @else

                <div class="flex min-h-64 items-center justify-center px-6">
                    <div class="text-center">

                        <h4 class="text-sm font-bold text-accent">
                            Inventory looks good
                        </h4>

                        <p class="mt-1 text-sm text-muted">
                            No low-stock products to display.
                        </p>

                    </div>
                </div>

            @endif

        </div>

    </div>

</div>