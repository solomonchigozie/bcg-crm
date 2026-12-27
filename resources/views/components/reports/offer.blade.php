<?php

use App\Enums\OrderStatus;
use App\Models\Offer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\WithPagination;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
class extends Component
{
    use WithPagination;

    public string $dateFrom = '';
    public string $dateTo = '';
    public string $datePreset = 'today';
    public string $offerId = '';
    public string $productId = '';
    public string $status = '';
    public int $perPage = 15;

    public function mount(): void
    {
        $this->dateFrom = now()->startOfMonth()->format('Y-m-d');
        $this->dateTo = now()->format('Y-m-d');
    }

    public function updatedDatePreset(): void
    {
        $this->resetPage();
    }

    public function updatedDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatedDateTo(): void
    {
        $this->resetPage();
    }

    public function updatedProductId(): void
    {
        $this->offerId = '';
        $this->resetPage();
    }

    public function updatedOfferId(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->resetPage();
    }

    private function dateRange(): array
    {
        $today = Carbon::today();

        return match ($this->datePreset) {
            'today' => [
                $today->copy()->startOfDay(),
                $today->copy()->endOfDay(),
            ],
            'yesterday' => [
                Carbon::yesterday()->startOfDay(),
                Carbon::yesterday()->endOfDay(),
            ],
            'last_7_days' => [
                $today->copy()->subDays(6)->startOfDay(),
                $today->copy()->endOfDay(),
            ],
            'last_30_days' => [
                $today->copy()->subDays(29)->startOfDay(),
                $today->copy()->endOfDay(),
            ],
            'this_month' => [
                $today->copy()->startOfMonth(),
                $today->copy()->endOfDay(),
            ],
            'last_month' => [
                $today->copy()->subMonthNoOverflow()->startOfMonth(),
                $today->copy()->subMonthNoOverflow()->endOfMonth(),
            ],
            'this_year' => [
                $today->copy()->startOfYear(),
                $today->copy()->endOfDay(),
            ],
            'custom' => [
                Carbon::parse($this->dateFrom)->startOfDay(),
                Carbon::parse($this->dateTo)->endOfDay(),
            ],
            default => [
                $today->copy()->startOfMonth(),
                $today->copy()->endOfDay(),
            ],
        };
    }

    private function baseOrderQuery(): Builder
    {
        [$from, $to] = $this->dateRange();

        return Order::query()
            ->whereBetween('created_at', [$from, $to])
            ->when(
                $this->productId !== '',
                fn (Builder $query) => $query->whereHas('items', fn (Builder $items) => $items->where('product_id', $this->productId))
            )
            ->when(
                $this->offerId !== '',
                fn (Builder $query) =>
                    $query->where('offer_id', $this->offerId)
            )
            ->when(
                $this->status !== '',
                fn (Builder $query) =>
                    $query->where('status', $this->status)
            );
    }

    private function offerItemsQuery(): Builder
    {
        [$from, $to] = $this->dateRange();

        return OrderItem::query()
            ->when(
                $this->productId !== '',
                fn (Builder $query) => $query->where('product_id', $this->productId)
            )
            ->whereHas('order', function (Builder $query) use ($from, $to) {
                $query->whereBetween('created_at', [$from, $to])
                    ->when(
                        $this->offerId !== '',
                        fn (Builder $query) =>
                            $query->where('offer_id', $this->offerId)
                    )
                    ->when(
                        $this->status !== '',
                        fn (Builder $query) =>
                            $query->where('status', $this->status)
                    );
            });
    }

