<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use Livewire\Attributes\Layout;
use Livewire\Component;

new
    #[Layout('components.layouts.app')]
    class extends Component
    {
        public string $search = '';
        public ?int $selectedOrderId = null;

        public bool $showDeliveryOutcomeModal = false;

        public string $deliveryOutcome = '';

        public string $deliveryFailureReason = '';

        public function mount(): void
        {
            $this->authorize('orders.view');
        }

        public function markDelivered(int $orderId): void
        {
            $this->authorize('orders.update');

            $order = Order::findOrFail($orderId);

            $currentStatus = $order->status instanceof OrderStatus
                ? $order->status
                : OrderStatus::tryFrom($order->status);

            if ($currentStatus !== OrderStatus::OUT_FOR_DELIVERY) {
                $this->addError(
                    'deliveryOutcome',
                    'Only orders that are out for delivery can be marked as delivered.'
                );

                return;
            }

            try {
                app(\App\Services\OrderStatusService::class)->update(
                    order: $order,
                    newStatus: OrderStatus::DELIVERED,
                    note: 'Order delivered successfully.'
                );

                session()->flash(
                    'success',
                    "Order {$order->order_number} has been marked as delivered."
                );
            } catch (\Throwable $e) {
                report($e);

                $this->addError(
                    'deliveryOutcome',
                    $e->getMessage()
                );
            }
        }

        public function markFailedDelivery(int $orderId): void
        {
            $this->authorize('orders.update');

            $this->validate([
                'deliveryFailureReason' => [
                    'required',
                    'string',
                    'max:1000',
                ],
            ]);

            $order = Order::findOrFail($orderId);

            $currentStatus = $order->status instanceof OrderStatus
                ? $order->status
                : OrderStatus::tryFrom($order->status);

            if ($currentStatus !== OrderStatus::OUT_FOR_DELIVERY) {
                $this->addError(
                    'deliveryOutcome',
                    'Only orders that are out for delivery can be marked as failed.'
                );

                return;
            }

            try {
                app(\App\Services\OrderStatusService::class)->update(
                    order: $order,
                    newStatus: OrderStatus::FAILED_DELIVERY,
                    note: $this->deliveryFailureReason
                );

                $order->update([
                    'delivery_failure_reason' => $this->deliveryFailureReason,
                ]);

                $this->reset([
                    'selectedOrderId',
                    'deliveryOutcome',
                    'deliveryFailureReason',
                    'showDeliveryOutcomeModal',
                ]);

                session()->flash(
                    'success',
                    "Order {$order->order_number} has been marked as failed delivery."
                );
            } catch (\Throwable $e) {
                report($e);

                $this->addError(
                    'deliveryOutcome',
                    $e->getMessage()
                );
            }
        }

        public function render()
        {
            $query = Order::query()
                ->with([
                    'customer',
                    'deliveryAgent',
                ])
                ->where('status', OrderStatus::OUT_FOR_DELIVERY->value)
                ->latest('out_for_delivery_at');

            if (trim($this->search) !== '') {
                $search = trim($this->search);

                $query->where(function ($q) use ($search) {
                    $q->where(
                        'order_number',
                        'like',
                        "%{$search}%"
                    )
                        ->orWhereHas('customer', function ($customerQuery) use ($search) {
                            $customerQuery
                                ->where(
                                    'name',
                                    'like',
                                    "%{$search}%"
                                )
                                ->orWhere(
                                    'phone',
                                    'like',
                                    "%{$search}%"
                                )
                                ->orWhere(
                                    'city',
                                    'like',
                                    "%{$search}%"
                                );
                        })
                        ->orWhereHas('deliveryAgent', function ($agentQuery) use ($search) {
                            $agentQuery->where(
                                'name',
                                'like',
                                "%{$search}%"
                            );
                        });
                });
            }

            $orders = $query->paginate(20);

            $totalOrders = Order::query()
                ->where(
                    'status',
                    OrderStatus::OUT_FOR_DELIVERY->value
                )
                ->count();

            $totalValue = (float) Order::query()
                ->where(
                    'status',
                    OrderStatus::OUT_FOR_DELIVERY->value
                )
                ->sum('total_amount');

            $todayOrders = Order::query()
                ->where(
                    'status',
                    OrderStatus::OUT_FOR_DELIVERY->value
                )
                ->whereDate(
                    'out_for_delivery_at',
                    today()
                )
                ->count();

            $agentCount = Order::query()
                ->where(
                    'status',
                    OrderStatus::OUT_FOR_DELIVERY->value
                )
                ->whereNotNull('delivery_agent_id')
                ->distinct('delivery_agent_id')
                ->count('delivery_agent_id');

            return $this->view([
                'orders' => $orders,
                'totalOrders' => $totalOrders,
                'totalValue' => $totalValue,
                'todayOrders' => $todayOrders,
                'agentCount' => $agentCount,
            ]);
        }
    }
