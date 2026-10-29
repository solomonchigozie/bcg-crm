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

        public function updatedStatus(): void
        {
            $this->resetPage();
        }

        public function updatedPerPage(): void
        {
            $this->resetPage();
        }

        private function baseQuery(): Builder
        {
            $from = Carbon::parse($this->dateFrom)->startOfDay();
            $to = Carbon::parse($this->dateTo)->endOfDay();

            return Order::query()
                ->whereBetween('created_at', [$from, $to]);
        }

        public function render()
        {
            $query = $this->baseQuery();

            /*
        |--------------------------------------------------------------------------
        | Summary
        |--------------------------------------------------------------------------
        */

            $totalOrders = (clone $query)->count();

            $deliveredOrders = (clone $query)
                ->where('status', OrderStatus::DELIVERED->value)
                ->count();

            $deliveredRevenue = (clone $query)
                ->where('status', OrderStatus::DELIVERED->value)
                ->sum('total_amount');

            $failedDeliveries = (clone $query)
                ->where('status', OrderStatus::FAILED_DELIVERY->value)
                ->count();

            $returnedOrders = (clone $query)
                ->where('status', OrderStatus::RETURNED->value)
                ->count();

            $cancelledOrders = (clone $query)
                ->where('status', OrderStatus::CANCELLED->value)
                ->count();

            $confirmedOrders = (clone $query)
                ->whereIn('status', [
                    OrderStatus::CONFIRMED->value,
                    OrderStatus::PROCESSING->value,
                    OrderStatus::ASSIGNED->value,
                    OrderStatus::OUT_FOR_DELIVERY->value,
                    OrderStatus::DELIVERED->value,
                ])
                ->count();

            $awaitingConfirmation = (clone $query)
                ->where('status', OrderStatus::PENDING_CONFIRMATION->value)
                ->count();

            $averageOrderValue = $deliveredOrders > 0
                ? $deliveredRevenue / $deliveredOrders
                : 0;

            $confirmationRate = $totalOrders > 0
                ? ($confirmedOrders / $totalOrders) * 100
                : 0;

            $deliveryAttempts = $deliveredOrders + $failedDeliveries;

            $deliverySuccessRate = $deliveryAttempts > 0
                ? ($deliveredOrders / $deliveryAttempts) * 100
                : 0;


            /*
        |--------------------------------------------------------------------------
        | Daily Sales
        |--------------------------------------------------------------------------
        */

            $dailyOrders = (clone $query)
                ->selectRaw('DATE(created_at) as report_date')
                ->selectRaw('COUNT(*) as orders_count')
                ->selectRaw(
                    'SUM(
                    CASE
                        WHEN status = ? THEN total_amount
                        ELSE 0
                    END
                ) as revenue',
                    [OrderStatus::DELIVERED->value]
                )
                ->groupByRaw('DATE(created_at)')
                ->orderBy('report_date')
                ->get();


            /*
        |--------------------------------------------------------------------------
        | Status Breakdown
        |--------------------------------------------------------------------------
        */

            $statusBreakdown = (clone $query)
                ->selectRaw('status, COUNT(*) as total')
                ->groupBy('status')
                ->orderByDesc('total')
                ->get();


            /*
        |--------------------------------------------------------------------------
        | Orders Table
        |--------------------------------------------------------------------------
        */

            $orders = (clone $query)
                ->with([
                    'customer:id,name,phone',
                    'offer:id,name',
                ])
                ->when(
                    $this->status !== '',
                    function (Builder $builder) {
                        $builder->where('status', $this->status);
                    }
                )
                ->latest()
                ->paginate($this->perPage);


            return $this->view([
                'totalOrders' => $totalOrders,
                'deliveredOrders' => $deliveredOrders,
                'deliveredRevenue' => $deliveredRevenue,
                'failedDeliveries' => $failedDeliveries,
                'returnedOrders' => $returnedOrders,
                'cancelledOrders' => $cancelledOrders,
                'confirmedOrders' => $confirmedOrders,
                'awaitingConfirmation' => $awaitingConfirmation,
                'averageOrderValue' => $averageOrderValue,
                'confirmationRate' => $confirmationRate,
                'deliverySuccessRate' => $deliverySuccessRate,
                'dailyOrders' => $dailyOrders,
                'statusBreakdown' => $statusBreakdown,
                'orders' => $orders,
            ]);
        }
    };
?>

