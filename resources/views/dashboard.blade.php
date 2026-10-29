<x-layouts.app
    title="Dashboard"
    heading="Dashboard">

    @php

    $user = auth()->user();

    /*
    |--------------------------------------------------------------------------
    | ACCESS LEVELS
    |--------------------------------------------------------------------------
    */

    $canViewDashboard = $user->can('dashboard.view');
    $canViewAllOrders = $user->can('orders.view_all');
    $isOwner = $user->hasRole('Owner');

    /*
    |--------------------------------------------------------------------------
    | BASIC INFORMATION
    |--------------------------------------------------------------------------
    */

    $companyName = config('app.name', 'BORDERSALES CRM');

    $today = now()->startOfDay();
    $tomorrow = now()->copy()->endOfDay();


    /*
    |--------------------------------------------------------------------------
    | USERS WITHOUT DASHBOARD PERMISSION
    |--------------------------------------------------------------------------
    |
    | These users should not see CRM data at all.
    |
    */

    if (! $canViewDashboard) {

    $todayOrders = 0;
    $todayDeliveredOrders = 0;
    $todayRevenue = 0;
    $averageOrderValue = 0;

    } else {

    /*
    |--------------------------------------------------------------------------
    | ORDER SCOPE
    |--------------------------------------------------------------------------
    |
    | Owner / top-level users with orders.view_all:
    | See company-wide order information.
    |
    | Sales Rep / Closer:
    | See only orders assigned to them.
    |
    */

    $orderScope = function ($query) use ($user, $canViewAllOrders) {

    if (! $canViewAllOrders) {
    $query->where(
    'assigned_user_id',
    $user->id
    );
    }

    return $query;
    };


    /*
    |--------------------------------------------------------------------------
    | CORE ORDER METRICS
    |--------------------------------------------------------------------------
    */

    $todayOrders = \App\Models\Order::query()
    ->whereBetween('created_at', [$today, $tomorrow])
    ->tap($orderScope)
    ->count();


    $todayDeliveredOrders = \App\Models\Order::query()
    ->whereNotNull('delivered_at')
    ->whereBetween(
    'delivered_at',
    [$today, $tomorrow]
    )
    ->tap($orderScope)
    ->count();

   $todayDeliveredNotRemittedOrders = \App\Models\Order::query()
    ->when(
        ! $canViewAllOrders,
        function ($query) {
            $query->where('assigned_user_id', auth()->id());
        }
    )
    ->where(
        'status',
        \App\Enums\OrderStatus::DELIVERED_NOT_REMITTED->value
    )
    ->count();

    /*
    |--------------------------------------------------------------------------
    | OWNER FINANCIAL METRICS
    |--------------------------------------------------------------------------
    |
    | Financial information is intentionally calculated only for Owner.
    |
    */

    $todayRevenue = 0;
    $averageOrderValue = 0;
    $topOffers = collect();
    $salesSources = collect();
    $totalSourceOrders = 0;
    $totalSourceRevenue = 0;


    if ($isOwner) {

    /*
    |--------------------------------------------------------------------------
    | TODAY'S REVENUE
    |--------------------------------------------------------------------------
    */

    $todayRevenue = \App\Models\Order::query()
    ->whereNotNull('delivered_at')
    ->whereBetween(
    'delivered_at',
    [$today, $tomorrow]
    )
    ->sum('total_amount');


    /*
    |--------------------------------------------------------------------------
    | AVERAGE ORDER VALUE
    |--------------------------------------------------------------------------
    */

    $averageOrderValue = $todayDeliveredOrders > 0
    ? $todayRevenue / $todayDeliveredOrders
    : 0;


    /*
    |--------------------------------------------------------------------------
    | REVENUE BY OFFER
    |--------------------------------------------------------------------------
    */

    $topOffers = \App\Models\Order::query()
    ->selectRaw(
    'offer_id,
    offer_name,
    COUNT(*) as orders,
    SUM(total_amount) as revenue'
    )
    ->whereNotNull('delivered_at')
    ->whereBetween(
    'delivered_at',
    [$today, $tomorrow]
    )
    ->groupBy(
    'offer_id',
    'offer_name'
    )
    ->orderByDesc('revenue')
    ->limit(8)
    ->get();


    /*
    |--------------------------------------------------------------------------
    | REVENUE BY SALES SOURCE
    |--------------------------------------------------------------------------
    */

    $salesSources = \App\Models\Order::query()
    ->selectRaw(
    "COALESCE(source, 'Unknown') as source,
    COUNT(*) as orders,
    SUM(total_amount) as revenue"
    )
    ->whereNotNull('delivered_at')
    ->whereBetween(
    'delivered_at',
    [$today, $tomorrow]
    )
    ->groupBy('source')
    ->orderByDesc('revenue')
    ->limit(8)
    ->get();


    $totalSourceOrders = max(
    1,
    $salesSources->sum('orders')
    );

    $totalSourceRevenue = $salesSources->sum('revenue');

    }


    /*
    |--------------------------------------------------------------------------
    | OPERATIONAL METRICS
    |--------------------------------------------------------------------------
    */

    $todayFailed = \App\Models\Order::query()
    ->whereNotNull('failed_delivery_at')
    ->whereBetween(
    'failed_delivery_at',
    [$today, $tomorrow]
    )
    ->tap($orderScope)
    ->count();


    $todayReturned = \App\Models\Order::query()
    ->whereNotNull('returned_at')
    ->whereBetween(
    'returned_at',
    [$today, $tomorrow]
    )
    ->tap($orderScope)
    ->count();


    $todayCancelled = \App\Models\Order::query()
    ->where('status', \App\Enums\OrderStatus::CANCELLED->value)
    ->whereBetween(
    'created_at',
    [$today, $tomorrow]
    )
    ->tap($orderScope)
    ->count();


    $todayConfirmed = \App\Models\Order::query()
    ->whereNotNull('confirmed_at')
    ->whereBetween(
    'confirmed_at',
    [$today, $tomorrow]
    )
    ->tap($orderScope)
    ->count();


    $confirmationRate = $todayOrders > 0
    ? ($todayConfirmed / $todayOrders) * 100
    : 0;


    $deliveryAttempts =
    $todayDeliveredOrders +
    $todayFailed;


    $deliverySuccessRate = $deliveryAttempts > 0
    ? ($todayDeliveredOrders / $deliveryAttempts) * 100
    : 0;


    /*
    |--------------------------------------------------------------------------
    | CURRENT QUEUES
    |--------------------------------------------------------------------------
    */

    $awaitingConfirmation = \App\Models\Order::query()
    ->where(
    'status',
    \App\Enums\OrderStatus::PENDING_CONFIRMATION->value
    )
    ->tap($orderScope)
    ->count();


    $confirmedQueue = \App\Models\Order::query()
    ->where(
    'status',
    \App\Enums\OrderStatus::CONFIRMED->value
    )
    ->tap($orderScope)
    ->count();


    $processingQueue = \App\Models\Order::query()
    ->where(
    'status',
    \App\Enums\OrderStatus::PROCESSING->value
    )
    ->tap($orderScope)
    ->count();


    $assignedQueue = \App\Models\Order::query()
    ->where(
    'status',
    \App\Enums\OrderStatus::ASSIGNED->value
    )
    ->tap($orderScope)
    ->count();


    $outForDelivery = \App\Models\Order::query()
    ->where(
    'status',
    \App\Enums\OrderStatus::OUT_FOR_DELIVERY->value
    )
    ->tap($orderScope)
    ->count();


    $failedDeliveryQueue = \App\Models\Order::query()
    ->where(
    'status',
    \App\Enums\OrderStatus::FAILED_DELIVERY->value
    )
    ->tap($orderScope)
    ->count();


    /*
    |--------------------------------------------------------------------------
    | ORDER PIPELINE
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


    $pipelineCounts = \App\Models\Order::query()
    ->selectRaw('status, COUNT(*) as total')
    ->tap($orderScope)
    ->groupBy('status')
    ->pluck('total', 'status');


    /*
    |--------------------------------------------------------------------------
    | RECENT ORDERS
    |--------------------------------------------------------------------------
    */

    $recentOrders = \App\Models\Order::query()
    ->with([
    'customer',
    'offer',
    'assignedTo',
    ])
    ->tap($orderScope)
    ->latest()
    ->limit(8)
    ->get();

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
    | LOW STOCK
    |--------------------------------------------------------------------------
    */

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
    <= products.low_stock_threshold ')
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
        <= products.low_stock_threshold ')
            ->count();


        /*
        |--------------------------------------------------------------------------
        | INVENTORY OVERVIEW
        |--------------------------------------------------------------------------
        */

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


            /*
            |--------------------------------------------------------------------------
            | TODAY'S ORDER ACTIVITY
            |--------------------------------------------------------------------------
            */

            $hourlyOrders = collect(range(0, 23))
            ->map(function ($hour) use ($today, $orderScope) {

            $start = $today->copy()->addHours($hour);
            $end = $start->copy()->addHour();

            $orders = \App\Models\Order::query()
            ->whereBetween(
            'created_at',
            [$start, $end]
            )
            ->tap($orderScope)
            ->count();

            return [
            'hour' => $start->format('g A'),
            'orders' => $orders,
            ];

            });


            $maxHourlyOrders = max(
            1,
            $hourlyOrders->max('orders')
            );


            /*
            |--------------------------------------------------------------------------
            | TOP PRODUCTS
            |--------------------------------------------------------------------------
            */

            $topProducts = \App\Models\OrderItem::query()
            ->selectRaw(
            'product_id, SUM(quantity) as quantity'
            )
            ->whereHas(
            'order',
            function ($query) use (
            $today,
            $tomorrow,
            $orderScope
            ) {

            $query
            ->whereNotNull('delivered_at')
            ->whereBetween(
            'delivered_at',
            [$today, $tomorrow]
            )
            ->tap($orderScope);

            }
            )
            ->with('product:id,name,sku')
            ->groupBy('product_id')
            ->orderByDesc('quantity')
            ->limit(5)
            ->get();

            }

            @endphp


            {{-- ====================================================================== --}}
            {{-- NO DASHBOARD ACCESS --}}
            {{-- ====================================================================== --}}

            @if (! $canViewDashboard)

            <div class="space-y-8">

                <div class="rounded-2xl border border-border bg-white p-6 shadow-sm">

                    <p class="text-sm font-medium text-secondary">
                        Welcome back, {{ $user->name }}.
                    </p>

                    <h2 class="mt-1 text-2xl font-extrabold tracking-tight text-accent">
                        {{ $companyName }}
                    </h2>

                    <p class="mt-2 max-w-2xl text-sm text-muted">
                        Welcome to your CRM workspace.
                    </p>

                </div>


                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">

                    <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                            Today
                        </p>

                        <p class="mt-2 text-lg font-extrabold text-accent">
                            {{ now()->format('l, F j, Y') }}
                        </p>

                    </div>


                    <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                            Current Time
                        </p>

                        <p class="mt-2 text-lg font-extrabold text-accent">
                            {{ now()->format('g:i A') }}
                        </p>

                    </div>


                    <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                            Account
                        </p>

                        <p class="mt-2 text-lg font-extrabold text-accent">
                            {{ $user->name }}
                        </p>

                    </div>

                </div>

            </div>


            {{-- ====================================================================== --}}
            {{-- FULL DASHBOARD --}}
            {{-- ====================================================================== --}}

            @else

            <div class="space-y-8">


                {{-- ================================================================== --}}
                {{-- HEADER --}}
                {{-- ================================================================== --}}

                <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">

                    <div>

                        <p class="text-sm font-medium text-secondary">
                            Welcome back, {{ $user->name }}.
                        </p>

                        <h2 class="mt-1 text-2xl font-extrabold tracking-tight text-accent sm:text-3xl">
                            Here's what's happening today.
                        </h2>

                        <p class="mt-2 text-sm text-muted">
                            Your sales, delivery and inventory overview.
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

                {{-- ================================================================== --}}
                {{-- PRIMARY OPERATIONAL KPI CARDS --}}
                {{-- ================================================================== --}}

                <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">


                    {{-- Today's Orders --}}
                    <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                        <div class="flex items-start justify-between">

                            <div>

                                <p class="text-sm font-medium text-muted">
                                    Today's Orders
                                </p>

                                <p class="mt-2 text-3xl font-extrabold text-accent">
                                    {{ number_format($todayOrders) }}
                                </p>

                            </div>


                            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-primary-light text-primary">

                                <svg
                                    class="h-5 w-5"
                                    fill="none"
                                    stroke="currentColor"
                                    viewBox="0 0 24 24">

                                    <path
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="1.8"
                                        d="M7 4h10l2 4H5l2-4Zm-2 4v11h14V8M9 12h6" />

                                </svg>

                            </div>

                        </div>


                        <p class="mt-4 text-xs font-medium text-muted">
                            Orders received today
                        </p>

                    </div>


                    {{-- Awaiting Confirmation --}}
                    <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                        <div class="flex items-start justify-between">

                            <div>

                                <p class="text-sm font-medium text-muted">
                                    Awaiting Confirmation
                                </p>

                                <p class="mt-2 text-3xl font-extrabold text-accent">
                                    {{ number_format($awaitingConfirmation) }}
                                </p>

                            </div>


                            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-orange-50 text-primary">

                                <svg
                                    class="h-5 w-5"
                                    fill="none"
                                    stroke="currentColor"
                                    viewBox="0 0 24 24">

                                    <path
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="1.8"
                                        d="M12 8v4l2.5 2.5M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />

                                </svg>

                            </div>

                        </div>


                        <p class="mt-4 text-xs font-medium text-muted">
                            Orders requiring attention
                        </p>

                    </div>


                    {{-- Delivered --}}
                    <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                        <div class="flex items-start justify-between">

                            <div>

                                <p class="text-sm font-medium text-muted">
                                    Delivered Today
                                </p>

                                <p class="mt-2 text-3xl font-extrabold text-accent">
                                    {{ number_format($todayDeliveredOrders) }}
                                </p>

                            </div>


                            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-green-50 text-green-600">

                                <svg
                                    class="h-5 w-5"
                                    fill="none"
                                    stroke="currentColor"
                                    viewBox="0 0 24 24">

                                    <path
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="1.8"
                                        d="m5 12 4 4L19 6" />

                                </svg>

                            </div>

                        </div>


                        <p class="mt-4 text-xs font-medium text-muted">
                            Successfully delivered today
                        </p>

                    </div>


                    {{-- Out for Delivery --}}
                    <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                        <div class="flex items-start justify-between">

                            <div>

                                <p class="text-sm font-medium text-muted">
                                    Out for Delivery
                                </p>

                                <p class="mt-2 text-3xl font-extrabold text-accent">
                                    {{ number_format($outForDelivery) }}
                                </p>

                            </div>


                            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-blue-50 text-info">

                                <svg
                                    class="h-5 w-5"
                                    fill="none"
                                    stroke="currentColor"
                                    viewBox="0 0 24 24">

                                    <path
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="1.8"
                                        d="M3 7h13v10H3V7Zm13 4h3l2 2v4h-5v-6Z" />

                                </svg>

                            </div>

                        </div>


                        <p class="mt-4 text-xs font-medium text-muted">
                            Orders currently on the road
                        </p>

                    </div>

                    <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5">
                        <p class="text-sm font-semibold text-amber-800">
                            Delivered-Not Remitted
                        </p>

                        <p class="mt-2 text-3xl font-black text-amber-900">
                            {{ number_format($todayDeliveredNotRemittedOrders) }}
                        </p>

                        <p class="mt-1 text-xs text-amber-700">
                            Awaiting remittance
                        </p>
                    </div>

                </div>

                {{-- ================================================================== --}}
                {{-- OWNER FINANCIAL SNAPSHOT --}}
                {{-- ================================================================== --}}

                @if ($isOwner)

                <div>

                    <div class="mb-4">

                        <h3 class="text-lg font-bold text-accent">
                            Financial Snapshot
                        </h3>

                        <p class="mt-1 text-sm text-muted">
                            Today's delivered sales performance.
                        </p>

                    </div>


                    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">


                        {{-- Today's Revenue --}}
                        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                            <div class="flex items-start justify-between">

                                <div>

                                    <p class="text-sm font-medium text-muted">
                                        Today's Revenue
                                    </p>

                                    <p class="mt-2 text-3xl font-extrabold text-accent">
                                        ₦{{ number_format($todayRevenue, 0) }}
                                    </p>

                                </div>


                                <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-secondary-light text-secondary">

                                    <span class="text-lg font-black">
                                        ₦
                                    </span>

                                </div>

                            </div>


                            <p class="mt-4 text-xs font-medium text-muted">
                                Revenue from delivered orders today
                            </p>

                        </div>


                        {{-- AOV --}}
                        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                            <div class="flex items-start justify-between">

                                <div>

                                    <p class="text-sm font-medium text-muted">
                                        Average Order Value
                                    </p>

                                    <p class="mt-2 text-3xl font-extrabold text-accent">
                                        ₦{{ number_format($averageOrderValue, 0) }}
                                    </p>

                                </div>


                                <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-primary-light text-primary">

                                    <svg
                                        class="h-5 w-5"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24">

                                        <path
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="1.8"
                                            d="M12 3v18m5-14H9.5a3.5 3.5 0 0 0 0 7H14a3.5 3.5 0 0 1 0 7H7" />

                                    </svg>

                                </div>

                            </div>


                            <p class="mt-4 text-xs font-medium text-muted">
                                Average revenue per delivered order
                            </p>

                        </div>


                        {{-- Delivered Orders --}}
                        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                            <div class="flex items-start justify-between">

                                <div>

                                    <p class="text-sm font-medium text-muted">
                                        Delivered Today
                                    </p>

                                    <p class="mt-2 text-3xl font-extrabold text-accent">
                                        {{ number_format($todayDeliveredOrders) }}
                                    </p>

                                </div>


                                <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-green-50 text-green-600">

                                    <svg
                                        class="h-5 w-5"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24">

                                        <path
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="1.8"
                                            d="m5 12 4 4L19 6" />

                                    </svg>

                                </div>

                            </div>


                            <p class="mt-4 text-xs font-medium text-muted">
                                Orders contributing to today's revenue
                            </p>

                        </div>


                        {{-- Revenue Source Count --}}
                        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                            <div class="flex items-start justify-between">

                                <div>

                                    <p class="text-sm font-medium text-muted">
                                        Sales Sources
                                    </p>

                                    <p class="mt-2 text-3xl font-extrabold text-accent">
                                        {{ $salesSources->count() }}
                                    </p>

                                </div>


                                <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-blue-50 text-info">

                                    <svg
                                        class="h-5 w-5"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24">

                                        <path
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="1.8"
                                            d="M4 19V5m0 14h16M8 15l3-4 3 2 5-6" />

                                    </svg>

                                </div>

                            </div>


                            <p class="mt-4 text-xs font-medium text-muted">
                                Sources generating delivered revenue today
                            </p>

                        </div>

                    </div>

                </div>

                {{-- ================================================================== --}}
                {{-- OWNER OFFER REVENUE --}}
                {{-- ================================================================== --}}

                <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

                    <div class="border-b border-border px-5 py-4">

                        <h3 class="font-bold text-accent">
                            Offer Revenue
                        </h3>

                        <p class="mt-1 text-xs text-muted">
                            Revenue generated by each offer from delivered orders today.
                        </p>

                    </div>


                    @if ($topOffers->isEmpty())

                    <div class="px-5 py-12 text-center">

                        <p class="text-sm font-medium text-accent">
                            No offer revenue yet today.
                        </p>

                        <p class="mt-1 text-sm text-muted">
                            Delivered orders will appear here.
                        </p>

                    </div>

                    @else

                    <div class="overflow-x-auto">

                        <table class="min-w-full divide-y divide-border">

                            <thead class="bg-surface">

                                <tr>

                                    <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-muted">
                                        Offer
                                    </th>

                                    <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wide text-muted">
                                        Delivered Orders
                                    </th>

                                    <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wide text-muted">
                                        Revenue
                                    </th>

                                </tr>

                            </thead>


                            <tbody class="divide-y divide-border">

                                @foreach ($topOffers as $offer)

                                <tr class="hover:bg-surface">

                                    <td class="px-5 py-4">

                                        <p class="text-sm font-bold text-accent">
                                            {{ $offer->offer_name }}
                                        </p>

                                    </td>


                                    <td class="px-5 py-4 text-right">

                                        <span class="text-sm font-semibold text-accent">
                                            {{ number_format($offer->orders) }}
                                        </span>

                                    </td>


                                    <td class="px-5 py-4 text-right">

                                        <span class="text-sm font-extrabold text-accent">
                                            ₦{{ number_format($offer->revenue, 0) }}
                                        </span>

                                    </td>

                                </tr>

                                @endforeach

                            </tbody>

                        </table>

                    </div>

                    @endif

                </div>


                {{-- ================================================================== --}}
                {{-- OWNER SALES SOURCE REVENUE --}}
                {{-- ================================================================== --}}

                <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

                    <div class="border-b border-border px-5 py-4">

                        <div class="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">

                            <div>

                                <h3 class="font-bold text-accent">
                                    Sales Source Revenue
                                </h3>

                                <p class="mt-1 text-xs text-muted">
                                    Delivered revenue broken down by sales source.
                                </p>

                            </div>


                            <div class="rounded-lg bg-secondary-light px-3 py-2">

                                <span class="text-xs font-semibold text-secondary">
                                    Total: ₦{{ number_format($totalSourceRevenue, 0) }}
                                </span>

                            </div>

                        </div>

                    </div>


                    @if ($salesSources->isEmpty())

                    <div class="px-5 py-12 text-center">

                        <p class="text-sm font-medium text-accent">
                            No sales source revenue yet today.
                        </p>

                        <p class="mt-1 text-sm text-muted">
                            Delivered orders with a source will appear here.
                        </p>

                    </div>

                    @else

                    <div class="overflow-x-auto">

                        <table class="min-w-full divide-y divide-border">

                            <thead class="bg-surface">

                                <tr>

                                    <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-muted">
                                        Source
                                    </th>

                                    <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wide text-muted">
                                        Orders
                                    </th>

                                    <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wide text-muted">
                                        Revenue
                                    </th>

                                    <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wide text-muted">
                                        Share
                                    </th>

                                </tr>

                            </thead>


                            <tbody class="divide-y divide-border">

                                @foreach ($salesSources as $source)

                                @php

                                $revenuePercentage =
                                $todayRevenue > 0
                                ? (($source->revenue / $todayRevenue) * 100)
                                : 0;

                                @endphp


                                <tr class="hover:bg-surface">

                                    <td class="px-5 py-4">

                                        <p class="text-sm font-bold capitalize text-accent">
                                            {{ $source->source }}
                                        </p>

                                    </td>


                                    <td class="px-5 py-4 text-right">

                                        <span class="text-sm font-semibold text-accent">
                                            {{ number_format($source->orders) }}
                                        </span>

                                    </td>


                                    <td class="px-5 py-4 text-right">

                                        <span class="text-sm font-extrabold text-accent">
                                            ₦{{ number_format($source->revenue, 0) }}
                                        </span>

                                    </td>


                                    <td class="px-5 py-4">

                                        <div class="flex items-center justify-end gap-3">

                                            <div class="h-2 w-20 overflow-hidden rounded-full bg-surface">

                                                <div
                                                    class="h-full rounded-full bg-primary"
                                                    style="width: {{ min(100, $revenuePercentage) }}%">
                                                </div>

                                            </div>


                                            <span class="w-12 text-right text-xs font-bold text-muted">
                                                {{ number_format($revenuePercentage, 1) }}%
                                            </span>

                                        </div>

                                    </td>

                                </tr>

                                @endforeach

                            </tbody>

                        </table>

                    </div>

                    @endif

                </div>

                @endif


                


                {{-- ================================================================== --}}
                {{-- PERFORMANCE SUMMARY --}}
                {{-- ================================================================== --}}

                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">


                    <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                            Delivered Today
                        </p>

                        <p class="mt-2 text-2xl font-extrabold text-accent">
                            {{ number_format($todayDeliveredOrders) }}
                        </p>

                    </div>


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


                    @if ($isOwner)

                    <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                            Average Order Value
                        </p>

                        <p class="mt-2 text-2xl font-extrabold text-accent">
                            ₦{{ number_format($averageOrderValue, 0) }}
                        </p>

                    </div>

                    @else

                    <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                            Orders in Pipeline
                        </p>

                        <p class="mt-2 text-2xl font-extrabold text-accent">
                            {{ number_format($pipelineCounts->sum()) }}
                        </p>

                    </div>

                    @endif

                </div>


                {{-- ================================================================== --}}
                {{-- RECENT ORDERS + DELIVERED --}}
                {{-- ================================================================== --}}

                <div class="grid gap-6 xl:grid-cols-3">


                    {{-- Recent Orders --}}
                    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm xl:col-span-2">

                        <div class="flex items-center justify-between border-b border-border px-5 py-4">

                            <div>

                                <h3 class="font-bold text-accent">
                                    Recent Orders
                                </h3>

                                <p class="mt-1 text-xs text-muted">

                                    @if ($canViewAllOrders)
                                    Latest orders received by the CRM
                                    @else
                                    Latest orders assigned to you
                                    @endif

                                </p>

                            </div>


                            <a
                                href="{{ route('orders.index') }}"
                                class="text-sm font-bold text-primary hover:text-primary-dark">
                                View all
                            </a>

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
                                            Amount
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
                                    str_replace(
                                    ' ',
                                    '_',
                                    $order->status
                                    )
                                    );


                                    $statusClasses = [

                                    'new' =>
                                    'bg-gray-100 text-gray-700',

                                    'pending_confirmation' =>
                                    'bg-yellow-50 text-yellow-700',

                                    'confirmed' =>
                                    'bg-blue-50 text-blue-700',

                                    'processing' =>
                                    'bg-purple-50 text-purple-700',

                                    'assigned' =>
                                    'bg-indigo-50 text-indigo-700',

                                    'out_for_delivery' =>
                                    'bg-orange-50 text-orange-700',

                                    'delivered' =>
                                    'bg-green-50 text-green-700',

                                    'failed_delivery' =>
                                    'bg-red-50 text-red-700',

                                    'returned' =>
                                    'bg-orange-50 text-orange-700',

                                    'cancelled' =>
                                    'bg-gray-100 text-gray-600',

                                    ];


                                    $statusClass =
                                    $statusClasses[$status]
                                    ?? 'bg-gray-100 text-gray-700';

                                    @endphp


                                    <tr class="hover:bg-surface">


                                        <td class="whitespace-nowrap px-5 py-4">

                                            <a
                                                href="{{ route('orders.show', $order) }}"
                                                class="text-sm font-bold text-primary hover:text-primary-dark">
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

                                            <span class="text-sm font-bold text-accent">
                                                ₦{{ number_format($order->total_amount, 0) }}
                                            </span>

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

                                        <td
                                            colspan="5"
                                            class="px-5 py-12 text-center">

                                            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-xl bg-surface text-muted">

                                                <svg
                                                    class="h-6 w-6"
                                                    fill="none"
                                                    stroke="currentColor"
                                                    viewBox="0 0 24 24">

                                                    <path
                                                        fill="none"
                                                        stroke="currentColor"
                                                        stroke-width="1.7"
                                                        d="M7 4h10l2 4H5l2-4Zm-2 4v11h14V8M9 12h6" />

                                                </svg>

                                            </div>


                                            <h4 class="mt-4 text-sm font-bold text-accent">
                                                No orders yet
                                            </h4>


                                            <p class="mx-auto mt-1 max-w-sm text-sm text-muted">
                                                Orders will appear here when they are received.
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
                                            class="text-sm font-bold text-primary hover:text-primary-dark">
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


                {{-- ================================================================== --}}
                {{-- ACTION REQUIRED --}}
                {{-- ================================================================== --}}

                <div>

                    <div class="mb-4">

                        <h3 class="text-lg font-bold text-accent">
                            Action Required
                        </h3>

                        <p class="mt-1 text-sm text-muted">
                            These queues need attention from your team.
                        </p>

                    </div>


                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">


                        {{-- Confirmation --}}
                        <a
                            href="{{ route('orders.index') }}"
                            class="group rounded-2xl border border-border bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:border-primary hover:shadow-md">

                            <div class="flex items-center justify-between">

                                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-primary-light text-primary">

                                    <svg
                                        class="h-5 w-5"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24">

                                        <path
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="1.8"
                                            d="M12 8v4l2.5 2.5M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />

                                    </svg>

                                </div>


                                <span class="text-2xl font-extrabold text-accent">
                                    {{ $awaitingConfirmation }}
                                </span>

                            </div>


                            <p class="mt-4 text-sm font-bold text-accent">
                                Confirmation Queue
                            </p>


                            <p class="mt-1 text-xs text-muted">
                                Orders waiting for confirmation
                            </p>

                        </a>


                        {{-- Dispatch --}}
                        <a
                            href="{{ route('orders.dispatch-queue') }}"
                            class="group rounded-2xl border border-border bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:border-secondary hover:shadow-md">

                            <div class="flex items-center justify-between">

                                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-secondary-light text-secondary">

                                    <svg
                                        class="h-5 w-5"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24">

                                        <path
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="1.8"
                                            d="M3 7h13v10H3V7Zm13 4h3l2 2v4h-5v-6Z" />

                                    </svg>

                                </div>


                                <span class="text-2xl font-extrabold text-accent">
                                    {{ $confirmedQueue }}
                                </span>

                            </div>


                            <p class="mt-4 text-sm font-bold text-accent">
                                Dispatch Queue
                            </p>


                            <p class="mt-1 text-xs text-muted">
                                Confirmed orders ready for fulfillment
                            </p>

                        </a>


                        {{-- Processing --}}
                        <a
                            href="{{ route('orders.index') }}"
                            class="group rounded-2xl border border-border bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:border-purple-300 hover:shadow-md">

                            <div class="flex items-center justify-between">

                                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-purple-50 text-purple-600">

                                    <svg
                                        class="h-5 w-5"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24">

                                        <path
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="1.8"
                                            d="M12 6v6l4 2" />

                                    </svg>

                                </div>


                                <span class="text-2xl font-extrabold text-accent">
                                    {{ $processingQueue }}
                                </span>

                            </div>


                            <p class="mt-4 text-sm font-bold text-accent">
                                Processing
                            </p>


                            <p class="mt-1 text-xs text-muted">
                                Orders being prepared
                            </p>

                        </a>


                        {{-- Out for Delivery --}}
                        <a
                            href="{{ route('orders.out-for-delivery') }}"
                            class="group rounded-2xl border border-border bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:border-blue-300 hover:shadow-md">

                            <div class="flex items-center justify-between">

                                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-blue-50 text-info">

                                    <svg
                                        class="h-5 w-5"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24">

                                        <path
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="1.8"
                                            d="M3 7h13v10H3V7Zm13 4h3l2 2v4h-5v-6Z" />

                                    </svg>

                                </div>


                                <span class="text-2xl font-extrabold text-accent">
                                    {{ $outForDelivery }}
                                </span>

                            </div>


                            <p class="mt-4 text-sm font-bold text-accent">
                                Out for Delivery
                            </p>


                            <p class="mt-1 text-xs text-muted">
                                Orders currently on the road
                            </p>

                        </a>


                        {{-- Failed Deliveries --}}
                        <a
                            href="{{ route('orders.failed-deliveries') }}"
                            class="group rounded-2xl border border-border bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:border-red-300 hover:shadow-md">

                            <div class="flex items-center justify-between">

                                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-red-50 text-red-600">

                                    <svg
                                        class="h-5 w-5"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24">

                                        <path
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="1.8"
                                            d="M12 9v4m0 4h.01M10.3 3.5 2.9 17a2 2 0 0 0 1.8 3h14.6a2 2 0 0 0 1.8-3L13.7 3.5a2 2 0 0 0-3.4 0Z" />

                                    </svg>

                                </div>


                                <span class="text-2xl font-extrabold text-red-600">
                                    {{ $failedDeliveryQueue }}
                                </span>

                            </div>


                            <p class="mt-4 text-sm font-bold text-accent">
                                Failed Deliveries
                            </p>


                            <p class="mt-1 text-xs text-muted">
                                Deliveries requiring follow-up
                            </p>

                        </a>

                    </div>

                </div>


                {{-- ================================================================== --}}
                {{-- ORDER PIPELINE --}}
                {{-- ================================================================== --}}

                <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                    <div class="mb-5">

                        <h3 class="font-bold text-accent">
                            Order Pipeline
                        </h3>

                        <p class="mt-1 text-xs text-muted">
                            Current position of the orders you can access.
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


                {{-- ================================================================== --}}
                {{-- ORDER ACTIVITY + INVENTORY --}}
                {{-- ================================================================== --}}

                <div class="grid gap-6 xl:grid-cols-3">


                    {{-- Order Activity --}}
                    <div class="rounded-2xl border border-border bg-white p-5 shadow-sm xl:col-span-2">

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
                                        style="width: {{ ($item['orders'] / $maxHourlyOrders) * 100 }}%">
                                    </div>

                                </div>


                                <span class="w-8 text-right text-xs font-bold text-accent">
                                    {{ $item['orders'] }}
                                </span>

                            </div>

                            @endforeach

                        </div>

                    </div>


                    {{-- Inventory --}}
                    <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                        <div>

                            <h3 class="font-bold text-accent">
                                Inventory Overview
                            </h3>

                            <p class="mt-1 text-xs text-muted">
                                Current stock position
                            </p>

                        </div>


                        <div class="mt-6 space-y-4">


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

                </div>


                {{-- ================================================================== --}}
                {{-- TOP PRODUCTS --}}
                {{-- ================================================================== --}}

                <div class="grid gap-6 xl:grid-cols-3">
                    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm  xl:col-span-2">

                        <div class="border-b border-border px-5 py-4">

                            <h3 class="font-bold text-accent">
                                Top Products
                            </h3>

                            <p class="mt-1 text-xs text-muted">
                                Products appearing in delivered orders today.
                            </p>

                        </div>


                        <div class="divide-y divide-border">

                            @forelse($topProducts as $item)

                            <div class="flex items-center justify-between px-5 py-4">

                                <div class="min-w-0">

                                    <p class="truncate text-sm font-bold text-accent">
                                        {{ $item->product?->name ?? 'Unknown Product' }}
                                    </p>

                                    <p class="mt-1 text-xs text-muted">
                                        SKU: {{ $item->product?->sku ?? '—' }}
                                    </p>

                                </div>


                                <div class="ml-4 text-right">

                                    <p class="text-sm font-extrabold text-accent">
                                        {{ number_format($item->quantity) }}
                                    </p>

                                    <p class="text-xs text-muted">
                                        units
                                    </p>

                                </div>

                            </div>

                            @empty

                            <div class="px-5 py-10 text-center">

                                <p class="text-sm text-muted">
                                    No delivered product sales today.
                                </p>

                            </div>

                            @endforelse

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


                            <a
                                href="{{ route('inventory.index') }}"
                                class="text-xs font-bold text-primary hover:text-primary-dark">
                                View
                            </a>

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
                                        threshold
                                        {{ number_format($product->low_stock_threshold) }}
                                    </p>

                                </div>

                            </div>

                            @empty

                            <div class="px-5 py-12 text-center">

                                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-xl bg-secondary-light text-secondary">

                                    <svg
                                        class="h-6 w-6"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24">

                                        <path
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="1.7"
                                            d="M4 7h16M6 7v12h12V7M9 7V5h6v2m-6 4h6" />

                                    </svg>

                                </div>


                                <h4 class="mt-4 text-sm font-bold text-accent">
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



                {{-- ================================================================== --}}
                {{-- QUICK ACTIONS --}}
                {{-- ================================================================== --}}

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

                            <a
                                href="{{ route('orders.index') }}"
                                class="rounded-lg bg-white px-4 py-2.5 text-sm font-bold text-accent transition hover:bg-gray-100">
                                Orders
                            </a>


                            <a
                                href="{{ route('orders.dispatch-queue') }}"
                                class="rounded-lg bg-white/10 px-4 py-2.5 text-sm font-bold text-white ring-1 ring-white/20 transition hover:bg-white/20">
                                Dispatch
                            </a>


                            <a
                                href="{{ route('inventory.index') }}"
                                class="rounded-lg bg-white/10 px-4 py-2.5 text-sm font-bold text-white ring-1 ring-white/20 transition hover:bg-white/20">
                                Inventory
                            </a>


                            @if ($user->can('products.view'))

                            <a
                                href="{{ route('products.index') }}"
                                class="rounded-lg bg-white/10 px-4 py-2.5 text-sm font-bold text-white ring-1 ring-white/20 transition hover:bg-white/20">
                                Products
                            </a>

                            @endif

                        </div>

                    </div>

                </div>

            </div>

            @endif

</x-layouts.app>