
<?php

use App\Models\InventoryStock;
use App\Models\Product;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\WithPagination;

new #[Layout('components.layouts.app')] class extends \Livewire\Component {
    use WithPagination;

    public string $search = '';

    public string $status = 'all';

    public int $perPage = 10;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function delete(Product $product): void
    {
        abort_unless(auth()->user()->can('products.delete'), 403);

        if ($product->offerItems()->exists()) {
            session()->flash(
                'error',
                'This product cannot be deleted because it is being used in an offer.'
            );

            return;
        }

        $product->delete();

        session()->flash('success', 'Product deleted successfully.');
    }

    public function toggleStatus(Product $product): void
    {
        abort_unless(auth()->user()->can('products.update'), 403);

        $product->update([
            'is_active' => ! $product->is_active,
        ]);

        session()->flash(
            'success',
            $product->is_active
                ? 'Product activated successfully.'
                : 'Product deactivated successfully.'
        );
    }

    public function with(): array
    {
        $products = Product::query()
            ->when($this->search !== '', function ($query) {
                $query->where(function ($query) {
                    $query
                        ->where('name', 'like', '%' . $this->search . '%')
                        ->orWhere('sku', 'like', '%' . $this->search . '%');
                });
            })
            ->when(
                $this->status === 'active',
                fn ($query) => $query->where('is_active', true)
            )
            ->when(
                $this->status === 'inactive',
                fn ($query) => $query->where('is_active', false)
            )
            ->latest()
            ->paginate($this->perPage);

        /*
         * ---------------------------------------------------------
         * INVENTORY TOTALS
         * ---------------------------------------------------------
         *
         * InventoryStock is the source of truth for product stock.
         *
         * We only fetch inventory totals for the products currently
         * displayed on this page. This avoids running one inventory
         * query per product.
         */
        $productIds = $products->getCollection()
            ->pluck('id')
            ->values();

        $inventoryTotals = collect();

        if ($productIds->isNotEmpty()) {
            $inventoryTotals = InventoryStock::query()
                ->whereIn('product_id', $productIds)
                ->selectRaw('
                    product_id,
                    SUM(quantity) as total_quantity,
                    SUM(reserved_quantity) as total_reserved
                ')
                ->groupBy('product_id')
                ->get()
                ->keyBy('product_id');
        }

        return [
            'products' => $products,
            'inventoryTotals' => $inventoryTotals,
        ];
    }
};
?>

