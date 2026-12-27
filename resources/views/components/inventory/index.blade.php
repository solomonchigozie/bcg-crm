<?php

use App\Models\InventoryStock;
use App\Models\Location;
use App\Models\Product;
use Livewire\Attributes\Layout;
use Livewire\Component;
use App\Models\StockTransferItem;

new
    #[Layout('components.layouts.app')]

    class extends Component
    {
        public string $search = '';

        public function render()
        {
            $locations = Location::query()
                ->withCount('stocks')
                ->where('is_active', true)
                ->orderBy('type')
                ->orderBy('name')
                ->get();

            $stocks = InventoryStock::query()
                ->whereHas('location', fn ($query) => $query->where('type', '!=', 'delivery_agent'))
                ->with(['product', 'location'])
                ->when($this->search !== '', function ($query) {
                    $search = '%' . trim($this->search) . '%';

                    $query->whereHas('product', function ($query) use ($search) {
                        $query
                            ->where('name', 'like', $search)
                            ->orWhere('sku', 'like', $search);
                    });
                })
                ->orderBy('product_id')
                ->orderBy('location_id')
                ->get();

            // Location-level alerts use available stock, not physical stock.
            // A location override takes precedence over the product default.
            $lowStockCount = InventoryStock::query()
                ->join('products', 'products.id', '=', 'inventory_stocks.product_id')
                ->whereRaw(
                    'GREATEST(inventory_stocks.quantity - inventory_stocks.reserved_quantity, 0) > 0'
                )
                ->whereRaw(
                    'GREATEST(inventory_stocks.quantity - inventory_stocks.reserved_quantity, 0) <= COALESCE(inventory_stocks.low_stock_threshold, products.low_stock_threshold)'
                )
                ->count();

            // Out-of-stock count includes every location, including delivery agents.
            $outOfStockCount = InventoryStock::query()
                ->whereRaw(
                    'GREATEST(quantity - reserved_quantity, 0) <= 0'
                )
                ->count();

            // Show both low-stock and out-of-stock locations in the dashboard alerts.
            // A location threshold override takes precedence over the product default.
            $lowStockItems = InventoryStock::query()
                ->with(['product', 'location.deliveryAgent'])
                ->join('products', 'products.id', '=', 'inventory_stocks.product_id')
                ->where(function ($query) {
                    $query->whereRaw(
                        'GREATEST(inventory_stocks.quantity - inventory_stocks.reserved_quantity, 0) <= 0'
                    )->orWhereRaw(
                        'GREATEST(inventory_stocks.quantity - inventory_stocks.reserved_quantity, 0) <= COALESCE(inventory_stocks.low_stock_threshold, products.low_stock_threshold)'
                    );
                })
                ->select('inventory_stocks.*')
                ->orderByRaw('GREATEST(inventory_stocks.quantity - inventory_stocks.reserved_quantity, 0) asc')
                ->limit(20)
                ->get();

            $stockAlertCount = $lowStockCount + $outOfStockCount;

            $heldUnits = (int) InventoryStock::sum('quantity');

            $inTransitUnits = (int) StockTransferItem::query()
                ->whereHas('transfer', function ($query) {
                    $query->where('status', 'in_transit');
                })
                ->selectRaw('COALESCE(SUM(quantity - received_quantity), 0) as total')
                ->value('total');

            $reservedUnits = (int) InventoryStock::sum('reserved_quantity');

            $totalUnits = $heldUnits + $inTransitUnits;

            $availableUnits = max(
                0,
                $heldUnits - $reservedUnits
            );

            // Inventory valuation includes stock held at every location plus
            // quantities currently in transit. Reserved units remain part of
            // inventory value because they are still physically owned stock.
            $inTransitByProduct = StockTransferItem::query()
                ->whereHas('transfer', function ($query) {
                    $query->where('status', 'in_transit');
                })
                ->selectRaw('product_id, COALESCE(SUM(quantity - received_quantity), 0) as total')
                ->groupBy('product_id')
                ->pluck('total', 'product_id');

            $productValuations = Product::query()
                ->withSum('inventoryStocks as stock_quantity_total', 'quantity')
                ->orderBy('name')
                ->get()
                ->map(function ($product) use ($inTransitByProduct) {
                    $inTransitQuantity = (int) ($inTransitByProduct[$product->id] ?? 0);
                    $stockQuantity = (int) ($product->stock_quantity_total ?? 0);
                    $totalQuantity = $stockQuantity + $inTransitQuantity;
                    $costPrice = (float) ($product->cost_price ?? 0);

                    $product->valuation_quantity = $totalQuantity;
                    $product->in_transit_quantity = $inTransitQuantity;
                    $product->inventory_value = $totalQuantity * $costPrice;

                    return $product;
                })
                ->filter(fn ($product) => $product->valuation_quantity > 0)
                ->sortByDesc('inventory_value')
                ->values();

            $totalInventoryValue = $productValuations->sum('inventory_value');


            return $this->view([
                'locations' => $locations,
                'stocks' => $stocks,
                'totalUnits' => $totalUnits,
                'reservedUnits' => $reservedUnits,
                'availableUnits' => $availableUnits,
                'lowStockCount' => $lowStockCount,
                'outOfStockCount' => $outOfStockCount,
                'lowStockItems' => $lowStockItems,
                'stockAlertCount' => $stockAlertCount,

                'heldUnits' => $heldUnits,
                'inTransitUnits' => $inTransitUnits,
                'productValuations' => $productValuations,
                'totalInventoryValue' => $totalInventoryValue,
            ]);
        }
    }
