<?php

use App\Models\InventoryStock;
use App\Models\Location;
use App\Models\Product;
use App\Services\InventoryService;
use Livewire\Attributes\Layout;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
class extends Component
{
    public ?int $product_id = null;

    public ?int $location_id = null;

    public int $new_quantity = 0;

    public ?int $low_stock_threshold = null;

    public ?int $productDefaultThreshold = null;

    public string $reason = '';

    public function mount(?int $product = null, ?int $location = null): void
    {
        $this->authorize('inventory.adjust');

        $this->product_id = $product;
        $this->location_id = $location;

        if ($product && $location) {
            $stock = InventoryStock::where('product_id', $product)
                ->where('location_id', $location)
                ->first();

            $this->new_quantity = $stock?->quantity ?? 0;
        $this->low_stock_threshold = $stock?->low_stock_threshold;
        $this->productDefaultThreshold = Product::find($this->product_id)?->low_stock_threshold;
            $this->low_stock_threshold = $stock?->low_stock_threshold;
            $this->productDefaultThreshold = Product::find($product)?->low_stock_threshold;
        }
    }

    public function updatedProductId(): void
    {
        $this->loadCurrentQuantity();
    }

    public function updatedLocationId(): void
    {
        $this->loadCurrentQuantity();
    }

    private function loadCurrentQuantity(): void
    {
        if (! $this->product_id || ! $this->location_id) {
            return;
        }

        $stock = InventoryStock::where('product_id', $this->product_id)
            ->where('location_id', $this->location_id)
            ->first();

        $this->new_quantity = $stock?->quantity ?? 0;
    }

    public function save(): void
    {
        $this->authorize('inventory.adjust');

        $validated = $this->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'location_id' => ['required', 'integer', 'exists:locations,id'],
            'new_quantity' => ['required', 'integer', 'min:0'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $product = Product::findOrFail($validated['product_id']);
        $location = Location::findOrFail($validated['location_id']);

        app(InventoryService::class)->adjust(
            product: $product,
            location: $location,
            newQuantity: $validated['new_quantity'],
            reason: $validated['reason'],
        );

        $stock = InventoryStock::firstOrCreate(
            [
                'product_id' => $product->id,
                'location_id' => $location->id,
            ],
            [
                'quantity' => 0,
                'reserved_quantity' => 0,
            ]
        );

        $stock->update([
            'low_stock_threshold' => $validated['low_stock_threshold'],
        ]);

        session()->flash(
            'success',
            "Inventory for {$product->name} at {$location->name} has been adjusted."
        );
    }

    public function render()
    {
        return $this->view([
            'products' => Product::where('is_active', true)
                ->orderBy('name')
                ->get(),

            'locations' => Location::where('is_active', true)
                ->orderBy('name')
                ->get(),
        ]);
    }
}
?>

<div class="mx-auto max-w-3xl space-y-6">

    <div class="flex items-center gap-3">

        <a
            href="{{ route('inventory.index') }}"
            class="flex h-10 w-10 items-center justify-center rounded-xl border border-border bg-white text-muted hover:bg-surface"
        >
            ←
        </a>

        <div>
            <h1 class="text-2xl font-bold text-accent">
                Adjust Stock
            </h1>

            <p class="mt-1 text-sm text-muted">
                Correct a physical stock count while keeping an audit record.
            </p>
        </div>

    </div>


    @if(session('success'))

        <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-medium text-success">
            {{ session('success') }}
        </div>

    @endif


    <div class="rounded-2xl border border-border bg-white p-6 shadow-sm">

        <form wire:submit="save" class="space-y-6">

            <div class="grid gap-5 sm:grid-cols-2">

                <div>
                    <label class="mb-2 block text-sm font-medium text-accent">
                        Product
                    </label>

                    <select
                        wire:model.live="product_id"
                        class="w-full rounded-xl border border-border bg-white px-4 py-3 text-sm text-accent outline-none focus:border-secondary"
                    >
                        <option value="">Select product</option>

                        @foreach($products as $product)
                            <option value="{{ $product->id }}">
                                {{ $product->name }} — {{ $product->sku }}
                            </option>
                        @endforeach
                    </select>

                    @error('product_id')
                        <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                    @enderror
                </div>


                <div>
                    <label class="mb-2 block text-sm font-medium text-accent">
                        Location
                    </label>

                    <select
                        wire:model.live="location_id"
                        class="w-full rounded-xl border border-border bg-white px-4 py-3 text-sm text-accent outline-none focus:border-secondary"
                    >
                        <option value="">Select location</option>

                        @foreach($locations as $location)
                            <option value="{{ $location->id }}">
                                {{ $location->name }}
                            </option>
                        @endforeach
                    </select>

                    @error('location_id')
                        <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                    @enderror
                </div>

            </div>


            <div class="rounded-xl bg-surface p-4">

                <p class="text-xs font-medium uppercase tracking-wide text-muted">
                    Physical Quantity
                </p>

                <input
                    type="number"
                    min="0"
                    wire:model="new_quantity"
                    class="mt-2 w-full rounded-xl border border-border bg-white px-4 py-3 text-lg font-semibold text-accent outline-none focus:border-secondary"
                >

                <p class="mt-2 text-xs text-muted">
                    Enter the actual quantity physically counted at this location.
                </p>

                @error('new_quantity')
                    <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                @enderror

            </div>


            <div class="rounded-xl border border-border bg-white p-4">
                <label class="mb-2 block text-sm font-medium text-accent">
                    Low-Stock Alert Threshold
                </label>
                <input
                    type="number"
                    min="0"
                    wire:model="low_stock_threshold"
                    placeholder="Use product default"
                    class="w-full rounded-xl border border-border bg-white px-4 py-3 text-sm text-accent outline-none focus:border-secondary"
                >
                <p class="mt-2 text-xs text-muted">
                    Optional location-specific threshold. Leave empty to use the product default
                    ({{ $productDefaultThreshold ?? '—' }}).
                </p>
                @error('low_stock_threshold')
                    <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                @enderror
            </div>


            <div>
                <label class="mb-2 block text-sm font-medium text-accent">
                    Reason
                </label>

                <textarea
                    wire:model="reason"
                    rows="3"
                    placeholder="e.g. Physical count found 3 damaged units"
                    class="w-full rounded-xl border border-border bg-white px-4 py-3 text-sm text-accent outline-none focus:border-secondary"
                ></textarea>

                @error('reason')
                    <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                @enderror
            </div>


            <div class="flex justify-end gap-3 border-t border-border pt-5">

                <a
                    href="{{ route('inventory.index') }}"
                    class="rounded-xl border border-border px-5 py-2.5 text-sm font-semibold text-muted hover:bg-surface"
                >
                    Cancel
                </a>

                <button
                    type="submit"
                    class="rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white hover:bg-primary-dark"
                >
                    Save Adjustment
                </button>

            </div>

        </form>

    </div>

</div>