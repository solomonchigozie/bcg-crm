<?php

use App\Models\InventoryStock;
use App\Models\Location;
use App\Models\Product;
use App\Services\InventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
class extends Component
{
    public ?int $product_id = null;

    public ?int $location_id = null;

    public int $quantity = 1;

    public string $reason = '';

    public function save(): void
    {
        $this->authorize('inventory.adjust');

        $validated = $this->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'location_id' => ['required', 'integer', 'exists:locations,id'],
            'quantity' => ['required', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $product = Product::findOrFail($validated['product_id']);
        $location = Location::findOrFail($validated['location_id']);

        app(InventoryService::class)->receive(
            product: $product,
            location: $location,
            quantity: $validated['quantity'],
            reason: $validated['reason'] ?: 'Stock received',
        );

        session()->flash(
            'success',
            "{$validated['quantity']} unit(s) of {$product->name} added to {$location->name}."
        );

        $this->reset([
            'product_id',
            'quantity',
            'reason',
        ]);

        $this->quantity = 1;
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
            <div class="mb-1 inline-flex items-center gap-2 rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700">
                <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                Inventory operation
            </div>
            <h1 class="text-2xl font-bold tracking-tight text-accent sm:text-3xl">Receive Stock</h1>
            <p class="mt-1 text-sm leading-6 text-muted">Record incoming stock and assign it to the correct inventory location.</p>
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
            <h2 class="font-semibold text-accent">Stock receipt details</h2>
            <p class="mt-1 text-sm text-muted">Enter the product, destination, quantity and any useful reference.</p>
        </div>

        <form wire:submit="save" class="space-y-6 p-5 sm:p-7">
            <div class="grid gap-5 sm:grid-cols-2">
                <div class="space-y-2">
                    <label class="block text-sm font-semibold text-accent">Product <span class="text-danger">*</span></label>
                    <select
                        wire:model="product_id"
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
                    <label class="block text-sm font-semibold text-accent">Destination location <span class="text-danger">*</span></label>
                    <select
                        wire:model="location_id"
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

            <div class="space-y-2">
                <label class="block text-sm font-semibold text-accent">Quantity to receive <span class="text-danger">*</span></label>
                <div class="relative max-w-sm">
                    <input
                        type="number"
                        min="1"
                        wire:model="quantity"
                        class="w-full rounded-xl border border-border bg-white px-4 py-3 text-sm text-accent shadow-sm outline-none transition focus:border-secondary focus:ring-4 focus:ring-secondary/10"
                    >
                    <span class="pointer-events-none absolute right-4 top-1/2 -translate-y-1/2 text-xs font-medium text-muted">Units</span>
                </div>
                <p class="text-xs text-muted">Enter the number of physical units being added to this location.</p>
                @error('quantity')
                    <p class="text-xs font-medium text-danger">{{ $message }}</p>
                @enderror
            </div>

            <div class="space-y-2">
                <label class="block text-sm font-semibold text-accent">Reason / Reference <span class="font-normal text-muted">(optional)</span></label>
                <textarea
                    wire:model="reason"
                    rows="3"
                    placeholder="e.g. New shipment received from supplier"
                    class="w-full resize-y rounded-xl border border-border bg-white px-4 py-3 text-sm text-accent shadow-sm outline-none transition placeholder:text-muted-light focus:border-secondary focus:ring-4 focus:ring-secondary/10"
                ></textarea>
                <div class="flex items-center justify-between gap-3">
                    @error('reason')
                        <p class="text-xs font-medium text-danger">{{ $message }}</p>
                    @else
                        <p class="text-xs text-muted">Add a supplier reference, delivery note or other context.</p>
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
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    Receive Stock
                </button>
            </div>
        </form>
    </div>

    <div class="flex items-start gap-3 rounded-xl border border-blue-100 bg-blue-50/70 px-4 py-3.5">
        <svg class="mt-0.5 h-5 w-5 shrink-0 text-blue-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 16v-4m0-4h.01M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
        <p class="text-xs leading-5 text-blue-900">Receiving stock increases the physical quantity recorded at the selected location. Check the destination carefully before submitting.</p>
    </div>
</div>