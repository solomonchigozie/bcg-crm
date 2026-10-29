<?php

use App\Models\Product;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\WithFileUploads;

new #[Layout('components.layouts.app')] class extends \Livewire\Component {
    use WithFileUploads;

    public Product $product;

    public string $name = '';
    public string $sku = '';
    public string $cost_price = '';
    public string $stock_quantity = '0';
    public string $low_stock_threshold = '5';
    public string $description = '';
    public bool $is_active = true;

    public $image = null;

    public function mount(Product $product): void
    {
        $this->product = $product;

        $this->name = $product->name;
        $this->sku = $product->sku;
        $this->cost_price = (string) $product->cost_price;
        $this->stock_quantity = (string) $product->stock_quantity;
        $this->low_stock_threshold = (string) $product->low_stock_threshold;
        $this->description = $product->description ?? '';
        $this->is_active = $product->is_active;
    }

    public function save(): void
    {
        $this->authorize('products.update');

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'sku' => [
                'required',
                'string',
                'max:100',
                Rule::unique('products', 'sku')->ignore($this->product->id),
            ],
            'cost_price' => ['required', 'numeric', 'min:0'],
            'stock_quantity' => ['required', 'integer', 'min:0'],
            'low_stock_threshold' => ['required', 'integer', 'min:0'],
            'description' => ['nullable', 'string'],
            'is_active' => ['boolean'],
            'image' => ['nullable', 'image', 'max:2048'],
        ]);

        if ($this->image) {
            $validated['image'] = $this->image->store('products', 'public');
        }

        $this->product->update($validated);

        session()->flash('success', 'Product updated successfully.');

        $this->redirectRoute('products.show', $this->product);
    }
};
?>