    public function render()
    {
        $ordersQuery = $this->baseOrderQuery();

        $orders = (clone $ordersQuery)
            ->with([
                'customer',
                'offer',
            ])
            ->latest()
            ->paginate($this->perPage);

        /*
        |--------------------------------------------------------------------------
        | Overall Order Metrics
        |--------------------------------------------------------------------------
        */

        $totalOrders = (clone $ordersQuery)->count();

        $totalRevenue = (clone $ordersQuery)
            ->where('status', OrderStatus::DELIVERED->value)
            ->sum('total_amount');

        $averageOrderValue = $totalOrders > 0
            ? $totalRevenue / $totalOrders
            : 0;

        $deliveredOrders = (clone $ordersQuery)
            ->where('status', OrderStatus::DELIVERED->value)
            ->count();

        $failedOrders = (clone $ordersQuery)
            ->where('status', OrderStatus::FAILED_DELIVERY->value)
            ->count();

        $returnedOrders = (clone $ordersQuery)
            ->where('status', OrderStatus::RETURNED->value)
            ->count();

        /*
        |--------------------------------------------------------------------------
        | Order Item Metrics
        |--------------------------------------------------------------------------
        */

        $itemsQuery = $this->offerItemsQuery();

        $paidUnits = (clone $itemsQuery)
            ->where('item_type', 'paid')
            ->sum('quantity');

        $giftUnits = (clone $itemsQuery)
            ->where('item_type', 'gift')
            ->sum('quantity');

        $totalFulfillmentUnits = $paidUnits + $giftUnits;

        /*
        |--------------------------------------------------------------------------
        | Delivered Item Metrics
        |--------------------------------------------------------------------------
        */

        [$from, $to] = $this->dateRange();

        $deliveredItemsQuery = OrderItem::query()
            ->when(
                $this->productId !== '',
                fn (Builder $query) => $query->where('product_id', $this->productId)
            )
            ->whereHas('order', function (Builder $query) use ($from, $to) {
                $query->whereBetween('created_at', [$from, $to])
                    ->where('status', OrderStatus::DELIVERED->value)
                    ->when(
                        $this->offerId !== '',
                        fn (Builder $query) =>
                            $query->where('offer_id', $this->offerId)
                    );
            });

        $deliveredPaidUnits = (clone $deliveredItemsQuery)
            ->where('item_type', 'paid')
            ->sum('quantity');

        $deliveredGiftUnits = (clone $deliveredItemsQuery)
            ->where('item_type', 'gift')
            ->sum('quantity');

        $deliveredFulfillmentUnits =
            $deliveredPaidUnits + $deliveredGiftUnits;

        /*
        |--------------------------------------------------------------------------
        | Offer Performance
        |--------------------------------------------------------------------------
        */

        $offerPerformance = Offer::query()
            ->when(
                $this->productId !== '',
                fn (Builder $query) => $query->whereHas('items', fn (Builder $items) => $items->where('product_id', $this->productId))
            )
            ->when(
                $this->offerId !== '',
                fn (Builder $query) => $query->where('id', $this->offerId)
            )
            ->withCount([
                'orders as order_count' => function (Builder $query) {
                    [$from, $to] = $this->dateRange();

                    $query->whereBetween('created_at', [$from, $to])
                        ->when(
                            $this->productId !== '',
                            fn (Builder $orders) => $orders->whereHas('items', fn (Builder $items) => $items->where('product_id', $this->productId))
                        )
                        ->when(
                            $this->status !== '',
                            fn (Builder $query) => $query->where('status', $this->status)
                        );
                },
            ])
            ->withCount([
                'orders as delivered_order_count' => function (Builder $query) {
                    [$from, $to] = $this->dateRange();

                    $query->whereBetween('created_at', [$from, $to])
                        ->where('status', OrderStatus::DELIVERED->value)
                        ->when(
                            $this->productId !== '',
                            fn (Builder $orders) => $orders->whereHas('items', fn (Builder $items) => $items->where('product_id', $this->productId))
                        );
                },
            ])
            ->withSum([
                'orders as revenue' => function (Builder $query) {
                    [$from, $to] = $this->dateRange();

                    $query->whereBetween('created_at', [$from, $to])
                        ->where('status', OrderStatus::DELIVERED->value)
                        ->when(
                            $this->productId !== '',
                            fn (Builder $orders) => $orders->whereHas('items', fn (Builder $items) => $items->where('product_id', $this->productId))
                        );
                },
            ], 'total_amount')
            ->withSum([
                'orders as order_value' => function (Builder $query) {
                    [$from, $to] = $this->dateRange();

                    $query->whereBetween('created_at', [$from, $to])
                        ->when(
                            $this->productId !== '',
                            fn (Builder $orders) => $orders->whereHas('items', fn (Builder $items) => $items->where('product_id', $this->productId))
                        )
                        ->when(
                            $this->status !== '',
                            fn (Builder $query) => $query->where('status', $this->status)
                        );
                },
            ], 'total_amount')
            ->orderByDesc('order_count')
            ->get();

        /*
        |--------------------------------------------------------------------------
        | Status Breakdown
        |--------------------------------------------------------------------------
        */

        $statusBreakdown = (clone $ordersQuery)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->orderByDesc('total')
            ->get();

        /*
        |--------------------------------------------------------------------------
        | Offer List
        |--------------------------------------------------------------------------
        */

        $offers = Offer::query()
            ->when(
                $this->productId !== '',
                fn (Builder $query) => $query->whereHas('items', fn (Builder $items) => $items->where('product_id', $this->productId))
            )
            ->orderBy('name')
            ->get(['id', 'name']);

        $products = Product::query()->orderBy('name')->get(['id', 'name']);

        return $this->view([
            'orders' => $orders,
            'offers' => $offers,
            'products' => $products,
            'offerPerformance' => $offerPerformance,
            'statusBreakdown' => $statusBreakdown,

            'totalOrders' => $totalOrders,
            'totalRevenue' => $totalRevenue,
            'averageOrderValue' => $averageOrderValue,
            'deliveredOrders' => $deliveredOrders,
            'failedOrders' => $failedOrders,
            'returnedOrders' => $returnedOrders,

            'paidUnits' => $paidUnits,
            'giftUnits' => $giftUnits,
            'totalFulfillmentUnits' => $totalFulfillmentUnits,

            'deliveredPaidUnits' => $deliveredPaidUnits,
            'deliveredGiftUnits' => $deliveredGiftUnits,
            'deliveredFulfillmentUnits' => $deliveredFulfillmentUnits,
        ]);
    }
};
?>

