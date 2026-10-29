<?php

use App\Enums\OrderStatus;
use App\Models\DeliveryAgent;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Component;

new
    #[Layout('components.layouts.app')]
    class extends Component
    {
        public DeliveryAgent $deliveryAgent;

        public string $orderSearch = '';

        public string $orderStatus = '';

        public function mount(DeliveryAgent $deliveryAgent): void
        {
            $this->authorize('delivery.view');

            $this->deliveryAgent = $deliveryAgent->load([
                'location',
            ]);
        }

        public function updatedOrderSearch(): void
        {
            // Intentionally empty.
            // The query is reactive through Livewire.
        }

        public function updatedOrderStatus(): void
        {
            // Intentionally empty.
            // The query is reactive through Livewire.
        }

        public function render()
        {
            $orders = $this->deliveryAgent
                ->orders()
                ->with([
                    'customer',
                    'offer',
                ])
                ->when($this->orderSearch, function (Builder $query) {
                    $search = trim($this->orderSearch);

                    $query->where(function (Builder $query) use ($search) {
                        $query
                            ->where('order_number', 'like', "%{$search}%")
                            ->orWhereHas('customer', function (Builder $query) use ($search) {
                                $query
                                    ->where('name', 'like', "%{$search}%")
                                    ->orWhere('phone', 'like', "%{$search}%");
                            });
                    });
                })
                ->when($this->orderStatus, function (Builder $query) {
                    $query->where('status', $this->orderStatus);
                })
                ->latest('assigned_at')
                ->paginate(10);

            $baseOrders = $this->deliveryAgent
                ->orders();

            $assignedCount = (clone $baseOrders)
                ->where('status', OrderStatus::ASSIGNED->value)
                ->count();

            $outForDeliveryCount = (clone $baseOrders)
                ->where('status', OrderStatus::OUT_FOR_DELIVERY->value)
                ->count();

            $deliveredCount = (clone $baseOrders)
                ->where('status', OrderStatus::DELIVERED->value)
                ->count();

            $failedCount = (clone $baseOrders)
                ->where('status', OrderStatus::FAILED_DELIVERY->value)
                ->count();

            $returnedCount = (clone $baseOrders)
                ->where('status', OrderStatus::RETURNED->value)
                ->count();

            return $this->view([
                'orders' => $orders,
                'assignedCount' => $assignedCount,
                'outForDeliveryCount' => $outForDeliveryCount,
                'deliveredCount' => $deliveredCount,
                'failedCount' => $failedCount,
                'returnedCount' => $returnedCount,
            ]);
        }
    };
?>

