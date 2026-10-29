<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use Livewire\Attributes\Layout;
use Livewire\WithPagination;
use Livewire\Component;
use App\Services\OrderWhatsAppFormatter;

new
    #[Layout('components.layouts.app')]
    class extends Component
    {
        use WithPagination;

        public string $search = '';

        public string $status = '';

        public string $dateFilter = '';

        public int $perPage = 20;

        public function updatedSearch(): void
        {
            $this->resetPage();
        }

        public function updatedStatus(): void
        {
            $this->resetPage();
        }

        public function updatedDateFilter(): void
        {
            $this->resetPage();
        }

        public function clearFilters(): void
        {
            $this->reset([
                'search',
                'status',
                'dateFilter',
            ]);

            $this->resetPage();
        }

        public function cancelOrder(int $orderId): void
        {
            $this->authorize('orders.update');

            $order = Order::findOrFail($orderId);

            if (in_array($order->status, [
                OrderStatus::DELIVERED->value,
                OrderStatus::CANCELLED->value,
                OrderStatus::RETURNED->value,
            ], true)) {
                session()->flash(
                    'error',
                    'This order can no longer be cancelled.'
                );

                return;
            }

            $order->update([
                'status' => OrderStatus::CANCELLED->value,
            ]);

            $order->statusHistory()->create([
                'status' => OrderStatus::CANCELLED->value,
                'note' => 'Order cancelled from the Orders screen.',
                'changed_by' => auth()->id(),
            ]);

            session()->flash(
                'success',
                "Order {$order->order_number} has been cancelled."
            );
        }

        public function render()
        {
            $statusCounts = Order::query()
                ->when(
                    ! auth()->user()->can('orders.view_all'),
                    function ($query) {
                        $query->where('assigned_user_id', auth()->id());
                    }
                )
                ->selectRaw('status, COUNT(*) as count')
                ->groupBy('status')
                ->pluck('count', 'status');

            $orders = Order::query()
                ->with([
                    'customer',
                    'offer',
                    'assignedTo',
                    'salesAssignedBy',
                ])
                ->when(
                    ! auth()->user()->can('orders.view_all'),
                    function ($query) {
                        $query->where('assigned_user_id', auth()->id());
                    }
                )
                ->when($this->search !== '', function ($query) {
                    $search = trim($this->search);

                    $query->where(function ($query) use ($search) {
                        $query
                            ->where('order_number', 'like', "%{$search}%")
                            ->orWhere('offer_name', 'like', "%{$search}%")
                            ->orWhereHas('customer', function ($customerQuery) use ($search) {
                                $customerQuery
                                    ->where('name', 'like', "%{$search}%")
                                    ->orWhere('phone', 'like', "%{$search}%");
                            });
                    });
                })
                ->when($this->status !== '', function ($query) {
                    $query->where('status', $this->status);
                })
                ->when($this->dateFilter === 'today', function ($query) {
                    $query->whereDate('created_at', today());
                })
                ->when($this->dateFilter === 'yesterday', function ($query) {
                    $query->whereDate('created_at', today()->subDay());
                })
                ->when($this->dateFilter === '7_days', function ($query) {
                    $query->where('created_at', '>=', now()->subDays(7));
                })
                ->latest()
                ->paginate($this->perPage);

            return $this->view([
                'orders' => $orders,
                'statuses' => OrderStatus::cases(),
                'statusCounts' => $statusCounts,
            ]);
        }

        public function copyWhatsAppMessage(int $orderId): void
        {
            $order = Order::with([
                'customer',
                'items',
            ])->findOrFail($orderId);

            $message = app(OrderWhatsAppFormatter::class)->format($order);

            $this->dispatch(
                'copy-whatsapp-order',
                message: $message,
                orderId: $orderId
            );
        }
    };
?>

