<?php

use App\Enums\OrderStatus;
use App\Models\Customer;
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

    public string $customerId = '';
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

    public function updatedCustomerId(): void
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
                $this->customerId !== '',
                fn (Builder $query) =>
                    $query->where('customer_id', $this->customerId)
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

        $ordersQuery = $this->baseOrderQuery();

        /*
        |--------------------------------------------------------------------------
        | Customer List
        |--------------------------------------------------------------------------
        */

        $customers = Customer::query()
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'phone',
            ]);

        /*
        |--------------------------------------------------------------------------
        | Summary Metrics
        |--------------------------------------------------------------------------
        */

        $totalOrders = (clone $ordersQuery)->count();

        $customersWithOrders = (clone $ordersQuery)
            ->whereNotNull('customer_id')
            ->distinct('customer_id')
            ->count('customer_id');

        $newCustomers = Customer::query()
            ->whereBetween('created_at', [$from, $to])
            ->when(
                $this->customerId !== '',
                fn (Builder $query) =>
                    $query->where('id', $this->customerId)
            )
            ->count();

        $deliveredOrders = (clone $ordersQuery)
            ->where('status', OrderStatus::DELIVERED->value)
            ->count();

        $deliveredRevenue = (clone $ordersQuery)
            ->where('status', OrderStatus::DELIVERED->value)
            ->sum('total_amount');

        $averageOrderValue = $totalOrders > 0
            ? $deliveredRevenue / $totalOrders
            : 0;

        $failedDeliveries = (clone $ordersQuery)
            ->where('status', OrderStatus::FAILED_DELIVERY->value)
            ->count();

        $returnedOrders = (clone $ordersQuery)
            ->where('status', OrderStatus::RETURNED->value)
            ->count();

        /*
        |--------------------------------------------------------------------------
        | Customer Performance
        |--------------------------------------------------------------------------
        */

        $customerPerformance = Customer::query()
            ->when(
                $this->customerId !== '',
                fn (Builder $query) =>
                    $query->where('id', $this->customerId)
            )
            ->withCount([
                'orders as order_count' => function (Builder $query) use ($from, $to) {
                    $query->whereBetween('created_at', [$from, $to])
                        ->when(
                            $this->status !== '',
                            fn (Builder $query) =>
                                $query->where('status', $this->status)
                        );
                },
            ])
            ->withCount([
                'orders as delivered_order_count' => function (Builder $query) use ($from, $to) {
                    $query->whereBetween('created_at', [$from, $to])
                        ->where('status', OrderStatus::DELIVERED->value);
                },
            ])
            ->withCount([
                'orders as failed_order_count' => function (Builder $query) use ($from, $to) {
                    $query->whereBetween('created_at', [$from, $to])
                        ->where('status', OrderStatus::FAILED_DELIVERY->value);
                },
            ])
            ->withSum([
                'orders as revenue' => function (Builder $query) use ($from, $to) {
                    $query->whereBetween('created_at', [$from, $to])
                        ->where('status', OrderStatus::DELIVERED->value);
                },
            ], 'total_amount')
            ->withSum([
                'orders as order_value' => function (Builder $query) use ($from, $to) {
                    $query->whereBetween('created_at', [$from, $to])
                        ->when(
                            $this->status !== '',
                            fn (Builder $query) =>
                                $query->where('status', $this->status)
                        );
                },
            ], 'total_amount')
            ->having('order_count', '>', 0)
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
        | Customer Orders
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
            'customers' => $customers,
            'customerPerformance' => $customerPerformance,
            'statusBreakdown' => $statusBreakdown,
            'orders' => $orders,

            'totalOrders' => $totalOrders,
            'customersWithOrders' => $customersWithOrders,
            'newCustomers' => $newCustomers,
            'deliveredOrders' => $deliveredOrders,
            'deliveredRevenue' => $deliveredRevenue,
            'averageOrderValue' => $averageOrderValue,
            'failedDeliveries' => $failedDeliveries,
            'returnedOrders' => $returnedOrders,
        ]);
    }
};
?>

