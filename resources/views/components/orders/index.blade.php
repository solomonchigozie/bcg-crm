<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use Livewire\Attributes\Layout;
use Livewire\WithPagination;
use Livewire\Component;
use App\Services\OrderWhatsAppFormatter;
use App\Models\Customer;
use App\Models\DeliveryAgent;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;

new
    #[Layout('components.layouts.app')]
    class extends Component
    {
        use WithPagination;

        public string $search = '';

        public string $status = '';

        public string $dateFilter = '';

        public int $perPage = 20;
        public string $productId = '';

        public string $stateFilter = '';

        public string $salesRepId = '';

        public string $deliveryAgentId = '';

        public string $dateFrom = '';

        public string $dateTo = '';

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
            if ($this->dateFilter !== 'custom') {
                $this->reset(['dateFrom', 'dateTo']);
            }

            $this->resetPage();
        }

        public function updatedProductId(): void
        {
            $this->resetPage();
        }

        public function updatedStateFilter(): void
        {
            $this->resetPage();
        }

        public function updatedSalesRepId(): void
        {
            $this->resetPage();
        }

        public function updatedDeliveryAgentId(): void
        {
            $this->resetPage();
        }

        public function updatedDateFrom(): void
        {
            $this->resetPage();
        }

        public function updatedDateTo(): void
        {
            $this->resetPage();
        }

        public function clearFilters(): void
        {
            $this->reset([
                'search',
                'status',
                'dateFilter',
                'dateFrom',
                'dateTo',
                'productId',
                'stateFilter',
                'salesRepId',
                'deliveryAgentId',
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


        private function applyOrderFilters($query, bool $includeStatus = true): void
        {
            // Search
            $query->when($this->search !== '', function ($query) {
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
            });

            // Status: excluded when calculating status card counts
            if ($includeStatus) {
                $query->when($this->status !== '', function ($query) {
                    $query->where('status', $this->status);
                });
            }

            // Date filters
            $query->when($this->dateFilter !== '', function ($query) {
                switch ($this->dateFilter) {
                    case 'today':
                        $query->whereDate('created_at', today());
                        break;

                    case 'yesterday':
                        $query->whereDate('created_at', today()->subDay());
                        break;

                    case '7_days':
                        $query->where('created_at', '>=', now()->subDays(7));
                        break;

                    case 'this_week':
                        $query->whereBetween('created_at', [
                            now()->startOfWeek(),
                            now()->endOfWeek(),
                        ]);
                        break;

                    case 'last_week':
                        $lastWeek = now()->subWeek();

                        $query->whereBetween('created_at', [
                            $lastWeek->startOfWeek(),
                            $lastWeek->endOfWeek(),
                        ]);
                        break;

                    case 'this_month':
                        $query->whereBetween('created_at', [
                            now()->startOfMonth(),
                            now()->endOfMonth(),
                        ]);
                        break;

                    case 'last_month':
                        $lastMonth = now()->subMonth();

                        $query->whereBetween('created_at', [
                            $lastMonth->startOfMonth(),
                            $lastMonth->endOfMonth(),
                        ]);
                        break;

                    case 'this_year':
                        $query->whereBetween('created_at', [
                            now()->startOfYear(),
                            now()->endOfYear(),
                        ]);
                        break;

                    case 'custom':
                        if ($this->dateFrom !== '') {
                            $query->whereDate('created_at', '>=', $this->dateFrom);
                        }

                        if ($this->dateTo !== '') {
                            $query->whereDate('created_at', '<=', $this->dateTo);
                        }
                        break;
                }
            });

            // Exact product
            $query->when($this->productId !== '', function ($query) {
                $query->whereHas('items', function ($itemQuery) {
                    $itemQuery->where('product_id', $this->productId);
                });
            });

            // Customer state
            $query->when($this->stateFilter !== '', function ($query) {
                $query->whereHas('customer', function ($customerQuery) {
                    $customerQuery->where('state', $this->stateFilter);
                });
            });

            // Sales representative
            $query->when($this->salesRepId !== '', function ($query) {
                $query->where('assigned_user_id', $this->salesRepId);
            });

            // Delivery agent
            $query->when($this->deliveryAgentId !== '', function ($query) {
                $query->where('delivery_agent_id', $this->deliveryAgentId);
            });
        }



        public function render()
        {
            // Base query: only retrieve orders the current user is allowed to see.
            $visibleOrders = Order::query()
                ->when(
                    ! auth()->user()->can('orders.view_all'),
                    function ($query) {
                        $query->where('assigned_user_id', auth()->id());
                    }
                );

            // Status counts use every active filter EXCEPT the selected status.
            $statusCountQuery = clone $visibleOrders;

            $this->applyOrderFilters($statusCountQuery, false);

            $statusCounts = $statusCountQuery
                ->selectRaw('status, COUNT(*) as count')
                ->groupBy('status')
                ->pluck('count', 'status');

            // Only show filter options associated with visible orders.
            $visibleOrderIds = (clone $visibleOrders)->select('id');

            $products = Product::query()
                ->whereIn(
                    'id',
                    OrderItem::query()
                        ->whereIn('order_id', clone $visibleOrderIds)
                        ->whereNotNull('product_id')
                        ->select('product_id')
                        ->distinct()
                )
                ->orderBy('name')
                ->get(['id', 'name', 'sku']);

            $states = Customer::query()
                ->whereIn(
                    'id',
                    (clone $visibleOrders)
                        ->whereNotNull('customer_id')
                        ->select('customer_id')
                )
                ->whereNotNull('state')
                ->where('state', '!=', '')
                ->distinct()
                ->orderBy('state')
                ->pluck('state');

            $salesReps = User::query()
                ->whereIn(
                    'id',
                    (clone $visibleOrders)
                        ->whereNotNull('assigned_user_id')
                        ->select('assigned_user_id')
                        ->distinct()
                )
                ->orderBy('name')
                ->get(['id', 'name']);

            $deliveryAgents = DeliveryAgent::query()
                ->whereIn(
                    'id',
                    (clone $visibleOrders)
                        ->whereNotNull('delivery_agent_id')
                        ->select('delivery_agent_id')
                        ->distinct()
                )
                ->orderBy('name')
                ->get(['id', 'name']);

            // Main orders query uses the same filters, including status.
            $orders = (clone $visibleOrders)->with([
                'customer',
                'offer',
                'assignedTo',
                'salesAssignedBy',
                'statusHistory' => fn ($query) => $query->latest()->limit(1),
            ]);

            $this->applyOrderFilters($orders);

            $orders = $orders
                ->latest()
                ->paginate($this->perPage);

            return $this->view([
                'orders' => $orders,
                'statuses' => array_values(array_filter(
                    OrderStatus::cases(),
                    fn (OrderStatus $status) => $status !== OrderStatus::DELIVERED_NOT_REMITTED,
                )),
                'statusCounts' => $statusCounts,
                'products' => $products,
                'states' => $states,
                'salesReps' => $salesReps,
                'deliveryAgents' => $deliveryAgents,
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
                class="inline-flex items-center justify-center rounded-lg border border-border bg-white px-3 py-1.5 text-sm font-semibold text-accent shadow-sm transition hover:bg-surface">
                Import Orders
            </a>

            <a
                href="{{ route('orders.create') }}"
                wire:navigate
                class="inline-flex items-center justify-center rounded-lg bg-primary px-3 py-1.5 text-sm font-semibold text-white shadow-sm hover:bg-primary-dark">
                + Add Order
            </a>

            @endcan
            <a
                href="{{ route('dashboard') }}"
                class="inline-flex items-center justify-center rounded-xl border border-border bg-white px-3 py-1.5 text-sm font-semibold text-accent transition hover:bg-surface">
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
    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-6">

        @foreach ($statuses as $orderStatus)
        @php
        $statusValue = $orderStatus->value;
        $isActive = $status === $statusValue;
        $count = $statusCounts[$statusValue] ?? 0;
        @endphp

        <button
            type="button"
            wire:key="status-card-{{ $statusValue }}"
            wire:click="$set('status', '{{ $statusValue }}')"
            class="flex min-w-0 items-center gap-3 rounded-xl border px-3 py-2.5 text-left transition
                {{ $isActive
                    ? 'border-primary bg-primary-light ring-1 ring-primary/20'
                    : 'border-border bg-white hover:border-primary/40 hover:bg-surface' }}">


            <span class="min-w-0 text-xs font-semibold leading-tight
                {{ $isActive ? 'text-primary-dark' : 'text-muted' }}">
                {{ $orderStatus->label() }}
            </span>
            <span class="text-xs font-bold tabular-nums
                {{ $isActive ? 'text-primary-dark' : 'text-accent' }}">
                {{ $count }}
            </span>
        </button>
        @endforeach

    </div>




    {{-- Filters --}}
    <div class="w-full min-w-0 overflow-hidden rounded-2xl border border-border bg-white p-3 sm:p-4 shadow-sm">

        <div class="grid w-full min-w-0 grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">

            {{-- Search --}}
            <div class="min-w-0 xl:col-span-2">
                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Search order number, customer or phone..."
                    class="h-11 w-full min-w-0 max-w-full rounded-xl border border-border bg-white px-4 text-sm text-accent outline-none transition placeholder:text-muted-light focus:border-primary focus:ring-2 focus:ring-primary/10" />
            </div>

            {{-- Date --}}
            <select
                wire:model.live="dateFilter"
                class="h-11 w-full min-w-0 max-w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary/10">
                <option value="">All dates</option>
                <option value="today">Today</option>
                <option value="yesterday">Yesterday</option>
                <option value="7_days">Past 7 days</option>
                <option value="this_week">This week</option>
                <option value="last_week">Last week</option>
                <option value="this_month">This month</option>
                <option value="last_month">Last month</option>
                <option value="this_year">This year</option>
                <option value="custom">Custom date range</option>
            </select>

            {{-- Status --}}
            <select
                wire:model.live="status"
                class="h-11 w-full min-w-0 max-w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary/10">
                <option value="">All statuses</option>

                @foreach ($statuses as $orderStatus)
                <option value="{{ $orderStatus->value }}">
                    {{ $orderStatus->label() }}
                </option>
                @endforeach
            </select>

            {{-- Product --}}
            <select
                wire:model.live="productId"
                class="h-11 w-full min-w-0 max-w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary/10">
                <option value="">All products</option>

                @foreach ($products as $product)
                <option value="{{ $product->id }}">
                    {{ $product->name }}
                    @if ($product->sku)
                    ({{ $product->sku }})
                    @endif
                </option>
                @endforeach
            </select>

            {{-- Customer State --}}
            <select
                wire:model.live="stateFilter"
                class="h-11 w-full min-w-0 max-w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary/10">
                <option value="">All states</option>

                @foreach ($states as $state)
                <option value="{{ $state }}">{{ $state }}</option>
                @endforeach
            </select>

            {{-- Sales Rep --}}
            <select
                wire:model.live="salesRepId"
                class="h-11 w-full min-w-0 max-w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary/10">
                <option value="">All sales reps</option>

                @foreach ($salesReps as $salesRep)
                <option value="{{ $salesRep->id }}">
                    {{ $salesRep->name }}
                </option>
                @endforeach
            </select>

            {{-- Delivery Agent --}}
            <select
                wire:model.live="deliveryAgentId"
                class="h-11 w-full min-w-0 max-w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary/10">
                <option value="">All delivery agents</option>

                @foreach ($deliveryAgents as $agent)
                <option value="{{ $agent->id }}">
                    {{ $agent->name }}
                </option>
                @endforeach
            </select>

        </div>

        {{-- Custom Date Range --}}
        @if ($dateFilter === 'custom')
        <div class="mt-3 grid w-full min-w-0 grid-cols-1 gap-3 sm:grid-cols-2">

            <div class="min-w-0">
                <label class="mb-1.5 block text-xs font-semibold text-muted">
                    From date
                </label>

                <input
                    type="date"
                    wire:model.live="dateFrom"
                    class="h-11 w-full min-w-0 max-w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary/10" />
            </div>

            <div class="min-w-0">
                <label class="mb-1.5 block text-xs font-semibold text-muted">
                    To date
                </label>

                <input
                    type="date"
                    wire:model.live="dateTo"
                    min="{{ $dateFrom ?: '' }}"
                    class="h-11 w-full min-w-0 max-w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary/10" />
            </div>

        </div>
        @endif

        {{-- Active Filters / Clear --}}
        @if (
        $search ||
        $status ||
        $dateFilter ||
        $productId ||
        $stateFilter ||
        $salesRepId ||
        $deliveryAgentId
        )
        <div class="mt-3 flex justify-end border-t border-border pt-3">

            <button
                type="button"
                wire:click="clearFilters"
                class="inline-flex items-center gap-2 rounded-lg border border-border px-4 py-2 text-sm font-semibold text-muted transition hover:bg-surface hover:text-accent">
                Clear all filters
            </button>

        </div>
        @endif

    </div>





    {{-- Orders table --}}
    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

        <div class="overflow-x-auto">

            <table class="w-full min-w-[900px]">


                <thead>
                    <tr class="border-b border-border bg-surface text-left">
                        <th class="px-3 py-2.5 text-[10px] font-bold uppercase tracking-wide text-muted">
                            Order
                        </th>
                        <th class="px-3 py-2.5 text-[10px] font-bold uppercase tracking-wide text-muted">
                            Contact
                        </th>
                        <th class="px-3 py-2.5 text-[10px] font-bold uppercase tracking-wide text-muted">
                            Customer
                        </th>
                        <th class="px-3 py-2.5 text-[10px] font-bold uppercase tracking-wide text-muted">
                            Offer
                        </th>
                        <th class="px-3 py-2.5 text-[10px] font-bold uppercase tracking-wide text-muted">
                            Status
                        </th>
                        <th class="px-3 py-2.5 text-[10px] font-bold uppercase tracking-wide text-muted">
                            Source
                        </th>
                        <th class="px-3 py-2.5 text-[10px] font-bold uppercase tracking-wide text-muted">
                            Sales Rep
                        </th>
                        <th class="px-3 py-2.5 text-right text-[10px] font-bold uppercase tracking-wide text-muted">
                            Actions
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

                    // Shorten order reference
                    $orderNumber = $order->order_number;
                    $shortOrderNumber = strlen($orderNumber) > 14
                    ? substr($orderNumber, 0, 7) . '...' . substr($orderNumber, -4)
                    : $orderNumber;

                    // Normalize Nigerian phone number for WhatsApp and calling
                    $phone = preg_replace('/\D/', '', $order->customer->phone ?? '');
                    $whatsphone = preg_replace('/\D/', '', $order->whatsapp_number ?? '');

                    $whatsappPhone = str_starts_with($whatsphone, '0')
                    ? '234' . substr($whatsphone, 1)
                    : $whatsphone;

                    $editableStatuses = [
                    'new',
                    'pending_confirmation',
                    'not_picking_calls',
                    'switched_off',
                    'rescheduled',
                    'confirmed',
                    'processing',
                    'assigned',
                    'out_for_delivery',
                    ];

                    $canEditOrder = in_array($order->status, $editableStatuses, true);
                    @endphp

                    <tr class="transition hover:bg-surface/60">


                        {{-- Order --}}
                        <td class="whitespace-nowrap px-3 py-2.5">
                            <a
                                href="{{ route('orders.show', $order) }}"
                                title="{{ $order->order_number }}"
                                class="text-xs font-bold text-accent transition hover:text-primary-dark">
                                {{ $shortOrderNumber }}
                            </a>

                            <p class="mt-0.5 text-[10px] text-muted">
                                {{ $order->created_at->format('d M Y, h:i A') }}
                            </p>
                        </td>

                        {{-- Contact --}}
                        <td class="whitespace-nowrap px-3 py-2.5">
                            <div class="flex items-center gap-1.5">

                                <a
                                    href="tel:{{ $phone }}"
                                    title="Call customer"
                                    class="inline-flex h-7 w-7 items-center justify-center rounded-lg border border-border text-muted transition hover:border-secondary hover:bg-secondary-light hover:text-secondary">
                                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M3 5a2 2 0 012-2h3.28a1 1 0 01.95.68l1.5 4.5a1 1 0 01-.5 1.16l-2.1 1.26a11 11 0 004.83 4.83l1.26-2.1a1 1 0 011.16-.5l4.5 1.5a1 1 0 01.68.95V19a2 2 0 01-2 2h-1C9.16 21 3 14.84 3 7V5z" />
                                    </svg>
                                </a>

                                @if(!empty($order->whatsapp_number)) 
                                <a
                                    href="https://wa.me/{{ $whatsappPhone }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    title="Chat on WhatsApp"
                                    class="inline-flex h-7 w-7 items-center justify-center rounded-lg border border-border text-green-600 transition hover:border-green-300 hover:bg-green-50">
                                    <svg class="h-3.5 w-3.5" fill="currentColor" viewBox="0 0 24 24">
                                        <path d="M20.52 3.48A11.87 11.87 0 0012.05 0C5.45 0 .08 5.37.08 11.97c0 2.11.55 4.17 1.59 5.99L0 24l6.2-1.63a11.96 11.96 0 005.85 1.49h.01c6.6 0 11.97-5.37 11.97-11.97a11.9 11.9 0 00-3.51-8.41ZM12.06 21.8a9.9 9.9 0 01-5.04-1.38l-.36-.21-3.68.97.98-3.59-.23-.37a9.88 9.88 0 01-1.52-5.25c0-5.45 4.44-9.89 9.9-9.89a9.83 9.83 0 017 2.9 9.83 9.83 0 012.89 7c0 5.46-4.44 9.9-9.9 9.9Zm5.43-7.41c-.3-.15-1.77-.87-2.04-.97-.28-.1-.48-.15-.68.15-.2.3-.78.97-.96 1.17-.18.2-.35.22-.65.07-.3-.15-1.27-.47-2.42-1.5-.9-.8-1.51-1.78-1.69-2.08-.18-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.18.2-.3.3-.5.1-.2.05-.38-.03-.53-.07-.15-.67-1.62-.92-2.22-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.8.37-.28.3-1.04 1.02-1.04 2.49s1.07 2.88 1.22 3.08c.15.2 2.1 3.21 5.09 4.5.71.3 1.27.49 1.7.63.72.23 1.37.2 1.89.12.58-.09 1.77-.72 2.02-1.42.25-.7.18-1.3.18-1.42-.08-.13-.28-.2-.58-.35Z" />
                                    </svg>
                                </a>
                                @endif

                            </div>
                        </td>

                        {{-- Customer --}}
                        <td class="max-w-[160px] px-3 py-2.5">
                            <p
                                class="truncate text-xs font-semibold text-accent"
                                title="{{ $order->customer->name }}">
                                {{ $order->customer->name }}
                            </p>

                            <p class="mt-0.5 truncate text-[10px] text-muted">
                                {{ $order->customer->phone }} &middot; {{ $order->customer->state }}
                            </p>
                        </td>

                        {{-- Offer --}}
                        <td class="max-w-[180px] px-3 py-2.5">
                            <p class="truncate text-xs font-medium text-accent" title="{{ $order->offer_name }}">
                                {{ $order->offer_name }}
                            </p>

                            <p class="mt-0.5 text-xs font-bold text-accent">
                                &#8358;{{ number_format((float) $order->total_amount, 0) }}
                            </p>
                        </td>

                        {{-- Status and time in current status --}}
                        <td class="whitespace-nowrap px-3 py-2.5">
                            @php
                                $latestStatusEntry = $order->statusHistory->first();
                                $statusSince = $latestStatusEntry && $latestStatusEntry->status === $order->status
                                    ? $latestStatusEntry->created_at
                                    : $order->created_at;
                                $daysInStatus = max(0, (int) $statusSince->diffInDays(now()));
                                $statusAgeTitle = $latestStatusEntry && $latestStatusEntry->status === $order->status
                                    ? 'In this status since ' . $statusSince->format('d M Y, h:i A')
                                    : 'Estimated from order creation; no matching status history entry is available.';
                            @endphp
                            <span class="inline-flex rounded-full px-2 py-1 text-[10px] font-bold {{ $statusClasses }}">
                                {{ $order->statusLabel() }}
                            </span>
                            <p title="{{ $statusAgeTitle }}" class="mt-1 text-[10px] font-semibold text-muted">
                                {{ $daysInStatus }} {{ $daysInStatus === 1 ? 'day' : 'days' }} in status
                            </p>
                        </td>

                        {{-- Source --}}
                        <td class="whitespace-nowrap px-3 py-2.5">
                            <span class="text-xs font-medium text-accent">
                                {{ $order->source ?: 'Direct' }}
                            </span>
                        </td>

                        {{-- Sales Rep --}}
                        <td class="px-3 py-2.5">
                            @if ($order->assignedTo)
                            <p class="max-w-[120px] truncate text-xs font-semibold text-accent"
                                title="{{ $order->assignedTo->name }}">
                                {{ $order->assignedTo->name }}
                            </p>

                            <p class="mt-0.5 text-[10px] text-muted">
                                {{ $order->sales_assigned_by ? 'Manual' : 'Automatic' }}
                            </p>
                            @else
                            <span class="text-[10px] font-semibold text-muted">
                                Unassigned
                            </span>
                            @endif
                        </td>

                        {{-- Actions --}}
                        <td class="whitespace-nowrap px-3 py-2.5 text-right">
                            <div class="flex items-center justify-end gap-1.5">

                                {{-- Copy WhatsApp order details --}}
                                <button
                                    type="button"
                                    wire:click="copyWhatsAppMessage({{ $order->id }})"
                                    title="Copy order details"
                                    class="inline-flex h-7 w-7 items-center justify-center rounded-lg border border-border text-muted transition hover:border-primary hover:bg-primary-light hover:text-primary">
                                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <rect x="8" y="8" width="13" height="13" rx="2"
                                            stroke-width="2" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M16 8V5a2 2 0 00-2-2H5a2 2 0 00-2 2v9a2 2 0 002 2h3" />
                                    </svg>
                                </button>

                                {{-- Edit order --}}
                                @can('orders.update')
                                @if ($canEditOrder)
                                <a
                                    href="{{ route('orders.edit', $order) }}"
                                    title="Edit order"
                                    class="inline-flex h-7 w-7 items-center justify-center rounded-lg border border-border text-muted transition hover:border-secondary hover:bg-secondary-light hover:text-secondary">
                                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 20h9M16.5 3.5a2.12 2.12 0 013 3L8 18l-4 1 1-4 11.5-11.5z" />
                                    </svg>
                                </a>
                                @endif
                                @endcan

                                {{-- View order --}}
                                <a
                                    href="{{ route('orders.show', $order) }}"
                                    title="View order"
                                    class="inline-flex h-7 w-7 items-center justify-center rounded-lg border border-border text-muted transition hover:border-primary hover:bg-primary-light hover:text-primary">
                                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                    </svg>
                                </a>

                            </div>
                        </td>

                    </tr>


                    @empty

                    <tr>
                        <td colspan="8" class="px-6 py-16 text-center">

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