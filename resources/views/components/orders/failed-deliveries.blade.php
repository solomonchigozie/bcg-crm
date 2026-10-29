<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\WithPagination;
use Livewire\Component;

new
    #[Layout('components.layouts.app')]
    class extends Component
    {
        use WithPagination;

        public string $search = '';

        public string $date = '';

        public int $perPage = 10;

        public ?int $returningOrderId = null;

        public function updatedSearch(): void
        {
            $this->resetPage();
        }

        public function updatedDate(): void
        {
            $this->resetPage();
        }

        public function markReturned(int $orderId): void
        {
            $this->authorize('orders.update');

            $this->returningOrderId = $orderId;

            try {
                $order = Order::query()
    ->with([
        'customer',
        'deliveryAgent',
    ])
    ->findOrFail($orderId);

if (
    ! auth()->user()->can('orders.view_all')
    && $order->assigned_user_id !== auth()->id()
) {
    abort(403);
}

                if ($order->status !== OrderStatus::FAILED_DELIVERY->value) {
                    $this->addError(
                        'return',
                        'Only failed delivery orders can be marked as returned.'
                    );

                    return;
                }

                app(\App\Services\OrderStatusService::class)->update(
                    order: $order,
                    newStatus: OrderStatus::RETURNED,
                    note: 'Order marked as returned after failed delivery.'
                );

                session()->flash(
                    'success',
                    "Order {$order->order_number} has been marked as returned successfully."
                );

                $this->resetPage();
            } catch (\RuntimeException $e) {
                $this->addError('return', $e->getMessage());
            } catch (\Throwable $e) {
                report($e);

                $this->addError(
                    'return',
                    'We could not mark this order as returned. Please try again.'
                );
            } finally {
                $this->returningOrderId = null;
            }
        }

        public function render()
        {
            $orders = Order::query()
    ->with([
        'customer',
        'deliveryAgent.location',
    ])
    ->where('status', OrderStatus::FAILED_DELIVERY->value)
    ->when(
        ! auth()->user()->can('orders.view_all'),
        function ($query) {
            $query->where('assigned_user_id', auth()->id());
        }
    )
                ->when($this->search, function (Builder $query) {
                    $search = trim($this->search);

                    $query->where(function (Builder $query) use ($search) {
                        $query
                            ->where('order_number', 'like', "%{$search}%")
                            ->orWhereHas('customer', function (Builder $query) use ($search) {
                                $query
                                    ->where('name', 'like', "%{$search}%")
                                    ->orWhere('phone', 'like', "%{$search}%");
                            })
                            ->orWhereHas('deliveryAgent', function (Builder $query) use ($search) {
                                $query->where('name', 'like', "%{$search}%");
                            });
                    });
                })
                ->when($this->date, function (Builder $query) {
                    $query->whereDate('failed_delivery_at', $this->date);
                })
                ->latest('failed_delivery_at')
                ->paginate($this->perPage);

            return $this->view([
                'orders' => $orders,
            ]);
        }
    };
?>

