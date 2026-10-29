<?php

use App\Models\InventoryStock;
use App\Models\InventoryTransaction;
use App\Models\Location;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

new
#[Layout('components.layouts.app')]
class extends Component
{
    use WithPagination;

    public string $dateFrom = '';
    public string $dateTo = '';

    public string $productId = '';
    public string $locationId = '';
    public string $transactionType = '';

    public int $perPage = 15;

    public function mount(): void
    {
        $this->dateFrom = now()->startOfMonth()->format('Y-m-d');
        $this->dateTo = now()->format('Y-m-d');
    }

    public function updatedDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatedDateTo(): void
    {
        $this->resetPage();
    }

    public function updatedProductId(): void
    {
        $this->resetPage();
    }

    public function updatedLocationId(): void
    {
        $this->resetPage();
    }

    public function updatedTransactionType(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->resetPage();
    }

    private function dateRange(): array
    {
        return [
            Carbon::parse($this->dateFrom)->startOfDay(),
            Carbon::parse($this->dateTo)->endOfDay(),
        ];
    }

    private function transactionQuery(): Builder
    {
        [$from, $to] = $this->dateRange();

        return InventoryTransaction::query()
            ->whereBetween('created_at', [$from, $to])
            ->when(
                $this->productId !== '',
                fn (Builder $query) =>
                    $query->where('product_id', $this->productId)
            )
            ->when(
                $this->locationId !== '',
                fn (Builder $query) =>
                    $query->where('location_id', $this->locationId)
            )
            ->when(
                $this->transactionType !== '',
                fn (Builder $query) =>
                    $query->where('type', $this->transactionType)
            );
    }