<div class="space-y-8">

    {{-- Header --}}
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">

        <div>
            <p class="text-sm font-medium text-secondary">
                Customer sales and order performance
            </p>

            <h1 class="mt-1 text-2xl font-extrabold tracking-tight text-accent sm:text-3xl">
                Customer Report
            </h1>

            <p class="mt-2 text-sm text-muted">
                Track customer orders, delivery performance and revenue.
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

            {{-- Customer --}}
            <div>
                <label class="mb-1.5 block text-sm font-semibold text-accent">
                    Customer
                </label>

                <select
                    wire:model.live="customerId"
                    class="h-11 w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20"
                >
                    <option value="">
                        All customers
                    </option>

                    @foreach ($customers as $customer)
                        <option value="{{ $customer->id }}">
                            {{ $customer->name }}
                            @if ($customer->phone)
                                — {{ $customer->phone }}
                            @endif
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

        {{-- Customers --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-sm font-medium text-muted">
                Customers
            </p>

            <p class="mt-2 text-3xl font-extrabold text-accent">
                {{ number_format($customersWithOrders) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                Customers with orders
            </p>

        </div>


        {{-- New Customers --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-sm font-medium text-muted">
                New Customers
            </p>

            <p class="mt-2 text-3xl font-extrabold text-secondary">
                {{ number_format($newCustomers) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                Registered during period
            </p>

        </div>


        {{-- Orders --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-sm font-medium text-muted">
                Orders
            </p>

            <p class="mt-2 text-3xl font-extrabold text-accent">
                {{ number_format($totalOrders) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                Orders from selected customers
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

    </div>


    {{-- Delivery Summary --}}
    <div class="rounded-2xl border border-border bg-white p-6 shadow-sm">

        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">

            <div>
                <h3 class="font-bold text-accent">
                    Customer Delivery Summary
                </h3>

                <p class="mt-1 text-sm text-muted">
                    Delivery outcomes for the selected period.
                </p>
            </div>

            <div class="grid grid-cols-3 gap-6">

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
                        Avg. Order
                    </p>

                    <p class="mt-1 text-lg font-extrabold text-accent">
                        ₦{{ number_format($averageOrderValue, 2) }}
                    </p>
                </div>

            </div>

        </div>

    </div>


    {{-- Customer Performance --}}
    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

        <div class="border-b border-border px-6 py-5">

            <h3 class="font-bold text-accent">
                Customer Performance
            </h3>

            <p class="mt-1 text-sm text-muted">
                Customer-level order and delivery performance for the selected period.
            </p>

        </div>


        @if ($customerPerformance->isEmpty())

            <div class="px-6 py-12 text-center">

                <p class="text-sm font-medium text-accent">
                    No customer data found.
                </p>

                <p class="mt-1 text-sm text-muted">
                    Try adjusting your date or customer filters.
                </p>

            </div>

        @else

            <div class="overflow-x-auto">

                <table class="min-w-full divide-y divide-border">

                    <thead class="bg-surface">

                        <tr>

                            <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                                Customer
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
                                Revenue
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Avg. Order
                            </th>

                        </tr>

                    </thead>


                    <tbody class="divide-y divide-border">

                        @foreach ($customerPerformance as $customer)

                            @php
                                $orderCount = (int) ($customer->order_count ?? 0);
                                $deliveredCount = (int) ($customer->delivered_order_count ?? 0);
                                $failedCount = (int) ($customer->failed_order_count ?? 0);

                                $deliveryRate = $orderCount > 0
                                    ? ($deliveredCount / $orderCount) * 100
                                    : 0;

                                $averageCustomerOrder = $orderCount > 0
                                    ? (($customer->order_value ?? 0) / $orderCount)
                                    : 0;
                            @endphp

                            <tr class="transition hover:bg-surface">

                                <td class="px-6 py-4">

                                    <a
                                        href="{{ route('customers.show', $customer) }}"
                                        class="text-sm font-bold text-primary hover:underline"
                                    >
                                        {{ $customer->name }}
                                    </a>

                                    <p class="mt-1 text-xs text-muted">
                                        {{ $customer->phone ?: '—' }}
                                    </p>

                                </td>


                                <td class="px-6 py-4 text-right text-sm font-bold text-accent">
                                    {{ number_format($orderCount) }}
                                </td>


                                <td class="px-6 py-4 text-right text-sm font-bold text-secondary">
                                    {{ number_format($deliveredCount) }}
                                </td>


                                <td class="px-6 py-4 text-right text-sm font-bold text-accent">
                                    {{ number_format($deliveryRate, 1) }}%
                                </td>


                                <td class="px-6 py-4 text-right text-sm font-bold text-primary">
                                    {{ number_format($failedCount) }}
                                </td>


                                <td class="px-6 py-4 text-right text-sm font-bold text-accent">
                                    ₦{{ number_format($customer->revenue ?? 0, 2) }}
                                </td>


                                <td class="px-6 py-4 text-right text-sm font-bold text-accent">
                                    ₦{{ number_format($averageCustomerOrder, 2) }}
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
                Customer Order Status
            </h3>

            <p class="mt-1 text-sm text-muted">
                Orders grouped by their current status.
            </p>

        </div>


        @if ($statusBreakdown->isEmpty())

            <div class="px-6 py-10 text-center text-sm text-muted">
                No status data found.
            </div>

        @else

            <div class="grid gap-3 p-5 sm:grid-cols-2 lg:grid-cols-3">

                @foreach ($statusBreakdown as $row)

                    <div class="flex items-center justify-between rounded-xl border border-border bg-surface px-4 py-3">

                        <span class="text-sm font-semibold capitalize text-accent">
                            {{ str_replace('_', ' ', $row->status) }}
                        </span>

                        <span class="rounded-full bg-white px-3 py-1 text-xs font-bold text-accent">
                            {{ number_format($row->total) }}
                        </span>

                    </div>

                @endforeach

            </div>

        @endif

    </div>


    {{-- Orders --}}
    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

        <div class="border-b border-border px-6 py-5">

            <div class="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">

                <div>

                    <h3 class="font-bold text-accent">
                        Customer Orders
                    </h3>

                    <p class="mt-1 text-sm text-muted">
                        Orders matching the selected customer and period.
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
                    No customer orders found.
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
                                        {{ $order->offer?->name ?? '—' }}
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