<div class="space-y-8">

    {{-- Header --}}
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">

        <div>
            <p class="text-sm font-medium text-secondary">
                Sales performance and order activity
            </p>

            <h1 class="mt-1 text-2xl font-extrabold tracking-tight text-accent sm:text-3xl">
                Sales Report
            </h1>

            <p class="mt-2 text-sm text-muted">
                Analyse orders, delivered revenue and sales performance
                for the selected period.
            </p>
        </div>

        <a
            href="{{ route('reports.index') }}"
            class="inline-flex items-center justify-center rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-semibold text-accent shadow-sm transition hover:bg-surface">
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
                    class="h-11 w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20">
            </div>


            {{-- To --}}
            <div>
                <label class="mb-1.5 block text-sm font-semibold text-accent">
                    To
                </label>

                <input
                    type="date"
                    wire:model.live="dateTo"
                    class="h-11 w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20">
            </div>


            {{-- Status --}}
            <div>
                <label class="mb-1.5 block text-sm font-semibold text-accent">
                    Order Status
                </label>

                <select
                    wire:model.live="status"
                    class="h-11 w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20">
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


            {{-- Per Page --}}
            <div>
                <label class="mb-1.5 block text-sm font-semibold text-accent">
                    Per Page
                </label>

                <select
                    wire:model.live="perPage"
                    class="h-11 w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20">
                    <option value="15">15</option>
                    <option value="25">25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
            </div>

        </div>

    </div>


    {{-- Main KPIs --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">

        {{-- Total Orders --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">
                Total Orders
            </p>

            <p class="mt-2 text-3xl font-extrabold text-accent">
                {{ number_format($totalOrders) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                Orders created in period
            </p>
        </div>


        {{-- Revenue --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">
                Delivered Revenue
            </p>

            <p class="mt-2 text-3xl font-extrabold text-secondary">
                ₦{{ number_format($deliveredRevenue, 2) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                From delivered orders
            </p>
        </div>


        {{-- AOV --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">
                Average Order Value
            </p>

            <p class="mt-2 text-3xl font-extrabold text-primary">
                ₦{{ number_format($averageOrderValue, 2) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                Delivered orders
            </p>
        </div>


        {{-- Delivered --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">
                Delivered Orders
            </p>

            <p class="mt-2 text-3xl font-extrabold text-accent">
                {{ number_format($deliveredOrders) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                Successfully delivered
            </p>
        </div>

    </div>


    {{-- Operational Metrics --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">

        {{-- Confirmation --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">
                Confirmed Orders
            </p>

            <p class="mt-2 text-2xl font-extrabold text-accent">
                {{ number_format($confirmedOrders) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                Confirmation rate:
                {{ number_format($confirmationRate, 1) }}%
            </p>
        </div>


        {{-- Pending --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">
                Awaiting Confirmation
            </p>

            <p class="mt-2 text-2xl font-extrabold text-primary">
                {{ number_format($awaitingConfirmation) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                Currently pending
            </p>
        </div>


        {{-- Failed --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">
                Failed Deliveries
            </p>

            <p class="mt-2 text-2xl font-extrabold text-red-600">
                {{ number_format($failedDeliveries) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                Delivery success:
                {{ number_format($deliverySuccessRate, 1) }}%
            </p>
        </div>


        {{-- Returns --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-sm font-medium text-muted">
                Returns & Cancellations
            </p>

            <div class="mt-2 flex items-baseline gap-5">

                <div>
                    <p class="text-2xl font-extrabold text-orange-600">
                        {{ number_format($returnedOrders) }}
                    </p>

                    <p class="text-xs text-muted">
                        Returned
                    </p>
                </div>

                <div>
                    <p class="text-2xl font-extrabold text-accent">
                        {{ number_format($cancelledOrders) }}
                    </p>

                    <p class="text-xs text-muted">
                        Cancelled
                    </p>
                </div>

            </div>

        </div>

    </div>


    {{-- Daily Sales --}}
    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

        <div class="border-b border-border px-6 py-5">

            <h3 class="font-bold text-accent">
                Daily Sales Activity
            </h3>

            <p class="mt-1 text-sm text-muted">
                Orders created and delivered revenue by day.
            </p>

        </div>


        @if ($dailyOrders->isEmpty())

        <div class="px-6 py-12 text-center">
            <p class="text-sm font-medium text-accent">
                No sales data for this period.
            </p>

            <p class="mt-1 text-sm text-muted">
                Try selecting a different date range.
            </p>
        </div>

        @else

        <div class="overflow-x-auto">

            <table class="min-w-full divide-y divide-border">

                <thead class="bg-surface">
                    <tr>

                        <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                            Date
                        </th>

                        <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                            Orders
                        </th>

                        <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                            Delivered Revenue
                        </th>

                    </tr>
                </thead>


                <tbody class="divide-y divide-border">

                    @foreach ($dailyOrders as $day)

                    <tr class="transition hover:bg-surface">

                        <td class="whitespace-nowrap px-6 py-4 text-sm font-semibold text-accent">
                            {{ Carbon::parse($day->report_date)->format('D, M j, Y') }}
                        </td>

                        <td class="whitespace-nowrap px-6 py-4 text-right text-sm text-accent">
                            {{ number_format($day->orders_count) }}
                        </td>

                        <td class="whitespace-nowrap px-6 py-4 text-right text-sm font-bold text-secondary">
                            ₦{{ number_format($day->revenue, 2) }}
                        </td>

                    </tr>

                    @endforeach

                </tbody>

            </table>

        </div>

        @endif

    </div>


    {{-- Status Breakdown --}}
    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

        <div class="border-b border-border px-6 py-5">

            <h3 class="font-bold text-accent">
                Order Status Breakdown
            </h3>

            <p class="mt-1 text-sm text-muted">
                Current status of orders created during the selected period.
            </p>

        </div>


        @if ($statusBreakdown->isEmpty())

        <div class="px-6 py-10 text-center text-sm text-muted">
            No orders found for this period.
        </div>

        @else

        <div class="grid gap-4 p-6 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">

            @foreach ($statusBreakdown as $item)

            @php
            $statusClasses = match ($item->status) {
            'delivered' => 'bg-green-50 text-green-700',
            'failed_delivery' => 'bg-red-50 text-red-700',
            'returned' => 'bg-orange-50 text-orange-700',
            'cancelled' => 'bg-gray-100 text-gray-700',
            'pending_confirmation' => 'bg-yellow-50 text-yellow-700',
            'confirmed' => 'bg-blue-50 text-blue-700',
            default => 'bg-primary-light text-primary',
            };
            @endphp

            <div class="rounded-xl border border-border p-4">

                <div class="flex items-center justify-between gap-3">

                    <span
                        class="inline-flex rounded-full px-2.5 py-1 text-xs font-bold capitalize {{ $statusClasses }}">
                        {{ str_replace('_', ' ', $item->status) }}
                    </span>

                    <span class="text-xl font-extrabold text-accent">
                        {{ number_format($item->total) }}
                    </span>

                </div>

            </div>

            @endforeach

        </div>

        @endif

    </div>


    {{-- Orders --}}
    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

        <div class="flex flex-col justify-between gap-3 border-b border-border px-6 py-5 sm:flex-row sm:items-center">

            <div>
                <h3 class="font-bold text-accent">
                    Orders
                </h3>

                <p class="mt-1 text-sm text-muted">
                    Orders created during the selected period.
                </p>
            </div>

            <a
                href="{{ route('orders.index') }}"
                class="text-sm font-semibold text-primary hover:underline">
                View all orders →
            </a>

        </div>


        @if ($orders->isEmpty())

        <div class="px-6 py-12 text-center">

            <p class="text-sm font-medium text-accent">
                No orders found.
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
                            Offer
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

                        <th class="px-6 py-3"></th>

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
                    'pending_confirmation' => 'bg-yellow-50 text-yellow-700',
                    'confirmed' => 'bg-blue-50 text-blue-700',
                    default => 'bg-primary-light text-primary',
                    };
                    @endphp

                    <tr class="transition hover:bg-surface">

                        <td class="whitespace-nowrap px-6 py-4">

                            <a
                                href="{{ route('orders.show', $order) }}"
                                class="text-sm font-bold text-primary hover:underline">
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

                            <span class="text-sm text-accent">
                                {{ $order->offer?->name ?? $order->offer_name ?? '—' }}
                            </span>

                        </td>


                        <td class="whitespace-nowrap px-6 py-4">

                            <span
                                class="inline-flex rounded-full px-2.5 py-1 text-xs font-bold capitalize {{ $statusClasses }}">
                                {{ str_replace('_', ' ', $order->status) }}
                            </span>

                        </td>


                        <td class="whitespace-nowrap px-6 py-4 text-right text-sm font-bold text-accent">
                            ₦{{ number_format($order->total_amount, 2) }}
                        </td>


                        <td class="whitespace-nowrap px-6 py-4 text-right text-sm text-muted">
                            {{ $order->created_at->format('M j, Y H:i') }}
                        </td>


                        <td class="whitespace-nowrap px-6 py-4 text-right">

                            <a
                                href="{{ route('orders.show', $order) }}"
                                class="text-sm font-semibold text-primary hover:underline">
                                View
                            </a>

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