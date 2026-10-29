<?php

use App\Models\Product;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\WithFileUploads;

new #[Layout('components.layouts.app')] class extends \Livewire\Component {
    use WithFileUploads;

    public string $name = '';
    public string $sku = '';
    public string $cost_price = '';
    public string $stock_quantity = '0';
    public string $low_stock_threshold = '5';
    public string $description = '';
    public bool $is_active = true;

    public $image = null;

    public function save(): void
    {
        $this->authorize('products.create');

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['required', 'string', 'max:100', 'unique:products,sku'],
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

        $validated['slug'] = Str::slug($validated['name']);

        $baseSlug = $validated['slug'];
        $counter = 1;

        while (
            Product::where('slug', $validated['slug'])->exists()
        ) {
            $validated['slug'] = $baseSlug . '-' . $counter++;
        }

        Product::create($validated);

        session()->flash('success', 'Product created successfully.');

        $this->redirectRoute('products.index');
    }
};
?>

<div class="mx-auto max-w-4xl space-y-6">

    {{-- Header --}}
    <div>
        <a
            href="{{ route('products.index') }}"
            class="inline-flex items-center gap-2 text-sm font-semibold text-muted hover:text-accent"
        >
            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path fill="none" stroke="currentColor" stroke-width="1.8" d="m15 18-6-6 6-6"/>
            </svg>

            Back to Products
        </a>

        <h1 class="mt-4 text-2xl font-extrabold tracking-tight text-accent sm:text-3xl">
            Add Product
        </h1>

        <p class="mt-1 text-sm text-muted">
            Add a physical product to your catalog and inventory.
        </p>
    </div>

    {{-- Form --}}
    <form wire:submit="save" class="space-y-6">

        {{-- Basic information --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm sm:p-6">

            <div class="mb-6">
                <h2 class="font-bold text-accent">
                    Product Information
                </h2>

                <p class="mt-1 text-sm text-muted">
                    Basic information about this product.
                </p>
            </div>

            <div class="grid gap-5 sm:grid-cols-2">

                <div class="sm:col-span-2">
                    <label class="mb-2 block text-sm font-semibold text-accent">
                        Product Name
                    </label>

                    <input
                        wire:model="name"
                        type="text"
                        placeholder="e.g. JointEase"
                        class="w-full rounded-xl border-border bg-white px-4 py-3 text-sm text-accent placeholder:text-muted-light focus:border-primary focus:ring-primary/20"
                    >

                    @error('name')
                        <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="mb-2 block text-sm font-semibold text-accent">
                        SKU
                    </label>

                    <input
                        wire:model="sku"
                        type="text"
                        placeholder="e.g. JE-001"
                        class="w-full rounded-xl border-border bg-white px-4 py-3 text-sm font-mono text-accent placeholder:text-muted-light focus:border-primary focus:ring-primary/20"
                    >

                    @error('sku')
                        <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="mb-2 block text-sm font-semibold text-accent">
                        Cost Price
                    </label>

                    <div class="relative">
                        <span class="absolute left-4 top-1/2 -translate-y-1/2 text-sm font-bold text-muted">
                            ₦
                        </span>

                        <input
                            wire:model="cost_price"
                            type="number"
                            min="0"
                            step="0.01"
                            placeholder="0.00"
                            class="w-full rounded-xl border-border bg-white py-3 pl-9 pr-4 text-sm text-accent placeholder:text-muted-light focus:border-primary focus:ring-primary/20"
                        >
                    </div>

                    @error('cost_price')
                        <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div class="sm:col-span-2">

                    <label class="mb-2 block text-sm font-semibold text-accent">
                        Description
                    </label>

                    <textarea
                        wire:model="description"
                        rows="4"
                        placeholder="Describe the product..."
                        class="w-full resize-none rounded-xl border-border bg-white px-4 py-3 text-sm text-accent placeholder:text-muted-light focus:border-primary focus:ring-primary/20"
                    ></textarea>

                    @error('description')
                        <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                    @enderror

                </div>

            </div>

        </div>

        {{-- Inventory --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm sm:p-6">

            <div class="mb-6">
                <h2 class="font-bold text-accent">
                    Inventory
                </h2>

                <p class="mt-1 text-sm text-muted">
                    Set the initial stock level and low-stock warning threshold.
                </p>
            </div>

            <div class="grid gap-5 sm:grid-cols-2">

                <div>
                    <label class="mb-2 block text-sm font-semibold text-accent">
                        Initial Stock Quantity
                    </label>

                    <input
                        wire:model="stock_quantity"
                        type="number"
                        min="0"
                        class="w-full rounded-xl border-border bg-white px-4 py-3 text-sm text-accent focus:border-primary focus:ring-primary/20"
                    >

                    @error('stock_quantity')
                        <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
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
                        class="w-full rounded-xl border-border bg-white px-4 py-3 text-sm text-accent focus:border-primary focus:ring-primary/20"
                    >

                    @error('low_stock_threshold')
                        <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                    @enderror
                </div>

            </div>

        </div>

        {{-- Image --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm sm:p-6">

            <div class="mb-6">
                <h2 class="font-bold text-accent">
                    Product Image
                </h2>

                <p class="mt-1 text-sm text-muted">
                    Optional. JPG, PNG or WebP up to 2MB.
                </p>
            </div>

            <div class="flex flex-col gap-5 sm:flex-row sm:items-center">

                <div class="flex h-32 w-32 shrink-0 items-center justify-center overflow-hidden rounded-2xl bg-primary-light">

                    @if ($image)
                        <img
                            src="{{ $image->temporaryUrl() }}"
                            class="h-full w-full object-cover"
                            alt="Preview"
                        >
                    @else
                        <svg class="h-10 w-10 text-primary/50" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path
                                fill="none"
                                stroke-width="1.5"
                                d="M4 16l4-4 3 3 3-4 6 6M4 5h16v14H4V5Z"
                            />
                        </svg>
                    @endif

                </div>

                <div>
                    <label
                        class="inline-flex cursor-pointer items-center rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-bold text-accent transition hover:bg-surface"
                    >
                        Choose Image

                        <input
                            wire:model="image"
                            type="file"
                            accept="image/*"
                            class="hidden"
                        >
                    </label>

                    @error('image')
                        <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                    @enderror
                </div>

            </div>

        </div>

        {{-- Status --}}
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

        {{-- Actions --}}
        <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">

            <a
                href="{{ route('products.index') }}"
                class="inline-flex justify-center rounded-xl border border-border bg-white px-5 py-3 text-sm font-bold text-accent hover:bg-surface"
            >
                Cancel
            </a>

            <button
                type="submit"
                wire:loading.attr="disabled"
                class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-5 py-3 text-sm font-bold text-white shadow-sm hover:bg-primary-dark disabled:cursor-not-allowed disabled:opacity-60"
            >
                <span wire:loading.remove>
                    Create Product
                </span>

                <span wire:loading>
                    Creating...
                </span>
            </button>

        </div>

    </form>

</div>