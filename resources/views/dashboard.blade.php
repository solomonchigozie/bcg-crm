<x-layouts.app title="Dashboard" heading="Dashboard">
    @php

        $user = auth()->user();
        $canViewDashboard = $user->can('dashboard.view');
        $canViewAllOrders = $user->can('orders.view_all') || $user->hasRole(['Owner', 'Admin']);
        $isOwner = $user->hasRole('Owner');
        $isAdmin = $user->hasRole('Admin');
        $canViewBusinessMetrics = $isOwner || $isAdmin;

        // Route::view dashboard: filters are regular GET parameters, not Livewire state.
        $allowedPeriods = ['today', 'yesterday', 'last_7_days', 'last_30_days', 'this_month', 'last_month', 'this_year', 'custom'];
        $period = request()->query('period', 'today');
        if (! in_array($period, $allowedPeriods, true)) $period = 'today';

        $dateError = null;
        $startInput = request()->query('start_date');
        $endInput = request()->query('end_date');
        $now = now();
        $periodStart = $now->copy()->startOfDay();
        $periodEnd = $now->copy()->endOfDay();

        switch ($period) {
            case 'yesterday':
                $periodStart = $now->copy()->subDay()->startOfDay();
                $periodEnd = $now->copy()->subDay()->endOfDay();
                break;
            case 'last_7_days': $periodStart = $now->copy()->subDays(6)->startOfDay(); break;
            case 'last_30_days': $periodStart = $now->copy()->subDays(29)->startOfDay(); break;
            case 'this_month': $periodStart = $now->copy()->startOfMonth(); break;
            case 'last_month':
                $periodStart = $now->copy()->subMonthNoOverflow()->startOfMonth();
                $periodEnd = $periodStart->copy()->endOfMonth();
                break;
            case 'this_year': $periodStart = $now->copy()->startOfYear(); break;
            case 'custom':
                try {
                    if (! is_string($startInput) || ! is_string($endInput)) throw new \InvalidArgumentException();
                    $customStart = \Illuminate\Support\Carbon::createFromFormat('!Y-m-d', $startInput);
                    $customEnd = \Illuminate\Support\Carbon::createFromFormat('!Y-m-d', $endInput);
                    if (! $customStart || ! $customEnd || $customEnd->lt($customStart)) throw new \InvalidArgumentException();
                    $periodStart = $customStart->startOfDay();
                    $periodEnd = $customEnd->endOfDay();
                } catch (\Throwable $e) {
                    $dateError = 'Choose a valid start date and end date.';
                    $period = 'today';
                    $periodStart = $now->copy()->startOfDay();
                    $periodEnd = $now->copy()->endOfDay();
                }
                break;
        }

        $periodDays = max(1, (int) $periodStart->diffInDays($periodEnd) + 1);
        if ($period === 'last_month') {
            $previousStart = $periodStart->copy()->subMonthNoOverflow()->startOfMonth();
            $previousEnd = $previousStart->copy()->endOfMonth();
        } elseif ($period === 'this_year') {
            $previousStart = $periodStart->copy()->subYear();
            $previousEnd = $periodEnd->copy()->subYear();
        } else {
            $previousEnd = $periodStart->copy()->subSecond();
            $previousStart = $previousEnd->copy()->subDays($periodDays)->startOfDay();
        }

        $baseOrders = fn () => \App\Models\Order::query()->when(! $canViewAllOrders, fn ($q) => $q->where('assigned_user_id', $user->id));
        $inPeriod = fn ($q, $column = 'created_at') => $q->whereBetween($column, [$periodStart, $periodEnd]);
        $inPrevious = fn ($q, $column = 'created_at') => $q->whereBetween($column, [$previousStart, $previousEnd]);
        $money = fn ($value) => '₦' . number_format((float) $value, 2);
        $change = function ($current, $previous) {
            if ((float) $previous == 0.0) return null;
            return (($current - $previous) / abs($previous)) * 100;
        };

        $totalOrders = $previousOrders = 0;
        $assignedOrders = $confirmedOrders = $pendingOrders = 0;
        $confirmationRate = 0;
        $deliveredCount = $failedCount = $returnedCount = 0;
        $deliverySuccessRate = $previousDeliverySuccessRate = 0;
        $netRevenue = $previousRevenue = $aov = $previousAov = 0;
        $cogs = $previousCogs = $grossProfit = $grossMargin = 0;
        $netProfit = $previousNetProfit = 0;
        $inventoryValue = 0;
        $repeatPurchaseRate = 0;
        $repeatCustomers = $periodCustomers = 0;
        $expenseTotal = $previousExpenseTotal = 0;
        $topProducts = collect();
        $recentOrders = collect();
        $statusBreakdown = collect();
        $lowStockProducts = collect();

        if ($canViewDashboard) {
            $totalOrders = $inPeriod($baseOrders())->count();
            $previousOrders = $inPrevious($baseOrders())->count();

            $assignedOrders = $baseOrders()->whereBetween('sales_assigned_at', [$periodStart, $periodEnd])->count();
            $pendingStatuses = ['new', 'pending_confirmation', 'not_picking_calls', 'switched_off', 'rescheduled'];
            $pendingOrders = $baseOrders()->whereIn('status', $pendingStatuses)->count();

            // Count distinct orders that entered confirmed status during the selected period.
            $confirmedOrders = \App\Models\OrderStatusHistory::query()
                ->where('status', 'confirmed')
                ->whereBetween('created_at', [$periodStart, $periodEnd])
                ->whereHas('order', fn ($q) => $q->when(! $canViewAllOrders, fn ($q2) => $q2->where('assigned_user_id', $user->id)))
                ->distinct('order_id')->count('order_id');
            $confirmationRate = $assignedOrders > 0 ? ($confirmedOrders / $assignedOrders) * 100 : 0;

            // All delivery outcome counts use the same cohort as the status breakdown:
            // orders CREATED in the selected period, grouped by their CURRENT status.
            // This keeps Delivery Outcomes, Delivery Success Rate and Order Status Breakdown consistent.
            $recentOrders = $baseOrders()->with('customer')->latest()->limit(7)->get();
            $statusBreakdown = $baseOrders()
                ->select('status', \Illuminate\Support\Facades\DB::raw('COUNT(*) as aggregate'))
                ->whereBetween('created_at', [$periodStart, $periodEnd])
                ->groupBy('status')
                ->orderByDesc('aggregate')
                ->get();

            $statusCounts = $statusBreakdown->pluck('aggregate', 'status');
            $deliveredCount = (int) $statusCounts->get('delivered', 0);
            $failedCount = (int) $statusCounts->get('failed_delivery', 0);
            $returnedCount = (int) $statusCounts->get('returned', 0);

            $deliverySuccessRate = $totalOrders > 0
                ? ($deliveredCount / $totalOrders) * 100
                : 0;

            // Previous-period comparison uses the same current-status/cohort definition.
            $previousDeliveredCount = $inPrevious(
                $baseOrders()->where('status', 'delivered'),
                'created_at'
            )->count();

            $previousDeliverySuccessRate = $previousOrders > 0
                ? ($previousDeliveredCount / $previousOrders) * 100
                : 0;

            if ($canViewBusinessMetrics) {
                $topProducts = \App\Models\OrderItem::query()->select('product_name', \Illuminate\Support\Facades\DB::raw('SUM(quantity) as units_sold'), \Illuminate\Support\Facades\DB::raw('SUM(total_price) as sales_value'))
                    ->whereHas('order', fn ($q) => $q->where('status', 'delivered')->whereBetween('created_at', [$periodStart, $periodEnd])->when(! $canViewAllOrders, fn ($q2) => $q2->where('assigned_user_id', $user->id)))
                    ->groupBy('product_name')->orderByDesc('units_sold')->limit(5)->get();

                // Inventory valuation uses physical stock (including reserved units) × current product cost.
                $inventoryValue = (float) \Illuminate\Support\Facades\DB::table('inventory_stocks')
                    ->join('products', 'products.id', '=', 'inventory_stocks.product_id')
                    ->selectRaw('COALESCE(SUM(inventory_stocks.quantity * products.cost_price), 0) as stock_value')
                    ->value('stock_value');

                $lowStockProducts = \Illuminate\Support\Facades\DB::table('products')
                    ->leftJoinSub(\Illuminate\Support\Facades\DB::table('inventory_stocks')->select('product_id', \Illuminate\Support\Facades\DB::raw('SUM(GREATEST(quantity - reserved_quantity, 0)) as available_stock'))->groupBy('product_id'), 'stock_totals', fn ($join) => $join->on('products.id', '=', 'stock_totals.product_id'))
                    ->where('products.is_active', true)
                    ->whereRaw('COALESCE(stock_totals.available_stock, 0) <= products.low_stock_threshold')
                    ->select('products.id', 'products.name', 'products.low_stock_threshold', \Illuminate\Support\Facades\DB::raw('COALESCE(stock_totals.available_stock, 0) as available_stock'))
                    ->orderBy('available_stock')->limit(6)->get();

                $deliveredOrders = $baseOrders()->where('status', 'delivered')->whereBetween('created_at', [$periodStart, $periodEnd])->get(['id', 'total_amount', 'customer_id']);
                $netRevenue = (float) $deliveredOrders->sum('total_amount');
                $aov = $deliveredOrders->count() > 0 ? $netRevenue / $deliveredOrders->count() : 0;

                $previousDeliveredOrders = $baseOrders()->where('status', 'delivered')->whereBetween('created_at', [$previousStart, $previousEnd])->get(['id', 'total_amount']);
                $previousRevenue = (float) $previousDeliveredOrders->sum('total_amount');
                $previousAov = $previousDeliveredOrders->count() > 0 ? $previousRevenue / $previousDeliveredOrders->count() : 0;

                $deliveredIds = $deliveredOrders->pluck('id');
                $cogs = (float) \App\Models\OrderItem::query()->whereIn('order_id', $deliveredIds)->join('products', 'products.id', '=', 'order_items.product_id')->sum(\Illuminate\Support\Facades\DB::raw('order_items.quantity * products.cost_price'));
                $previousIds = $previousDeliveredOrders->pluck('id');
                $previousCogs = (float) \App\Models\OrderItem::query()->whereIn('order_id', $previousIds)->join('products', 'products.id', '=', 'order_items.product_id')->sum(\Illuminate\Support\Facades\DB::raw('order_items.quantity * products.cost_price'));
                $grossProfit = $netRevenue - $cogs;
                $grossMargin = $netRevenue > 0 ? ($grossProfit / $netRevenue) * 100 : 0;

                $expenseTotal = (float) \App\Models\FinanceTransaction::query()->where('type', 'expense')->whereBetween('transaction_date', [$periodStart->toDateString(), $periodEnd->toDateString()])->sum('amount');
                $previousExpenseTotal = (float) \App\Models\FinanceTransaction::query()->where('type', 'expense')->whereBetween('transaction_date', [$previousStart->toDateString(), $previousEnd->toDateString()])->sum('amount');
                $netProfit = $netRevenue - $expenseTotal;
                $previousNetProfit = $previousRevenue - $previousExpenseTotal;

                // Repeat purchase rate: delivered customers in this period with 2+ delivered orders in this period.
                $customerOrderCounts = $baseOrders()->where('status', 'delivered')->whereBetween('created_at', [$periodStart, $periodEnd])
                    ->whereNotNull('customer_id')->select('customer_id', \Illuminate\Support\Facades\DB::raw('COUNT(*) as orders_count'))->groupBy('customer_id')->get();
                $periodCustomers = $customerOrderCounts->count();
                $repeatCustomers = $customerOrderCounts->where('orders_count', '>=', 2)->count();
                $repeatPurchaseRate = $periodCustomers > 0 ? ($repeatCustomers / $periodCustomers) * 100 : 0;
            }
        }

        $isSalesRepView = ! $canViewBusinessMetrics;
        $periodLabel = match ($period) {
            'yesterday' => 'Yesterday', 'last_7_days' => 'Last 7 Days', 'last_30_days' => 'Last 30 Days',
            'this_month' => 'This Month', 'last_month' => 'Last Month',
            'this_year' => 'This Year', 'custom' => 'Custom Range', default => 'Today',
        };
    @endphp

    <div class="space-y-6">
        <div class="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
            <div>
                <p class="text-sm font-medium text-muted">Welcome back, {{ $user->name }}.</p>
                <h1 class="mt-1 text-2xl font-extrabold tracking-tight text-accent">{{ $canViewBusinessMetrics ? 'Business Performance' : 'Sales Performance' }}</h1>
                <p class="mt-1 text-sm text-muted">{{ $periodStart->format('M j, Y') }} – {{ $periodEnd->format('M j, Y') }} · {{ $periodLabel }}</p>
            </div>

            <form method="GET" action="{{ route('dashboard') }}" class="flex flex-wrap items-end gap-2 rounded-xl border border-border bg-white p-3 shadow-sm">
                <div>
                    <label for="period" class="mb-1 block text-xs font-semibold text-secondary">Reporting period</label>
                    <select id="period" name="period" onchange="const range = document.getElementById('custom-range-fields'); if (this.value === 'custom') { range.classList.remove('hidden'); } else { this.form.submit(); }" class="rounded-lg border border-border bg-white px-3 py-2 text-sm font-medium text-accent">
                        <option value="today" @selected($period === 'today')>Today</option>
                        <option value="yesterday" @selected($period === 'yesterday')>Yesterday</option>
                        <option value="last_7_days" @selected($period === 'last_7_days')>Last 7 Days</option>
                        <option value="last_30_days" @selected($period === 'last_30_days')>Last 30 Days</option>
                        <option value="this_month" @selected($period === 'this_month')>This Month</option>
                        <option value="last_month" @selected($period === 'last_month')>Last Month</option>
                        <option value="this_year" @selected($period === 'this_year')>This Year</option>
                        <option value="custom" @selected($period === 'custom')>Custom Range</option>
                    </select>
                </div>
                <div id="custom-range-fields" class="{{ $period === 'custom' ? '' : 'hidden' }} flex flex-wrap items-end gap-2">
                    <div>
                        <label for="start_date" class="mb-1 block text-xs font-semibold text-secondary">From</label>
                        <input id="start_date" type="date" name="start_date" value="{{ $startInput }}" required class="rounded-lg border border-border bg-white px-3 py-2 text-sm text-accent">
                    </div>
                    <div>
                        <label for="end_date" class="mb-1 block text-xs font-semibold text-secondary">To</label>
                        <input id="end_date" type="date" name="end_date" value="{{ $endInput }}" min="{{ $startInput }}" required class="rounded-lg border border-border bg-white px-3 py-2 text-sm text-accent">
                    </div>
                    <button type="submit" class="rounded-lg bg-primary px-4 py-2 text-sm font-bold text-white">Apply</button>
                </div>
            </form>
        </div>

        @if ($dateError)
            <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ $dateError }}</div>
        @endif

        @if (! $canViewDashboard)
            <div class="rounded-2xl border border-border bg-white p-8 text-center shadow-sm">
                <h2 class="text-lg font-bold text-accent">Dashboard access unavailable</h2>
                <p class="mt-2 text-sm text-muted">Your account does not have permission to view dashboard information.</p>
            </div>
        @else
            @if ($canViewBusinessMetrics)
                <div>
                    <div class="mb-3 flex items-center justify-between"><h2 class="text-base font-bold text-accent">Business KPIs</h2><span class="text-xs text-muted">Compared with the previous equivalent period</span></div>
                    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                        @php
                            $ownerCards = [
                                ['Net Revenue', $money($netRevenue), $change($netRevenue, $previousRevenue), 'Revenue from delivered orders created in this period'],
                                ['Net Profit', $money($netProfit), $change($netProfit, $previousNetProfit), 'Gross profit less recorded expenses'],
                                ['Total Orders', number_format($totalOrders), $change($totalOrders, $previousOrders), 'Orders created in this period'],
                                ['Average Order Value', $money($aov), $change($aov, $previousAov), 'Revenue per delivered order'],
                                ['ROAS', 'Not tracked', null, 'Ad spend integration required'],
                                ['CAC', 'Not tracked', null, 'Acquisition spend and new-customer attribution required'],
                                ['Delivery Success Rate', number_format($deliverySuccessRate, 1) . '%', $change($deliverySuccessRate, $previousDeliverySuccessRate), 'Delivered orders ÷ all orders created in this period'],
                                ['Inventory Value', $money($inventoryValue), null, 'Physical stock × current product cost'],
                                ['Gross Profit Margin', number_format($grossMargin, 1) . '%', null, 'Gross profit ÷ revenue from delivered orders in this period'],
                                ['Repeat Purchase Rate', number_format($repeatPurchaseRate, 1) . '%', null, 'Repeat delivered customers in this period'],
                            ];
                        @endphp
                        @foreach ($ownerCards as [$label, $value, $delta, $description])
                            <div class="rounded-xl border border-border bg-white p-4 shadow-sm">
                                <p class="text-xs font-semibold uppercase tracking-wide text-muted">{{ $label }}</p>
                                <p class="mt-2 text-2xl font-extrabold text-accent">{{ $value }}</p>
                                @if ($delta !== null)
                                    <p class="mt-1 text-xs font-semibold {{ $delta >= 0 ? 'text-green-700' : 'text-red-600' }}">{{ $delta >= 0 ? '+' : '' }}{{ number_format($delta, 1) }}% vs previous period</p>
                                @endif
                                <p class="mt-2 text-xs leading-5 text-muted">{{ $description }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="grid gap-4 xl:grid-cols-3">
                    <section class="rounded-xl border border-border bg-white p-5 shadow-sm xl:col-span-2">
                        <div class="flex items-center justify-between"><h2 class="font-bold text-accent">Sales & profitability</h2><span class="text-xs text-muted">Selected period</span></div>
                        <div class="mt-4 grid gap-4 sm:grid-cols-3">
                            <div class="rounded-lg bg-surface p-4"><p class="text-xs text-muted">Delivered revenue</p><p class="mt-1 text-lg font-extrabold text-accent">{{ $money($netRevenue) }}</p></div>
                            <div class="rounded-lg bg-surface p-4"><p class="text-xs text-muted">Cost of goods sold</p><p class="mt-1 text-lg font-extrabold text-accent">{{ $money($cogs) }}</p></div>
                            <div class="rounded-lg bg-surface p-4"><p class="text-xs text-muted">Recorded expenses</p><p class="mt-1 text-lg font-extrabold text-accent">{{ $money($expenseTotal) }}</p></div>
                        </div>
                        <p class="mt-3 text-xs leading-5 text-muted">Profit figures use current product cost prices and all Finance Transactions marked as expenses. If inventory purchases are also recorded as expenses, net profit may double-count those costs. Refunds are not deducted because no refund data source is currently connected.</p>
                    </section>
                    <section class="rounded-xl border border-border bg-white p-5 shadow-sm">
                        <h2 class="font-bold text-accent">Delivery outcomes</h2><p class="mt-1 text-xs text-muted">Current statuses of orders created in the selected period</p>
                        <div class="mt-4 space-y-4">
                            @foreach ([['Delivered', $deliveredCount, 'bg-green-500'], ['Failed', $failedCount, 'bg-red-500'], ['Returned', $returnedCount, 'bg-amber-500']] as [$label, $count, $bar])
                                <div><div class="mb-1 flex justify-between text-sm"><span class="text-secondary">{{ $label }}</span><strong class="text-accent">{{ number_format($count) }}</strong></div><div class="h-2 overflow-hidden rounded-full bg-surface"><div class="h-full {{ $bar }}" style="width: {{ $totalOrders > 0 ? min(100, ($count / $totalOrders) * 100) : 0 }}%"></div></div></div>
                            @endforeach
                        </div>
                    </section>
                </div>
            @else
                <div>
                    <div class="mb-3 flex items-center justify-between"><h2 class="text-base font-bold text-accent">My sales KPIs</h2><span class="text-xs text-muted">Assigned orders only</span></div>
                    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ([['Assigned Orders', number_format($assignedOrders), 'Orders assigned to you in the selected period'], ['Confirmed Orders', number_format($confirmedOrders), 'Orders moved to confirmed during the selected period'], ['Confirmation Rate', number_format($confirmationRate, 1) . '%', 'Confirmed orders ÷ orders assigned in the period'], ['Pending Orders', number_format($pendingOrders), 'Currently awaiting confirmation or follow-up'], ['Successful Calls', 'Not tracked', 'Call outcome tracking is not connected'], ['Average Response Time', 'Not tracked', 'First-response timestamps are not available']] as [$label, $value, $description])
                            <div class="rounded-xl border border-border bg-white p-5 shadow-sm"><p class="text-xs font-semibold uppercase tracking-wide text-muted">{{ $label }}</p><p class="mt-2 text-3xl font-extrabold text-accent">{{ $value }}</p><p class="mt-2 text-xs leading-5 text-muted">{{ $description }}</p></div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="grid gap-4 xl:grid-cols-2">
                <section class="rounded-xl border border-border bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between"><h2 class="font-bold text-accent">Order status breakdown</h2><span class="text-xs text-muted">Orders created in period</span></div>
                    @if ($statusBreakdown->isEmpty())
                        <p class="mt-5 text-sm text-muted">No orders in this reporting period.</p>
                    @else
                        <div class="mt-4 space-y-3">
                            @foreach ($statusBreakdown as $item)
                                <div class="flex items-center justify-between gap-3"><span class="text-sm text-secondary">{{ \Illuminate\Support\Str::headline($item->status) }}</span><span class="rounded-lg bg-surface px-3 py-1 text-sm font-bold text-accent">{{ number_format($item->aggregate) }}</span></div>
                            @endforeach
                        </div>
                    @endif
                </section>

                <section class="rounded-xl border border-border bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between"><h2 class="font-bold text-accent">{{ $canViewBusinessMetrics ? 'Top selling products' : 'My recent orders' }}</h2>@if ($canViewBusinessMetrics)<span class="text-xs text-muted">Delivered units</span>@endif</div>
                    @if ($canViewBusinessMetrics)
                        @forelse ($topProducts as $product)
                            <div class="mt-4 flex items-center justify-between gap-3 border-b border-border pb-3 last:border-0"><span class="text-sm font-medium text-accent">{{ $product->product_name }}</span><span class="text-right"><strong class="block text-sm text-accent">{{ number_format($product->units_sold) }} units</strong><span class="text-xs text-muted">{{ $money($product->sales_value) }}</span></span></div>
                        @empty
                            <p class="mt-5 text-sm text-muted">No delivered product sales in this period.</p>
                        @endforelse
                    @else
                        @forelse ($recentOrders as $order)
                            <div class="mt-4 flex items-center justify-between gap-3 border-b border-border pb-3 last:border-0"><div><p class="text-sm font-semibold text-accent">{{ $order->order_number }}</p><p class="text-xs text-muted">{{ $order->customer?->name ?? 'Customer unavailable' }}</p></div><span class="rounded-lg bg-surface px-2.5 py-1 text-xs font-semibold text-secondary">{{ \Illuminate\Support\Str::headline($order->status) }}</span></div>
                        @empty
                            <p class="mt-5 text-sm text-muted">No assigned orders found.</p>
                        @endforelse
                    @endif
                </section>
            </div>

            @if ($canViewBusinessMetrics)
                <section class="rounded-xl border border-border bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between"><h2 class="font-bold text-accent">Inventory attention</h2><span class="text-xs text-muted">Available units at or below low-stock threshold</span></div>
                    @forelse ($lowStockProducts as $product)
                        <div class="mt-3 flex items-center justify-between gap-3 border-b border-border pb-3 last:border-0"><span class="text-sm font-medium text-accent">{{ $product->name }}</span><span class="text-xs font-semibold {{ $product->available_stock <= 0 ? 'text-red-600' : 'text-amber-700' }}">{{ number_format($product->available_stock) }} available · threshold {{ number_format($product->low_stock_threshold) }}</span></div>
                    @empty
                        <p class="mt-4 text-sm text-muted">No products are currently at or below their low-stock threshold.</p>
                    @endforelse
                </section>
            @endif

            <section class="rounded-xl border border-border bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between"><h2 class="font-bold text-accent">Recent orders</h2><a href="{{ route('orders.index') }}" class="text-sm font-semibold text-primary hover:underline">View orders</a></div>
                @if ($recentOrders->isEmpty())
                    <p class="mt-4 text-sm text-muted">No orders available for this account.</p>
                @else
                    <div class="mt-4 overflow-x-auto"><table class="min-w-full text-left text-sm"><thead><tr class="border-b border-border text-xs uppercase tracking-wide text-muted"><th class="px-3 py-3">Order</th><th class="px-3 py-3">Customer</th><th class="px-3 py-3">Status</th><th class="px-3 py-3">Date</th>@if ($canViewBusinessMetrics)<th class="px-3 py-3 text-right">Amount</th>@endif</tr></thead><tbody>
                        @foreach ($recentOrders as $order)
                            <tr class="border-b border-border last:border-0"><td class="px-3 py-3 font-semibold text-accent">{{ $order->order_number }}</td><td class="px-3 py-3 text-secondary">{{ $order->customer?->name ?? '—' }}</td><td class="px-3 py-3"><span class="rounded-md bg-surface px-2 py-1 text-xs font-semibold text-secondary">{{ \Illuminate\Support\Str::headline($order->status) }}</span></td><td class="px-3 py-3 text-secondary">{{ $order->created_at?->format('M j, Y') }}</td>@if ($canViewBusinessMetrics)<td class="px-3 py-3 text-right font-semibold text-accent">{{ $money($order->total_amount) }}</td>@endif</tr>
                        @endforeach
                    </tbody></table></div>
                @endif
            </section>
        @endif
    </div>
</x-layouts.app>
