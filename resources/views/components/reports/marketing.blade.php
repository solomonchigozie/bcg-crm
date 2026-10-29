<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

new
#[Layout('components.layouts.app')]
class extends Component
{
    use WithPagination;

    public string $dateFrom = '';
    public string $dateTo = '';

    public string $source = '';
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

    public function updatedSource(): void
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

    /*
    |--------------------------------------------------------------------------
    | Attribution Helpers
    |--------------------------------------------------------------------------
    */

    private function sourceExpression(): string
    {
        return "COALESCE(NULLIF(utm_source, ''), NULLIF(source, ''), 'Direct / Unknown')";
    }

    private function baseQuery(): Builder
    {
        [$from, $to] = $this->dateRange();

        return Order::query()
            ->whereBetween('created_at', [$from, $to])
            ->when(
                $this->source !== '',
                function (Builder $query) {
                    $source = $this->source;

                    $query->where(function (Builder $query) use ($source) {
                        $query
                            ->where('utm_source', $source)
                            ->orWhere('source', $source);
                    });
                }
            )
            ->when(
                $this->status !== '',
                fn (Builder $query) =>
                    $query->where('status', $this->status)
            );
    }

    public function render()
    {
        [$from, $to] = $this->dateRange();

        $ordersQuery = $this->baseQuery();

        /*
        |--------------------------------------------------------------------------
        | Source List
        |--------------------------------------------------------------------------
        */

        $sources = Order::query()
            ->whereBetween('created_at', [$from, $to])
            ->where(function (Builder $query) {
                $query
                    ->whereNotNull('utm_source')
                    ->where('utm_source', '!=', '')
                    ->orWhere(function (Builder $query) {
                        $query
                            ->whereNotNull('source')
                            ->where('source', '!=', '');
                    });
            })
            ->selectRaw("
                COALESCE(
                    NULLIF(utm_source, ''),
                    NULLIF(source, ''),
                    'Direct / Unknown'
                ) as marketing_source
            ")
            ->distinct()
            ->orderBy('marketing_source')
            ->pluck('marketing_source');

        /*
        |--------------------------------------------------------------------------
        | Summary Metrics
        |--------------------------------------------------------------------------
        */

        $totalOrders = (clone $ordersQuery)->count();

        $deliveredOrders = (clone $ordersQuery)
            ->where('status', OrderStatus::DELIVERED->value)
            ->count();

        $deliveredRevenue = (clone $ordersQuery)
            ->where('status', OrderStatus::DELIVERED->value)
            ->sum('total_amount');

        $failedDeliveries = (clone $ordersQuery)
            ->where('status', OrderStatus::FAILED_DELIVERY->value)
            ->count();

        $returnedOrders = (clone $ordersQuery)
            ->where('status', OrderStatus::RETURNED->value)
            ->count();

        $cancelledOrders = (clone $ordersQuery)
            ->where('status', OrderStatus::CANCELLED->value)
            ->count();

        $averageOrderValue = $deliveredOrders > 0
            ? $deliveredRevenue / $deliveredOrders
            : 0;

        $deliveryRate = $totalOrders > 0
            ? ($deliveredOrders / $totalOrders) * 100
            : 0;

        /*
        |--------------------------------------------------------------------------
        | Attribution Coverage
        |--------------------------------------------------------------------------
        */

        $attributedOrders = (clone $ordersQuery)
            ->where(function (Builder $query) {
                $query
                    ->where(function (Builder $query) {
                        $query
                            ->whereNotNull('utm_source')
                            ->where('utm_source', '!=', '');
                    })
                    ->orWhere(function (Builder $query) {
                        $query
                            ->whereNotNull('source')
                            ->where('source', '!=', '');
                    })
                    ->orWhere(function (Builder $query) {
                        $query
                            ->whereNotNull('fbclid')
                            ->where('fbclid', '!=', '');
                    });
            })
            ->count();

        $attributionRate = $totalOrders > 0
            ? ($attributedOrders / $totalOrders) * 100
            : 0;

        /*
        |--------------------------------------------------------------------------
        | Source Performance
        |--------------------------------------------------------------------------
        */

        $sourcePerformance = (clone $ordersQuery)
            ->selectRaw("
                {$this->sourceExpression()} as marketing_source
            ")
            ->selectRaw('COUNT(*) as order_count')
            ->selectRaw(
                "SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as delivered_order_count",
                [OrderStatus::DELIVERED->value]
            )
            ->selectRaw(
                "SUM(CASE WHEN status = ? THEN total_amount ELSE 0 END) as revenue",
                [OrderStatus::DELIVERED->value]
            )
            ->selectRaw(
                "SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as failed_order_count",
                [OrderStatus::FAILED_DELIVERY->value]
            )
            ->selectRaw(
                "SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as returned_order_count",
                [OrderStatus::RETURNED->value]
            )
            ->groupByRaw($this->sourceExpression())
            ->orderByDesc('order_count')
            ->get();

        /*
        |--------------------------------------------------------------------------
        | UTM Medium Performance
        |--------------------------------------------------------------------------
        */

        $mediumPerformance = (clone $ordersQuery)
            ->selectRaw("
                COALESCE(NULLIF(utm_medium, ''), 'Not Set') as marketing_medium
            ")
            ->selectRaw('COUNT(*) as order_count')
            ->selectRaw(
                "SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as delivered_order_count",
                [OrderStatus::DELIVERED->value]
            )
            ->selectRaw(
                "SUM(CASE WHEN status = ? THEN total_amount ELSE 0 END) as revenue",
                [OrderStatus::DELIVERED->value]
            )
            ->groupByRaw("
                COALESCE(NULLIF(utm_medium, ''), 'Not Set')
            ")
            ->orderByDesc('order_count')
            ->get();

        /*
        |--------------------------------------------------------------------------
        | Campaign Performance
        |--------------------------------------------------------------------------
        */

        $campaignPerformance = (clone $ordersQuery)
            ->selectRaw("
                COALESCE(NULLIF(utm_campaign, ''), 'Not Set') as campaign
            ")
            ->selectRaw('COUNT(*) as order_count')
            ->selectRaw(
                "SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as delivered_order_count",
                [OrderStatus::DELIVERED->value]
            )
            ->selectRaw(
                "SUM(CASE WHEN status = ? THEN total_amount ELSE 0 END) as revenue",
                [OrderStatus::DELIVERED->value]
            )
            ->groupByRaw("
                COALESCE(NULLIF(utm_campaign, ''), 'Not Set')
            ")
            ->orderByDesc('order_count')
            ->get();

        /*
        |--------------------------------------------------------------------------
        | Landing Page Performance
        |--------------------------------------------------------------------------
        */

        $landingPagePerformance = (clone $ordersQuery)
            ->selectRaw("
                COALESCE(NULLIF(landing_page, ''), 'Not Set') as landing_page_name
            ")
            ->selectRaw('COUNT(*) as order_count')
            ->selectRaw(
                "SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as delivered_order_count",
                [OrderStatus::DELIVERED->value]
            )
            ->selectRaw(
                "SUM(CASE WHEN status = ? THEN total_amount ELSE 0 END) as revenue",
                [OrderStatus::DELIVERED->value]
            )
            ->groupByRaw("
                COALESCE(NULLIF(landing_page, ''), 'Not Set')
            ")
            ->orderByDesc('order_count')
            ->get();

        /*
        |--------------------------------------------------------------------------
        | Orders
        |--------------------------------------------------------------------------
        */

        $orders = (clone $ordersQuery)
            ->with([
                'customer:id,name,phone',
                'offer:id,name',
            ])
            ->latest()
            ->paginate($this->perPage);

        return $this->view([
            'sources' => $sources,

            'sourcePerformance' => $sourcePerformance,
            'mediumPerformance' => $mediumPerformance,
            'campaignPerformance' => $campaignPerformance,
            'landingPagePerformance' => $landingPagePerformance,

            'orders' => $orders,

            'totalOrders' => $totalOrders,
            'attributedOrders' => $attributedOrders,
            'attributionRate' => $attributionRate,
            'deliveredOrders' => $deliveredOrders,
            'deliveredRevenue' => $deliveredRevenue,
            'failedDeliveries' => $failedDeliveries,
            'returnedOrders' => $returnedOrders,
            'cancelledOrders' => $cancelledOrders,
            'averageOrderValue' => $averageOrderValue,
            'deliveryRate' => $deliveryRate,
        ]);
    }
};
?>

<div class="space-y-8">

    {{-- Header --}}
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">

        <div>
            <p class="text-sm font-medium text-secondary">
                Marketing attribution and campaign performance
            </p>

            <h1 class="mt-1 text-2xl font-extrabold tracking-tight text-accent sm:text-3xl">
                Marketing Report
            </h1>

            <p class="mt-2 text-sm text-muted">
                Track where orders come from and how each marketing source performs.
            </p>
        </div>

        <a
            href="{{ route('reports.index') }}"
            class="inline-flex items-center justify-center rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-semibold text-accent shadow-sm transition hover:bg-surface"
        >
            ← Back to Reports
        </a>

    </div>


    {{-- Filters --}}
    <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">

            {{-- From --}}
            <div>
                <label class="mb-1.5 block text-sm font-semibold text-accent">
                    From
                </label>

                <input
                    type="date"
                    wire:model.live="dateFrom"
                    class="h-11 w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20"
                >
            </div>


            {{-- To --}}
            <div>
                <label class="mb-1.5 block text-sm font-semibold text-accent">
                    To
                </label>

                <input
                    type="date"
                    wire:model.live="dateTo"
                    class="h-11 w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20"
                >
            </div>


            {{-- Source --}}
            <div>
                <label class="mb-1.5 block text-sm font-semibold text-accent">
                    Marketing Source
                </label>

                <select
                    wire:model.live="source"
                    class="h-11 w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20"
                >
                    <option value="">
                        All sources
                    </option>

                    @foreach ($sources as $marketingSource)
                        <option value="{{ $marketingSource }}">
                            {{ $marketingSource }}
                        </option>
                    @endforeach
                </select>
            </div>


            {{-- Status --}}
            <div>
                <label class="mb-1.5 block text-sm font-semibold text-accent">
                    Order Status
                </label>

                <select
                    wire:model.live="status"
                    class="h-11 w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20"
                >
                    <option value="">
                        All statuses
                    </option>

                    @foreach (OrderStatus::cases() as $orderStatus)
                        <option value="{{ $orderStatus->value }}">
                            {{ ucwords(str_replace('_', ' ', $orderStatus->value)) }}
                        </option>
                    @endforeach
                </select>
            </div>

        </div>

    </div>


    {{-- KPI Cards --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">

        {{-- Orders --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-sm font-medium text-muted">
                Orders
            </p>

            <p class="mt-2 text-3xl font-extrabold text-accent">
                {{ number_format($totalOrders) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                Orders in selected period
            </p>

        </div>


        {{-- Attributed --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-sm font-medium text-muted">
                Attributed Orders
            </p>

            <p class="mt-2 text-3xl font-extrabold text-secondary">
                {{ number_format($attributedOrders) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                Orders with attribution data
            </p>

        </div>


        {{-- Delivered --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-sm font-medium text-muted">
                Delivered
            </p>

            <p class="mt-2 text-3xl font-extrabold text-primary">
                {{ number_format($deliveredOrders) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                Successfully delivered
            </p>

        </div>


        {{-- Revenue --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-sm font-medium text-muted">
                Delivered Revenue
            </p>

            <p class="mt-2 text-2xl font-extrabold text-accent">
                ₦{{ number_format($deliveredRevenue, 2) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                Revenue from delivered orders
            </p>

        </div>


        {{-- Delivery Rate --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-sm font-medium text-muted">
                Delivery Rate
            </p>

            <p class="mt-2 text-3xl font-extrabold text-accent">
                {{ number_format($deliveryRate, 1) }}%
            </p>

            <p class="mt-1 text-xs text-muted">
                Delivered ÷ total orders
            </p>

        </div>

    </div>


    {{-- Attribution Summary --}}
    <div class="rounded-2xl border border-border bg-white p-6 shadow-sm">

        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">

            <div>
                <h3 class="font-bold text-accent">
                    Attribution Summary
                </h3>

                <p class="mt-1 text-sm text-muted">
                    Coverage of marketing attribution across orders.
                </p>
            </div>

            <div class="grid grid-cols-4 gap-5">

                <div class="text-right">
                    <p class="text-xs font-medium text-muted">
                        Attribution
                    </p>

                    <p class="mt-1 text-lg font-extrabold text-secondary">
                        {{ number_format($attributionRate, 1) }}%
                    </p>
                </div>

                <div class="text-right">
                    <p class="text-xs font-medium text-muted">
                        Failed
                    </p>

                    <p class="mt-1 text-lg font-extrabold text-primary">
                        {{ number_format($failedDeliveries) }}
                    </p>
                </div>

                <div class="text-right">
                    <p class="text-xs font-medium text-muted">
                        Returned
                    </p>

                    <p class="mt-1 text-lg font-extrabold text-primary">
                        {{ number_format($returnedOrders) }}
                    </p>
                </div>

                <div class="text-right">
                    <p class="text-xs font-medium text-muted">
                        Cancelled
                    </p>

                    <p class="mt-1 text-lg font-extrabold text-accent">
                        {{ number_format($cancelledOrders) }}
                    </p>
                </div>

            </div>

        </div>

    </div>


    {{-- Source Performance --}}
    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

        <div class="border-b border-border px-6 py-5">

            <h3 class="font-bold text-accent">
                Source Performance
            </h3>

            <p class="mt-1 text-sm text-muted">
                Order and revenue performance by marketing source.
            </p>

        </div>


        @if ($sourcePerformance->isEmpty())

            <div class="px-6 py-12 text-center">

                <p class="text-sm font-medium text-accent">
                    No source data found.
                </p>

                <p class="mt-1 text-sm text-muted">
                    Try adjusting your date or source filters.
                </p>

            </div>

        @else

            <div class="overflow-x-auto">

                <table class="min-w-full divide-y divide-border">

                    <thead class="bg-surface">

                        <tr>

                            <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                                Source
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Orders
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Delivered
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Delivery Rate
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Failed
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Returned
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Revenue
                            </th>

                        </tr>

                    </thead>


                    <tbody class="divide-y divide-border">

                        @foreach ($sourcePerformance as $row)

                            @php
                                $orderCount = (int) ($row->order_count ?? 0);
                                $deliveredCount = (int) ($row->delivered_order_count ?? 0);

                                $sourceDeliveryRate = $orderCount > 0
                                    ? ($deliveredCount / $orderCount) * 100
                                    : 0;
                            @endphp

                            <tr class="transition hover:bg-surface">

                                <td class="px-6 py-4">

                                    <p class="text-sm font-bold text-accent">
                                        {{ $row->marketing_source }}
                                    </p>

                                </td>

                                <td class="px-6 py-4 text-right text-sm font-bold text-accent">
                                    {{ number_format($orderCount) }}
                                </td>

                                <td class="px-6 py-4 text-right text-sm font-bold text-secondary">
                                    {{ number_format($deliveredCount) }}
                                </td>

                                <td class="px-6 py-4 text-right text-sm font-bold text-accent">
                                    {{ number_format($sourceDeliveryRate, 1) }}%
                                </td>

                                <td class="px-6 py-4 text-right text-sm font-bold text-primary">
                                    {{ number_format($row->failed_order_count ?? 0) }}
                                </td>

                                <td class="px-6 py-4 text-right text-sm font-bold text-primary">
                                    {{ number_format($row->returned_order_count ?? 0) }}
                                </td>

                                <td class="px-6 py-4 text-right text-sm font-bold text-accent">
                                    ₦{{ number_format($row->revenue ?? 0, 2) }}
                                </td>

                            </tr>

                        @endforeach

                    </tbody>

                </table>

            </div>

        @endif

    </div>


    {{-- Medium & Campaign --}}
    <div class="grid gap-6 lg:grid-cols-2">

        {{-- Medium --}}
        <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

            <div class="border-b border-border px-6 py-5">

                <h3 class="font-bold text-accent">
                    UTM Medium Performance
                </h3>

                <p class="mt-1 text-sm text-muted">
                    Orders and revenue by UTM medium.
                </p>

            </div>


            <div class="overflow-x-auto">

                <table class="min-w-full divide-y divide-border">

                    <thead class="bg-surface">

                        <tr>

                            <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                                Medium
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Orders
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Delivered
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Revenue
                            </th>

                        </tr>

                    </thead>

                    <tbody class="divide-y divide-border">

                        @forelse ($mediumPerformance as $row)

                            <tr class="transition hover:bg-surface">

                                <td class="px-6 py-4 text-sm font-semibold text-accent">
                                    {{ $row->marketing_medium }}
                                </td>

                                <td class="px-6 py-4 text-right text-sm font-bold text-accent">
                                    {{ number_format($row->order_count) }}
                                </td>

                                <td class="px-6 py-4 text-right text-sm font-bold text-secondary">
                                    {{ number_format($row->delivered_order_count) }}
                                </td>

                                <td class="px-6 py-4 text-right text-sm font-bold text-accent">
                                    ₦{{ number_format($row->revenue ?? 0, 2) }}
                                </td>

                            </tr>

                        @empty

                            <tr>
                                <td colspan="4" class="px-6 py-10 text-center text-sm text-muted">
                                    No medium data found.
                                </td>
                            </tr>

                        @endforelse

                    </tbody>

                </table>

            </div>

        </div>


        {{-- Campaign --}}
        <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

            <div class="border-b border-border px-6 py-5">

                <h3 class="font-bold text-accent">
                    Campaign Performance
                </h3>

                <p class="mt-1 text-sm text-muted">
                    Orders and revenue by campaign.
                </p>

            </div>


            <div class="overflow-x-auto">

                <table class="min-w-full divide-y divide-border">

                    <thead class="bg-surface">

                        <tr>

                            <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                                Campaign
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Orders
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Delivered
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Revenue
                            </th>

                        </tr>

                    </thead>

                    <tbody class="divide-y divide-border">

                        @forelse ($campaignPerformance as $row)

                            <tr class="transition hover:bg-surface">

                                <td class="px-6 py-4 text-sm font-semibold text-accent">
                                    {{ $row->campaign }}
                                </td>

                                <td class="px-6 py-4 text-right text-sm font-bold text-accent">
                                    {{ number_format($row->order_count) }}
                                </td>

                                <td class="px-6 py-4 text-right text-sm font-bold text-secondary">
                                    {{ number_format($row->delivered_order_count) }}
                                </td>

                                <td class="px-6 py-4 text-right text-sm font-bold text-accent">
                                    ₦{{ number_format($row->revenue ?? 0, 2) }}
                                </td>

                            </tr>

                        @empty

                            <tr>
                                <td colspan="4" class="px-6 py-10 text-center text-sm text-muted">
                                    No campaign data found.
                                </td>
                            </tr>

                        @endforelse

                    </tbody>

                </table>

            </div>

        </div>

    </div>


    {{-- Landing Pages --}}
    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

        <div class="border-b border-border px-6 py-5">

            <h3 class="font-bold text-accent">
                Landing Page Performance
            </h3>

            <p class="mt-1 text-sm text-muted">
                Orders and revenue by landing page.
            </p>

        </div>


        <div class="overflow-x-auto">

            <table class="min-w-full divide-y divide-border">

                <thead class="bg-surface">

                    <tr>

                        <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                            Landing Page
                        </th>

                        <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                            Orders
                        </th>

                        <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                            Delivered
                        </th>

                        <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                            Delivery Rate
                        </th>

                        <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                            Revenue
                        </th>

                    </tr>

                </thead>


                <tbody class="divide-y divide-border">

                    @forelse ($landingPagePerformance as $row)

                        @php
                            $orderCount = (int) ($row->order_count ?? 0);
                            $deliveredCount = (int) ($row->delivered_order_count ?? 0);

                            $landingDeliveryRate = $orderCount > 0
                                ? ($deliveredCount / $orderCount) * 100
                                : 0;
                        @endphp

                        <tr class="transition hover:bg-surface">

                            <td class="px-6 py-4 text-sm font-semibold text-accent">
                                {{ $row->landing_page_name }}
                            </td>

                            <td class="px-6 py-4 text-right text-sm font-bold text-accent">
                                {{ number_format($orderCount) }}
                            </td>

                            <td class="px-6 py-4 text-right text-sm font-bold text-secondary">
                                {{ number_format($deliveredCount) }}
                            </td>

                            <td class="px-6 py-4 text-right text-sm font-bold text-accent">
                                {{ number_format($landingDeliveryRate, 1) }}%
                            </td>

                            <td class="px-6 py-4 text-right text-sm font-bold text-accent">
                                ₦{{ number_format($row->revenue ?? 0, 2) }}
                            </td>

                        </tr>

                    @empty

                        <tr>
                            <td colspan="5" class="px-6 py-10 text-center text-sm text-muted">
                                No landing page data found.
                            </td>
                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

    </div>


    {{-- Orders --}}
    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

        <div class="border-b border-border px-6 py-5">

            <div class="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">

                <div>

                    <h3 class="font-bold text-accent">
                        Attributed Orders
                    </h3>

                    <p class="mt-1 text-sm text-muted">
                        Orders matching the selected marketing filters.
                    </p>

                </div>

                <span class="text-sm text-muted">
                    {{ number_format($orders->total()) }} results
                </span>

            </div>

        </div>


        @if ($orders->isEmpty())

            <div class="px-6 py-12 text-center">

                <p class="text-sm font-medium text-accent">
                    No marketing orders found.
                </p>

                <p class="mt-1 text-sm text-muted">
                    Try adjusting your filters.
                </p>

            </div>

        @else

            <div class="overflow-x-auto">

                <table class="min-w-full divide-y divide-border">

                    <thead class="bg-surface">

                        <tr>

                            <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                                Order
                            </th>

                            <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                                Customer
                            </th>

                            <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                                Source
                            </th>

                            <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                                Campaign
                            </th>

                            <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                                Status
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Amount
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Date
                            </th>

                        </tr>

                    </thead>


                    <tbody class="divide-y divide-border">

                        @foreach ($orders as $order)

                            @php
                                $statusClasses = match ($order->status) {
                                    'delivered' => 'bg-green-50 text-green-700',
                                    'failed_delivery' => 'bg-red-50 text-red-700',
                                    'returned' => 'bg-orange-50 text-orange-700',
                                    'cancelled' => 'bg-gray-100 text-gray-700',
                                    'out_for_delivery' => 'bg-blue-50 text-blue-700',
                                    'confirmed' => 'bg-primary-light text-primary',
                                    'processing' => 'bg-primary-light text-primary',
                                    'assigned' => 'bg-primary-light text-primary',
                                    'pending_confirmation' => 'bg-yellow-50 text-yellow-700',
                                    default => 'bg-primary-light text-primary',
                                };
                            @endphp

                            <tr class="transition hover:bg-surface">

                                <td class="whitespace-nowrap px-6 py-4">

                                    <a
                                        href="{{ route('orders.show', $order) }}"
                                        class="text-sm font-bold text-primary hover:underline"
                                    >
                                        {{ $order->order_number }}
                                    </a>

                                </td>


                                <td class="px-6 py-4">

                                    <p class="text-sm font-semibold text-accent">
                                        {{ $order->customer?->name ?? '—' }}
                                    </p>

                                    <p class="text-xs text-muted">
                                        {{ $order->customer?->phone ?? '—' }}
                                    </p>

                                </td>


                                <td class="px-6 py-4">

                                    <p class="text-sm font-semibold text-accent">
                                        {{ $order->utm_source ?: ($order->source ?: 'Direct / Unknown') }}
                                    </p>

                                    @if ($order->utm_medium)
                                        <p class="mt-1 text-xs text-muted">
                                            {{ $order->utm_medium }}
                                        </p>
                                    @endif

                                </td>


                                <td class="px-6 py-4">

                                    <p class="max-w-xs truncate text-sm font-semibold text-accent">
                                        {{ $order->utm_campaign ?: '—' }}
                                    </p>

                                </td>


                                <td class="whitespace-nowrap px-6 py-4">

                                    <span
                                        class="inline-flex rounded-full px-2.5 py-1 text-xs font-bold capitalize {{ $statusClasses }}"
                                    >
                                        {{ str_replace('_', ' ', $order->status) }}
                                    </span>

                                </td>


                                <td class="whitespace-nowrap px-6 py-4 text-right text-sm font-bold text-accent">
                                    ₦{{ number_format($order->total_amount, 2) }}
                                </td>


                                <td class="whitespace-nowrap px-6 py-4 text-right text-sm text-muted">
                                    {{ $order->created_at->format('M j, Y H:i') }}
                                </td>

                            </tr>

                        @endforeach

                    </tbody>

                </table>

            </div>


            <div class="border-t border-border px-6 py-4">
                {{ $orders->links() }}
            </div>

        @endif

    </div>

</div>