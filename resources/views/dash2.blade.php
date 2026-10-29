<x-layouts.app
    title="Dashboard"
    heading="Dashboard">

    @php
        $user = auth()->user();

        /*
        |--------------------------------------------------------------------------
        | Dashboard Access Levels
        |--------------------------------------------------------------------------
        |
        | dashboard.view = user may see operational dashboard information.
        |
        | orders.view_all = user may see company-wide order information.
        |
        | Users with dashboard.view but without orders.view_all only see
        | orders assigned to them.
        |
        */
        $canViewDashboard = $user->can('dashboard.view');
        $canViewAllOrders = $user->can('orders.view_all');

        /*
        |--------------------------------------------------------------------------
        | Basic Information
        |--------------------------------------------------------------------------
        */

        $today = now()->startOfDay();
        $tomorrow = now()->copy()->endOfDay();

        $companyName = config('app.name', 'BORDERSALES CRM');
    @endphp


    {{-- ================================================================ --}}
    {{-- NO DASHBOARD PERMISSION --}}
    {{-- ================================================================ --}}

    @if (! $canViewDashboard)

        <div class="mx-auto max-w-5xl py-8">

            <div class="overflow-hidden rounded-3xl border border-border bg-white shadow-sm">

                <div class="p-8 sm:p-10">

                    <div class="flex flex-col gap-8 sm:flex-row sm:items-center sm:justify-between">

                        <div>

                            <div class="flex h-14 w-14 items-center justify-center rounded-2xl bg-primary-light text-primary">
                                <svg
                                    class="h-7 w-7"
                                    fill="none"
                                    stroke="currentColor"
                                    viewBox="0 0 24 24"
                                >
                                    <path
                                        stroke="currentColor"
                                        stroke-width="1.7"
                                        d="M3 12h18M12 3v18"
                                    />
                                </svg>
                            </div>

                            <p class="mt-6 text-sm font-semibold text-secondary">
                                Welcome back
                            </p>

                            <h1 class="mt-1 text-3xl font-extrabold tracking-tight text-accent">
                                {{ $user->name }}
                            </h1>

                            <p class="mt-3 max-w-xl text-sm leading-6 text-muted">
                                Welcome to {{ $companyName }}. Your account is active and ready to use.
                            </p>

                        </div>


                        <div class="rounded-2xl border border-border bg-surface p-5 sm:min-w-[240px]">

                            <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                                Today
                            </p>

                            <p class="mt-2 text-lg font-extrabold text-accent">
                                {{ now()->format('l') }}
                            </p>

                            <p class="mt-1 text-sm font-medium text-muted">
                                {{ now()->format('F j, Y') }}
                            </p>

                            <div class="mt-4 border-t border-border pt-4">

                                <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                                    Current Time
                                </p>

                                <p class="mt-1 text-xl font-extrabold text-primary">
                                    {{ now()->format('g:i A') }}
                                </p>

                            </div>

                        </div>

                    </div>

                </div>


                <div class="grid border-t border-border sm:grid-cols-3">

                    <div class="border-b border-border p-5 sm:border-b-0 sm:border-r">
                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                            Account
                        </p>

                        <p class="mt-1 text-sm font-bold text-accent">
                            Active
                        </p>
                    </div>

                    <div class="border-b border-border p-5 sm:border-b-0 sm:border-r">
                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                            Access
                        </p>

                        <p class="mt-1 text-sm font-bold text-accent">
                            Standard
                        </p>
                    </div>

                    <div class="p-5">
                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                            System
                        </p>

                        <p class="mt-1 text-sm font-bold text-accent">
                            {{ $companyName }}
                        </p>
                    </div>

                </div>

            </div>

        </div>

    @else

        @php
            /*
            |--------------------------------------------------------------------------
            | Order Scope
            |--------------------------------------------------------------------------
            |
            | Top-level users:
            |     all orders
            |
            | Sales reps / assigned users:
            |     only orders assigned to them
            |
            */

            $orderScope = function ($query) use ($canViewAllOrders, $user) {
                if (! $canViewAllOrders) {
                    $query->where('assigned_user_id', $user->id);
                }

                return $query;
            };


            /*
            |--------------------------------------------------------------------------
            | Core Order Metrics
            |--------------------------------------------------------------------------
            */

            $todayOrders = $orderScope(
                \App\Models\Order::query()
            )
                ->whereBetween('created_at', [$today, $tomorrow])
                ->count();


            $todayDeliveredOrders = $orderScope(
                \App\Models\Order::query()
            )
                ->whereNotNull('delivered_at')
                ->whereBetween('delivered_at', [$today, $tomorrow])
                ->count();


            $todayFailed = $orderScope(
                \App\Models\Order::query()
            )
                ->whereNotNull('failed_delivery_at')
                ->whereBetween('failed_delivery_at', [$today, $tomorrow])
                ->count();


            $todayReturned = $orderScope(
                \App\Models\Order::query()
            )
                ->whereNotNull('returned_at')
                ->whereBetween('returned_at', [$today, $tomorrow])
                ->count();


            $todayCancelled = $orderScope(
                \App\Models\Order::query()
            )
                ->where('status', \App\Enums\OrderStatus::CANCELLED->value)
                ->whereBetween('created_at', [$today, $tomorrow])
                ->count();


            $todayConfirmed = $orderScope(
                \App\Models\Order::query()
            )
                ->whereNotNull('confirmed_at')
                ->whereBetween('confirmed_at', [$today, $tomorrow])
                ->count();


            /*
            |--------------------------------------------------------------------------
            | Operational Queues
            |--------------------------------------------------------------------------
            */

            $awaitingConfirmation = $orderScope(
                \App\Models\Order::query()
            )
                ->where(
                    'status',
                    \App\Enums\OrderStatus::PENDING_CONFIRMATION->value
                )
                ->count();


            $confirmedQueue = $orderScope(
                \App\Models\Order::query()
            )
                ->where(
                    'status',
                    \App\Enums\OrderStatus::CONFIRMED->value
                )
                ->count();


            $processingQueue = $orderScope(
                \App\Models\Order::query()
            )
                ->where(
                    'status',
                    \App\Enums\OrderStatus::PROCESSING->value
                )
                ->count();


            $assignedQueue = $orderScope(
                \App\Models\Order::query()
            )
                ->where(
                    'status',
                    \App\Enums\OrderStatus::ASSIGNED->value
                )
                ->count();


            $outForDelivery = $orderScope(
                \App\Models\Order::query()
            )
                ->where(
                    'status',
                    \App\Enums\OrderStatus::OUT_FOR_DELIVERY->value
                )
                ->count();


            $failedDeliveryQueue = $orderScope(
                \App\Models\Order::query()
            )
                ->where(
                    'status',
                    \App\Enums\OrderStatus::FAILED_DELIVERY->value
                )
                ->count();


            /*
            |--------------------------------------------------------------------------
            | Operational Rates
            |--------------------------------------------------------------------------
            */

            $confirmationRate = $todayOrders > 0
                ? ($todayConfirmed / $todayOrders) * 100
                : 0;


            $deliveryAttempts = $todayDeliveredOrders + $todayFailed;


            $deliverySuccessRate = $deliveryAttempts > 0
                ? ($todayDeliveredOrders / $deliveryAttempts) * 100
                : 0;


            /*
            |--------------------------------------------------------------------------
            | Pipeline
            |--------------------------------------------------------------------------
            */

            $pipelineStatuses = [
                'new' => [
                    'label' => 'New',
                    'class' => 'bg-gray-100 text-gray-700',
                ],

                'pending_confirmation' => [
                    'label' => 'Pending',
                    'class' => 'bg-yellow-50 text-yellow-700',
                ],

                'confirmed' => [
                    'label' => 'Confirmed',
                    'class' => 'bg-blue-50 text-blue-700',
                ],

                'processing' => [
                    'label' => 'Processing',
                    'class' => 'bg-purple-50 text-purple-700',
                ],

                'assigned' => [
                    'label' => 'Assigned',
                    'class' => 'bg-indigo-50 text-indigo-700',
                ],

                'out_for_delivery' => [
                    'label' => 'Out for Delivery',
                    'class' => 'bg-orange-50 text-orange-700',
                ],

                'delivered' => [
                    'label' => 'Delivered',
                    'class' => 'bg-green-50 text-green-700',
                ],

                'failed_delivery' => [
                    'label' => 'Failed',
                    'class' => 'bg-red-50 text-red-700',
                ],

                'returned' => [
                    'label' => 'Returned',
                    'class' => 'bg-orange-50 text-orange-700',
                ],

                'cancelled' => [
                    'label' => 'Cancelled',
                    'class' => 'bg-gray-100 text-gray-600',
                ],
            ];


            $pipelineCountsQuery = $orderScope(
                \App\Models\Order::query()
            )
                ->selectRaw('status, COUNT(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status');


            $pipelineCounts = $pipelineCountsQuery;


            /*
            |--------------------------------------------------------------------------
            | Recent Orders
            |--------------------------------------------------------------------------
            */

            $recentOrders = $orderScope(
                \App\Models\Order::query()
            )
                ->with([
                    'customer',
                    'offer',
                    'assignedTo',
                ])
                ->latest()
                ->limit(8)
                ->get();


            /*
            |--------------------------------------------------------------------------
            | Hourly Order Activity
            |--------------------------------------------------------------------------
            */

            $hourlyOrders = collect(range(0, 23))
                ->map(function ($hour) use ($today, $orderScope) {

                    $start = $today->copy()->addHours($hour);
                    $end = $start->copy()->addHour();

                    return [
                        'hour' => $start->format('g A'),

                        'orders' => $orderScope(
                            \App\Models\Order::query()
                        )
                            ->whereBetween(
                                'created_at',
                                [$start, $end]
                            )
                            ->count(),
                    ];
                });


            $maxHourlyOrders = max(
                1,
                $hourlyOrders->max('orders')
            );


            /*
            |--------------------------------------------------------------------------
            | Delivered Orders Summary
            |--------------------------------------------------------------------------
            |
            | This is intentionally order-based and does not expose revenue.
            |
            */

            $deliveredOrdersToday = $orderScope(
                \App\Models\Order::query()
            )
                ->whereNotNull('delivered_at')
                ->whereBetween(
                    'delivered_at',
                    [$today, $tomorrow]
                )
                ->with([
                    'customer',
                    'offer',
                ])
                ->latest('delivered_at')
                ->limit(5)
                ->get();


            /*
            |--------------------------------------------------------------------------
            | Inventory
            |--------------------------------------------------------------------------
            |
            | Inventory is company-wide operational information. Only show it
            | to users who can view all orders.
            |
            */

            $inventoryProducts = 0;
            $inventoryUnits = 0;
            $reservedUnits = 0;
            $availableUnits = 0;
            $lowStockProducts = collect();
            $lowStockCount = 0;

            if ($canViewAllOrders) {

                $inventoryByProduct = \App\Models\InventoryStock::query()
                    ->selectRaw('
                        product_id,
                        SUM(quantity) as total_quantity,
                        SUM(reserved_quantity) as total_reserved
                    ')
                    ->groupBy('product_id');


                $lowStockProducts = \App\Models\Product::query()
                    ->where('products.is_active', true)
                    ->leftJoinSub(
                        $inventoryByProduct,
                        'inventory_totals',
                        function ($join) {
                            $join->on(
                                'products.id',
                                '=',
                                'inventory_totals.product_id'
                            );
                        }
                    )
                    ->select([
                        'products.*',
                    ])
                    ->selectRaw('
                        COALESCE(inventory_totals.total_quantity, 0)
                        -
                        COALESCE(inventory_totals.total_reserved, 0)
                        AS available_stock
                    ')
                    ->whereRaw('
                        COALESCE(inventory_totals.total_quantity, 0)
                        -
                        COALESCE(inventory_totals.total_reserved, 0)
                        <= products.low_stock_threshold
                    ')
                    ->orderBy('available_stock')
                    ->limit(8)
                    ->get();


                $lowStockCount = \App\Models\Product::query()
                    ->where('products.is_active', true)
                    ->leftJoinSub(
                        $inventoryByProduct,
                        'inventory_totals',
                        function ($join) {
                            $join->on(
                                'products.id',
                                '=',
                                'inventory_totals.product_id'
                            );
                        }
                    )
                    ->whereRaw('
                        COALESCE(inventory_totals.total_quantity, 0)
                        -
                        COALESCE(inventory_totals.total_reserved, 0)
                        <= products.low_stock_threshold
                    ')
                    ->count();


                $inventoryProducts = \App\Models\Product::query()
                    ->where('is_active', true)
                    ->count();


                $inventoryUnits = \App\Models\InventoryStock::query()
                    ->sum('quantity');


                $reservedUnits = \App\Models\InventoryStock::query()
                    ->sum('reserved_quantity');


                $availableUnits = max(
                    0,
                    $inventoryUnits - $reservedUnits
                );
            }


            /*
            |--------------------------------------------------------------------------
            | User Label
            |--------------------------------------------------------------------------
            */

            $dashboardScopeLabel = $canViewAllOrders
                ? 'Company-wide operational overview'
                : 'Your assigned orders';
        @endphp


        <div class="space-y-8">

            {{-- ============================================================ --}}
            {{-- HEADER --}}
            {{-- ============================================================ --}}

            <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">

                <div>

                    <p class="text-sm font-medium text-secondary">
                        Welcome back, {{ $user->name }}.
                    </p>

                    <h2 class="mt-1 text-2xl font-extrabold tracking-tight text-accent sm:text-3xl">
                        Here's what's happening today.
                    </h2>

                    <p class="mt-2 text-sm text-muted">
                        {{ $dashboardScopeLabel }}
                    </p>

                </div>


                <div class="rounded-xl border border-border bg-white px-4 py-3 shadow-sm">

                    <p class="text-xs font-medium uppercase tracking-wide text-muted">
                        Today
                    </p>

                    <p class="mt-1 text-sm font-bold text-accent">
                        {{ now()->format('l, F j, Y') }}
                    </p>

                </div>

            </div>


            {{-- ============================================================ --}}
            {{-- PRIMARY OPERATIONAL KPI CARDS --}}
            {{-- ============================================================ --}}

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">

                {{-- Today's Orders --}}
                <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                    <p class="text-sm font-medium text-muted">
                        Today's Orders
                    </p>

                    <p class="mt-2 text-3xl font-extrabold text-accent">
                        {{ number_format($todayOrders) }}
                    </p>

                    <p class="mt-4 text-xs font-medium text-muted">
                        Orders received today
                    </p>

                </div>


                {{-- Awaiting Confirmation --}}
                <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                    <p class="text-sm font-medium text-muted">
                        Awaiting Confirmation
                    </p>

                    <p class="mt-2 text-3xl font-extrabold text-accent">
                        {{ number_format($awaitingConfirmation) }}
                    </p>

                    <p class="mt-4 text-xs font-medium text-muted">
                        Orders requiring attention
                    </p>

                </div>


                {{-- Out for Delivery --}}
                <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                    <p class="text-sm font-medium text-muted">
                        Out for Delivery
                    </p>

                    <p class="mt-2 text-3xl font-extrabold text-accent">
                        {{ number_format($outForDelivery) }}
                    </p>

                    <p class="mt-4 text-xs font-medium text-muted">
                        Orders currently on the road
                    </p>

                </div>


                {{-- Delivered --}}
                <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                    <p class="text-sm font-medium text-muted">
                        Delivered Today
                    </p>

                    <p class="mt-2 text-3xl font-extrabold text-accent">
                        {{ number_format($todayDeliveredOrders) }}
                    </p>

                    <p class="mt-4 text-xs font-medium text-muted">
                        Successfully delivered orders
                    </p>

                </div>

            </div>


            {{-- ============================================================ --}}
            {{-- PERFORMANCE --}}
            {{-- ============================================================ --}}

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">

                <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                    <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                        Confirmation Rate
                    </p>

                    <p class="mt-2 text-2xl font-extrabold text-accent">
                        {{ number_format($confirmationRate, 1) }}%
                    </p>

                </div>


                <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                    <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                        Delivery Success
                    </p>

                    <p class="mt-2 text-2xl font-extrabold text-accent">
                        {{ number_format($deliverySuccessRate, 1) }}%
                    </p>

                </div>


                <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                    <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                        Failed Today
                    </p>

                    <p class="mt-2 text-2xl font-extrabold text-accent">
                        {{ number_format($todayFailed) }}
                    </p>

                </div>


                <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                    <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                        Cancelled Today
                    </p>

                    <p class="mt-2 text-2xl font-extrabold text-accent">
                        {{ number_format($todayCancelled) }}
                    </p>

                </div>

            </div>


            {{-- ============================================================ --}}
            {{-- RECENT ORDERS + DELIVERED --}}
            {{-- ============================================================ --}}

            <div class="grid gap-6 xl:grid-cols-3">

                {{-- Recent Orders --}}
                <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm xl:col-span-2">

                    <div class="flex items-center justify-between border-b border-border px-5 py-4">

                        <div>

                            <h3 class="font-bold text-accent">
                                Recent Orders
                            </h3>

                            <p class="mt-1 text-xs text-muted">
                                {{ $canViewAllOrders
                                    ? 'Latest orders received by the CRM'
                                    : 'Your latest assigned orders'
                                }}
                            </p>

                        </div>


                        @can('orders.view')
                            <a
                                href="{{ route('orders.index') }}"
                                class="text-sm font-bold text-primary hover:text-primary-dark"
                            >
                                View all
                            </a>
                        @endcan

                    </div>


                    <div class="overflow-x-auto">

                        <table class="min-w-full divide-y divide-border">

                            <thead class="bg-surface">

                                <tr>

                                    <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-muted">
                                        Order
                                    </th>

                                    <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-muted">
                                        Customer
                                    </th>

                                    <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-muted">
                                        Status
                                    </th>

                                    <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wide text-muted">
                                        Time
                                    </th>

                                </tr>

                            </thead>


                            <tbody class="divide-y divide-border">

                                @forelse($recentOrders as $order)

                                    @php
                                        $status = strtolower(
                                            str_replace(' ', '_', $order->status)
                                        );

                                        $statusClasses = [
                                            'new' => 'bg-gray-100 text-gray-700',
                                            'pending_confirmation' => 'bg-yellow-50 text-yellow-700',
                                            'confirmed' => 'bg-blue-50 text-blue-700',
                                            'processing' => 'bg-purple-50 text-purple-700',
                                            'assigned' => 'bg-indigo-50 text-indigo-700',
                                            'out_for_delivery' => 'bg-orange-50 text-orange-700',
                                            'delivered' => 'bg-green-50 text-green-700',
                                            'failed_delivery' => 'bg-red-50 text-red-700',
                                            'returned' => 'bg-orange-50 text-orange-700',
                                            'cancelled' => 'bg-gray-100 text-gray-600',
                                        ];

                                        $statusClass = $statusClasses[$status]
                                            ?? 'bg-gray-100 text-gray-700';
                                    @endphp


                                    <tr class="hover:bg-surface">

                                        <td class="whitespace-nowrap px-5 py-4">

                                            <a
                                                href="{{ route('orders.show', $order) }}"
                                                class="text-sm font-bold text-primary hover:text-primary-dark"
                                            >
                                                {{ $order->order_number }}
                                            </a>

                                        </td>


                                        <td class="px-5 py-4">

                                            <p class="text-sm font-medium text-accent">
                                                {{ $order->customer?->name ?? '—' }}
                                            </p>

                                            <p class="mt-1 text-xs text-muted">
                                                {{ $order->customer?->phone ?? '—' }}
                                            </p>

                                        </td>


                                        <td class="whitespace-nowrap px-5 py-4">

                                            <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-bold {{ $statusClass }}">
                                                {{ ucwords(str_replace('_', ' ', $status)) }}
                                            </span>

                                        </td>


                                        <td class="whitespace-nowrap px-5 py-4 text-right">

                                            <span class="text-xs text-muted">
                                                {{ $order->created_at->format('g:i A') }}
                                            </span>

                                        </td>

                                    </tr>

                                @empty

                                    <tr>

                                        <td colspan="4" class="px-5 py-12 text-center">

                                            <h4 class="text-sm font-bold text-accent">
                                                No orders yet
                                            </h4>

                                            <p class="mx-auto mt-1 max-w-sm text-sm text-muted">
                                                There are no orders available for your dashboard.
                                            </p>

                                        </td>

                                    </tr>

                                @endforelse

                            </tbody>

                        </table>

                    </div>

                </div>


                {{-- Delivered Today --}}
                <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

                    <div class="border-b border-border px-5 py-4">

                        <h3 class="font-bold text-accent">
                            Delivered Today
                        </h3>

                        <p class="mt-1 text-xs text-muted">
                            Recently completed deliveries
                        </p>

                    </div>


                    <div class="divide-y divide-border">

                        @forelse($deliveredOrdersToday as $order)

                            <div class="px-5 py-4">

                                <div class="flex items-start justify-between gap-3">

                                    <div class="min-w-0">

                                        <a
                                            href="{{ route('orders.show', $order) }}"
                                            class="text-sm font-bold text-primary hover:text-primary-dark"
                                        >
                                            {{ $order->order_number }}
                                        </a>

                                        <p class="mt-1 truncate text-xs text-muted">
                                            {{ $order->customer?->name ?? '—' }}
                                        </p>

                                    </div>


                                    <span class="shrink-0 rounded-full bg-green-50 px-2.5 py-1 text-xs font-bold text-green-700">
                                        Delivered
                                    </span>

                                </div>


                                <p class="mt-3 text-xs text-muted">
                                    {{ optional($order->delivered_at)->format('g:i A') }}
                                </p>

                            </div>

                        @empty

                            <div class="px-5 py-12 text-center">

                                <p class="text-sm text-muted">
                                    No delivered orders today.
                                </p>

                            </div>

                        @endforelse

                    </div>

                </div>

            </div>


            {{-- ============================================================ --}}
            {{-- ACTION REQUIRED --}}
            {{-- ============================================================ --}}

            <div>

                <div class="mb-4">

                    <h3 class="text-lg font-bold text-accent">
                        Action Required
                    </h3>

                    <p class="mt-1 text-sm text-muted">
                        Orders that may need your attention.
                    </p>

                </div>


                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">

                    <a
                        href="{{ route('orders.index') }}"
                        class="group rounded-2xl border border-border bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:border-primary hover:shadow-md"
                    >

                        <div class="flex items-center justify-between">

                            <p class="text-sm font-bold text-accent">
                                Confirmation
                            </p>

                            <span class="text-2xl font-extrabold text-accent">
                                {{ $awaitingConfirmation }}
                            </span>

                        </div>

                        <p class="mt-2 text-xs text-muted">
                            Orders waiting for confirmation
                        </p>

                    </a>


                    <a
                        href="{{ route('orders.dispatch-queue') }}"
                        class="group rounded-2xl border border-border bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:border-secondary hover:shadow-md"
                    >

                        <div class="flex items-center justify-between">

                            <p class="text-sm font-bold text-accent">
                                Dispatch
                            </p>

                            <span class="text-2xl font-extrabold text-accent">
                                {{ $confirmedQueue }}
                            </span>

                        </div>

                        <p class="mt-2 text-xs text-muted">
                            Confirmed orders ready for fulfillment
                        </p>

                    </a>


                    <a
                        href="{{ route('orders.index') }}"
                        class="group rounded-2xl border border-border bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:border-primary hover:shadow-md"
                    >

                        <div class="flex items-center justify-between">

                            <p class="text-sm font-bold text-accent">
                                Processing
                            </p>

                            <span class="text-2xl font-extrabold text-accent">
                                {{ $processingQueue }}
                            </span>

                        </div>

                        <p class="mt-2 text-xs text-muted">
                            Orders being prepared
                        </p>

                    </a>


                    <a
                        href="{{ route('orders.out-for-delivery') }}"
                        class="group rounded-2xl border border-border bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:border-primary hover:shadow-md"
                    >

                        <div class="flex items-center justify-between">

                            <p class="text-sm font-bold text-accent">
                                Out for Delivery
                            </p>

                            <span class="text-2xl font-extrabold text-accent">
                                {{ $outForDelivery }}
                            </span>

                        </div>

                        <p class="mt-2 text-xs text-muted">
                            Orders currently on the road
                        </p>

                    </a>


                    <a
                        href="{{ route('orders.failed-deliveries') }}"
                        class="group rounded-2xl border border-border bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:border-red-300 hover:shadow-md"
                    >

                        <div class="flex items-center justify-between">

                            <p class="text-sm font-bold text-accent">
                                Failed Deliveries
                            </p>

                            <span class="text-2xl font-extrabold text-red-600">
                                {{ $failedDeliveryQueue }}
                            </span>

                        </div>

                        <p class="mt-2 text-xs text-muted">
                            Deliveries requiring follow-up
                        </p>

                    </a>

                </div>

            </div>


            {{-- ============================================================ --}}
            {{-- ORDER PIPELINE --}}
            {{-- ============================================================ --}}

            <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                <div class="mb-5">

                    <h3 class="font-bold text-accent">
                        Order Pipeline
                    </h3>

                    <p class="mt-1 text-xs text-muted">
                        {{ $canViewAllOrders
                            ? 'Current position of orders across the business.'
                            : 'Current position of your assigned orders.'
                        }}
                    </p>

                </div>


                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-5 xl:grid-cols-10">

                    @foreach($pipelineStatuses as $status => $config)

                        <div class="rounded-xl p-3 {{ $config['class'] }}">

                            <p class="text-xs font-semibold">
                                {{ $config['label'] }}
                            </p>

                            <p class="mt-2 text-2xl font-extrabold">
                                {{ number_format($pipelineCounts[$status] ?? 0) }}
                            </p>

                        </div>

                    @endforeach

                </div>

            </div>


            {{-- ============================================================ --}}
            {{-- ORDER ACTIVITY --}}
            {{-- ============================================================ --}}

            <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                <div class="flex items-center justify-between">

                    <div>

                        <h3 class="font-bold text-accent">
                            Today's Order Activity
                        </h3>

                        <p class="mt-1 text-xs text-muted">
                            Order volume throughout the day
                        </p>

                    </div>


                    <span class="rounded-full bg-primary-light px-3 py-1 text-xs font-bold text-primary">
                        {{ $todayOrders }} orders
                    </span>

                </div>


                <div class="mt-6 space-y-3">

                    @foreach($hourlyOrders as $item)

                        <div class="flex items-center gap-3">

                            <span class="w-12 shrink-0 text-xs text-muted">
                                {{ $item['hour'] }}
                            </span>


                            <div class="h-7 flex-1 overflow-hidden rounded-lg bg-surface">

                                <div
                                    class="h-full rounded-lg bg-primary transition-all"
                                    style="width: {{ ($item['orders'] / $maxHourlyOrders) * 100 }}%"
                                ></div>

                            </div>


                            <span class="w-8 text-right text-xs font-bold text-accent">
                                {{ $item['orders'] }}
                            </span>

                        </div>

                    @endforeach

                </div>

            </div>


            {{-- ============================================================ --}}
            {{-- INVENTORY --}}
            {{-- ============================================================ --}}

            @if ($canViewAllOrders)

                <div class="grid gap-6 xl:grid-cols-3">

                    <div class="rounded-2xl border border-border bg-white p-5 shadow-sm xl:col-span-2">

                        <div class="mb-5">

                            <h3 class="font-bold text-accent">
                                Inventory Overview
                            </h3>

                            <p class="mt-1 text-xs text-muted">
                                Current stock position
                            </p>

                        </div>


                        <div class="grid gap-4 sm:grid-cols-2">

                            <div class="rounded-xl bg-surface p-4">

                                <p class="text-xs font-medium text-muted">
                                    Active Products
                                </p>

                                <p class="mt-1 text-xl font-extrabold text-accent">
                                    {{ number_format($inventoryProducts) }}
                                </p>

                            </div>


                            <div class="rounded-xl bg-secondary-light p-4">

                                <p class="text-xs font-medium text-secondary">
                                    Available Units
                                </p>

                                <p class="mt-1 text-xl font-extrabold text-secondary">
                                    {{ number_format($availableUnits) }}
                                </p>

                            </div>


                            <div class="rounded-xl bg-primary-light p-4">

                                <p class="text-xs font-medium text-primary">
                                    Reserved Units
                                </p>

                                <p class="mt-1 text-xl font-extrabold text-primary">
                                    {{ number_format($reservedUnits) }}
                                </p>

                            </div>


                            <div class="rounded-xl bg-red-50 p-4">

                                <p class="text-xs font-medium text-red-600">
                                    Low Stock Products
                                </p>

                                <p class="mt-1 text-xl font-extrabold text-red-600">
                                    {{ number_format($lowStockCount) }}
                                </p>

                            </div>

                        </div>

                    </div>


                    {{-- Low Stock --}}
                    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

                        <div class="flex items-center justify-between border-b border-border px-5 py-4">

                            <div>

                                <h3 class="font-bold text-accent">
                                    Low Stock
                                </h3>

                                <p class="mt-1 text-xs text-muted">
                                    Products that need attention
                                </p>

                            </div>


                            @can('inventory.view')
                                <a
                                    href="{{ route('inventory.index') }}"
                                    class="text-xs font-bold text-primary hover:text-primary-dark"
                                >
                                    View
                                </a>
                            @endcan

                        </div>


                        <div class="divide-y divide-border">

                            @forelse($lowStockProducts as $product)

                                <div class="flex items-center justify-between px-5 py-4">

                                    <div class="min-w-0">

                                        <p class="truncate text-sm font-bold text-accent">
                                            {{ $product->name }}
                                        </p>

                                        <p class="mt-1 text-xs text-muted">
                                            {{ $product->sku }}
                                        </p>

                                    </div>


                                    <div class="ml-4 text-right">

                                        <p class="text-sm font-extrabold text-red-600">
                                            {{ number_format($product->available_stock) }}
                                        </p>

                                        <p class="text-xs text-muted">
                                            threshold {{ number_format($product->low_stock_threshold) }}
                                        </p>

                                    </div>

                                </div>

                            @empty

                                <div class="px-5 py-12 text-center">

                                    <h4 class="text-sm font-bold text-accent">
                                        Inventory looks good
                                    </h4>

                                    <p class="mt-1 text-sm text-muted">
                                        No low-stock products to display.
                                    </p>

                                </div>

                            @endforelse

                        </div>

                    </div>

                </div>

            @endif


            {{-- ============================================================ --}}
            {{-- QUICK ACTIONS --}}
            {{-- ============================================================ --}}

            <div class="rounded-2xl bg-accent p-6 shadow-sm">

                <div class="flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between">

                    <div>

                        <h3 class="text-lg font-bold text-white">
                            Quick Actions
                        </h3>

                        <p class="mt-1 text-sm text-white/70">
                            Get directly to the areas that need attention.
                        </p>

                    </div>


                    <div class="flex flex-wrap gap-3">

                        @can('orders.view')
                            <a
                                href="{{ route('orders.index') }}"
                                class="rounded-lg bg-white px-4 py-2.5 text-sm font-bold text-accent transition hover:bg-gray-100"
                            >
                                Orders
                            </a>
                        @endcan


                        @can('orders.view')
                            <a
                                href="{{ route('orders.dispatch-queue') }}"
                                class="rounded-lg bg-white/10 px-4 py-2.5 text-sm font-bold text-white ring-1 ring-white/20 transition hover:bg-white/20"
                            >
                                Dispatch
                            </a>
                        @endcan


                        @if ($canViewAllOrders)
                            @can('inventory.view')
                                <a
                                    href="{{ route('inventory.index') }}"
                                    class="rounded-lg bg-white/10 px-4 py-2.5 text-sm font-bold text-white ring-1 ring-white/20 transition hover:bg-white/20"
                                >
                                    Inventory
                                </a>
                            @endcan


                            @can('products.view')
                                <a
                                    href="{{ route('products.index') }}"
                                    class="rounded-lg bg-white/10 px-4 py-2.5 text-sm font-bold text-white ring-1 ring-white/20 transition hover:bg-white/20"
                                >
                                    Products
                                </a>
                            @endcan
                        @endif

                    </div>

                </div>

            </div>

        </div>

    @endif

</x-layouts.app>