<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <div class="flex items-center gap-2 text-sm text-muted">
                <a
                    href="{{ route('dashboard') }}"
                    class="transition hover:text-accent">
                    Workspace
                </a>

                <span>/</span>

                <span class="text-accent">Orders</span>
            </div>

            <h1 class="mt-2 text-2xl font-bold tracking-tight text-accent">
                Orders
            </h1>

            <p class="mt-1 text-sm text-muted">
                Manage incoming orders, confirmations and fulfilment.
            </p>
        </div>

        <div class="flex items-center gap-2">
            @can('orders.create')

            <a
                href="{{ route('orders.import') }}"
                wire:navigate
                class="inline-flex items-center justify-center rounded-lg border border-border bg-white px-4 py-2.5 text-sm font-semibold text-accent shadow-sm transition hover:bg-surface">
                Import Orders
            </a>

            <a
                href="{{ route('orders.create') }}"
                wire:navigate
                class="inline-flex items-center justify-center rounded-lg bg-primary px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-primary-dark">
                + Add Order
            </a>

            @endcan
            <a
                href="{{ route('dashboard') }}"
                class="inline-flex items-center justify-center rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-semibold text-accent transition hover:bg-surface">
                Dashboard
            </a>
        </div>
    </div>

    {{-- Flash messages --}}
    @if (session('success'))
    <div class="rounded-xl border border-secondary/20 bg-secondary-light px-4 py-3 text-sm font-medium text-secondary-dark">
        {{ session('success') }}
    </div>
    @endif

    @if (session('error'))
    <div class="rounded-xl border border-danger/20 bg-red-50 px-4 py-3 text-sm font-medium text-danger">
        {{ session('error') }}
    </div>
    @endif

    {{-- Status overview --}}
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">

        @php
        $statusCards = [
        [
        'label' => 'New',
        'value' => OrderStatus::NEW->value,
        ],
        [
        'label' => 'Pending Confirmation',
        'value' => OrderStatus::PENDING_CONFIRMATION->value,
        ],
        [
        'label' => 'Confirmed',
        'value' => OrderStatus::CONFIRMED->value,
        ],
        [
        'label' => 'Out for Delivery',
        'value' => OrderStatus::OUT_FOR_DELIVERY->value,
        ],
        [
        'label' => 'Delivered-Not Remitted',
        'value' => OrderStatus::DELIVERED_NOT_REMITTED->value,
        ],
        [
        'label' => 'Delivered',
        'value' => OrderStatus::DELIVERED->value,
        ],
        ];
        @endphp

        @foreach ($statusCards as $card)
        <button
            type="button"
            wire:click="$set('status', '{{ $card['value'] }}')"
            class="rounded-2xl border border-border bg-white p-4 text-left transition hover:border-primary/40 hover:shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                {{ $card['label'] }}
            </p>

            <p class="mt-2 text-2xl font-bold text-accent">
                {{ $statusCounts[$card['value']] ?? 0 }}
            </p>
        </button>
        @endforeach

    </div>

    {{-- Filters --}}
    <div class="rounded-2xl border border-border bg-white p-4 shadow-sm">

        <div class="grid gap-3 lg:grid-cols-[1fr_220px_180px_auto]">

            {{-- Search --}}
            <div class="relative">
                <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                    <svg
                        class="h-5 w-5 text-muted-light"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2">
                        <circle cx="11" cy="11" r="8" />
                        <path d="m21 21-4.35-4.35" />
                    </svg>
                </div>

                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Search order number, customer or phone..."
                    class="h-11 w-full rounded-xl border border-border bg-white pl-10 pr-4 text-sm text-accent outline-none transition placeholder:text-muted-light focus:border-primary focus:ring-2 focus:ring-primary/10" />
            </div>

            {{-- Status --}}
            <select
                wire:model.live="status"
                class="h-11 rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/10">
                <option value="">All statuses</option>

                @foreach ($statuses as $orderStatus)
                <option value="{{ $orderStatus->value }}">
                    {{ $orderStatus->label() }}
                </option>
                @endforeach
            </select>

            {{-- Date --}}
            <select
                wire:model.live="dateFilter"
                class="h-11 rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/10">
                <option value="">All dates</option>
                <option value="today">Today</option>
                <option value="yesterday">Yesterday</option>
                <option value="7_days">Last 7 days</option>
            </select>

            {{-- Clear --}}
            @if ($search || $status || $dateFilter)
            <button
                type="button"
                wire:click="clearFilters"
                class="h-11 rounded-xl border border-border px-4 text-sm font-semibold text-muted transition hover:bg-surface hover:text-accent">
                Clear
            </button>
            @endif

        </div>
    </div>

    {{-- Orders table --}}
    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

        <div class="overflow-x-auto">

            <table class="w-full min-w-[1000px]">

                <thead>
                    <tr class="border-b border-border bg-surface text-left">
                        <th class="px-5 py-3.5 text-xs font-bold uppercase tracking-wide text-muted">
                            Order
                        </th>

                        <th class="px-5 py-3.5 text-xs font-bold uppercase tracking-wide text-muted">
                            Customer
                        </th>

                        <th class="px-5 py-3.5 text-xs font-bold uppercase tracking-wide text-muted">
                            Offer
                        </th>

                        <!-- <th class="px-5 py-3.5 text-xs font-bold uppercase tracking-wide text-muted">
                            Amount
                        </th> -->

                        <th class="px-5 py-3.5 text-xs font-bold uppercase tracking-wide text-muted">
                            Status
                        </th>

                        <th class="px-5 py-3.5 text-xs font-bold uppercase tracking-wide text-muted">
                            Source
                        </th>

                        <th class="px-5 py-3.5 text-xs font-bold uppercase tracking-wide text-muted">
                            Sales Assignee
                        </th>

                        <!-- <th class="px-5 py-3.5 text-xs font-bold uppercase tracking-wide text-muted">
                            Date
                        </th> -->

                        <th class="px-5 py-3.5 text-right text-xs font-bold uppercase tracking-wide text-muted">
                            Action
                        </th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-border">

                    @forelse ($orders as $order)

                    @php
                    $statusClasses = match ($order->status) {
                    'new' => 'bg-primary-light text-primary-dark',
                    'pending_confirmation' => 'bg-amber-50 text-amber-700',
                    'confirmed' => 'bg-secondary-light text-secondary-dark',
                    'processing' => 'bg-blue-50 text-blue-700',
                    'assigned' => 'bg-violet-50 text-violet-700',
                    'out_for_delivery' => 'bg-indigo-50 text-indigo-700',
                    'delivered_not_remitted' => 'bg-amber-50 text-amber-700',
                    'delivered' => 'bg-green-50 text-green-700',
                    'failed_delivery' => 'bg-red-50 text-red-700',
                    'returned' => 'bg-orange-50 text-orange-700',
                    'cancelled' => 'bg-gray-100 text-gray-600',
                    default => 'bg-gray-100 text-gray-600',
                    };
                    @endphp

                    <tr class="transition hover:bg-surface/60">

                        {{-- Order --}}
                        <td class="px-5 py-4">
                            <a
                                href="{{ route('orders.show', $order) }}"
                                class="font-bold text-accent transition hover:text-primary-dark">
                                {{ $order->order_number }}
                            </a>

                            <!-- <p class="mt-1 text-xs text-muted">
                                #{{ $order->id }}
                            </p> -->
                            <p class="text-xs font-medium mt-1 text-muted">
                                {{ $order->created_at->format('d M Y') }} {{ $order->created_at->format('h:i A') }}
                            </p>

                            <!-- <p class="mt-1 text-xs text-muted">
                                {{ $order->created_at->format('h:i A') }}
                            </p> -->
                        </td>

                        {{-- Customer --}}
                        <td class="px-5 py-4">
                            <p class="font-semibold text-accent">
                                {{ $order->customer->name }}
                            </p>

                            <p class="mt-1 text-xs text-muted">
                                {{ $order->customer->phone }} | {{ $order->customer->state }}
                            </p>
                        </td>

                        {{-- Offer --}}
                        <td class="max-w-[240px] px-5 py-4">
                            <p class="truncate text-sm font-medium text-accent">
                                {{ $order->offer_name }}
                            </p>

                            @if ($order->offer)
                            <!-- <p class="mt-1 text-xs text-muted">
                                Offer #{{ $order->offer->id }}
                            </p> -->
                            @endif

                            <p class="font-bold text-accent">
                                ₦{{ number_format((float) $order->total_amount, 2) }}
                            </p>
                        </td>

                        {{-- Amount --}}
                        <!-- <td class="px-5 py-4">
                            <p class="font-bold text-accent">
                                ₦{{ number_format((float) $order->total_amount, 2) }}
                            </p>

                            <p class="mt-1 text-xs text-muted">
                                {{ ucwords(str_replace('_', ' ', $order->payment_status)) }}
                            </p>
                        </td> -->

                        {{-- Status --}}
                        <td class="px-5 py-4">
                            <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-bold {{ $statusClasses }}">
                                {{ $order->statusLabel() }}
                            </span>
                        </td>

                        {{-- Source --}}
                        <td class="px-5 py-4">
                            <span class="text-sm font-medium text-accent">
                                {{ $order->source ?: 'Direct' }}
                            </span>
                        </td>

                        {{-- Sales Assignee --}}
                        <td class="px-5 py-4">

                            @if ($order->assignedTo)

                            <div class="flex items-center gap-2">

                                <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-primary-light text-xs font-bold text-primary-dark">
                                    {{ strtoupper(substr($order->assignedTo->name, 0, 1)) }}
                                </div>

                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-accent">
                                        {{ $order->assignedTo->name }}
                                    </p>

                                    @if ($order->sales_assigned_by)
                                    <p class="mt-0.5 text-[11px] text-muted">
                                        Manual
                                    </p>
                                    @else
                                    <p class="mt-0.5 text-[11px] text-muted">
                                        Automatic
                                    </p>
                                    @endif
                                </div>

                            </div>

                            @else

                            <span class="inline-flex rounded-full bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-500">
                                Unassigned
                            </span>

                            @endif

                        </td>

                        {{-- Date --}}
                        <!-- <td class="px-5 py-4">
                            <p class="text-sm font-medium text-accent">
                                {{ $order->created_at->format('d M Y') }}
                            </p>

                            <p class="mt-1 text-xs text-muted">
                                {{ $order->created_at->format('h:i A') }}
                            </p>
                        </td> -->

                        {{-- Action --}}
                        <td class="px-5 py-4 text-right">
                            <div class="flex items-center justify-end gap-2">
                                <button
                                    type="button"
                                    wire:click="copyWhatsAppMessage({{ $order->id }})"
                                    title="Copy order for WhatsApp"
                                    class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-gray-200 bg-white text-gray-600 transition hover:border-secondary hover:bg-secondary-light hover:text-secondary">
                                    <svg
                                        class="h-4 w-4 text-green-500"
                                        viewBox="0 0 24 24"
                                        fill="currentColor"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path
                                            d="M20.52 3.48A11.87 11.87 0 0 0 12.05 0C5.45 0 .08 5.37.08 11.97c0 2.11.55 4.17 1.59 5.99L0 24l6.2-1.63a11.96 11.96 0 0 0 5.85 1.49h.01c6.6 0 11.97-5.37 11.97-11.97a11.9 11.9 0 0 0-3.51-8.41ZM12.06 21.8a9.9 9.9 0 0 1-5.04-1.38l-.36-.21-3.68.97.98-3.59-.23-.37a9.88 9.88 0 0 1-1.52-5.25c0-5.45 4.44-9.89 9.9-9.89a9.83 9.83 0 0 1 7 2.9 9.83 9.83 0 0 1 2.89 7c0 5.46-4.44 9.9-9.9 9.9Zm5.43-7.41c-.3-.15-1.77-.87-2.04-.97-.28-.1-.48-.15-.68.15-.2.3-.78.97-.96 1.17-.18.2-.35.22-.65.07-.3-.15-1.27-.47-2.42-1.5-.9-.8-1.51-1.78-1.69-2.08-.18-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.18.2-.3.3-.5.1-.2.05-.38-.03-.53-.07-.15-.67-1.62-.92-2.22-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.8.37-.28.3-1.04 1.02-1.04 2.49s1.07 2.88 1.22 3.08c.15.2 2.1 3.21 5.09 4.5.71.3 1.27.49 1.7.63.72.23 1.37.2 1.89.12.58-.09 1.77-.72 2.02-1.42.25-.7.25-1.3.18-1.42-.08-.13-.28-.2-.58-.35Z" />
                                    </svg>

                                </button>

                                <a
                                    href="{{ route('orders.show', $order) }}"
                                    class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-gray-200 bg-white text-gray-600 transition hover:border-primary hover:bg-primary-light hover:text-primary"
                                    title="View order">
                                    <svg
                                        class="h-4 w-4"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="2"
                                            d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="2"
                                            d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                    </svg>
                                </a>
                            </div>

                            <!-- <a
                                href="{{ route('orders.show', $order) }}"
                                class="inline-flex items-center rounded-lg border border-border px-3 py-2 text-xs font-bold text-accent transition hover:bg-surface">
                                View
                            </a> -->

                        </td>

                    </tr>

                    @empty

                    <tr>
                        <td colspan="9" class="px-6 py-16 text-center">

                            <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-primary-light text-primary-dark">
                                <svg
                                    class="h-7 w-7"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="1.8">
                                    <path d="M6 2h12l2 5H4l2-5Z" />
                                    <path d="M4 7v13a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7" />
                                    <path d="M9 11h6" />
                                </svg>
                            </div>

                            <h3 class="mt-4 text-base font-bold text-accent">
                                No orders found
                            </h3>

                            <p class="mx-auto mt-1 max-w-sm text-sm text-muted">
                                Orders submitted through your sales pages will appear here.
                            </p>

                        </td>
                    </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        {{-- Pagination --}}
        @if ($orders->hasPages())
        <div class="border-t border-border px-5 py-4">
            {{ $orders->links() }}
        </div>
        @endif

    </div>

</div>
@script
<script>
    $wire.on('copy-whatsapp-order', async (event) => {
        try {
            await navigator.clipboard.writeText(event.message);

            const toast = document.createElement('div');

            toast.className =
                'fixed bottom-6 right-6 z-50 flex items-center gap-3 rounded-xl bg-gray-900 px-4 py-3 text-sm font-medium text-white shadow-xl';

            toast.innerHTML = `
                <svg
                    class="h-5 w-5 text-green-400"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M5 13l4 4L19 7"
                    />
                </svg>

                Order copied for WhatsApp
            `;

            document.body.appendChild(toast);

            setTimeout(() => {
                toast.remove();
            }, 2000);
        } catch (error) {
            console.error('Unable to copy order:', error);
        }
    });
</script>
@endscript