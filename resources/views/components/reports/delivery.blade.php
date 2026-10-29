
<?php

use App\Enums\OrderStatus;
use App\Models\DeliveryAgent;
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

    public string $agentId = '';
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

    public function updatedAgentId(): void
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

    private function deliveryQuery(): Builder
    {
        [$from, $to] = $this->dateRange();

        return Order::query()
            ->where(function (Builder $query) use ($from, $to) {
                $query
                    ->whereBetween('delivered_at', [$from, $to])
                    ->orWhereBetween('failed_delivery_at', [$from, $to])
                    ->orWhereBetween('returned_at', [$from, $to])
                    ->orWhereBetween('out_for_delivery_at', [$from, $to]);
            })
            ->when(
                $this->agentId !== '',
                function (Builder $query) {
                    $query->where(
                        'delivery_agent_id',
                        $this->agentId
                    );
                }
            );
    }

    public function render()
    {
        [$from, $to] = $this->dateRange();

        /*
        |--------------------------------------------------------------------------
        | Delivery Agents
        |--------------------------------------------------------------------------
        */

        $agents = DeliveryAgent::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        /*
        |--------------------------------------------------------------------------
        | Delivery Metrics
        |--------------------------------------------------------------------------
        */

        $deliveryQuery = $this->deliveryQuery();

        $deliveredOrders = (clone $deliveryQuery)
            ->whereBetween('delivered_at', [$from, $to])
            ->count();

        $deliveredRevenue = (clone $deliveryQuery)
            ->whereBetween('delivered_at', [$from, $to])
            ->sum('total_amount');

        $failedDeliveries = (clone $deliveryQuery)
            ->whereBetween('failed_delivery_at', [$from, $to])
            ->count();

        $returnedOrders = (clone $deliveryQuery)
            ->whereBetween('returned_at', [$from, $to])
            ->count();

        $outForDelivery = (clone $deliveryQuery)
            ->where('status', OrderStatus::OUT_FOR_DELIVERY->value)
            ->count();

        $deliveryAttempts = $deliveredOrders + $failedDeliveries;

        $deliverySuccessRate = $deliveryAttempts > 0
            ? ($deliveredOrders / $deliveryAttempts) * 100
            : 0;

        $deliveryFailureRate = $deliveryAttempts > 0
            ? ($failedDeliveries / $deliveryAttempts) * 100
            : 0;

        /*
        |--------------------------------------------------------------------------
        | Agent Performance
        |--------------------------------------------------------------------------
        */

        $agentPerformanceQuery = DeliveryAgent::query()
            ->withCount([
                'orders as delivered_count' => function ($query) use ($from, $to) {
                    $query->whereBetween('delivered_at', [$from, $to]);
                },

                'orders as failed_count' => function ($query) use ($from, $to) {
                    $query->whereBetween('failed_delivery_at', [$from, $to]);
                },

                'orders as returned_count' => function ($query) use ($from, $to) {
                    $query->whereBetween('returned_at', [$from, $to]);
                },
            ])
            ->withSum([
                'orders as delivered_revenue' => function ($query) use ($from, $to) {
                    $query
                        ->whereBetween('delivered_at', [$from, $to])
                        ->where('status', OrderStatus::DELIVERED->value);
                },
            ], 'total_amount');

        if ($this->agentId !== '') {
            $agentPerformanceQuery->where(
                'id',
                $this->agentId
            );
        }

        $agentPerformance = $agentPerformanceQuery
            ->orderByDesc('delivered_count')
            ->get();

        /*
        |--------------------------------------------------------------------------
        | Delivery Orders
        |--------------------------------------------------------------------------
        */

        $orders = $this->deliveryQuery()
            ->with([
                'customer:id,name,phone',
                'deliveryAgent:id,name,phone',
            ])
            ->when(
                $this->status !== '',
                function (Builder $query) {
                    $query->where(
                        'status',
                        $this->status
                    );
                }
            )
            ->latest()
            ->paginate($this->perPage);

        return $this->view([
            'agents' => $agents,
            'deliveredOrders' => $deliveredOrders,
            'deliveredRevenue' => $deliveredRevenue,
            'failedDeliveries' => $failedDeliveries,
            'returnedOrders' => $returnedOrders,
            'outForDelivery' => $outForDelivery,
            'deliverySuccessRate' => $deliverySuccessRate,
            'deliveryFailureRate' => $deliveryFailureRate,
            'agentPerformance' => $agentPerformance,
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
                Delivery operations and agent performance
            </p>

            <h1 class="mt-1 text-2xl font-extrabold tracking-tight text-accent sm:text-3xl">
                Delivery Report
            </h1>

            <p class="mt-2 text-sm text-muted">
                Track delivery attempts, successful deliveries, failed deliveries
                and returns.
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


            {{-- Delivery Agent --}}
            <div>
                <label class="mb-1.5 block text-sm font-semibold text-accent">
                    Delivery Agent
                </label>

                <select
                    wire:model.live="agentId"
                    class="h-11 w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20"
                >
                    <option value="">
                        All agents
                    </option>

                    @foreach ($agents as $agent)
                        <option value="{{ $agent->id }}">
                            {{ $agent->name }}
                        </option>
                    @endforeach
                </select>
            </div>


            {{-- Status --}}
            <div>
                <label class="mb-1.5 block text-sm font-semibold text-accent">
                    Status
                </label>

                <select
                    wire:model.live="status"
                    class="h-11 w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20"
                >
                    <option value="">
                        All statuses
                    </option>

                    <option value="{{ OrderStatus::OUT_FOR_DELIVERY->value }}">
                        Out for Delivery
                    </option>

                    <option value="{{ OrderStatus::DELIVERED->value }}">
                        Delivered
                    </option>

                    <option value="{{ OrderStatus::FAILED_DELIVERY->value }}">
                        Failed Delivery
                    </option>

                    <option value="{{ OrderStatus::RETURNED->value }}">
                        Returned
                    </option>
                </select>
            </div>

        </div>

    </div>


    {{-- KPI Cards --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">

        {{-- Delivered --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-sm font-medium text-muted">
                Delivered
            </p>

            <p class="mt-2 text-3xl font-extrabold text-secondary">
                {{ number_format($deliveredOrders) }}
            </p>

        </div>


        {{-- Delivered Revenue --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-sm font-medium text-muted">
                Delivered Revenue
            </p>

            <p class="mt-2 text-2xl font-extrabold text-accent">
                ₦{{ number_format($deliveredRevenue, 2) }}
            </p>

        </div>


        {{-- Failed --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-sm font-medium text-muted">
                Failed Deliveries
            </p>

            <p class="mt-2 text-3xl font-extrabold text-red-600">
                {{ number_format($failedDeliveries) }}
            </p>

        </div>


        {{-- Returned --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-sm font-medium text-muted">
                Returned
            </p>

            <p class="mt-2 text-3xl font-extrabold text-orange-600">
                {{ number_format($returnedOrders) }}
            </p>

        </div>


        {{-- Out For Delivery --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-sm font-medium text-muted">
                Out for Delivery
            </p>

            <p class="mt-2 text-3xl font-extrabold text-primary">
                {{ number_format($outForDelivery) }}
            </p>

        </div>

    </div>


    {{-- Delivery Rates --}}
    <div class="grid gap-4 md:grid-cols-2">

        {{-- Success Rate --}}
        <div class="rounded-2xl border border-border bg-white p-6 shadow-sm">

            <div class="flex items-center justify-between">

                <div>
                    <p class="text-sm font-semibold text-accent">
                        Delivery Success Rate
                    </p>

                    <p class="mt-1 text-sm text-muted">
                        Delivered ÷ delivery attempts
                    </p>
                </div>

                <p class="text-3xl font-extrabold text-secondary">
                    {{ number_format($deliverySuccessRate, 1) }}%
                </p>

            </div>

            <div class="mt-5 h-2 overflow-hidden rounded-full bg-gray-100">

                <div
                    class="h-full rounded-full bg-secondary"
                    style="width: {{ min(100, max(0, $deliverySuccessRate)) }}%"
                ></div>

            </div>

        </div>


        {{-- Failure Rate --}}
        <div class="rounded-2xl border border-border bg-white p-6 shadow-sm">

            <div class="flex items-center justify-between">

                <div>
                    <p class="text-sm font-semibold text-accent">
                        Delivery Failure Rate
                    </p>

                    <p class="mt-1 text-sm text-muted">
                        Failed ÷ delivery attempts
                    </p>
                </div>

                <p class="text-3xl font-extrabold text-red-600">
                    {{ number_format($deliveryFailureRate, 1) }}%
                </p>

            </div>

            <div class="mt-5 h-2 overflow-hidden rounded-full bg-gray-100">

                <div
                    class="h-full rounded-full bg-red-500"
                    style="width: {{ min(100, max(0, $deliveryFailureRate)) }}%"
                ></div>

            </div>

        </div>

    </div>


    {{-- Agent Performance --}}
    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

        <div class="border-b border-border px-6 py-5">

            <h3 class="font-bold text-accent">
                Delivery Agent Performance
            </h3>

            <p class="mt-1 text-sm text-muted">
                Delivery results for the selected period.
            </p>

        </div>


        @if ($agentPerformance->isEmpty())

            <div class="px-6 py-12 text-center text-sm text-muted">
                No delivery agent data available.
            </div>

        @else

            <div class="overflow-x-auto">

                <table class="min-w-full divide-y divide-border">

                    <thead class="bg-surface">

                        <tr>

                            <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                                Agent
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Delivered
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

                        @foreach ($agentPerformance as $agent)

                            <tr class="transition hover:bg-surface">

                                <td class="px-6 py-4">

                                    <p class="text-sm font-bold text-accent">
                                        {{ $agent->name }}
                                    </p>

                                    <p class="text-xs text-muted">
                                        {{ $agent->phone ?? 'No phone' }}
                                    </p>

                                </td>


                                <td class="px-6 py-4 text-right text-sm font-bold text-secondary">
                                    {{ number_format($agent->delivered_count) }}
                                </td>


                                <td class="px-6 py-4 text-right text-sm font-bold text-red-600">
                                    {{ number_format($agent->failed_count) }}
                                </td>


                                <td class="px-6 py-4 text-right text-sm font-bold text-orange-600">
                                    {{ number_format($agent->returned_count) }}
                                </td>


                                <td class="px-6 py-4 text-right text-sm font-bold text-accent">
                                    ₦{{ number_format($agent->delivered_revenue ?? 0, 2) }}
                                </td>

                            </tr>

                        @endforeach

                    </tbody>

                </table>

            </div>

        @endif

    </div>


    {{-- Delivery Orders --}}
    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

        <div class="border-b border-border px-6 py-5">

            <h3 class="font-bold text-accent">
                Delivery Orders
            </h3>

            <p class="mt-1 text-sm text-muted">
                Orders with delivery activity during the selected period.
            </p>

        </div>


        @if ($orders->isEmpty())

            <div class="px-6 py-12 text-center">

                <p class="text-sm font-medium text-accent">
                    No delivery records found.
                </p>

                <p class="mt-1 text-sm text-muted">
                    Try adjusting your date or delivery filters.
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
                                Agent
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
                                    'out_for_delivery' => 'bg-blue-50 text-blue-700',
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
                                        {{ $order->deliveryAgent?->name ?? 'Unassigned' }}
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
                                    {{ $order->updated_at->format('M j, Y H:i') }}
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