<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">

        <div>

            <div class="flex items-center gap-2 text-sm text-muted">
                <span>Catalog</span>
                <span>/</span>
                <span class="font-medium text-accent">Products</span>
            </div>

            <h1 class="mt-2 text-2xl font-extrabold tracking-tight text-accent sm:text-3xl">
                Products
            </h1>

            <p class="mt-1 text-sm text-muted">
                Manage your products, pricing and inventory levels.
            </p>

        </div>


        @can('products.create')

            <a
                href="{{ route('products.create') }}"
                class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-primary-dark focus:outline-none focus:ring-2 focus:ring-primary/30"
            >

                <svg
                    class="h-5 w-5"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                >
                    <path
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        d="M12 5v14M5 12h14"
                    />
                </svg>

                Add Product

            </a>

        @endcan

    </div>


    {{-- Flash Messages --}}
    @if (session('success'))

        <div class="rounded-xl border border-secondary/20 bg-secondary-light px-4 py-3 text-sm font-medium text-secondary">
            {{ session('success') }}
        </div>

    @endif


    @if (session('error'))

        <div class="rounded-xl border border-danger/20 bg-red-50 px-4 py-3 text-sm font-medium text-danger">
            {{ session('error') }}
        </div>

    @endif


    {{-- Filters --}}
    <div class="rounded-2xl border border-border bg-white p-4 shadow-sm">

        <div class="flex flex-col gap-3 lg:flex-row">

            <div class="relative flex-1">

                <svg
                    class="pointer-events-none absolute left-3 top-1/2 h-5 w-5 -translate-y-1/2 text-muted-light"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                >
                    <path
                        fill="none"
                        stroke-width="1.8"
                        d="m21 21-4.35-4.35m2.35-5.65a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z"
                    />
                </svg>


                <input
                    wire:model.live.debounce.300ms="search"
                    type="search"
                    placeholder="Search by product name or SKU..."
                    class="w-full rounded-xl border-border bg-surface py-2.5 pl-10 pr-4 text-sm text-accent placeholder:text-muted-light focus:border-primary focus:ring-primary/20"
                >

            </div>


            <select
                wire:model.live="status"
                class="rounded-xl border-border bg-surface px-4 py-2.5 text-sm font-medium text-accent focus:border-primary focus:ring-primary/20 lg:w-44"
            >

                <option value="all">All Products</option>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>

            </select>

        </div>

    </div>


    {{-- Product Table --}}
    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

        <div class="overflow-x-auto">

            <table class="w-full min-w-[850px] text-left">

                <thead class="border-b border-border bg-surface">

                    <tr>

                        <th class="px-5 py-4 text-xs font-bold uppercase tracking-wider text-muted">
                            Product
                        </th>

                        <th class="px-5 py-4 text-xs font-bold uppercase tracking-wider text-muted">
                            SKU
                        </th>

                        <th class="px-5 py-4 text-xs font-bold uppercase tracking-wider text-muted">
                            Cost Price
                        </th>

                        <th class="px-5 py-4 text-xs font-bold uppercase tracking-wider text-muted">
                            Available Stock
                        </th>

                        <th class="px-5 py-4 text-xs font-bold uppercase tracking-wider text-muted">
                            Status
                        </th>

                        <th class="px-5 py-4 text-right text-xs font-bold uppercase tracking-wider text-muted">
                            Actions
                        </th>

                    </tr>

                </thead>


                <tbody class="divide-y divide-border">

                    @forelse ($products as $product)

                        @php
                            $inventory = $inventoryTotals->get($product->id);

                            $totalStock = (int) ($inventory?->total_quantity ?? 0);

                            $reservedStock = (int) ($inventory?->total_reserved ?? 0);

                            $availableStock = max(0, $totalStock - $reservedStock);

                            $isLowStock = $availableStock <= $product->low_stock_threshold;

                            $isOutOfStock = $availableStock <= 0;
                        @endphp


                        <tr class="transition hover:bg-surface/70">


                            {{-- Product --}}
                            <td class="px-5 py-4">

                                <a
                                    href="{{ route('products.show', $product) }}"
                                    class="flex items-center gap-3"
                                >

                                    <div class="flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-primary-light">

                                        @if ($product->image)

                                            <img
                                                src="{{ Storage::url($product->image) }}"
                                                alt="{{ $product->name }}"
                                                class="h-full w-full object-cover"
                                            >

                                        @else

                                            <span class="text-lg font-extrabold text-primary">
                                                {{ strtoupper(substr($product->name, 0, 1)) }}
                                            </span>

                                        @endif

                                    </div>


                                    <div>

                                        <p class="font-bold text-accent">
                                            {{ $product->name }}
                                        </p>

                                        <p class="mt-0.5 max-w-xs truncate text-xs text-muted">
                                            {{ $product->description ?: 'No description' }}
                                        </p>

                                    </div>

                                </a>

                            </td>


                            {{-- SKU --}}
                            <td class="px-5 py-4">

                                <span class="font-mono text-sm font-medium text-accent">
                                    {{ $product->sku }}
                                </span>

                            </td>


                            {{-- Cost Price --}}
                            <td class="px-5 py-4">

                                <span class="font-semibold text-accent">
                                    ₦{{ number_format($product->cost_price, 2) }}
                                </span>

                            </td>


                            {{-- Available Stock --}}
                            <td class="px-5 py-4">

                                <div class="flex items-center gap-2">

                                    <span
                                        class="font-extrabold {{ $isOutOfStock ? 'text-danger' : ($isLowStock ? 'text-danger' : 'text-accent') }}"
                                    >
                                        {{ number_format($availableStock) }}
                                    </span>


                                    @if ($isOutOfStock)

                                        <span class="rounded-full bg-red-50 px-2 py-1 text-[10px] font-bold text-danger">
                                            OUT
                                        </span>

                                    @elseif ($isLowStock)

                                        <span class="rounded-full bg-red-50 px-2 py-1 text-[10px] font-bold text-danger">
                                            LOW
                                        </span>

                                    @endif

                                </div>


                                <div class="mt-0.5 flex items-center gap-2 text-xs text-muted">

                                    <span>
                                        {{ number_format($totalStock) }} total
                                    </span>

                                    @if ($reservedStock > 0)

                                        <span>•</span>

                                        <span>
                                            {{ number_format($reservedStock) }} reserved
                                        </span>

                                    @endif

                                </div>


                                <p class="mt-0.5 text-xs text-muted">
                                    Threshold: {{ number_format($product->low_stock_threshold) }}
                                </p>

                            </td>


                            {{-- Status --}}
                            <td class="px-5 py-4">

                                @if ($product->is_active)

                                    <span class="inline-flex rounded-full bg-secondary-light px-2.5 py-1 text-xs font-bold text-secondary">
                                        Active
                                    </span>

                                @else

                                    <span class="inline-flex rounded-full bg-gray-100 px-2.5 py-1 text-xs font-bold text-muted">
                                        Inactive
                                    </span>

                                @endif

                            </td>


                            {{-- Actions --}}
                            <td class="px-5 py-4">

                                <div class="flex items-center justify-end gap-1">


                                    {{-- View --}}
                                    <a
                                        href="{{ route('products.show', $product) }}"
                                        class="rounded-lg p-2 text-muted transition hover:bg-surface hover:text-accent"
                                        title="View"
                                    >

                                        <svg
                                            class="h-5 w-5"
                                            fill="none"
                                            stroke="currentColor"
                                            viewBox="0 0 24 24"
                                        >
                                            <path
                                                fill="none"
                                                stroke="currentColor"
                                                stroke-width="1.8"
                                                d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z"
                                            />

                                            <circle
                                                cx="12"
                                                cy="12"
                                                r="2.5"
                                                fill="none"
                                                stroke="currentColor"
                                                stroke-width="1.8"
                                            />

                                        </svg>

                                    </a>


                                    {{-- Edit --}}
                                    @can('products.update')

                                        <a
                                            href="{{ route('products.edit', $product) }}"
                                            class="rounded-lg p-2 text-muted transition hover:bg-primary-light hover:text-primary"
                                            title="Edit"
                                        >

                                            <svg
                                                class="h-5 w-5"
                                                fill="none"
                                                stroke="currentColor"
                                                viewBox="0 0 24 24"
                                            >
                                                <path
                                                    fill="none"
                                                    stroke="currentColor"
                                                    stroke-width="1.8"
                                                    d="m14 6 4 4M4 20l3.5-.8L18.5 8.2a2.1 2.1 0 0 0-3-3L5.5 15.2 4 20Z"
                                                />
                                            </svg>

                                        </a>

                                    @endcan


                                    {{-- Toggle Status --}}
                                    @can('products.update')

                                        <button
                                            wire:click="toggleStatus({{ $product->id }})"
                                            wire:confirm="Are you sure you want to change this product's status?"
                                            class="rounded-lg p-2 text-muted transition hover:bg-surface hover:text-accent"
                                            title="Toggle status"
                                        >

                                            <svg
                                                class="h-5 w-5"
                                                fill="none"
                                                stroke="currentColor"
                                                viewBox="0 0 24 24"
                                            >
                                                <path
                                                    fill="none"
                                                    stroke="currentColor"
                                                    stroke-width="1.8"
                                                    d="M7 7h10M7 17h10M17 7l3 3-3 3M7 11l-3 3 3 3"
                                                />
                                            </svg>

                                        </button>

                                    @endcan


                                    {{-- Delete --}}
                                    @can('products.delete')

                                        <button
                                            wire:click="delete({{ $product->id }})"
                                            wire:confirm="Delete this product? This action cannot be undone."
                                            class="rounded-lg p-2 text-muted transition hover:bg-red-50 hover:text-danger"
                                            title="Delete"
                                        >

                                            <svg
                                                class="h-5 w-5"
                                                fill="none"
                                                stroke="currentColor"
                                                viewBox="0 0 24 24"
                                            >
                                                <path
                                                    fill="none"
                                                    stroke="currentColor"
                                                    stroke-width="1.8"
                                                    d="m6 7 1 13h10l1-13M4 7h16M10 11v5m4-5v5M9 7V4h6v3"
                                                />
                                            </svg>

                                        </button>

                                    @endcan

                                </div>

                            </td>

                        </tr>


                    @empty

                        <tr>

                            <td
                                colspan="6"
                                class="px-6 py-16 text-center"
                            >

                                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-primary-light text-primary">

                                    <svg
                                        class="h-7 w-7"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24"
                                    >
                                        <path
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="1.7"
                                            d="M4 7h16M6 7v12h12V7M9 7V5h6v2m-6 4h6"
                                        />
                                    </svg>

                                </div>


                                <h3 class="mt-4 font-bold text-accent">
                                    No products found
                                </h3>


                                <p class="mt-1 text-sm text-muted">

                                    @if ($search)

                                        Try adjusting your search or filters.

                                    @else

                                        Add your first product to get started.

                                    @endif

                                </p>


                                @if (!$search)

                                    @can('products.create')

                                        <a
                                            href="{{ route('products.create') }}"
                                            class="mt-5 inline-flex rounded-xl bg-primary px-4 py-2.5 text-sm font-bold text-white hover:bg-primary-dark"
                                        >
                                            Add Product
                                        </a>

                                    @endcan

                                @endif

                            </td>

                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>


        {{-- Pagination --}}
        @if ($products->hasPages())

            <div class="border-t border-border px-5 py-4">
                {{ $products->links() }}
            </div>

        @endif

    </div>

</div>

