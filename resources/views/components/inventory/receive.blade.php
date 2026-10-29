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

    <div class="flex items-center gap-3">

        <a
            href="{{ route('inventory.index') }}"
            class="flex h-10 w-10 items-center justify-center rounded-xl border border-border bg-white text-muted hover:bg-surface"
        >
            ←
        </a>

        <div>
            <h1 class="text-2xl font-bold text-accent">
                Receive Stock
            </h1>

            <p class="mt-1 text-sm text-muted">
                Add physical stock to an inventory location.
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
                        wire:model="product_id"
                        class="w-full rounded-xl border border-border bg-white px-4 py-3 text-sm text-accent outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/10"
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
                        wire:model="location_id"
                        class="w-full rounded-xl border border-border bg-white px-4 py-3 text-sm text-accent outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/10"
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


            <div>
                <label class="mb-2 block text-sm font-medium text-accent">
                    Quantity
                </label>

                <input
                    type="number"
                    min="1"
                    wire:model="quantity"
                    class="w-full rounded-xl border border-border bg-white px-4 py-3 text-sm text-accent outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/10"
                >

                @error('quantity')
                    <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                @enderror
            </div>


            <div>
                <label class="mb-2 block text-sm font-medium text-accent">
                    Reason / Reference
                </label>

                <textarea
                    wire:model="reason"
                    rows="3"
                    placeholder="e.g. New shipment received from supplier"
                    class="w-full rounded-xl border border-border bg-white px-4 py-3 text-sm text-accent outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/10"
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
                    Receive Stock
                </button>

            </div>

        </form>

    </div>

</div>