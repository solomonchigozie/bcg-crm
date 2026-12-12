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

        $this->loadCurrentQuantity();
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
        $product = $this->product_id
            ? Product::find($this->product_id)
            : null;

        $this->productDefaultThreshold = $product?->low_stock_threshold;

        if (! $this->product_id || ! $this->location_id) {
            $this->new_quantity = 0;
            $this->low_stock_threshold = null;

            return;
        }

        $stock = InventoryStock::where('product_id', $this->product_id)
            ->where('location_id', $this->location_id)
            ->first();

        $this->new_quantity = $stock?->quantity ?? 0;
        $this->low_stock_threshold = $stock?->low_stock_threshold;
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
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
        <a
            href="{{ route('inventory.index') }}"
            aria-label="Back to inventory"
            class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-border bg-white text-lg text-accent shadow-sm transition hover:border-secondary hover:bg-surface"
        >
            ←
        </a>
        <div class="min-w-0">
            <div class="mb-1 inline-flex items-center gap-2 rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-700">
                <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                Inventory operation
            </div>
            <h1 class="text-2xl font-bold tracking-tight text-accent sm:text-3xl">Adjust Stock</h1>
            <p class="mt-1 text-sm leading-6 text-muted">Update the physical count for a product at a specific location and maintain an audit record.</p>
        </div>
    </div>

    @if(session('success'))
        <div class="flex items-start gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3.5 text-sm text-emerald-800" role="status">
            <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-emerald-100 font-bold">✓</span>
            <p class="font-medium">{{ session('success') }}</p>
        </div>
    @endif

    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">
        <div class="border-b border-border bg-slate-50/70 px-5 py-5 sm:px-7">
            <h2 class="font-semibold text-accent">Stock adjustment details</h2>
            <p class="mt-1 text-sm text-muted">Choose the stock record, enter the counted quantity and provide a reason for the adjustment.</p>
        </div>

        <form wire:submit="save" class="space-y-6 p-5 sm:p-7">
            <div class="grid gap-5 sm:grid-cols-2">
                <div class="space-y-2">
                    <label class="block text-sm font-semibold text-accent">Product <span class="text-danger">*</span></label>
                    <select
                        wire:model.live="product_id"
                        class="w-full rounded-xl border border-border bg-white px-4 py-3 text-sm text-accent shadow-sm outline-none transition focus:border-secondary focus:ring-4 focus:ring-secondary/10"
                    >
                        <option value="">Select product</option>
                        @foreach($products as $product)
                            <option value="{{ $product->id }}">{{ $product->name }} — {{ $product->sku }}</option>
                        @endforeach
                    </select>
                    @error('product_id')
                        <p class="text-xs font-medium text-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div class="space-y-2">
                    <label class="block text-sm font-semibold text-accent">Location <span class="text-danger">*</span></label>
                    <select
                        wire:model.live="location_id"
                        class="w-full rounded-xl border border-border bg-white px-4 py-3 text-sm text-accent shadow-sm outline-none transition focus:border-secondary focus:ring-4 focus:ring-secondary/10"
                    >
                        <option value="">Select location</option>
                        @foreach($locations as $location)
                            <option value="{{ $location->id }}">{{ $location->name }}</option>
                        @endforeach
                    </select>
                    @error('location_id')
                        <p class="text-xs font-medium text-danger">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="rounded-2xl border border-blue-100 bg-blue-50/60 p-4 sm:p-5">
                <div class="mb-3 flex items-center justify-between gap-3">
                    <div>
                        <label class="block text-sm font-semibold text-accent">Physical quantity <span class="text-danger">*</span></label>
                        <p class="mt-1 text-xs text-muted">Enter the actual number of units counted at this location.</p>
                    </div>
                    <span class="rounded-lg bg-white px-2.5 py-1 text-xs font-semibold text-blue-700">Units</span>
                </div>
                <input
                    type="number"
                    min="0"
                    wire:model="new_quantity"
                    class="w-full rounded-xl border border-border bg-white px-4 py-3 text-lg font-bold tabular-nums text-accent shadow-sm outline-none transition focus:border-secondary focus:ring-4 focus:ring-secondary/10"
                >
                @error('new_quantity')
                    <p class="mt-2 text-xs font-medium text-danger">{{ $message }}</p>
                @enderror
            </div>

            <div class="space-y-2 rounded-2xl border border-border p-4 sm:p-5">
                <div>
                    <label class="block text-sm font-semibold text-accent">Low-stock alert threshold</label>
                    <p class="mt-1 text-xs leading-5 text-muted">Set a location-specific alert level, or leave it empty to use the product's default threshold.</p>
                </div>
                <div class="relative max-w-sm">
                    <input
                        type="number"
                        min="0"
                        wire:model="low_stock_threshold"
                        placeholder="Use product default"
                        class="w-full rounded-xl border border-border bg-white px-4 py-3 text-sm text-accent shadow-sm outline-none transition placeholder:text-muted-light focus:border-secondary focus:ring-4 focus:ring-secondary/10"
                    >
                    <span class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-xs text-muted">Units</span>
                </div>
                <p class="text-xs text-muted">Product default: <span class="font-semibold text-accent">{{ $productDefaultThreshold ?? '—' }}</span></p>
                @error('low_stock_threshold')
                    <p class="text-xs font-medium text-danger">{{ $message }}</p>
                @enderror
            </div>

            <div class="space-y-2">
                <label class="block text-sm font-semibold text-accent">Reason for adjustment <span class="text-danger">*</span></label>
                <textarea
                    wire:model="reason"
                    rows="3"
                    placeholder="e.g. Physical count found 3 damaged units"
                    class="w-full resize-y rounded-xl border border-border bg-white px-4 py-3 text-sm text-accent shadow-sm outline-none transition placeholder:text-muted-light focus:border-secondary focus:ring-4 focus:ring-secondary/10"
                ></textarea>
                <div class="flex items-center justify-between gap-3">
                    @error('reason')
                        <p class="text-xs font-medium text-danger">{{ $message }}</p>
                    @else
                        <p class="text-xs text-muted">Explain why the recorded quantity is being changed.</p>
                    @enderror
                    <span class="shrink-0 text-xs text-muted">Max. 1,000 characters</span>
                </div>
            </div>

            <div class="flex flex-col-reverse gap-3 border-t border-border pt-5 sm:flex-row sm:items-center sm:justify-end">
                <a
                    href="{{ route('inventory.index') }}"
                    class="inline-flex items-center justify-center rounded-xl border border-border bg-white px-5 py-3 text-sm font-semibold text-accent transition hover:bg-slate-50"
                >
                    Cancel
                </a>
                <button
                    type="submit"
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-5 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-dark focus:outline-none focus:ring-4 focus:ring-primary/20"
                >
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14m-6-6 6 6-6 6"/></svg>
                    Save Adjustment
                </button>
            </div>
        </form>
    </div>

    <div class="flex items-start gap-3 rounded-xl border border-amber-100 bg-amber-50/70 px-4 py-3.5">
        <svg class="mt-0.5 h-5 w-5 shrink-0 text-amber-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 9v4m0 4h.01M10.3 4.8 2.9 18a1.5 1.5 0 0 0 1.3 2.2h15.6a1.5 1.5 0 0 0 1.3-2.2l-7.4-13.2a1.9 1.9 0 0 0-3.4 0Z"/></svg>
        <p class="text-xs leading-5 text-amber-900">Stock adjustments replace the recorded physical quantity. Make sure the entered figure matches the actual count before saving.</p>
    </div>
</div>