?>

<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col gap-5 rounded-2xl border border-border bg-white p-5 shadow-sm sm:flex-row sm:items-center sm:justify-between sm:p-6">
        <div>
            <div class="mb-2 inline-flex items-center gap-2 rounded-full bg-primary-light px-3 py-1 text-xs font-semibold text-primary">
                <span class="h-1.5 w-1.5 rounded-full bg-primary"></span>
                Inventory management
            </div>
            <h1 class="text-2xl font-bold tracking-tight text-accent sm:text-3xl">Inventory</h1>
            <p class="mt-1.5 max-w-xl text-sm leading-6 text-muted">
                Track stock across your office, warehouses and delivery agents.
            </p>
        </div>

        <div class="flex flex-wrap gap-2">

            <a
                href="{{ route('inventory.receive') }}"
                class="inline-flex items-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-dark">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                </svg>

                Receive Stock
            </a>

            <a
                href="{{ route('inventory.transfers.create') }}"
                class="inline-flex items-center gap-2 rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-semibold text-accent shadow-sm transition hover:border-secondary hover:bg-secondary-light hover:text-secondary">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-width="2" d="M8 7h13M8 17h13M3 7h.01M3 17h.01" />
                </svg>

                Transfer Stock
            </a>
            <a
                href="{{ route('inventory.agent-stock') }}"
                class="inline-flex items-center gap-2 rounded-xl border border-indigo-200 bg-indigo-50 px-4 py-2.5 text-sm font-semibold text-indigo-700 shadow-sm transition hover:bg-indigo-100">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m8-10a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm8-1v6m3-3h-6" />
                </svg>
                Stock with Agents
            </a>


        </div>

    </div>


    {{-- KPI Cards --}}
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-6">
        <div class="rounded-2xl border border-border bg-white p-4 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
            <div class="flex items-center justify-between gap-2">
                <p class="text-xs font-semibold uppercase tracking-wide text-muted">Total Units</p>
                <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-slate-100 text-slate-600">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M20 7 12 3 4 7v10l8 4 8-4V7Z M4 7l8 4 8-4M12 11v10"/></svg>
                </span>
            </div>
            <p class="mt-4 text-2xl font-bold tracking-tight text-accent">{{ number_format($totalUnits) }}</p>
            <p class="mt-1 text-xs text-muted">Across all locations</p>
        </div>

        <div class="rounded-2xl border border-emerald-100 bg-white p-4 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
            <div class="flex items-center justify-between gap-2">
                <p class="text-xs font-semibold uppercase tracking-wide text-muted">Available</p>
                <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m5 12 4 4L19 6"/></svg>
                </span>
            </div>
            <p class="mt-4 text-2xl font-bold tracking-tight text-emerald-700">{{ number_format($availableUnits) }}</p>
            <p class="mt-1 text-xs text-muted">Ready for allocation</p>
        </div>

        <div class="rounded-2xl border border-blue-100 bg-white p-4 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
            <div class="flex items-center justify-between gap-2">
                <p class="text-xs font-semibold uppercase tracking-wide text-muted">Reserved</p>
                <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-blue-50 text-blue-700">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 10V7a5 5 0 0 1 10 0v3m-11 0h12v10H6V10Z"/></svg>
                </span>
            </div>
            <p class="mt-4 text-2xl font-bold tracking-tight text-blue-700">{{ number_format($reservedUnits) }}</p>
            <p class="mt-1 text-xs text-muted">Allocated to orders</p>
        </div>

        <div class="rounded-2xl border border-amber-100 bg-white p-4 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
            <div class="flex items-center justify-between gap-2">
                <p class="text-xs font-semibold uppercase tracking-wide text-muted">Low Stock</p>
                <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-amber-50 text-amber-700">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 9v4m0 4h.01M10.3 4.8 2.9 18a1.5 1.5 0 0 0 1.3 2.2h15.6a1.5 1.5 0 0 0 1.3-2.2l-7.4-13.2a1.9 1.9 0 0 0-3.4 0Z"/></svg>
                </span>
            </div>
            <p class="mt-4 text-2xl font-bold tracking-tight text-amber-700">{{ number_format($lowStockCount) }}</p>
            <p class="mt-1 text-xs text-muted">Need replenishment</p>
        </div>

        <div class="rounded-2xl border border-red-100 bg-white p-4 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
            <div class="flex items-center justify-between gap-2">
                <p class="text-xs font-semibold uppercase tracking-wide text-muted">Out of Stock</p>
                <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-red-50 text-red-700">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 8l8 8M16 8l-8 8M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18Z"/></svg>
                </span>
            </div>
            <p class="mt-4 text-2xl font-bold tracking-tight text-red-700">{{ number_format($outOfStockCount) }}</p>
            <p class="mt-1 text-xs text-muted">No available units</p>
        </div>

        <div class="rounded-2xl border border-violet-100 bg-white p-4 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
            <div class="flex items-center justify-between gap-2">
                <p class="text-xs font-semibold uppercase tracking-wide text-muted">In Transit</p>
                <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-violet-50 text-violet-700">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 12h13m-5-5 5 5-5 5m6-9h2l3 4v5h-5"/></svg>
                </span>
            </div>
            <p class="mt-4 text-2xl font-bold tracking-tight text-violet-700">{{ number_format($inTransitUnits) }}</p>
            <p class="mt-1 text-xs text-muted">Currently travelling</p>
        </div>
    </div>


    {{-- Low Stock and Out of Stock Alerts --}}
    @if($lowStockItems->isNotEmpty())
        <div class="overflow-hidden rounded-2xl border border-amber-200 bg-white shadow-sm">
            <div class="flex flex-col gap-3 border-b border-amber-100 bg-amber-50/80 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                <div>
                    <h2 class="font-semibold text-amber-900">Low Stock &amp; Out of Stock Alerts</h2>
                    <p class="mt-1 text-sm text-amber-800">All locations that need replenishment, including delivery agents.</p>
                </div>
                <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-800">{{ $stockAlertCount }} alerts</span>
            </div>
            <div class="divide-y divide-border">
                @foreach($lowStockItems as $stock)
                    @php
                        $available = $stock->available_quantity;
                        $threshold = $stock->low_stock_threshold ?? $stock->product->low_stock_threshold;
                        $isOutOfStock = $available <= 0;
                    @endphp
                    <div class="flex flex-col gap-3 px-5 py-4 transition hover:bg-amber-50/40 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                        <div>
                            <p class="text-sm font-semibold text-accent">{{ $stock->product->name }}</p>
                            @if($stock->location->type === 'delivery_agent' && $stock->location->deliveryAgent)
                                <p class="mt-0.5 text-xs text-muted">{{ $stock->location->deliveryAgent->name }}</p>
                            @endif
                        </div>
                        <div class="flex items-center gap-4 text-sm">
                            <span class="text-muted">Available: <strong class="{{ $isOutOfStock ? 'text-red-700' : 'text-amber-700' }}">{{ number_format($available) }}</strong></span>
                            @if($isOutOfStock)
                                <span class="rounded-full bg-red-100 px-2.5 py-1 text-xs font-bold text-red-700">Out of Stock</span>
                            @else
                                <span class="text-muted">Threshold: <strong class="text-accent">{{ number_format($threshold) }}</strong></span>
                                <span class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-bold text-amber-800">Low Stock</span>
                            @endif
                            <a href="{{ route('inventory.adjust', ['product' => $stock->product_id, 'location' => $stock->location_id]) }}" class="font-semibold text-secondary hover:underline">Configure</a>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif


    {{-- Inventory Valuation --}}
    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">
        <div class="flex flex-col gap-3 border-b border-border bg-white p-5 sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <div>
                <h2 class="font-semibold text-accent">Inventory Valuation</h2>
                <p class="mt-1 text-sm text-muted">Product-level stock value calculated using cost price, including stock in transit.</p>
            </div>
            <div class="rounded-xl border border-secondary/20 bg-secondary-light px-4 py-3">
                <p class="text-xs font-semibold uppercase tracking-wide text-secondary">Total Inventory Value</p>
                <p class="mt-1 text-xl font-bold tracking-tight text-accent">₦{{ number_format($totalInventoryValue, 2) }}</p>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border">
                <thead class="bg-slate-50/90">
                    <tr>
                        <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-muted">Product</th>
                        <th class="px-6 py-4 text-right text-xs font-semibold uppercase tracking-wider text-muted">Total Units</th>
                        <th class="px-6 py-4 text-right text-xs font-semibold uppercase tracking-wider text-muted">Cost Price</th>
                        <th class="px-6 py-4 text-right text-xs font-semibold uppercase tracking-wider text-muted">Inventory Value</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse($productValuations as $product)
                        <tr class="transition-colors hover:bg-slate-50/80">
                            <td class="px-6 py-4">
                                <p class="text-sm font-semibold text-accent">{{ $product->name }}</p>
                                <p class="mt-0.5 text-xs text-muted">{{ $product->sku }}</p>
                            </td>
                            <td class="px-6 py-4 text-right text-sm font-semibold text-accent">
                                {{ number_format($product->valuation_quantity) }}
                                @if($product->in_transit_quantity > 0)
                                    <p class="mt-0.5 text-xs font-normal text-muted">{{ number_format($product->in_transit_quantity) }} in transit</p>
                                @endif
                            </td>
                            <td class="px-6 py-4 text-right text-sm text-muted">
                                ₦{{ number_format((float) $product->cost_price, 2) }}
                            </td>
                            <td class="px-6 py-4 text-right text-sm font-bold text-accent">
                                ₦{{ number_format($product->inventory_value, 2) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-6 py-12 text-center text-sm text-muted">
                                No stock available to value yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if($productValuations->isNotEmpty())
                    <tfoot class="bg-slate-50/90">
                        <tr>
                            <td class="px-6 py-4 text-sm font-bold text-accent">Total</td>
                            <td class="px-6 py-4 text-right text-sm font-bold text-accent">{{ number_format($productValuations->sum('valuation_quantity')) }}</td>
                            <td class="px-6 py-4"></td>
                            <td class="px-6 py-4 text-right text-sm font-bold text-accent">₦{{ number_format($totalInventoryValue, 2) }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
        <div class="border-t border-border bg-slate-50/70 px-5 py-3 sm:px-6">
            <p class="text-xs text-muted">Valuation = total stock quantity × product cost price. Reserved stock is included; in-transit stock is counted once until received.</p>
        </div>
    </div>


    {{-- Stock --}}
    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

        <div class="flex flex-col gap-4 border-b border-border bg-white p-5 sm:flex-row sm:items-center sm:justify-between sm:px-6">

            <div>
                <h2 class="font-semibold text-accent">
                    Stocks in Office
                </h2>

                <p class="mt-1 text-sm text-muted">
                    Stock quantities held at your office and warehouse locations.
                </p>
            </div>

            <div class="relative sm:w-80">

                <svg
                    class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-light"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-width="2" d="m21 21-4.35-4.35m2.35-5.65a8 8 0 1 1-16 0 8 8 0 0 1 16 0z" />
                </svg>

                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Search product or SKU..."
                    class="w-full rounded-xl border border-border bg-surface py-2.5 pl-9 pr-4 text-sm text-accent outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/10">

            </div>

        </div>


        <div class="overflow-x-auto">

            <table class="min-w-full divide-y divide-border">

                <thead class="bg-slate-50/90">

                    <tr>
                        <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-muted">Product</th>
                        <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-muted">Location</th>
                        <th class="px-6 py-4 text-right text-xs font-semibold uppercase tracking-wider text-muted">Quantity</th>
                        <th class="px-6 py-4 text-right text-xs font-semibold uppercase tracking-wider text-muted">Reserved</th>
                        <th class="px-6 py-4 text-right text-xs font-semibold uppercase tracking-wider text-muted">Available</th>
                        <th class="px-6 py-4 text-center text-xs font-semibold uppercase tracking-wider text-muted">Status</th>
                        <th class="px-6 py-4"></th>
                    </tr>

                </thead>

                <tbody class="divide-y divide-border">

                    @forelse($stocks as $stock)

                    @php
                    $available = $stock->available_quantity;
                    $threshold = $stock->low_stock_threshold
                        ?? $stock->product->low_stock_threshold;

                    $status = $available <= 0
                        ? 'out'
                        : ($available <= $threshold
                            ? 'low'
                            : 'healthy');
                            @endphp

                            <tr class="transition-colors hover:bg-slate-50/80">

                                <td class="px-6 py-4">

                                    <div class="flex items-center gap-3">

                                        <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-primary-light text-primary">
                                            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M20 7 12 3 4 7v10l8 4 8-4V7Z" />
                                                <path stroke-linecap="round" stroke-width="1.7" d="m4 7 8 4 8-4M12 11v10" />
                                            </svg>
                                        </div>

                                        <div>
                                            <p class="font-medium text-accent">
                                                {{ $stock->product->name }}
                                            </p>

                                            <p class="text-xs text-muted">
                                                {{ $stock->product->sku }}
                                            </p>
                                        </div>

                                    </div>

                                </td>

                                <td class="px-6 py-4">

                                    <p class="text-sm font-medium text-accent">
                                        {{ $stock->location->name }}
                                    </p>

                                    <p class="text-xs text-muted">
                                        {{ ucwords(str_replace('_', ' ', $stock->location->type)) }}
                                    </p>

                                </td>

                                <td class="px-6 py-4 text-right font-semibold text-accent">
                                    {{ number_format($stock->quantity) }}
                                </td>

                                <td class="px-6 py-4 text-right text-sm text-muted">
                                    {{ number_format($stock->reserved_quantity) }}
                                </td>

                                <td class="px-6 py-4 text-right font-semibold text-secondary">
                                    {{ number_format($available) }}
                                </td>

                                <td class="px-6 py-4 text-center">

                                    @if($status === 'out')

                                    <span class="inline-flex rounded-full bg-red-50 px-2.5 py-1 text-xs font-semibold text-danger">
                                        Out of Stock
                                    </span>

                                    @elseif($status === 'low')

                                    <span class="inline-flex rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-warning">
                                        Low Stock
                                    </span>

                                    @else

                                    <span class="inline-flex rounded-full bg-green-50 px-2.5 py-1 text-xs font-semibold text-success">
                                        Healthy
                                    </span>

                                    @endif

                                </td>

                                <td class="px-6 py-4 text-right">

                                    <a
                                        href="{{ route('inventory.adjust', ['product' => $stock->product_id, 'location' => $stock->location_id]) }}"
                                        class="text-sm font-semibold text-secondary hover:underline">
                                        Adjust
                                    </a>

                                </td>

                            </tr>

                            @empty

                            <tr>
                                <td colspan="7" class="px-6 py-14 text-center text-sm text-muted">
                                    No inventory records found.
                                </td>
                            </tr>

                            @endforelse

                </tbody>

            </table>

        </div>

    </div>

</div>