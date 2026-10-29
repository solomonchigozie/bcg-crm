<?php

use App\Enums\OrderStatus;
use App\Models\Offer;
use App\Models\Order;
use App\Models\OrderItem;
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
    public string $offerId = '';
    public string $status = '';
    public int $perPage = 15;

    public function mount(): void
    {
        $this->dateFrom = now()->startOfMonth()->format('Y-m-d');
        $this->dateTo = now()->format('Y-m-d');
    }

    public function updatedDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatedDateTo(): void
    {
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
        return [
            Carbon::parse($this->dateFrom)->startOfDay(),
            Carbon::parse($this->dateTo)->endOfDay(),
        ];
    }

    private function baseOrderQuery(): Builder
    {
        [$from, $to] = $this->dateRange();

        return Order::query()
            ->whereBetween('created_at', [$from, $to])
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
                $this->offerId !== '',
                fn (Builder $query) =>
                    $query->where('id', $this->offerId)
            )
            ->withCount([
                'orders as order_count' => function (Builder $query) {
                    [$from, $to] = $this->dateRange();

                    $query->whereBetween('created_at', [$from, $to])
                        ->when(
                            $this->status !== '',
                            fn (Builder $query) =>
                                $query->where('status', $this->status)
                        );
                },
            ])
            ->withCount([
                'orders as delivered_order_count' => function (Builder $query) {
                    [$from, $to] = $this->dateRange();

                    $query->whereBetween('created_at', [$from, $to])
                        ->where('status', OrderStatus::DELIVERED->value);
                },
            ])
            ->withSum([
                'orders as revenue' => function (Builder $query) {
                    [$from, $to] = $this->dateRange();

                    $query->whereBetween('created_at', [$from, $to])
                        ->where('status', OrderStatus::DELIVERED->value);
                },
            ], 'total_amount')
            ->withSum([
                'orders as order_value' => function (Builder $query) {
                    [$from, $to] = $this->dateRange();

                    $query->whereBetween('created_at', [$from, $to])
                        ->when(
                            $this->status !== '',
                            fn (Builder $query) =>
                                $query->where('status', $this->status)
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
            ->orderBy('name')
            ->get(['id', 'name']);

        return $this->view([
            'orders' => $orders,
            'offers' => $offers,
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
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-gray-900">
                Offer Report
            </h1>

            <p class="mt-1 text-sm text-gray-500">
                Analyse sales, fulfillment and delivery performance by offer.
            </p>
        </div>

        <a
            href="{{ route('reports.index') }}"
            class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 shadow-sm transition hover:bg-gray-50"
        >
            ← Back to Reports
        </a>
    </div>

    {{-- Filters --}}
    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-5">

            <div>
                <label class="mb-1.5 block text-sm font-medium text-gray-700">
                    From
                </label>

                <input
                    type="date"
                    wire:model.live="dateFrom"
                    class="block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                >
            </div>

            <div>
                <label class="mb-1.5 block text-sm font-medium text-gray-700">
                    To
                </label>

                <input
                    type="date"
                    wire:model.live="dateTo"
                    class="block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                >
            </div>

            <div>
                <label class="mb-1.5 block text-sm font-medium text-gray-700">
                    Offer
                </label>

                <select
                    wire:model.live="offerId"
                    class="block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                >
                    <option value="">All Offers</option>

                    @foreach ($offers as $offer)
                        <option value="{{ $offer->id }}">
                            {{ $offer->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="mb-1.5 block text-sm font-medium text-gray-700">
                    Order Status
                </label>

                <select
                    wire:model.live="status"
                    class="block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                >
                    <option value="">All Statuses</option>

                    @foreach (OrderStatus::cases() as $orderStatus)
                        <option value="{{ $orderStatus->value }}">
                            {{ str_replace('_', ' ', ucfirst($orderStatus->value)) }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="mb-1.5 block text-sm font-medium text-gray-700">
                    Per Page
                </label>

                <select
                    wire:model.live="perPage"
                    class="block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                >
                    <option value="15">15</option>
                    <option value="25">25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
            </div>

        </div>
    </div>

    {{-- KPI Cards --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">

        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-gray-500">Total Orders</p>
            <p class="mt-2 text-2xl font-bold text-gray-900">
                {{ number_format($totalOrders) }}
            </p>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-gray-500">Delivered Orders</p>
            <p class="mt-2 text-2xl font-bold text-gray-900">
                {{ number_format($deliveredOrders) }}
            </p>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-gray-500">Delivered Revenue</p>
            <p class="mt-2 text-2xl font-bold text-gray-900">
                ₦{{ number_format($totalRevenue, 2) }}
            </p>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-gray-500">Average Order Value</p>
            <p class="mt-2 text-2xl font-bold text-gray-900">
                ₦{{ number_format($averageOrderValue, 2) }}
            </p>
        </div>

    </div>

    {{-- Fulfillment Summary --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">

        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-gray-500">Paid Units</p>

            <p class="mt-2 text-2xl font-bold text-gray-900">
                {{ number_format($paidUnits) }}
            </p>

            <p class="mt-1 text-xs text-gray-500">
                Delivered: {{ number_format($deliveredPaidUnits) }}
            </p>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-gray-500">Gift Units</p>

            <p class="mt-2 text-2xl font-bold text-gray-900">
                {{ number_format($giftUnits) }}
            </p>

            <p class="mt-1 text-xs text-gray-500">
                Delivered: {{ number_format($deliveredGiftUnits) }}
            </p>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-gray-500">Fulfillment Units</p>

            <p class="mt-2 text-2xl font-bold text-gray-900">
                {{ number_format($totalFulfillmentUnits) }}
            </p>

            <p class="mt-1 text-xs text-gray-500">
                Delivered: {{ number_format($deliveredFulfillmentUnits) }}
            </p>
        </div>

    </div>

    {{-- Secondary Metrics --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">

        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-gray-500">
                Failed Deliveries
            </p>

            <p class="mt-2 text-2xl font-bold text-gray-900">
                {{ number_format($failedOrders) }}
            </p>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-gray-500">
                Returned Orders
            </p>

            <p class="mt-2 text-2xl font-bold text-gray-900">
                {{ number_format($returnedOrders) }}
            </p>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-gray-500">
                Delivered Fulfillment
            </p>

            <p class="mt-2 text-2xl font-bold text-gray-900">
                {{ number_format($deliveredFulfillmentUnits) }}
            </p>
        </div>

    </div>

    {{-- Offer Performance --}}
    <div class="rounded-xl border border-gray-200 bg-white shadow-sm">

        <div class="border-b border-gray-200 px-5 py-4">
            <h2 class="text-base font-semibold text-gray-900">
                Offer Performance
            </h2>

            <p class="mt-1 text-sm text-gray-500">
                Performance of each offer within the selected period.
            </p>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Offer
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Orders
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Delivered
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Delivery Rate
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Revenue
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Avg. Order
                        </th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-200 bg-white">

                    @forelse ($offerPerformance as $offer)
                        @php
                            $deliveryRate = $offer->order_count > 0
                                ? ($offer->delivered_order_count / $offer->order_count) * 100
                                : 0;

                            $averageOfferOrder = $offer->order_count > 0
                                ? (($offer->order_value ?? 0) / $offer->order_count)
                                : 0;
                        @endphp

                        <tr class="hover:bg-gray-50">

                            <td class="whitespace-nowrap px-5 py-4">
                                <div class="font-medium text-gray-900">
                                    {{ $offer->name }}
                                </div>

                                @if ($offer->selling_price)
                                    <div class="mt-0.5 text-xs text-gray-500">
                                        ₦{{ number_format($offer->selling_price, 2) }}
                                    </div>
                                @endif
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-right text-sm text-gray-700">
                                {{ number_format($offer->order_count) }}
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-right text-sm text-gray-700">
                                {{ number_format($offer->delivered_order_count) }}
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-right text-sm font-medium text-gray-700">
                                {{ number_format($deliveryRate, 1) }}%
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-right text-sm font-medium text-gray-900">
                                ₦{{ number_format($offer->revenue ?? 0, 2) }}
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-right text-sm text-gray-700">
                                ₦{{ number_format($averageOfferOrder, 2) }}
                            </td>

                        </tr>

                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-10 text-center text-sm text-gray-500">
                                No offer data found for the selected filters.
                            </td>
                        </tr>
                    @endforelse

                </tbody>
            </table>
        </div>
    </div>

    {{-- Status Breakdown --}}
    <div class="rounded-xl border border-gray-200 bg-white shadow-sm">

        <div class="border-b border-gray-200 px-5 py-4">
            <h2 class="text-base font-semibold text-gray-900">
                Order Status Breakdown
            </h2>

            <p class="mt-1 text-sm text-gray-500">
                Orders grouped by their current status.
            </p>
        </div>

        <div class="divide-y divide-gray-100">

            @forelse ($statusBreakdown as $row)
                <div class="flex items-center justify-between px-5 py-4">

                    <span class="text-sm font-medium text-gray-700">
                        {{ str_replace('_', ' ', ucfirst($row->status)) }}
                    </span>

                    <span class="rounded-full bg-gray-100 px-3 py-1 text-sm font-semibold text-gray-700">
                        {{ number_format($row->total) }}
                    </span>

                </div>
            @empty
                <div class="px-5 py-8 text-center text-sm text-gray-500">
                    No status data found.
                </div>
            @endforelse

        </div>
    </div>

    {{-- Orders --}}
    <div class="rounded-xl border border-gray-200 bg-white shadow-sm">

        <div class="border-b border-gray-200 px-5 py-4">
            <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">

                <div>
                    <h2 class="text-base font-semibold text-gray-900">
                        Offer Orders
                    </h2>

                    <p class="text-sm text-gray-500">
                        Orders matching the selected filters.
                    </p>
                </div>

                <span class="text-sm text-gray-500">
                    {{ number_format($orders->total()) }} results
                </span>

            </div>
        </div>

        <div class="overflow-x-auto">

            <table class="min-w-full divide-y divide-gray-200">

                <thead class="bg-gray-50">
                    <tr>

                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Order
                        </th>

                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Customer
                        </th>

                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Offer
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Amount
                        </th>

                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Status
                        </th>

                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Date
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Action
                        </th>

                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-200 bg-white">

                    @forelse ($orders as $order)

                        @php
                            $statusValue = $order->status instanceof OrderStatus
                                ? $order->status->value
                                : $order->status;
                        @endphp

                        <tr class="hover:bg-gray-50">

                            <td class="whitespace-nowrap px-5 py-4">
                                <div class="font-medium text-gray-900">
                                    {{ $order->order_number }}
                                </div>
                            </td>

                            <td class="whitespace-nowrap px-5 py-4">
                                <div class="text-sm font-medium text-gray-900">
                                    {{ $order->customer?->name ?? '—' }}
                                </div>

                                <div class="text-xs text-gray-500">
                                    {{ $order->customer?->phone ?? '—' }}
                                </div>
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-sm text-gray-700">
                                {{ $order->offer?->name ?? '—' }}
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-right text-sm font-medium text-gray-900">
                                ₦{{ number_format($order->total_amount ?? 0, 2) }}
                            </td>

                            <td class="whitespace-nowrap px-5 py-4">

                                <span class="inline-flex rounded-full bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-700">
                                    {{ str_replace('_', ' ', ucfirst($statusValue)) }}
                                </span>

                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-sm text-gray-500">
                                {{ $order->created_at?->format('d M Y, h:i A') }}
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-right">

                                <a
                                    href="{{ route('orders.show', $order) }}"
                                    class="text-sm font-medium text-indigo-600 hover:text-indigo-800"
                                >
                                    View
                                </a>

                            </td>

                        </tr>

                    @empty

                        <tr>
                            <td colspan="7" class="px-5 py-10 text-center text-sm text-gray-500">
                                No orders found for the selected filters.
                            </td>
                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        @if ($orders->hasPages())
            <div class="border-t border-gray-200 px-5 py-4">
                {{ $orders->links() }}
            </div>
        @endif

    </div>

</div>