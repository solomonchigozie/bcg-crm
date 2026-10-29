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

    public string $statusFilter = 'all';

    public function mount(): void
    {
        $this->authorize('orders.view');
    }

    public function sendOut(int $orderId): void
    {
        $this->authorize('orders.update');

        $order = Order::query()
    ->with('deliveryAgent')
    ->findOrFail($orderId);

if (
    ! auth()->user()->can('orders.view_all')
    && $order->assigned_user_id !== auth()->id()
) {
    abort(403);
}
        $currentStatus = $order->status instanceof OrderStatus
            ? $order->status
            : OrderStatus::tryFrom($order->status);

        if ($currentStatus !== OrderStatus::ASSIGNED) {
            $this->addError(
                'dispatch',
                'Only assigned orders can be sent out for delivery.'
            );

            return;
        }

        if (!$order->deliveryAgent) {
            $this->addError(
                'dispatch',
                'This order does not have a delivery agent assigned.'
            );

            return;
        }

        try {
            app(\App\Services\OrderStatusService::class)->update(
                order: $order,
                newStatus: OrderStatus::OUT_FOR_DELIVERY,
                note: 'Order sent out for delivery.'
            );

            session()->flash(
                'success',
                "Order {$order->order_number} has been marked as out for delivery."
            );
        } catch (\Throwable $e) {
            report($e);

            $this->addError(
                'dispatch',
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
    ->whereIn('status', [
        OrderStatus::PROCESSING->value,
        OrderStatus::ASSIGNED->value,
    ])
    ->when(
        ! auth()->user()->can('orders.view_all'),
        function ($query) {
            $query->where('assigned_user_id', auth()->id());
        }
    )
    ->latest();

        if ($this->statusFilter !== 'all') {
            $query->where(
                'status',
                $this->statusFilter
            );
        }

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

        return $this->view([
            'orders' => $orders,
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
                    class="transition hover:text-accent"
                >
                    Orders
                </a>

                <span>/</span>

                <span class="text-accent">
                    Dispatch Queue
                </span>
            </div>

            <h1 class="mt-3 text-2xl font-bold tracking-tight text-accent">
                Dispatch Queue
            </h1>

            <p class="mt-1 text-sm text-muted">
                Manage orders that are ready to leave the company for delivery.
            </p>
        </div>

        <a
            href="{{ route('orders.index') }}"
            class="inline-flex items-center justify-center rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-semibold text-accent transition hover:bg-surface"
        >
            ← All Orders
        </a>

    </div>

    {{-- Flash --}}
    @if (session('success'))
        <div class="rounded-xl border border-secondary/20 bg-secondary-light px-4 py-3 text-sm font-medium text-secondary-dark">
            {{ session('success') }}
        </div>
    @endif

    @if ($errors->has('dispatch'))
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
            {{ $errors->first('dispatch') }}
        </div>
    @endif

    {{-- Filters --}}
    <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

        <div class="grid gap-4 lg:grid-cols-[1fr_220px]">

            <div>
                <label class="mb-1.5 block text-sm font-semibold text-accent">
                    Search
                </label>

                <div class="relative">

                    <input
                        type="text"
                        wire:model.live.debounce.300ms="search"
                        placeholder="Search order, customer, phone or agent..."
                        class="h-11 w-full rounded-xl border border-border bg-white px-4 pr-10 text-sm text-accent outline-none transition placeholder:text-muted-light focus:border-primary focus:ring-2 focus:ring-primary/10"
                    >

                    @if ($search)
                        <button
                            type="button"
                            wire:click="$set('search', '')"
                            class="absolute right-3 top-1/2 -translate-y-1/2 text-muted hover:text-accent"
                        >
                            ×
                        </button>
                    @endif

                </div>
            </div>

            <div>
                <label class="mb-1.5 block text-sm font-semibold text-accent">
                    Queue Status
                </label>

                <select
                    wire:model.live="statusFilter"
                    class="h-11 w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/10"
                >
                    <option value="all">
                        All Queue Orders
                    </option>

                    <option value="{{ OrderStatus::PROCESSING->value }}">
                        Processing
                    </option>

                    <option value="{{ OrderStatus::ASSIGNED->value }}">
                        Assigned
                    </option>
                </select>
            </div>

        </div>

    </div>

    {{-- Queue --}}
    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

        <div class="border-b border-border px-5 py-4">

            <h2 class="font-bold text-accent">
                Orders Ready for Dispatch
            </h2>

            <p class="mt-1 text-sm text-muted">
                {{ $orders->total() }}
                {{ $orders->total() === 1 ? 'order' : 'orders' }}
                currently in the dispatch queue.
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
                            Delivery
                        </th>

                        <th class="px-5 py-3 text-xs font-semibold uppercase tracking-wider text-muted">
                            Agent
                        </th>

                        <th class="px-5 py-3 text-xs font-semibold uppercase tracking-wider text-muted">
                            Status
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-muted">
                            Action
                        </th>

                    </tr>

                </thead>

                <tbody class="divide-y divide-border">

                    @forelse ($orders as $order)

                        @php
                            $status = $order->status instanceof OrderStatus
                                ? $order->status
                                : OrderStatus::tryFrom($order->status);

                            $statusClasses = match ($status) {
                                OrderStatus::PROCESSING =>
                                    'bg-blue-50 text-blue-700',

                                OrderStatus::ASSIGNED =>
                                    'bg-violet-50 text-violet-700',

                                default =>
                                    'bg-gray-100 text-gray-600',
                            };
                        @endphp

                        <tr class="transition hover:bg-surface/50">

                            {{-- Order --}}
                            <td class="whitespace-nowrap px-5 py-4">

                                <a
                                    href="{{ route('orders.show', $order) }}"
                                    class="font-bold text-accent transition hover:text-primary-dark"
                                >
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
                                        class="mt-1 block text-sm text-primary-dark"
                                    >
                                        {{ $order->customer->phone }}
                                    </a>
                                @endif

                            </td>

                            {{-- Delivery --}}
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

                                    <span class="text-sm font-semibold text-amber-600">
                                        Not assigned
                                    </span>

                                @endif

                            </td>

                            {{-- Status --}}
                            <td class="px-5 py-4">

                                <span class="inline-flex rounded-full px-3 py-1 text-xs font-bold {{ $statusClasses }}">
                                    {{ $status?->label() ?? $order->status }}
                                </span>

                            </td>

                            {{-- Actions --}}
                            <td class="whitespace-nowrap px-5 py-4 text-right">

                                <div class="flex justify-end gap-2">

                                    <a
                                        href="{{ route('orders.show', $order) }}"
                                        class="inline-flex items-center rounded-lg border border-border bg-white px-3 py-2 text-xs font-semibold text-accent transition hover:bg-surface"
                                    >
                                        View
                                    </a>

                                    @if ($status === OrderStatus::PROCESSING)

                                        <a
                                            href="{{ route('orders.show', $order) }}"
                                            class="inline-flex items-center rounded-lg bg-secondary px-3 py-2 text-xs font-bold text-white transition hover:bg-secondary-dark"
                                        >
                                            Assign Agent
                                        </a>

                                    @elseif ($status === OrderStatus::ASSIGNED)

                                        <button
                                            type="button"
                                            wire:click="sendOut({{ $order->id }})"
                                            wire:confirm="Are you sure this order has physically left the company and is now out for delivery?"
                                            wire:loading.attr="disabled"
                                            wire:target="sendOut({{ $order->id }})"
                                            class="inline-flex items-center rounded-lg bg-primary px-3 py-2 text-xs font-bold text-white transition hover:bg-primary-dark disabled:opacity-60"
                                        >

                                            <span
                                                wire:loading.remove
                                                wire:target="sendOut({{ $order->id }})"
                                            >
                                                Send Out
                                            </span>

                                            <span
                                                wire:loading
                                                wire:target="sendOut({{ $order->id }})"
                                            >
                                                Sending...
                                            </span>

                                        </button>

                                    @endif

                                </div>

                            </td>

                        </tr>

                    @empty

                        <tr>

                            <td
                                colspan="6"
                                class="px-5 py-16 text-center"
                            >

                                <div class="mx-auto max-w-sm">

                                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-surface">

                                        <svg
                                            class="h-6 w-6 text-muted"
                                            fill="none"
                                            stroke="currentColor"
                                            viewBox="0 0 24 24"
                                        >
                                            <path
                                                stroke-linecap="round"
                                                stroke-linejoin="round"
                                                stroke-width="1.7"
                                                d="M9 17.5h6M8 20h8M5 8h14l-1 12H6L5 8Z"
                                            />

                                            <path
                                                stroke-linecap="round"
                                                stroke-linejoin="round"
                                                stroke-width="1.7"
                                                d="M8 8V6a4 4 0 0 1 8 0v2"
                                            />
                                        </svg>

                                    </div>

                                    <h3 class="mt-4 font-bold text-accent">
                                        No orders in the dispatch queue
                                    </h3>

                                    <p class="mt-1 text-sm text-muted">
                                        Orders will appear here when they reach
                                        PROCESSING.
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

</div>