    public function render()
    {
        [$from, $to] = $this->dateRange();

        /*
        |--------------------------------------------------------------------------
        | Products
        |--------------------------------------------------------------------------
        */

        $products = Product::query()
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'sku',
                'cost_price',
                'stock_quantity',
                'low_stock_threshold',
                'is_active',
            ]);

        /*
        |--------------------------------------------------------------------------
        | Locations
        |--------------------------------------------------------------------------
        */

        $locations = Location::query()
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'type',
                'is_active',
            ]);

        /*
        |--------------------------------------------------------------------------
        | Current Inventory
        |--------------------------------------------------------------------------
        */

        $stockQuery = InventoryStock::query()
            ->when(
                $this->productId !== '',
                fn (Builder $query) =>
                    $query->where('product_id', $this->productId)
            )
            ->when(
                $this->locationId !== '',
                fn (Builder $query) =>
                    $query->where('location_id', $this->locationId)
            );

        $totalStockUnits = (clone $stockQuery)
            ->sum('quantity');

        $reservedUnits = (clone $stockQuery)
            ->sum('reserved_quantity');

        $availableUnits = max(
            0,
            $totalStockUnits - $reservedUnits
        );

        /*
        |--------------------------------------------------------------------------
        | Inventory Value
        |--------------------------------------------------------------------------
        */

        $stockValue = InventoryStock::query()
            ->join('products', 'products.id', '=', 'inventory_stocks.product_id')
            ->when(
                $this->productId !== '',
                fn (Builder $query) =>
                    $query->where('inventory_stocks.product_id', $this->productId)
            )
            ->when(
                $this->locationId !== '',
                fn (Builder $query) =>
                    $query->where('inventory_stocks.location_id', $this->locationId)
            )
            ->selectRaw(
                'COALESCE(SUM(inventory_stocks.quantity * products.cost_price), 0) as value'
            )
            ->value('value');

        /*
        |--------------------------------------------------------------------------
        | Low Stock / Out Of Stock
        |--------------------------------------------------------------------------
        */

        $lowStockProducts = Product::query()
            ->whereColumn('stock_quantity', '<=', 'low_stock_threshold')
            ->when(
                $this->productId !== '',
                fn (Builder $query) =>
                    $query->where('id', $this->productId)
            )
            ->count();

        $outOfStockProducts = Product::query()
            ->where('stock_quantity', '<=', 0)
            ->when(
                $this->productId !== '',
                fn (Builder $query) =>
                    $query->where('id', $this->productId)
            )
            ->count();

        /*
        |--------------------------------------------------------------------------
        | Transaction Metrics
        |--------------------------------------------------------------------------
        */

        $transactionsQuery = $this->transactionQuery();

        $totalTransactions = (clone $transactionsQuery)->count();

        $receivedUnits = (clone $transactionsQuery)
            ->whereIn('type', [
                'receive',
                'received',
                'stock_received',
            ])
            ->sum('quantity');

        $adjustmentUnits = (clone $transactionsQuery)
            ->whereIn('type', [
                'adjustment',
                'adjust',
                'stock_adjustment',
            ])
            ->sum('quantity');

        $transferUnits = (clone $transactionsQuery)
            ->whereIn('type', [
                'transfer_out',
                'transfer_in',
            ])
            ->sum('quantity');

        $orderConsumedUnits = (clone $transactionsQuery)
            ->whereIn('type', [
                'order_consumed',
                'consume_order',
            ])
            ->sum('quantity');

        $returnedUnits = (clone $transactionsQuery)
            ->whereIn('type', [
                'order_return_in',
                'returned',
                'return',
            ])
            ->sum('quantity');

        /*
        |--------------------------------------------------------------------------
        | Product Inventory Performance
        |--------------------------------------------------------------------------
        */

        $productInventory = Product::query()
            ->when(
                $this->productId !== '',
                fn (Builder $query) =>
                    $query->where('id', $this->productId)
            )
            ->with([
                'inventoryStocks' => function ($query) {
                    if ($this->locationId !== '') {
                        $query->where('location_id', $this->locationId);
                    }
                },
            ])
            ->orderBy('name')
            ->get();

        /*
        |--------------------------------------------------------------------------
        | Location Inventory Performance
        |--------------------------------------------------------------------------
        */

        $locationInventory = Location::query()
            ->when(
                $this->locationId !== '',
                fn (Builder $query) =>
                    $query->where('id', $this->locationId)
            )
            ->withSum([
                'inventoryStocks as total_units' => function ($query) {
                    if ($this->productId !== '') {
                        $query->where('product_id', $this->productId);
                    }
                },
            ], 'quantity')
            ->withSum([
                'inventoryStocks as reserved_units' => function ($query) {
                    if ($this->productId !== '') {
                        $query->where('product_id', $this->productId);
                    }
                },
            ], 'reserved_quantity')
            ->orderBy('name')
            ->get();

        /*
        |--------------------------------------------------------------------------
        | Inventory Transactions
        |--------------------------------------------------------------------------
        */

        $transactions = (clone $transactionsQuery)
            ->with([
                'product:id,name,sku',
                'location:id,name,type',
            ])
            ->latest()
            ->paginate($this->perPage);

        return $this->view([
            'products' => $products,
            'locations' => $locations,

            'productInventory' => $productInventory,
            'locationInventory' => $locationInventory,

            'transactions' => $transactions,

            'totalStockUnits' => $totalStockUnits,
            'reservedUnits' => $reservedUnits,
            'availableUnits' => $availableUnits,
            'stockValue' => $stockValue,

            'lowStockProducts' => $lowStockProducts,
            'outOfStockProducts' => $outOfStockProducts,

            'totalTransactions' => $totalTransactions,
            'receivedUnits' => $receivedUnits,
            'adjustmentUnits' => $adjustmentUnits,
            'transferUnits' => $transferUnits,
            'orderConsumedUnits' => $orderConsumedUnits,
            'returnedUnits' => $returnedUnits,
        ]);
    }
};
?>