<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">

        <div>
            <div class="flex items-center gap-2 text-sm text-muted">
                <a
                    href="{{ route('delivery-agents.index') }}"
                    class="transition hover:text-accent"
                >
                    Delivery Agents
                </a>

                <span>/</span>

                <span class="text-accent">
                    {{ $deliveryAgent->name }}
                </span>
            </div>

            <div class="mt-3 flex flex-wrap items-center gap-3">

                <h1 class="text-2xl font-bold tracking-tight text-accent">
                    {{ $deliveryAgent->name }}
                </h1>

                @if ($deliveryAgent->is_active)
                    <span class="rounded-full bg-green-50 px-3 py-1 text-xs font-bold text-green-700">
                        Active
                    </span>
                @else
                    <span class="rounded-full bg-gray-100 px-3 py-1 text-xs font-bold text-gray-600">
                        Inactive
                    </span>
                @endif

            </div>

            <p class="mt-1 text-sm text-muted">
                Delivery agent operations and order history.
            </p>
        </div>

        <a
            href="{{ route('delivery-agents.index') }}"
            class="inline-flex items-center justify-center rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-semibold text-accent transition hover:bg-surface"
        >
            ← Back to Delivery Agents
        </a>

    </div>


    {{-- Agent Information --}}
    <div class="rounded-2xl border border-border bg-white shadow-sm">

        <div class="border-b border-border px-5 py-4">
            <h2 class="font-bold text-accent">
                Agent Information
            </h2>
        </div>

        <div class="grid gap-5 p-5 sm:grid-cols-2 lg:grid-cols-4">

            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                    Phone
                </p>

                @if ($deliveryAgent->phone)
                    <a
                        href="tel:{{ $deliveryAgent->phone }}"
                        class="mt-1 block font-semibold text-accent hover:text-primary"
                    >
                        {{ $deliveryAgent->phone }}
                    </a>
                @else
                    <p class="mt-1 font-semibold text-accent">
                        —
                    </p>
                @endif
            </div>

            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                    Company
                </p>

                <p class="mt-1 font-semibold text-accent">
                    {{ $deliveryAgent->company ?: '—' }}
                </p>
            </div>

            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                    Vehicle
                </p>

                <p class="mt-1 font-semibold text-accent">
                    {{ $deliveryAgent->vehicle ?: '—' }}
                </p>
            </div>

            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                    Commission
                </p>

                <p class="mt-1 font-semibold text-accent">
                    ₦{{ number_format((float) ($deliveryAgent->commission ?? 0), 2) }}
                </p>
            </div>

        </div>

        @if ($deliveryAgent->address || $deliveryAgent->location)

            <div class="border-t border-border p-5">

                <div class="grid gap-5 sm:grid-cols-2">

                    @if ($deliveryAgent->address)
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                                Address
                            </p>

                            <p class="mt-1 text-sm font-medium text-accent">
                                {{ $deliveryAgent->address }}
                            </p>
                        </div>
                    @endif

                    @if ($deliveryAgent->location)
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                                Inventory Location
                            </p>

                            <p class="mt-1 font-semibold text-accent">
                                {{ $deliveryAgent->location->name }}
                            </p>

                            @if ($deliveryAgent->location->city || $deliveryAgent->location->state)
                                <p class="mt-1 text-sm text-muted">
                                    {{ $deliveryAgent->location->city }}

                                    @if ($deliveryAgent->location->city && $deliveryAgent->location->state)
                                        ,
                                    @endif

                                    {{ $deliveryAgent->location->state }}
                                </p>
                            @endif
                        </div>
                    @endif

                </div>

            </div>

        @endif

    </div>


    {{-- Operational Summary --}}
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">

        <div class="rounded-2xl border border-violet-200 bg-violet-50 p-5">
            <p class="text-xs font-semibold uppercase tracking-wide text-violet-600">
                Assigned
            </p>

            <p class="mt-2 text-2xl font-bold text-violet-700">
                {{ $assignedCount }}
            </p>

            <p class="mt-1 text-sm text-violet-600">
                Awaiting dispatch
            </p>
        </div>


        <div class="rounded-2xl border border-indigo-200 bg-indigo-50 p-5">
            <p class="text-xs font-semibold uppercase tracking-wide text-indigo-600">
                Out for Delivery
            </p>

            <p class="mt-2 text-2xl font-bold text-indigo-700">
                {{ $outForDeliveryCount }}
            </p>

            <p class="mt-1 text-sm text-indigo-600">
                Currently with agent
            </p>
        </div>


        <div class="rounded-2xl border border-green-200 bg-green-50 p-5">
            <p class="text-xs font-semibold uppercase tracking-wide text-green-600">
                Delivered
            </p>

            <p class="mt-2 text-2xl font-bold text-green-700">
                {{ $deliveredCount }}
            </p>

            <p class="mt-1 text-sm text-green-600">
                Successfully delivered
            </p>
        </div>


        <div class="rounded-2xl border border-red-200 bg-red-50 p-5">
            <p class="text-xs font-semibold uppercase tracking-wide text-red-600">
                Failed
            </p>

            <p class="mt-2 text-2xl font-bold text-red-700">
                {{ $failedCount }}
            </p>

            <p class="mt-1 text-sm text-red-600">
                Failed deliveries
            </p>
        </div>


        <div class="rounded-2xl border border-orange-200 bg-orange-50 p-5">
            <p class="text-xs font-semibold uppercase tracking-wide text-orange-600">
                Returned
            </p>

            <p class="mt-2 text-2xl font-bold text-orange-700">
                {{ $returnedCount }}
            </p>

            <p class="mt-1 text-sm text-orange-600">
                Returned orders
            </p>
        </div>

    </div>


    {{-- Orders --}}
    <div class="rounded-2xl border border-border bg-white shadow-sm">

        <div class="border-b border-border px-5 py-5">

            <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">

                <div>
                    <h2 class="font-bold text-accent">
                        Agent Orders
                    </h2>

                    <p class="mt-1 text-sm text-muted">
                        Orders currently or previously assigned to this delivery agent.
                    </p>
                </div>

            </div>


            {{-- Filters --}}
            <div class="mt-5 grid gap-4 md:grid-cols-[1fr_220px]">

                <div>

                    <label class="mb-1.5 block text-sm font-semibold text-accent">
                        Search Orders
                    </label>

                    <div class="relative">

                        <svg
                            class="pointer-events-none absolute left-3 top-1/2 h-5 w-5 -translate-y-1/2 text-gray-400"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="2"
                                d="m21 21-4.35-4.35m2.35-5.65a8 8 0 1 1-16 0 8 8 0 0 1 16 0z"
                            />
                        </svg>

                        <input
                            type="text"
                            wire:model.live.debounce.400ms="orderSearch"
                            placeholder="Order number, customer or phone..."
                            class="h-11 w-full rounded-xl border border-border bg-white pl-10 pr-3 text-sm text-accent outline-none transition placeholder:text-gray-400 focus:border-primary focus:ring-2 focus:ring-primary/10"
                        >

                    </div>

                </div>


                <div>

                    <label class="mb-1.5 block text-sm font-semibold text-accent">
                        Status
                    </label>

                    <select
                        wire:model.live="orderStatus"
                        class="h-11 w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/10"
                    >
                        <option value="">
                            All Statuses
                        </option>

                        @foreach (OrderStatus::cases() as $status)
                            <option value="{{ $status->value }}">
                                {{ ucwords(str_replace('_', ' ', $status->value)) }}
                            </option>
                        @endforeach

                    </select>

                </div>

            </div>

        </div>


        {{-- Table --}}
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
                            Offer
                        </th>

                        <th class="px-5 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                            Assigned
                        </th>

                        <th class="px-5 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                            Status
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

                        @php
                            $statusValue = $order->status instanceof OrderStatus
                                ? $order->status->value
                                : $order->status;

                            $statusClasses = match ($statusValue) {
                                'assigned' => 'bg-violet-50 text-violet-700',
                                'out_for_delivery' => 'bg-indigo-50 text-indigo-700',
                                'delivered' => 'bg-green-50 text-green-700',
                                'failed_delivery' => 'bg-red-50 text-red-700',
                                'returned' => 'bg-orange-50 text-orange-700',
                                'cancelled' => 'bg-gray-100 text-gray-600',
                                default => 'bg-gray-100 text-gray-600',
                            };
                        @endphp

                        <tr
                            wire:key="agent-order-{{ $order->id }}"
                            class="transition hover:bg-gray-50"
                        >

                            <td class="whitespace-nowrap px-5 py-4">

                                <a
                                    href="{{ route('orders.show', $order) }}"
                                    class="font-semibold text-accent transition hover:text-primary"
                                >
                                    {{ $order->order_number }}
                                </a>

                            </td>


                            <td class="px-5 py-4">

                                <p class="font-semibold text-accent">
                                    {{ $order->customer?->name ?? '—' }}
                                </p>

                                @if ($order->customer?->phone)
                                    <a
                                        href="tel:{{ $order->customer->phone }}"
                                        class="mt-1 block text-sm text-muted hover:text-primary"
                                    >
                                        {{ $order->customer->phone }}
                                    </a>
                                @endif

                            </td>


                            <td class="px-5 py-4">

                                <p class="font-medium text-accent">
                                    {{ $order->offer?->name ?? '—' }}
                                </p>

                            </td>


                            <td class="whitespace-nowrap px-5 py-4">

                                <p class="text-sm font-medium text-accent">
                                    {{ $order->assigned_at?->format('d M Y') ?? '—' }}
                                </p>

                                @if ($order->assigned_at)
                                    <p class="mt-1 text-xs text-muted">
                                        {{ $order->assigned_at->format('h:i A') }}
                                    </p>
                                @endif

                            </td>


                            <td class="whitespace-nowrap px-5 py-4">

                                <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-bold {{ $statusClasses }}">
                                    {{ ucwords(str_replace('_', ' ', $statusValue)) }}
                                </span>

                            </td>


                            <td class="whitespace-nowrap px-5 py-4 text-right">

                                <p class="font-bold text-accent">
                                    ₦{{ number_format((float) $order->total_amount, 2) }}
                                </p>

                            </td>


                            <td class="whitespace-nowrap px-5 py-4 text-right">

                                <a
                                    href="{{ route('orders.show', $order) }}"
                                    class="inline-flex items-center justify-center rounded-xl border border-border bg-white px-3 py-2 text-xs font-semibold text-accent transition hover:bg-surface"
                                >
                                    View Order
                                </a>

                            </td>

                        </tr>

                    @empty

                        <tr>

                            <td
                                colspan="7"
                                class="px-5 py-14 text-center"
                            >

                                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-gray-50 text-gray-400">

                                    <svg
                                        class="h-7 w-7"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="2"
                                            d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h7l5 5v11a2 2 0 01-2 2z"
                                        />
                                    </svg>

                                </div>

                                <h3 class="mt-4 text-lg font-bold text-accent">
                                    No orders found
                                </h3>

                                <p class="mt-1 text-sm text-muted">
                                    This agent has no orders matching the selected filters.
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