?>

<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">

        <div>
            <div class="flex items-center gap-2 text-sm text-muted">
                <a
                    href="{{ route('orders.index') }}"
                    class="transition hover:text-accent">
                    Orders
                </a>

                <span>/</span>

                <span class="text-accent">
                    Out for Delivery
                </span>
            </div>

            <h1 class="mt-3 text-2xl font-bold tracking-tight text-accent">
                Out for Delivery
            </h1>

            <p class="mt-1 text-sm text-muted">
                Monitor orders currently with delivery agents.
            </p>
        </div>

        <a
            href="{{ route('orders.dispatch-queue') }}"
            class="inline-flex items-center justify-center rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-semibold text-accent transition hover:bg-surface">
            ← Dispatch Queue
        </a>

    </div>

    {{-- Flash --}}
    @if (session('success'))
    <div class="rounded-xl border border-secondary/20 bg-secondary-light px-4 py-3 text-sm font-medium text-secondary-dark">
        {{ session('success') }}
    </div>
    @endif

    {{-- Summary Cards --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">

        {{-- Active Deliveries --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <div class="flex items-start justify-between gap-4">

                <div>
                    <p class="text-sm font-medium text-muted">
                        Out for Delivery
                    </p>

                    <p class="mt-2 text-2xl font-bold text-accent">
                        {{ number_format($totalOrders) }}
                    </p>

                    <p class="mt-1 text-xs text-muted">
                        Currently on the road
                    </p>
                </div>

                <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-primary-light text-primary-dark">
                    <svg
                        class="h-5 w-5"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24">
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="1.8"
                            d="M3 7h11v10H3zM14 10h4l3 3v4h-7z" />
                        <path
                            stroke-linecap="round"
                            stroke-width="1.8"
                            d="M7 20a2 2 0 1 0 0-4 2 2 0 0 0 0 4ZM17 20a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z" />
                    </svg>
                </div>

            </div>

        </div>

        {{-- Total Value --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <div class="flex items-start justify-between gap-4">

                <div>
                    <p class="text-sm font-medium text-muted">
                        Order Value
                    </p>

                    <p class="mt-2 text-2xl font-bold text-accent">
                        ₦{{ number_format($totalValue, 0) }}
                    </p>

                    <p class="mt-1 text-xs text-muted">
                        Value currently on delivery
                    </p>
                </div>

                <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-secondary-light text-secondary-dark">
                    <span class="text-lg font-bold">
                        ₦
                    </span>
                </div>

            </div>

        </div>

        {{-- Today's Dispatches --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <div class="flex items-start justify-between gap-4">

                <div>
                    <p class="text-sm font-medium text-muted">
                        Sent Out Today
                    </p>

                    <p class="mt-2 text-2xl font-bold text-accent">
                        {{ number_format($todayOrders) }}
                    </p>

                    <p class="mt-1 text-xs text-muted">
                        Orders dispatched today
                    </p>
                </div>

                <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-blue-50 text-blue-700">
                    <svg
                        class="h-5 w-5"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24">
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="1.8"
                            d="M5 12h14M13 6l6 6-6 6" />
                    </svg>
                </div>

            </div>

        </div>

        {{-- Agents --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <div class="flex items-start justify-between gap-4">

                <div>
                    <p class="text-sm font-medium text-muted">
                        Active Agents
                    </p>

                    <p class="mt-2 text-2xl font-bold text-accent">
                        {{ number_format($agentCount) }}
                    </p>

                    <p class="mt-1 text-xs text-muted">
                        Agents carrying active orders
                    </p>
                </div>

                <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-violet-50 text-violet-700">
                    <svg
                        class="h-5 w-5"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24">
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="1.8"
                            d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                        <circle
                            cx="9"
                            cy="7"
                            r="4"
                            fill="none"
                            stroke-width="1.8" />
                        <path
                            stroke-linecap="round"
                            stroke-width="1.8"
                            d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75" />
                    </svg>
                </div>

            </div>

        </div>

    </div>

    {{-- Search --}}
    <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

        <label class="mb-1.5 block text-sm font-semibold text-accent">
            Search Active Deliveries
        </label>

        <div class="relative">

            <input
                type="text"
                wire:model.live.debounce.300ms="search"
                placeholder="Search order, customer, phone, city or agent..."
                class="h-11 w-full rounded-xl border border-border bg-white px-4 pr-10 text-sm text-accent outline-none transition placeholder:text-muted-light focus:border-primary focus:ring-2 focus:ring-primary/10">

            @if ($search)
            <button
                type="button"
                wire:click="$set('search', '')"
                class="absolute right-3 top-1/2 -translate-y-1/2 text-muted hover:text-accent">
                ×
            </button>
            @endif

        </div>

    </div>

    {{-- Active Deliveries --}}
    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

        <div class="border-b border-border px-5 py-4">

            <h2 class="font-bold text-accent">
                Active Deliveries
            </h2>

            <p class="mt-1 text-sm text-muted">
                Orders that have left the company and are currently out for delivery.
            </p>

        </div>

        <div class="overflow-x-auto">

            <table class="min-w-full">

                <thead class="bg-surface text-left">

                    <tr>

                        <th class="px-5 py-3 text-xs font-semibold uppercase tracking-wider text-muted">
                            Order
                        </th>

                        <th class="px-5 py-3 text-xs font-semibold uppercase tracking-wider text-muted">
                            Customer
                        </th>

                        <th class="px-5 py-3 text-xs font-semibold uppercase tracking-wider text-muted">
                            Delivery Location
                        </th>

                        <th class="px-5 py-3 text-xs font-semibold uppercase tracking-wider text-muted">
                            Agent
                        </th>

                        <th class="px-5 py-3 text-xs font-semibold uppercase tracking-wider text-muted">
                            Sent Out
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-muted">
                            Value
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-muted">
                            Action
                        </th>

                    </tr>

                </thead>

                <tbody class="divide-y divide-border">

                    @forelse ($orders as $order)

                    <tr class="transition hover:bg-surface/50">

                        {{-- Order --}}
                        <td class="whitespace-nowrap px-5 py-4">

                            <a
                                href="{{ route('orders.show', $order) }}"
                                class="font-bold text-accent transition hover:text-primary-dark">
                                {{ $order->order_number }}
                            </a>

                            <p class="mt-1 text-xs text-muted">
                                {{ $order->created_at->format('d M Y, h:i A') }}
                            </p>

                        </td>

                        {{-- Customer --}}
                        <td class="px-5 py-4">

                            <p class="font-semibold text-accent">
                                {{ $order->customer?->name ?? '—' }}
                            </p>

                            @if ($order->customer?->phone)
                            <a
                                href="tel:{{ $order->customer->phone }}"
                                class="mt-1 block text-sm text-primary-dark">
                                {{ $order->customer->phone }}
                            </a>
                            @endif

                        </td>

                        {{-- Location --}}
                        <td class="max-w-[280px] px-5 py-4">

                            <p class="text-sm font-medium text-accent">
                                {{ $order->customer?->city ?? '—' }},
                                {{ $order->customer?->state ?? '—' }}
                            </p>

                            <p class="mt-1 truncate text-xs text-muted">
                                {{ $order->customer?->address ?? 'No address' }}
                            </p>

                        </td>

                        {{-- Agent --}}
                        <td class="px-5 py-4">

                            @if ($order->deliveryAgent)

                            <p class="font-semibold text-accent">
                                {{ $order->deliveryAgent->name }}
                            </p>

                            @if ($order->deliveryAgent->phone)
                            <p class="mt-1 text-xs text-muted">
                                {{ $order->deliveryAgent->phone }}
                            </p>
                            @endif

                            @else

                            <span class="text-sm font-semibold text-red-600">
                                Agent missing
                            </span>

                            @endif

                        </td>

                        {{-- Sent Out --}}
                        <td class="whitespace-nowrap px-5 py-4">

                            @if ($order->out_for_delivery_at)

                            <p class="text-sm font-semibold text-accent">
                                {{ $order->out_for_delivery_at->format('d M Y') }}
                            </p>

                            <p class="mt-1 text-xs text-muted">
                                {{ $order->out_for_delivery_at->format('h:i A') }}
                            </p>

                            @else

                            <span class="text-sm text-red-600">
                                Not recorded
                            </span>

                            @endif

                        </td>

                        {{-- Value --}}
                        <td class="whitespace-nowrap px-5 py-4 text-right">

                            <span class="font-bold text-accent">
                                ₦{{ number_format((float) $order->total_amount, 2) }}
                            </span>

                        </td>

                        {{-- Action --}}
                        <td class="whitespace-nowrap px-5 py-4 text-right">

                            <div class="flex flex-wrap justify-end gap-2">

                                <a
                                    href="{{ route('orders.show', $order) }}"
                                    class="inline-flex items-center rounded-lg border border-border bg-white px-3 py-2 text-xs font-semibold text-accent transition hover:bg-surface">
                                    View
                                </a>

                                <button
                                    type="button"
                                    wire:click="markDelivered({{ $order->id }})"
                                    wire:confirm="Confirm that this order was successfully delivered and payment was collected."
                                    wire:loading.attr="disabled"
                                    wire:target="markDelivered({{ $order->id }})"
                                    class="inline-flex items-center rounded-lg bg-secondary px-3 py-2 text-xs font-bold text-white transition hover:bg-secondary-dark disabled:opacity-60">
                                    <span wire:loading.remove wire:target="markDelivered({{ $order->id }})">
                                        Delivered
                                    </span>

                                    <span wire:loading wire:target="markDelivered({{ $order->id }})">
                                        Saving...
                                    </span>
                                </button>

                                <button
                                    type="button"
                                    wire:click="$set('selectedOrderId', {{ $order->id }}); $set('showDeliveryOutcomeModal', true)"
                                    class="inline-flex items-center rounded-lg border border-red-200 bg-white px-3 py-2 text-xs font-bold text-red-600 transition hover:bg-red-50">
                                    Failed
                                </button>

                            </div>

                        </td>

                    </tr>

                    @empty

                    <tr>

                        <td
                            colspan="7"
                            class="px-5 py-16 text-center">

                            <div class="mx-auto max-w-sm">

                                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-secondary-light">

                                    <svg
                                        class="h-6 w-6 text-secondary-dark"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="1.8"
                                            d="M5 12h14M13 6l6 6-6 6" />
                                    </svg>

                                </div>

                                <h3 class="mt-4 font-bold text-accent">
                                    No active deliveries
                                </h3>

                                <p class="mt-1 text-sm text-muted">
                                    Orders will appear here after they are sent out for delivery.
                                </p>

                            </div>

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
@if ($showDeliveryOutcomeModal)

    <div
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
        wire:keydown.escape="$set('showDeliveryOutcomeModal', false)"
    >

        <div
            class="w-full max-w-lg rounded-2xl bg-white shadow-2xl"
            @click.stop
        >

            <div class="border-b border-gray-100 px-6 py-5">

                <h3 class="text-lg font-bold text-[#1F2A2A]">
                    Mark Failed Delivery
                </h3>

                <p class="mt-1 text-sm text-gray-500">
                    Record why this delivery could not be completed.
                </p>

            </div>

            <div class="space-y-5 px-6 py-6">

                <div class="rounded-xl bg-red-50 p-4 text-sm text-red-700">
                    <p class="font-semibold">
                        Delivery failed
                    </p>

                    <p class="mt-1">
                        Please provide a clear reason so the operations team
                        knows what happened.
                    </p>
                </div>

                <div>

                    <label class="mb-2 block text-sm font-semibold text-[#1F2A2A]">
                        Failure Reason
                    </label>

                    <textarea
                        wire:model="deliveryFailureReason"
                        rows="4"
                        placeholder="e.g. Customer unavailable, wrong address, customer refused order..."
                        class="w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-sm text-gray-900 outline-none focus:border-[#FF7A3D] focus:ring-2 focus:ring-[#FF7A3D]/20"
                    ></textarea>

                    @error('deliveryFailureReason')
                        <p class="mt-1 text-sm text-red-600">
                            {{ $message }}
                        </p>
                    @enderror

                </div>

            </div>

            <div class="flex justify-end gap-3 border-t border-gray-100 px-6 py-5">

                <button
                    type="button"
                    wire:click="$set('showDeliveryOutcomeModal', false)"
                    class="rounded-xl border border-gray-300 px-5 py-3 text-sm font-semibold text-gray-700 hover:bg-gray-50"
                >
                    Cancel
                </button>

                <button
                    type="button"
                    wire:click="markFailedDelivery({{ $selectedOrderId }})"
                    wire:loading.attr="disabled"
                    wire:target="markFailedDelivery"
                    class="rounded-xl bg-red-600 px-5 py-3 text-sm font-semibold text-white hover:bg-red-700 disabled:opacity-50"
                >
                    <span wire:loading.remove wire:target="markFailedDelivery">
                        Mark Failed
                    </span>

                    <span wire:loading wire:target="markFailedDelivery">
                        Saving...
                    </span>
                </button>

            </div>

        </div>

    </div>

@endif
</div>