<div class="mx-auto max-w-4xl space-y-6">

    <div>
        <a
            href="{{ route('products.show', $product) }}"
            class="inline-flex items-center gap-2 text-sm font-semibold text-muted hover:text-accent"
        >
            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path fill="none" stroke="currentColor" stroke-width="1.8" d="m15 18-6-6 6-6"/>
            </svg>

            Back to Product
        </a>

        <h1 class="mt-4 text-2xl font-extrabold tracking-tight text-accent sm:text-3xl">
            Edit Product
        </h1>

        <p class="mt-1 text-sm text-muted">
            Update {{ $product->name }}.
        </p>
    </div>

    <form wire:submit="save" class="space-y-6">

        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm sm:p-6">

            <div class="mb-6">
                <h2 class="font-bold text-accent">
                    Product Information
                </h2>
            </div>

            <div class="grid gap-5 sm:grid-cols-2">

                <div class="sm:col-span-2">
                    <label class="mb-2 block text-sm font-semibold text-accent">
                        Product Name
                    </label>

                    <input
                        wire:model="name"
                        type="text"
                        class="w-full rounded-xl border-border px-4 py-3 text-sm text-accent focus:border-primary focus:ring-primary/20"
                    >

                    @error('name')
                        <p class="mt-1.5 text-xs text-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="mb-2 block text-sm font-semibold text-accent">
                        SKU
                    </label>

                    <input
                        wire:model="sku"
                        type="text"
                        class="w-full rounded-xl border-border px-4 py-3 font-mono text-sm text-accent focus:border-primary focus:ring-primary/20"
                    >

                    @error('sku')
                        <p class="mt-1.5 text-xs text-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="mb-2 block text-sm font-semibold text-accent">
                        Cost Price
                    </label>

                    <input
                        wire:model="cost_price"
                        type="number"
                        min="0"
                        step="0.01"
                        class="w-full rounded-xl border-border px-4 py-3 text-sm text-accent focus:border-primary focus:ring-primary/20"
                    >

                    @error('cost_price')
                        <p class="mt-1.5 text-xs text-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div class="sm:col-span-2">
                    <label class="mb-2 block text-sm font-semibold text-accent">
                        Description
                    </label>

                    <textarea
                        wire:model="description"
                        rows="4"
                        class="w-full resize-none rounded-xl border-border px-4 py-3 text-sm text-accent focus:border-primary focus:ring-primary/20"
                    ></textarea>

                    @error('description')
                        <p class="mt-1.5 text-xs text-danger">{{ $message }}</p>
                    @enderror
                </div>

            </div>

        </div>

        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm sm:p-6">

            <div class="mb-6">
                <h2 class="font-bold text-accent">
                    Inventory
                </h2>
            </div>

            <div class="grid gap-5 sm:grid-cols-2">

                <div>
                    <label class="mb-2 block text-sm font-semibold text-accent">
                        Stock Quantity
                    </label>

                    <input
                        wire:model="stock_quantity"
                        type="number"
                        min="0"
                        class="w-full rounded-xl border-border px-4 py-3 text-sm text-accent focus:border-primary focus:ring-primary/20"
                    >

                    @error('stock_quantity')
                        <p class="mt-1.5 text-xs text-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="mb-2 block text-sm font-semibold text-accent">
                        Low Stock Threshold
                    </label>

                    <input
                        wire:model="low_stock_threshold"
                        type="number"
                        min="0"
                        class="w-full rounded-xl border-border px-4 py-3 text-sm text-accent focus:border-primary focus:ring-primary/20"
                    >

                    @error('low_stock_threshold')
                        <p class="mt-1.5 text-xs text-danger">{{ $message }}</p>
                    @enderror
                </div>

            </div>

        </div>

        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm sm:p-6">

            <h2 class="font-bold text-accent">
                Product Image
            </h2>

            <div class="mt-5 flex items-center gap-5">

                <div class="flex h-28 w-28 shrink-0 items-center justify-center overflow-hidden rounded-2xl bg-primary-light">

                    @if ($image)
                        <img
                            src="{{ $image->temporaryUrl() }}"
                            class="h-full w-full object-cover"
                            alt="Preview"
                        >
                    @elseif ($product->image)
                        <img
                            src="{{ Storage::url($product->image) }}"
                            class="h-full w-full object-cover"
                            alt="{{ $product->name }}"
                        >
                    @else
                        <span class="text-2xl font-extrabold text-primary">
                            {{ strtoupper(substr($product->name, 0, 1)) }}
                        </span>
                    @endif

                </div>

                <div>
                    <label class="inline-flex cursor-pointer rounded-xl border border-border px-4 py-2.5 text-sm font-bold text-accent hover:bg-surface">
                        Change Image

                        <input
                            wire:model="image"
                            type="file"
                            accept="image/*"
                            class="hidden"
                        >
                    </label>

                    @error('image')
                        <p class="mt-1.5 text-xs text-danger">{{ $message }}</p>
                    @enderror
                </div>

            </div>

        </div>

        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm sm:p-6">

            <label class="flex cursor-pointer items-start gap-3">

                <input
                    wire:model="is_active"
                    type="checkbox"
                    class="mt-0.5 h-5 w-5 rounded border-border text-primary focus:ring-primary"
                >

                <span>
                    <span class="block text-sm font-bold text-accent">
                        Active product
                    </span>

                    <span class="mt-1 block text-xs text-muted">
                        Active products can be used in offers and orders.
                    </span>
                </span>

            </label>

        </div>

        <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">

            <a
                href="{{ route('products.show', $product) }}"
                class="inline-flex justify-center rounded-xl border border-border bg-white px-5 py-3 text-sm font-bold text-accent hover:bg-surface"
            >
                Cancel
            </a>

            <button
                type="submit"
                wire:loading.attr="disabled"
                class="rounded-xl bg-primary px-5 py-3 text-sm font-bold text-white hover:bg-primary-dark disabled:opacity-60"
            >
                <span wire:loading.remove>
                    Save Changes
                </span>

                <span wire:loading>
                    Saving...
                </span>
            </button>

        </div>

    </form>

</div>