<div class="space-y-8">

    {{-- Header --}}
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">

        <div>
            <p class="text-sm font-medium text-secondary">
                Inventory levels and stock movement
            </p>

            <h1 class="mt-1 text-2xl font-extrabold tracking-tight text-accent sm:text-3xl">
                Inventory Report
            </h1>

            <p class="mt-2 text-sm text-muted">
                Track stock levels, inventory value, movements and product availability.
            </p>
        </div>

        <a
            href="{{ route('reports.index') }}"
            class="inline-flex items-center justify-center rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-semibold text-accent shadow-sm transition hover:bg-surface"
        >
            ← Back to Reports
        </a>

    </div>


    {{-- Filters --}}
    <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">

            {{-- From --}}
            <div>
                <label class="mb-1.5 block text-sm font-semibold text-accent">
                    From
                </label>

                <input
                    type="date"
                    wire:model.live="dateFrom"
                    class="h-11 w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20"
                >
            </div>


            {{-- To --}}
            <div>
                <label class="mb-1.5 block text-sm font-semibold text-accent">
                    To
                </label>

                <input
                    type="date"
                    wire:model.live="dateTo"
                    class="h-11 w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20"
                >
            </div>


            {{-- Product --}}
            <div>
                <label class="mb-1.5 block text-sm font-semibold text-accent">
                    Product
                </label>

                <select
                    wire:model.live="productId"
                    class="h-11 w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20"
                >
                    <option value="">
                        All products
                    </option>

                    @foreach ($products as $product)
                        <option value="{{ $product->id }}">
                            {{ $product->name }}
                        </option>
                    @endforeach
                </select>
            </div>


            {{-- Location --}}
            <div>
                <label class="mb-1.5 block text-sm font-semibold text-accent">
                    Location
                </label>

                <select
                    wire:model.live="locationId"
                    class="h-11 w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20"
                >
                    <option value="">
                        All locations
                    </option>

                    @foreach ($locations as $location)
                        <option value="{{ $location->id }}">
                            {{ $location->name }}
                        </option>
                    @endforeach
                </select>
            </div>


            {{-- Transaction --}}
            <div>
                <label class="mb-1.5 block text-sm font-semibold text-accent">
                    Movement Type
                </label>

                <select
                    wire:model.live="transactionType"
                    class="h-11 w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20"
                >
                    <option value="">
                        All movements
                    </option>

                    <option value="receive">
                        Receive
                    </option>

                    <option value="adjust">
                        Adjustment
                    </option>

                    <option value="transfer_out">
                        Transfer Out
                    </option>

                    <option value="transfer_in">
                        Transfer In
                    </option>

                    <option value="order_consumed">
                        Order Consumption
                    </option>

                    <option value="order_return_in">
                        Order Return
                    </option>

                </select>
            </div>

        </div>

    </div>


    {{-- KPI Cards --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">

        {{-- Stock --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-sm font-medium text-muted">
                Total Stock
            </p>

            <p class="mt-2 text-3xl font-extrabold text-accent">
                {{ number_format($totalStockUnits) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                Current inventory units
            </p>

        </div>


        {{-- Available --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-sm font-medium text-muted">
                Available
            </p>

            <p class="mt-2 text-3xl font-extrabold text-secondary">
                {{ number_format($availableUnits) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                Stock after reservations
            </p>

        </div>


        {{-- Reserved --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-sm font-medium text-muted">
                Reserved
            </p>

            <p class="mt-2 text-3xl font-extrabold text-primary">
                {{ number_format($reservedUnits) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                Reserved for orders
            </p>

        </div>


        {{-- Stock Value --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-sm font-medium text-muted">
                Stock Value
            </p>

            <p class="mt-2 text-2xl font-extrabold text-accent">
                ₦{{ number_format($stockValue, 2) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                Based on product cost price
            </p>

        </div>


        {{-- Transactions --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-sm font-medium text-muted">
                Movements
            </p>

            <p class="mt-2 text-3xl font-extrabold text-accent">
                {{ number_format($totalTransactions) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                During selected period
            </p>

        </div>

    </div>


    {{-- Stock Status Summary --}}
    <div class="rounded-2xl border border-border bg-white p-6 shadow-sm">

        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">

            <div>
                <h3 class="font-bold text-accent">
                    Stock Status
                </h3>

                <p class="mt-1 text-sm text-muted">
                    Products requiring inventory attention.
                </p>
            </div>

            <div class="grid grid-cols-2 gap-8">

                <div class="text-right">

                    <p class="text-xs font-medium text-muted">
                        Low Stock
                    </p>

                    <p class="mt-1 text-lg font-extrabold text-primary">
                        {{ number_format($lowStockProducts) }}
                    </p>

                </div>


                <div class="text-right">

                    <p class="text-xs font-medium text-muted">
                        Out of Stock
                    </p>

                    <p class="mt-1 text-lg font-extrabold text-accent">
                        {{ number_format($outOfStockProducts) }}
                    </p>

                </div>

            </div>

        </div>

    </div>


    {{-- Movement Summary --}}
    <div class="rounded-2xl border border-border bg-white p-6 shadow-sm">

        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">

            <div>
                <h3 class="font-bold text-accent">
                    Inventory Movement Summary
                </h3>

                <p class="mt-1 text-sm text-muted">
                    Stock movements recorded during the selected period.
                </p>
            </div>

            <div class="grid grid-cols-2 gap-6 sm:grid-cols-5">

                <div class="text-right">
                    <p class="text-xs font-medium text-muted">
                        Received
                    </p>

                    <p class="mt-1 text-lg font-extrabold text-secondary">
                        {{ number_format($receivedUnits) }}
                    </p>
                </div>


                <div class="text-right">
                    <p class="text-xs font-medium text-muted">
                        Adjustments
                    </p>

                    <p class="mt-1 text-lg font-extrabold text-primary">
                        {{ number_format($adjustmentUnits) }}
                    </p>
                </div>


                <div class="text-right">
                    <p class="text-xs font-medium text-muted">
                        Transfers
                    </p>

                    <p class="mt-1 text-lg font-extrabold text-accent">
                        {{ number_format($transferUnits) }}
                    </p>
                </div>


                <div class="text-right">
                    <p class="text-xs font-medium text-muted">
                        Consumed
                    </p>

                    <p class="mt-1 text-lg font-extrabold text-primary">
                        {{ number_format($orderConsumedUnits) }}
                    </p>
                </div>


                <div class="text-right">
                    <p class="text-xs font-medium text-muted">
                        Returned
                    </p>

                    <p class="mt-1 text-lg font-extrabold text-secondary">
                        {{ number_format($returnedUnits) }}
                    </p>
                </div>

            </div>

        </div>

    </div>


    {{-- Product Inventory --}}
    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

        <div class="border-b border-border px-6 py-5">

            <h3 class="font-bold text-accent">
                Product Inventory
            </h3>

            <p class="mt-1 text-sm text-muted">
                Current stock position for each product.
            </p>

        </div>


        @if ($productInventory->isEmpty())

            <div class="px-6 py-12 text-center">

                <p class="text-sm font-medium text-accent">
                    No inventory data found.
                </p>

                <p class="mt-1 text-sm text-muted">
                    Try adjusting your product or location filter.
                </p>

            </div>

        @else

            <div class="overflow-x-auto">

                <table class="min-w-full divide-y divide-border">

                    <thead class="bg-surface">

                        <tr>

                            <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                                Product
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Stock
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Reserved
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Available
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Threshold
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Cost Value
                            </th>

                        </tr>

                    </thead>


                    <tbody class="divide-y divide-border">

                        @foreach ($productInventory as $product)

                            @php
                                $stock = $product->inventoryStocks->sum('quantity');
                                $reserved = $product->inventoryStocks->sum('reserved_quantity');
                                $available = max(0, $stock - $reserved);
                                $threshold = (int) ($product->low_stock_threshold ?? 0);

                                $stockClasses = $available <= 0
                                    ? 'bg-red-50 text-red-700'
                                    : ($available <= $threshold
                                        ? 'bg-yellow-50 text-yellow-700'
                                        : 'bg-green-50 text-green-700');

                                $costValue = $stock * (float) ($product->cost_price ?? 0);
                            @endphp

                            <tr class="transition hover:bg-surface">

                                <td class="px-6 py-4">

                                    <a
                                        href="{{ route('products.show', $product) }}"
                                        class="text-sm font-bold text-primary hover:underline"
                                    >
                                        {{ $product->name }}
                                    </a>

                                    <p class="mt-1 text-xs text-muted">
                                        SKU: {{ $product->sku ?: '—' }}
                                    </p>

                                </td>


                                <td class="px-6 py-4 text-right text-sm font-bold text-accent">
                                    {{ number_format($stock) }}
                                </td>


                                <td class="px-6 py-4 text-right text-sm font-bold text-primary">
                                    {{ number_format($reserved) }}
                                </td>


                                <td class="px-6 py-4 text-right">

                                    <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-bold {{ $stockClasses }}">
                                        {{ number_format($available) }}
                                    </span>

                                </td>


                                <td class="px-6 py-4 text-right text-sm text-muted">
                                    {{ number_format($threshold) }}
                                </td>


                                <td class="px-6 py-4 text-right text-sm font-bold text-accent">
                                    ₦{{ number_format($costValue, 2) }}
                                </td>

                            </tr>

                        @endforeach

                    </tbody>

                </table>

            </div>

        @endif

    </div>


    {{-- Location Inventory --}}
    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

        <div class="border-b border-border px-6 py-5">

            <h3 class="font-bold text-accent">
                Inventory by Location
            </h3>

            <p class="mt-1 text-sm text-muted">
                Current inventory distribution across locations.
            </p>

        </div>


        <div class="overflow-x-auto">

            <table class="min-w-full divide-y divide-border">

                <thead class="bg-surface">

                    <tr>

                        <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                            Location
                        </th>

                        <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                            Type
                        </th>

                        <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                            Units
                        </th>

                        <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                            Reserved
                        </th>

                        <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                            Available
                        </th>

                    </tr>

                </thead>


                <tbody class="divide-y divide-border">

                    @forelse ($locationInventory as $location)

                        @php
                            $units = (int) ($location->total_units ?? 0);
                            $reserved = (int) ($location->reserved_units ?? 0);
                            $available = max(0, $units - $reserved);
                        @endphp

                        <tr class="transition hover:bg-surface">

                            <td class="px-6 py-4 text-sm font-bold text-accent">
                                {{ $location->name }}
                            </td>

                            <td class="px-6 py-4 text-sm capitalize text-muted">
                                {{ str_replace('_', ' ', $location->type ?? '—') }}
                            </td>

                            <td class="px-6 py-4 text-right text-sm font-bold text-accent">
                                {{ number_format($units) }}
                            </td>

                            <td class="px-6 py-4 text-right text-sm font-bold text-primary">
                                {{ number_format($reserved) }}
                            </td>

                            <td class="px-6 py-4 text-right text-sm font-bold text-secondary">
                                {{ number_format($available) }}
                            </td>

                        </tr>

                    @empty

                        <tr>
                            <td colspan="5" class="px-6 py-10 text-center text-sm text-muted">
                                No location inventory found.
                            </td>
                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

    </div>


    {{-- Inventory Transactions --}}
    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

        <div class="border-b border-border px-6 py-5">

            <div class="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">

                <div>

                    <h3 class="font-bold text-accent">
                        Inventory Transactions
                    </h3>

                    <p class="mt-1 text-sm text-muted">
                        Stock movements matching the selected filters.
                    </p>

                </div>

                <span class="text-sm text-muted">
                    {{ number_format($transactions->total()) }} results
                </span>

            </div>

        </div>


        @if ($transactions->isEmpty())

            <div class="px-6 py-12 text-center">

                <p class="text-sm font-medium text-accent">
                    No inventory transactions found.
                </p>

                <p class="mt-1 text-sm text-muted">
                    Try adjusting your filters.
                </p>

            </div>

        @else

            <div class="overflow-x-auto">

                <table class="min-w-full divide-y divide-border">

                    <thead class="bg-surface">

                        <tr>

                            <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                                Product
                            </th>

                            <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                                Location
                            </th>

                            <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                                Movement
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Quantity
                            </th>

                            <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                                Reference
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Date
                            </th>

                        </tr>

                    </thead>


                    <tbody class="divide-y divide-border">

                        @foreach ($transactions as $transaction)

                            @php
                                $type = strtolower($transaction->type ?? '');

                                $movementClasses = match ($type) {
                                    'receive',
                                    'received',
                                    'stock_received',
                                    'transfer_in',
                                    'order_return_in',
                                    'returned',
                                    'return'
                                        => 'bg-green-50 text-green-700',

                                    'transfer_out',
                                    'order_consumed',
                                    'consume_order'
                                        => 'bg-red-50 text-red-700',

                                    default
                                        => 'bg-yellow-50 text-yellow-700',
                                };
                            @endphp

                            <tr class="transition hover:bg-surface">

                                <td class="px-6 py-4">

                                    <p class="text-sm font-bold text-accent">
                                        {{ $transaction->product?->name ?? '—' }}
                                    </p>

                                    <p class="mt-1 text-xs text-muted">
                                        {{ $transaction->product?->sku ?: '—' }}
                                    </p>

                                </td>


                                <td class="px-6 py-4 text-sm font-semibold text-accent">
                                    {{ $transaction->location?->name ?? '—' }}
                                </td>


                                <td class="px-6 py-4">

                                    <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-bold capitalize {{ $movementClasses }}">
                                        {{ str_replace('_', ' ', $transaction->type ?? 'Unknown') }}
                                    </span>

                                </td>


                                <td class="px-6 py-4 text-right text-sm font-bold text-accent">
                                    {{ number_format($transaction->quantity) }}
                                </td>


                                <td class="px-6 py-4 text-sm text-muted">
                                    {{ $transaction->reference ?? '—' }}
                                </td>


                                <td class="whitespace-nowrap px-6 py-4 text-right text-sm text-muted">
                                    {{ $transaction->created_at->format('M j, Y H:i') }}
                                </td>

                            </tr>

                        @endforeach

                    </tbody>

                </table>

            </div>


            <div class="border-t border-border px-6 py-4">
                {{ $transactions->links() }}
            </div>

        @endif

    </div>

</div>