<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <div class="flex items-center gap-2 text-sm text-muted">
                <a
                    href="{{ route('orders.index') }}"
                    class="transition hover:text-accent">
                    Orders
                </a>

                <span>/</span>

                <span class="text-accent">
                    Failed Deliveries
                </span>
            </div>

            <h1 class="mt-3 text-2xl font-bold tracking-tight text-accent">
                Failed Deliveries
            </h1>

            <p class="mt-1 text-sm text-muted">
                Review orders that could not be delivered and return them to inventory.
            </p>
        </div>

        <a
            href="{{ route('orders.index') }}"
            class="inline-flex items-center justify-center rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-semibold text-accent transition hover:bg-surface">
            ← Back to Orders
        </a>
    </div>

    {{-- Flash Success --}}
    @if (session('success'))
    <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700">
        {{ session('success') }}
    </div>
    @endif

    {{-- Return Error --}}
    @if ($errors->has('return'))
    <div class="flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <svg
            class="mt-0.5 h-5 w-5 shrink-0"
            fill="none"
            stroke="currentColor"
            viewBox="0 0 24 24">
            <path
                stroke-linecap="round"
                stroke-linejoin="round"
                stroke-width="2"
                d="M12 9v4m0 4h.01M10.29 3.86l-7.5 13A2 2 0 004.53 20h14.94a2 2 0 001.74-3.14l-7.5-13a2 2 0 00-3.42 0z" />
        </svg>

        <div>
            <p class="font-semibold">
                Could not mark order as returned
            </p>

            <p class="mt-1">
                {{ $errors->first('return') }}
            </p>
        </div>
    </div>
    @endif

    {{-- Filters --}}
    <div class="rounded-2xl border border-border bg-white p-4 shadow-sm">
        <div class="grid gap-4 md:grid-cols-[1fr_220px_auto]">

            {{-- Search --}}
            <div>
                <label class="mb-1.5 block text-sm font-semibold text-accent">
                    Search
                </label>

                <div class="relative">
                    <svg
                        class="pointer-events-none absolute left-3 top-1/2 h-5 w-5 -translate-y-1/2 text-gray-400"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24">
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="m21 21-4.35-4.35m2.35-5.65a8 8 0 1 1-16 0 8 8 0 0 1 16 0z" />
                    </svg>

                    <input
                        type="text"
                        wire:model.live.debounce.400ms="search"
                        placeholder="Order number, customer, phone or agent..."
                        class="h-11 w-full rounded-xl border border-border bg-white pl-10 pr-3 text-sm text-accent outline-none transition placeholder:text-gray-400 focus:border-primary focus:ring-2 focus:ring-primary/10">
                </div>
            </div>

            {{-- Date --}}
            <div>
                <label class="mb-1.5 block text-sm font-semibold text-accent">
                    Failed Date
                </label>

                <input
                    type="date"
                    wire:model.live="date"
                    class="h-11 w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/10">
            </div>

            {{-- Clear --}}
            @if ($search || $date)
            <div class="flex items-end">
                <button
                    type="button"
                    wire:click="$set('search', ''); $set('date', '')"
                    class="h-11 rounded-xl border border-border bg-white px-4 text-sm font-semibold text-accent transition hover:bg-surface">
                    Clear Filters
                </button>
            </div>
            @endif

        </div>
    </div>

    {{-- Summary --}}
    <div class="grid gap-4 sm:grid-cols-2">

        <div class="rounded-2xl border border-red-200 bg-red-50 p-5">
            <p class="text-xs font-semibold uppercase tracking-wide text-red-600">
                Failed Deliveries
            </p>

            <p class="mt-2 text-2xl font-bold text-red-700">
                {{ $orders->total() }}
            </p>

            <p class="mt-1 text-sm text-red-600">
                Orders currently awaiting return.
            </p>
        </div>

        <div class="rounded-2xl border border-orange-200 bg-orange-50 p-5">
            <p class="text-xs font-semibold uppercase tracking-wide text-orange-600">
                Action Required
            </p>

            <p class="mt-2 text-2xl font-bold text-orange-700">
                {{ $orders->count() }}
            </p>

            <p class="mt-1 text-sm text-orange-600">
                Orders shown on this page.
            </p>
        </div>

    </div>

    {{-- Table --}}
    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

        <div class="overflow-x-auto">

            <table class="min-w-full divide-y divide-border">

                <thead class="bg-surface">
                    <tr>
                        <th class="px-5 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                            Order
                        </th>

                        <th class="px-5 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                            Customer
                        </th>

                        <th class="px-5 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                            Delivery Agent
                        </th>

                        <th class="px-5 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                            Failed
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                            Amount
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                            Action
                        </th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-border">

                    @forelse ($orders as $order)

                    <tr wire:key="failed-order-{{ $order->id }}" class="transition hover:bg-gray-50">

                        {{-- Order --}}
                        <td class="whitespace-nowrap px-5 py-4">

                            <a
                                href="{{ route('orders.show', $order) }}"
                                class="font-semibold text-accent transition hover:text-primary">
                                {{ $order->order_number }}
                            </a>

                            <div class="mt-1">
                                <span class="inline-flex rounded-full bg-red-50 px-2.5 py-1 text-xs font-bold text-red-700">
                                    Failed Delivery
                                </span>
                            </div>

                        </td>

                        {{-- Customer --}}
                        <td class="px-5 py-4">

                            <p class="font-semibold text-accent">
                                {{ $order->customer?->name ?? '—' }}
                            </p>

                            @if ($order->customer?->phone)
                            <a
                                href="tel:{{ $order->customer->phone }}"
                                class="mt-1 block text-sm text-muted transition hover:text-primary">
                                {{ $order->customer->phone }}
                            </a>
                            @endif

                            @if ($order->customer?->city || $order->customer?->state)
                            <p class="mt-1 text-xs text-muted">
                                {{ $order->customer?->city }}
                                @if ($order->customer?->city && $order->customer?->state)
                                ,
                                @endif
                                {{ $order->customer?->state }}
                            </p>
                            @endif

                        </td>

                        {{-- Agent --}}
                        <td class="px-5 py-4">

                            @if ($order->deliveryAgent)
                            <p class="font-semibold text-accent">
                                {{ $order->deliveryAgent->name }}
                            </p>

                            @if ($order->deliveryAgent->phone)
                            <p class="mt-1 text-sm text-muted">
                                {{ $order->deliveryAgent->phone }}
                            </p>
                            @endif

                            @if ($order->deliveryAgent->location)
                            <p class="mt-1 text-xs text-muted">
                                {{ $order->deliveryAgent->location->name }}
                            </p>
                            @endif
                            @else
                            <span class="text-sm text-muted">
                                Not assigned
                            </span>
                            @endif

                        </td>

                        {{-- Failed --}}
                        <td class="whitespace-nowrap px-5 py-4">

                            <p class="font-semibold text-accent">
                                {{ $order->failed_delivery_at?->format('d M Y') ?? '—' }}
                            </p>

                            <p class="mt-1 text-xs text-muted">
                                {{ $order->failed_delivery_at?->format('h:i A') ?? '—' }}
                            </p>

                        </td>

                        {{-- Amount --}}
                        <td class="whitespace-nowrap px-5 py-4 text-right">

                            <p class="font-bold text-accent">
                                ₦{{ number_format((float) $order->amount, 2) }}
                            </p>

                        </td>

                        {{-- Actions --}}
                        <td class="whitespace-nowrap px-5 py-4">

                            <div class="flex items-center justify-end gap-2">

                                <a
                                    href="{{ route('orders.show', $order) }}"
                                    class="inline-flex items-center justify-center rounded-xl border border-border bg-white px-3 py-2 text-xs font-semibold text-accent transition hover:bg-surface">
                                    View
                                </a>

                                @can('orders.update')
                                <button
                                    type="button"
                                    wire:click="markReturned({{ $order->id }})"
                                    wire:loading.attr="disabled"
                                    wire:target="markReturned({{ $order->id }})"
                                    onclick="return confirm('Mark {{ $order->order_number }} as returned? This will return its inventory from the delivery agent to the source location.')"
                                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#FF7A3D] px-3 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-[#e9682f] disabled:cursor-not-allowed disabled:opacity-60">

                                    <svg
                                        wire:loading.remove
                                        wire:target="markReturned({{ $order->id }})"
                                        class="h-4 w-4"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="2"
                                            d="M3 12a9 9 0 1 0 3-6.7M3 4v6h6" />
                                    </svg>

                                    <svg
                                        wire:loading
                                        wire:target="markReturned({{ $order->id }})"
                                        class="h-4 w-4 animate-spin"
                                        fill="none"
                                        viewBox="0 0 24 24">
                                        <circle
                                            class="opacity-25"
                                            cx="12"
                                            cy="12"
                                            r="10"
                                            stroke="currentColor"
                                            stroke-width="4" />

                                        <path
                                            class="opacity-75"
                                            fill="currentColor"
                                            d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />
                                    </svg>

                                    <span wire:loading.remove wire:target="markReturned({{ $order->id }})">
                                        Mark Returned
                                    </span>

                                    <span wire:loading wire:target="markReturned({{ $order->id }})">
                                        Returning...
                                    </span>

                                </button>
                                @endcan

                            </div>

                        </td>

                    </tr>

                    @empty

                    <tr>
                        <td colspan="6" class="px-5 py-14 text-center">

                            <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-green-50 text-green-600">

                                <svg
                                    class="h-7 w-7"
                                    fill="none"
                                    stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="2"
                                        d="M5 13l4 4L19 7" />
                                </svg>

                            </div>

                            <h3 class="mt-4 text-lg font-bold text-accent">
                                No failed deliveries
                            </h3>

                            <p class="mt-1 text-sm text-muted">
                                There are no orders currently waiting to be returned.
                            </p>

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