<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col gap-4 rounded-2xl border border-border bg-white p-5 shadow-sm sm:flex-row sm:items-center sm:justify-between">
        <div class="flex items-start gap-3">
            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-secondary-light text-secondary">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M20 12v7a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-7M3 7h18v5H3zM12 7v14M8 7a3 3 0 1 1 4-3 3 3 0 1 1 4 3" />
                </svg>
            </div>
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-secondary">Reports / Offer Performance</p>
                <h1 class="mt-1 text-2xl font-bold tracking-tight text-accent">Offer Report</h1>
                <p class="mt-1 text-sm text-muted">Analyse sales, fulfilment and delivery performance by offer.</p>
            </div>
        </div>

        <a
            href="{{ route('reports.index') }}"
            wire:navigate
            class="inline-flex items-center justify-center gap-2 rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-semibold text-accent transition hover:bg-surface"
        >
            <span aria-hidden="true">←</span>
            Reports Overview
        </a>
    </div>

    {{-- Filters --}}
    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">
        <div class="border-b border-border bg-surface/70 px-5 py-4">
            <div class="flex items-center gap-3">
                <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-primary-light text-primary">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 5h16M7 12h10m-7 7h4" />
                    </svg>
                </div>
                <div>
                    <h2 class="text-sm font-bold text-accent">Report Filters</h2>
                    <p class="mt-0.5 text-xs text-muted">Narrow down offer performance by date, product, offer and order status.</p>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 p-5 sm:grid-cols-2 xl:grid-cols-6">
            <div class="sm:col-span-2 xl:col-span-1">
                <label for="offer-date-preset" class="mb-2 block text-xs font-bold uppercase tracking-wide text-muted">Date range</label>
                <select
                    id="offer-date-preset"
                    wire:model.live="datePreset"
                    class="block h-11 w-full rounded-xl border border-border bg-white px-3 text-sm font-medium text-accent shadow-sm outline-none transition hover:border-primary/50 focus:border-primary focus:ring-2 focus:ring-primary/15"
                >
                    <option value="today">Today</option>
                    <option value="yesterday">Yesterday</option>
                    <option value="last_7_days">Last 7 days</option>
                    <option value="last_30_days">Last 30 days</option>
                    <option value="this_month">This month</option>
                    <option value="last_month">Last month</option>
                    <option value="this_year">This year</option>
                    <option value="custom">Custom</option>
                </select>
            </div>

            @if ($datePreset === 'custom')
                <div>
                    <label for="offer-date-from" class="mb-2 block text-xs font-bold uppercase tracking-wide text-muted">From date</label>
                    <input
                        id="offer-date-from"
                        type="date"
                        wire:model.live="dateFrom"
                        class="block h-11 w-full rounded-xl border border-border bg-white px-3 text-sm font-medium text-accent shadow-sm outline-none transition hover:border-primary/50 focus:border-primary focus:ring-2 focus:ring-primary/15"
                    >
                </div>

                <div>
                    <label for="offer-date-to" class="mb-2 block text-xs font-bold uppercase tracking-wide text-muted">To date</label>
                    <input
                        id="offer-date-to"
                        type="date"
                        wire:model.live="dateTo"
                        class="block h-11 w-full rounded-xl border border-border bg-white px-3 text-sm font-medium text-accent shadow-sm outline-none transition hover:border-primary/50 focus:border-primary focus:ring-2 focus:ring-primary/15"
                    >
                </div>
            @endif

            <div>
                <label for="offer-product-filter" class="mb-2 block text-xs font-bold uppercase tracking-wide text-muted">Product</label>
                <select
                    id="offer-product-filter"
                    wire:model.live="productId"
                    class="block h-11 w-full rounded-xl border border-border bg-white px-3 text-sm font-medium text-accent shadow-sm outline-none transition hover:border-primary/50 focus:border-primary focus:ring-2 focus:ring-primary/15"
                >
                    <option value="">All products</option>
                    @foreach ($products as $product)
                        <option value="{{ $product->id }}">{{ $product->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="offer-filter" class="mb-2 block text-xs font-bold uppercase tracking-wide text-muted">Offer</label>
                <select
                    id="offer-filter"
                    wire:model.live="offerId"
                    class="block h-11 w-full rounded-xl border border-border bg-white px-3 text-sm font-medium text-accent shadow-sm outline-none transition hover:border-primary/50 focus:border-primary focus:ring-2 focus:ring-primary/15"
                >
                    <option value="">All offers</option>
                    @foreach ($offers as $offer)
                        <option value="{{ $offer->id }}">{{ $offer->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="offer-status-filter" class="mb-2 block text-xs font-bold uppercase tracking-wide text-muted">Order status</label>
                <select
                    id="offer-status-filter"
                    wire:model.live="status"
                    class="block h-11 w-full rounded-xl border border-border bg-white px-3 text-sm font-medium text-accent shadow-sm outline-none transition hover:border-primary/50 focus:border-primary focus:ring-2 focus:ring-primary/15"
                >
                    <option value="">All statuses</option>
                    @foreach (OrderStatus::cases() as $orderStatus)
                        <option value="{{ $orderStatus->value }}">{{ str_replace('_', ' ', ucfirst($orderStatus->value)) }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="offer-per-page" class="mb-2 block text-xs font-bold uppercase tracking-wide text-muted">Rows per page</label>
                <select
                    id="offer-per-page"
                    wire:model.live="perPage"
                    class="block h-11 w-full rounded-xl border border-border bg-white px-3 text-sm font-medium text-accent shadow-sm outline-none transition hover:border-primary/50 focus:border-primary focus:ring-2 focus:ring-primary/15"
                >
                    <option value="15">15 rows</option>
                    <option value="25">25 rows</option>
                    <option value="50">50 rows</option>
                    <option value="100">100 rows</option>
                </select>
            </div>
        </div>
    </div>

    {{-- KPI Cards --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">

        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">Total Orders</p>
            <p class="mt-2 text-2xl font-bold text-accent">
                {{ number_format($totalOrders) }}
            </p>
        </div>

        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">Delivered Orders</p>
            <p class="mt-2 text-2xl font-bold text-accent">
                {{ number_format($deliveredOrders) }}
            </p>
        </div>

        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">Delivered Revenue</p>
            <p class="mt-2 text-2xl font-bold text-accent">
                ₦{{ number_format($totalRevenue, 2) }}
            </p>
        </div>

        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">Average Order Value</p>
            <p class="mt-2 text-2xl font-bold text-accent">
                ₦{{ number_format($averageOrderValue, 2) }}
            </p>
        </div>

    </div>

    {{-- Fulfillment Summary --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">

        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">Paid Units</p>

            <p class="mt-2 text-2xl font-bold text-accent">
                {{ number_format($paidUnits) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                Delivered: {{ number_format($deliveredPaidUnits) }}
            </p>
        </div>

        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">Gift Units</p>

            <p class="mt-2 text-2xl font-bold text-accent">
                {{ number_format($giftUnits) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                Delivered: {{ number_format($deliveredGiftUnits) }}
            </p>
        </div>

        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">Fulfillment Units</p>

            <p class="mt-2 text-2xl font-bold text-accent">
                {{ number_format($totalFulfillmentUnits) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                Delivered: {{ number_format($deliveredFulfillmentUnits) }}
            </p>
        </div>

    </div>

    {{-- Secondary Metrics --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">

        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">
                Failed Deliveries
            </p>

            <p class="mt-2 text-2xl font-bold text-accent">
                {{ number_format($failedOrders) }}
            </p>
        </div>

        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">
                Returned Orders
            </p>

            <p class="mt-2 text-2xl font-bold text-accent">
                {{ number_format($returnedOrders) }}
            </p>
        </div>

        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">
                Delivered Fulfillment
            </p>

            <p class="mt-2 text-2xl font-bold text-accent">
                {{ number_format($deliveredFulfillmentUnits) }}
            </p>
        </div>

    </div>

    {{-- Offer Performance --}}
    <div class="rounded-2xl border border-border bg-white shadow-sm">

        <div class="border-b border-border px-5 py-4">
            <h2 class="text-base font-semibold text-accent">
                Offer Performance
            </h2>

            <p class="mt-1 text-sm text-muted">
                Performance of each offer within the selected period.
            </p>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border">
                <thead class="bg-surface">
                    <tr>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-muted">
                            Offer
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-muted">
                            Orders
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-muted">
                            Delivered
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-muted">
                            Delivery Rate
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-muted">
                            Revenue
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-muted">
                            Avg. Order
                        </th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-border bg-white">

                    @forelse ($offerPerformance as $offer)
                        @php
                            $deliveryRate = $offer->order_count > 0
                                ? ($offer->delivered_order_count / $offer->order_count) * 100
                                : 0;

                            $averageOfferOrder = $offer->order_count > 0
                                ? (($offer->order_value ?? 0) / $offer->order_count)
                                : 0;
                        @endphp

                        <tr class="hover:bg-surface">

                            <td class="whitespace-nowrap px-5 py-4">
                                <div class="font-medium text-accent">
                                    {{ $offer->name }}
                                </div>

                                @if ($offer->selling_price)
                                    <div class="mt-0.5 text-xs text-muted">
                                        ₦{{ number_format($offer->selling_price, 2) }}
                                    </div>
                                @endif
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-right text-sm text-muted">
                                {{ number_format($offer->order_count) }}
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-right text-sm text-muted">
                                {{ number_format($offer->delivered_order_count) }}
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-right text-sm font-medium text-muted">
                                {{ number_format($deliveryRate, 1) }}%
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-right text-sm font-medium text-accent">
                                ₦{{ number_format($offer->revenue ?? 0, 2) }}
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-right text-sm text-muted">
                                ₦{{ number_format($averageOfferOrder, 2) }}
                            </td>

                        </tr>

                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-10 text-center text-sm text-muted">
                                No offer data found for the selected filters.
                            </td>
                        </tr>
                    @endforelse

                </tbody>
            </table>
        </div>
    </div>

    {{-- Status Breakdown --}}
    <div class="rounded-2xl border border-border bg-white shadow-sm">

        <div class="border-b border-border px-5 py-4">
            <h2 class="text-base font-semibold text-accent">
                Order Status Breakdown
            </h2>

            <p class="mt-1 text-sm text-muted">
                Orders grouped by their current status.
            </p>
        </div>

        <div class="divide-y divide-border">

            @forelse ($statusBreakdown as $row)
                <div class="flex items-center justify-between px-5 py-4">

                    <span class="text-sm font-medium text-muted">
                        {{ str_replace('_', ' ', ucfirst($row->status)) }}
                    </span>

                    <span class="rounded-full bg-surface px-3 py-1 text-sm font-semibold text-muted">
                        {{ number_format($row->total) }}
                    </span>

                </div>
            @empty
                <div class="px-5 py-8 text-center text-sm text-muted">
                    No status data found.
                </div>
            @endforelse

        </div>
    </div>

    {{-- Orders --}}
    <div class="rounded-2xl border border-border bg-white shadow-sm">

        <div class="border-b border-border px-5 py-4">
            <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">

                <div>
                    <h2 class="text-base font-semibold text-accent">
                        Offer Orders
                    </h2>

                    <p class="text-sm text-muted">
                        Orders matching the selected filters.
                    </p>
                </div>

                <span class="text-sm text-muted">
                    {{ number_format($orders->total()) }} results
                </span>

            </div>
        </div>

        <div class="overflow-x-auto">

            <table class="min-w-full divide-y divide-border">

                <thead class="bg-surface">
                    <tr>

                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-muted">
                            Order
                        </th>

                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-muted">
                            Customer
                        </th>

                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-muted">
                            Offer
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-muted">
                            Amount
                        </th>

                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-muted">
                            Status
                        </th>

                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-muted">
                            Date
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-muted">
                            Action
                        </th>

                    </tr>
                </thead>

                <tbody class="divide-y divide-border bg-white">

                    @forelse ($orders as $order)

                        @php
                            $statusValue = $order->status instanceof OrderStatus
                                ? $order->status->value
                                : $order->status;
                        @endphp

                        <tr class="hover:bg-surface">

                            <td class="whitespace-nowrap px-5 py-4">
                                <div class="font-medium text-accent">
                                    {{ $order->order_number }}
                                </div>
                            </td>

                            <td class="whitespace-nowrap px-5 py-4">
                                <div class="text-sm font-medium text-accent">
                                    {{ $order->customer?->name ?? '—' }}
                                </div>

                                <div class="text-xs text-muted">
                                    {{ $order->customer?->phone ?? '—' }}
                                </div>
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-sm text-muted">
                                {{ $order->offer?->name ?? '—' }}
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-right text-sm font-medium text-accent">
                                ₦{{ number_format($order->total_amount ?? 0, 2) }}
                            </td>

                            <td class="whitespace-nowrap px-5 py-4">

                                <span class="inline-flex rounded-full bg-surface px-2.5 py-1 text-xs font-semibold text-muted">
                                    {{ str_replace('_', ' ', ucfirst($statusValue)) }}
                                </span>

                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-sm text-muted">
                                {{ $order->created_at?->format('d M Y, h:i A') }}
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-right">

                                <a
                                    href="{{ route('orders.show', $order) }}"
                                    class="text-sm font-medium text-primary hover:text-primary-dark"
                                >
                                    View
                                </a>

                            </td>

                        </tr>

                    @empty

                        <tr>
                            <td colspan="7" class="px-5 py-10 text-center text-sm text-muted">
                                No orders found for the selected filters.
                            </td>
                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        @if ($orders->hasPages())
            <div class="border-t border-border px-5 py-4">
                {{ $orders->links() }}
            </div>
        @endif

    </div>

</div>