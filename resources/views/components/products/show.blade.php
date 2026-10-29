
<?php

use App\Models\InventoryStock;
use App\Models\Product;
use Livewire\Attributes\Layout;

new #[Layout('components.layouts.app')] class extends \Livewire\Component {
    public Product $product;

    public function mount(Product $product): void
    {
        $this->product = $product;
    }

    public function toggleStatus(): void
    {
        $this->authorize('products.update');

        $this->product->update([
            'is_active' => ! $this->product->is_active,
        ]);

        $this->product->refresh();

        session()->flash('success', 'Product status updated.');
    }

    public function getInventoryStocksProperty()
    {
        return InventoryStock::query()
            ->with('location')
            ->where('product_id', $this->product->id)
            ->orderBy('location_id')
            ->get();
    }

    public function getTotalStockProperty(): int
    {
        return (int) $this->inventoryStocks->sum('quantity');
    }

    public function getTotalReservedProperty(): int
    {
        return (int) $this->inventoryStocks->sum('reserved_quantity');
    }

    public function getTotalAvailableProperty(): int
    {
        return (int) $this->inventoryStocks->sum(
            fn (InventoryStock $stock) => $stock->available_quantity
        );
    }
};
?>

<div class="space-y-6">

    @if (session('success'))
        <div class="rounded-xl border border-secondary/20 bg-secondary-light px-4 py-3 text-sm font-medium text-secondary">
            {{ session('success') }}
        </div>
    @endif


    {{-- Header --}}
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">

        <div>

            <a
                href="{{ route('products.index') }}"
                class="inline-flex items-center gap-2 text-sm font-semibold text-muted hover:text-accent"
            >
                <svg
                    class="h-4 w-4"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                >
                    <path
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        d="m15 18-6-6 6-6"
                    />
                </svg>

                Products
            </a>


            <div class="mt-4 flex items-center gap-3">

                <h1 class="text-2xl font-extrabold tracking-tight text-accent sm:text-3xl">
                    {{ $product->name }}
                </h1>

                @if ($product->is_active)

                    <span class="rounded-full bg-secondary-light px-2.5 py-1 text-xs font-bold text-secondary">
                        Active
                    </span>

                @else

                    <span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs font-bold text-muted">
                        Inactive
                    </span>

                @endif

            </div>


            <p class="mt-1 font-mono text-sm text-muted">
                {{ $product->sku }}
            </p>

        </div>


        <div class="flex gap-2">

            @can('products.update')

                <a
                    href="{{ route('products.edit', $product) }}"
                    class="inline-flex items-center justify-center gap-2 rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-bold text-accent hover:bg-surface"
                >
                    Edit
                </a>


                <button
                    wire:click="toggleStatus"
                    class="inline-flex items-center justify-center rounded-xl bg-primary px-4 py-2.5 text-sm font-bold text-white hover:bg-primary-dark"
                >
                    {{ $product->is_active ? 'Deactivate' : 'Activate' }}
                </button>

            @endcan

        </div>

    </div>


    {{-- Product Overview --}}
    <div class="grid gap-6 lg:grid-cols-3">


        {{-- Product Image --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <div class="aspect-square overflow-hidden rounded-2xl bg-primary-light">

                @if ($product->image)

                    <img
                        src="{{ Storage::url($product->image) }}"
                        alt="{{ $product->name }}"
                        class="h-full w-full object-cover"
                    >

                @else

                    <div class="flex h-full items-center justify-center">

                        <span class="text-7xl font-black text-primary/40">
                            {{ strtoupper(substr($product->name, 0, 1)) }}
                        </span>

                    </div>

                @endif

            </div>

        </div>


        {{-- Product Details --}}
        <div class="space-y-6 lg:col-span-2">


            {{-- Price + Available Stock --}}
            <div class="grid gap-4 sm:grid-cols-2">


                {{-- Cost Price --}}
                <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                    <p class="text-xs font-bold uppercase tracking-wider text-muted">
                        Cost Price
                    </p>

                    <p class="mt-2 text-2xl font-extrabold text-accent">
                        ₦{{ number_format($product->cost_price, 2) }}
                    </p>

                </div>


                {{-- Available Stock --}}
                <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                    <p class="text-xs font-bold uppercase tracking-wider text-muted">
                        Available Stock
                    </p>

                    <p class="mt-2 text-2xl font-extrabold {{ $this->totalAvailable <= $product->low_stock_threshold ? 'text-danger' : 'text-accent' }}">
                        {{ number_format($this->totalAvailable) }}
                    </p>

                    @if ($this->totalAvailable <= $product->low_stock_threshold)

                        <p class="mt-1 text-xs font-semibold text-danger">
                            Below threshold of {{ number_format($product->low_stock_threshold) }}
                        </p>

                    @endif

                </div>

            </div>


            {{-- Description --}}
            <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                <h2 class="font-bold text-accent">
                    Description
                </h2>

                <p class="mt-3 whitespace-pre-line text-sm leading-6 text-muted">
                    {{ $product->description ?: 'No description has been added for this product.' }}
                </p>

            </div>


            {{-- Product Information --}}
            <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                <h2 class="font-bold text-accent">
                    Product Information
                </h2>


                <div class="mt-4 grid gap-4 sm:grid-cols-2">


                    <div>

                        <p class="text-xs text-muted">
                            SKU
                        </p>

                        <p class="mt-1 font-mono font-bold text-accent">
                            {{ $product->sku }}
                        </p>

                    </div>


                    <div>

                        <p class="text-xs text-muted">
                            Low Stock Threshold
                        </p>

                        <p class="mt-1 font-bold text-accent">
                            {{ number_format($product->low_stock_threshold) }} units
                        </p>

                    </div>


                    <div>

                        <p class="text-xs text-muted">
                            Created
                        </p>

                        <p class="mt-1 font-bold text-accent">
                            {{ $product->created_at->format('M d, Y') }}
                        </p>

                    </div>


                    <div>

                        <p class="text-xs text-muted">
                            Status
                        </p>

                        <p class="mt-1 font-bold {{ $product->is_active ? 'text-secondary' : 'text-muted' }}">
                            {{ $product->is_active ? 'Active' : 'Inactive' }}
                        </p>

                    </div>

                </div>

            </div>

        </div>

    </div>


    {{-- Inventory Section --}}
    <div class="space-y-4">


        <div>

            <h2 class="text-xl font-extrabold tracking-tight text-accent">
                Inventory
            </h2>

            <p class="mt-1 text-sm text-muted">
                Stock levels for this product across all inventory locations.
            </p>

        </div>


        {{-- Inventory Summary --}}
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">


            {{-- Total Stock --}}
            <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                <p class="text-xs font-bold uppercase tracking-wider text-muted">
                    Total Stock
                </p>

                <p class="mt-2 text-3xl font-extrabold text-accent">
                    {{ number_format($this->totalStock) }}
                </p>

                <p class="mt-1 text-sm text-muted">
                    Across all locations
                </p>

            </div>


            {{-- Reserved --}}
            <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                <p class="text-xs font-bold uppercase tracking-wider text-muted">
                    Reserved
                </p>

                <p class="mt-2 text-3xl font-extrabold text-primary">
                    {{ number_format($this->totalReserved) }}
                </p>

                <p class="mt-1 text-sm text-muted">
                    Currently reserved for orders
                </p>

            </div>


            {{-- Available --}}
            <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

                <p class="text-xs font-bold uppercase tracking-wider text-muted">
                    Available
                </p>

                <p class="mt-2 text-3xl font-extrabold {{ $this->totalAvailable <= $product->low_stock_threshold ? 'text-danger' : 'text-secondary' }}">
                    {{ number_format($this->totalAvailable) }}
                </p>

                <p class="mt-1 text-sm text-muted">
                    Available for new orders
                </p>

            </div>

        </div>


        {{-- Stock By Location --}}
        <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">


            <div class="border-b border-border px-6 py-5">

                <h3 class="font-bold text-accent">
                    Stock by Location
                </h3>

                <p class="mt-1 text-sm text-muted">
                    See exactly where this product is currently stored.
                </p>

            </div>


            @if ($this->inventoryStocks->isEmpty())

                <div class="px-6 py-12 text-center">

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
                                stroke-width="1.8"
                                d="M20 13V7a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 2 7v6a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 20 13Z"
                            />

                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="1.8"
                                d="m3.27 6.96 8.73 5 8.73-5M12 22V12"
                            />

                        </svg>

                    </div>


                    <p class="mt-4 font-semibold text-accent">
                        No inventory recorded
                    </p>

                    <p class="mt-1 text-sm text-muted">
                        This product does not currently have stock in any inventory location.
                    </p>

                </div>

            @else


                {{-- Desktop Table --}}
                <div class="hidden overflow-x-auto md:block">

                    <table class="min-w-full divide-y divide-border">

                        <thead class="bg-surface">

                            <tr>

                                <th class="px-6 py-4 text-left text-xs font-bold uppercase tracking-wider text-muted">
                                    Location
                                </th>

                                <th class="px-6 py-4 text-left text-xs font-bold uppercase tracking-wider text-muted">
                                    Type
                                </th>

                                <th class="px-6 py-4 text-right text-xs font-bold uppercase tracking-wider text-muted">
                                    Total Stock
                                </th>

                                <th class="px-6 py-4 text-right text-xs font-bold uppercase tracking-wider text-muted">
                                    Reserved
                                </th>

                                <th class="px-6 py-4 text-right text-xs font-bold uppercase tracking-wider text-muted">
                                    Available
                                </th>

                            </tr>

                        </thead>


                        <tbody class="divide-y divide-border bg-white">

                            @foreach ($this->inventoryStocks as $stock)

                                <tr class="hover:bg-surface/60">


                                    {{-- Location --}}
                                    <td class="px-6 py-4">

                                        <div class="font-semibold text-accent">
                                            {{ $stock->location?->name ?? 'Unknown Location' }}
                                        </div>

                                        @if ($stock->location?->address)

                                            <div class="mt-1 text-xs text-muted">
                                                {{ $stock->location->address }}
                                            </div>

                                        @endif

                                    </td>


                                    {{-- Type --}}
                                    <td class="px-6 py-4">

                                        @if ($stock->location?->type)

                                            <span class="inline-flex rounded-full bg-primary-light px-2.5 py-1 text-xs font-bold capitalize text-primary">
                                                {{ str_replace('_', ' ', $stock->location->type) }}
                                            </span>

                                        @else

                                            <span class="text-sm text-muted">
                                                —
                                            </span>

                                        @endif

                                    </td>


                                    {{-- Total --}}
                                    <td class="px-6 py-4 text-right">

                                        <span class="font-bold text-accent">
                                            {{ number_format($stock->quantity) }}
                                        </span>

                                    </td>


                                    {{-- Reserved --}}
                                    <td class="px-6 py-4 text-right">

                                        <span class="font-semibold text-primary">
                                            {{ number_format($stock->reserved_quantity) }}
                                        </span>

                                    </td>


                                    {{-- Available --}}
                                    <td class="px-6 py-4 text-right">

                                        <span class="font-extrabold {{ $stock->available_quantity <= $product->low_stock_threshold ? 'text-danger' : 'text-secondary' }}">
                                            {{ number_format($stock->available_quantity) }}
                                        </span>

                                    </td>

                                </tr>

                            @endforeach

                        </tbody>


                        {{-- Totals --}}
                        <tfoot class="border-t-2 border-border bg-surface">

                            <tr>

                                <td
                                    colspan="2"
                                    class="px-6 py-4 text-sm font-extrabold text-accent"
                                >
                                    Total
                                </td>

                                <td class="px-6 py-4 text-right font-extrabold text-accent">
                                    {{ number_format($this->totalStock) }}
                                </td>

                                <td class="px-6 py-4 text-right font-extrabold text-primary">
                                    {{ number_format($this->totalReserved) }}
                                </td>

                                <td class="px-6 py-4 text-right font-extrabold text-secondary">
                                    {{ number_format($this->totalAvailable) }}
                                </td>

                            </tr>

                        </tfoot>

                    </table>

                </div>


                {{-- Mobile Location Cards --}}
                <div class="divide-y divide-border md:hidden">

                    @foreach ($this->inventoryStocks as $stock)

                        <div class="p-5">


                            <div class="flex items-start justify-between gap-4">

                                <div>

                                    <h4 class="font-bold text-accent">
                                        {{ $stock->location?->name ?? 'Unknown Location' }}
                                    </h4>

                                    @if ($stock->location?->type)

                                        <span class="mt-1 inline-flex rounded-full bg-primary-light px-2.5 py-1 text-xs font-bold capitalize text-primary">
                                            {{ str_replace('_', ' ', $stock->location->type) }}
                                        </span>

                                    @endif

                                </div>


                                <div class="text-right">

                                    <p class="text-xs font-semibold uppercase tracking-wider text-muted">
                                        Available
                                    </p>

                                    <p class="mt-1 text-xl font-extrabold {{ $stock->available_quantity <= $product->low_stock_threshold ? 'text-danger' : 'text-secondary' }}">
                                        {{ number_format($stock->available_quantity) }}
                                    </p>

                                </div>

                            </div>


                            <div class="mt-4 grid grid-cols-2 gap-3">


                                <div class="rounded-xl bg-surface p-3">

                                    <p class="text-xs text-muted">
                                        Total Stock
                                    </p>

                                    <p class="mt-1 font-bold text-accent">
                                        {{ number_format($stock->quantity) }}
                                    </p>

                                </div>


                                <div class="rounded-xl bg-surface p-3">

                                    <p class="text-xs text-muted">
                                        Reserved
                                    </p>

                                    <p class="mt-1 font-bold text-primary">
                                        {{ number_format($stock->reserved_quantity) }}
                                    </p>

                                </div>

                            </div>

                        </div>

                    @endforeach


                    {{-- Mobile Total --}}
                    <div class="bg-surface p-5">

                        <div class="flex items-center justify-between">

                            <span class="font-extrabold text-accent">
                                Total
                            </span>

                            <div class="text-right">

                                <p class="text-sm font-bold text-accent">
                                    {{ number_format($this->totalStock) }} total
                                </p>

                                <p class="text-sm font-bold text-secondary">
                                    {{ number_format($this->totalAvailable) }} available
                                </p>

                            </div>

                        </div>

                    </div>

                </div>

            @endif

        </div>

    </div>

</div>

