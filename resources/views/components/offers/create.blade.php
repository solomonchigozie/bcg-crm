<?php

use App\Models\Offer;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
class extends Component
{
    public string $name = '';

    public string $description = '';

    public string $selling_price = '';

    public string $original_price = '';

    public bool $is_active = true;

    public array $paidItems = [
        [
            'product_id' => '',
            'quantity' => 1,
        ],
    ];

    public array $giftItems = [];

    public function addPaidItem(): void
    {
        $this->paidItems[] = [
            'product_id' => '',
            'quantity' => 1,
        ];
    }

    public function removePaidItem(int $index): void
    {
        if (count($this->paidItems) <= 1) {
            return;
        }

        unset($this->paidItems[$index]);

        $this->paidItems = array_values($this->paidItems);
    }

    public function addGiftItem(): void
    {
        $this->giftItems[] = [
            'product_id' => '',
            'quantity' => 1,
        ];
    }

    public function removeGiftItem(int $index): void
    {
        unset($this->giftItems[$index]);

        $this->giftItems = array_values($this->giftItems);
    }

    protected function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'description' => [
                'nullable',
                'string',
            ],

            'selling_price' => [
                'required',
                'numeric',
                'min:0',
            ],

            'original_price' => [
                'nullable',
                'numeric',
                'min:0',
            ],

            'is_active' => [
                'boolean',
            ],

            'paidItems' => [
                'required',
                'array',
                'min:1',
            ],

            'paidItems.*.product_id' => [
                'required',
                'integer',
                'exists:products,id',
            ],

            'paidItems.*.quantity' => [
                'required',
                'integer',
                'min:1',
            ],

            'giftItems' => [
                'array',
            ],

            'giftItems.*.product_id' => [
                'required',
                'integer',
                'exists:products,id',
            ],

            'giftItems.*.quantity' => [
                'required',
                'integer',
                'min:1',
            ],
        ];
    }

    protected function messages(): array
    {
        return [
            'paidItems.min' => 'An offer must contain at least one paid product.',
            'paidItems.*.product_id.required' => 'Please select a paid product.',
            'paidItems.*.product_id.exists' => 'The selected paid product is invalid.',
            'paidItems.*.quantity.min' => 'Paid product quantity must be at least 1.',

            'giftItems.*.product_id.required' => 'Please select a gift product.',
            'giftItems.*.product_id.exists' => 'The selected gift product is invalid.',
            'giftItems.*.quantity.min' => 'Gift quantity must be at least 1.',
        ];
    }

    public function save(): void
    {
        $this->authorize('offers.create');

        $validated = $this->validate();

        $slug = Str::slug($this->name);

        $baseSlug = $slug;
        $counter = 1;

        while (Offer::where('slug', $slug)->exists()) {
            $slug = $baseSlug . '-' . $counter++;
        }

        $originalPrice = (float) ($this->original_price ?: 0);
        $sellingPrice = (float) $this->selling_price;

        $discount = max(0, $originalPrice - $sellingPrice);

        DB::transaction(function () use (
            $slug,
            $originalPrice,
            $sellingPrice,
            $discount
        ) {
            $offer = Offer::create([
                'name' => $this->name,
                'slug' => $slug,
                'description' => $this->description ?: null,
                'selling_price' => $sellingPrice,
                'original_price' => $originalPrice > 0
                    ? $originalPrice
                    : null,
                'discount' => $discount,
                'is_active' => $this->is_active,
            ]);

            foreach ($this->paidItems as $item) {
                $offer->items()->create([
                    'product_id' => (int) $item['product_id'],
                    'item_type' => 'paid',
                    'quantity' => (int) $item['quantity'],
                ]);
            }

            foreach ($this->giftItems as $item) {
                $offer->items()->create([
                    'product_id' => (int) $item['product_id'],
                    'item_type' => 'gift',
                    'quantity' => (int) $item['quantity'],
                ]);
            }
        });

        session()->flash('success', 'Offer created successfully.');

        $this->redirectRoute('offers.index');
    }

    public function render()
    {
        $products = Product::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'sku',
                'cost_price',
                'stock_quantity',
            ]);

        return $this->view([
            'products' => $products,
        ]);
    }
};
?>

<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">

        <div>
            <div class="mb-2">
                <a
                    href="{{ route('offers.index') }}"
                    class="inline-flex items-center gap-2 text-sm font-semibold text-muted hover:text-accent"
                >
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="m15 19-7-7 7-7"
                        />
                    </svg>

                    Back to Offers
                </a>
            </div>

            <h1 class="text-2xl font-bold tracking-tight text-accent">
                Create Offer
            </h1>

            <p class="mt-1 text-sm text-muted">
                Build the exact product package customers will receive.
            </p>
        </div>

        <button
            type="button"
            wire:click="save"
            wire:loading.attr="disabled"
            class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-dark disabled:cursor-not-allowed disabled:opacity-60"
        >
            <span wire:loading.remove wire:target="save">
                Save Offer
            </span>

            <span wire:loading wire:target="save">
                Saving...
            </span>
        </button>

    </div>

    {{-- Validation --}}
    @if ($errors->any())

        <div class="rounded-xl border border-red-200 bg-red-50 p-4">

            <div class="flex gap-3">

                <svg
                    class="mt-0.5 h-5 w-5 shrink-0 text-danger"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M12 9v4m0 4h.01M10.29 3.86l-7.4 12.82A2 2 0 0 0 4.63 19.7h14.74a2 2 0 0 0 1.74-3.02l-7.4-12.82a2 2 0 0 0-3.42 0Z"
                    />
                </svg>

                <div>
                    <p class="font-semibold text-red-800">
                        Please correct the following:
                    </p>

                    <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-red-700">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>

            </div>

        </div>

    @endif

    <div class="grid gap-6 xl:grid-cols-3">

        {{-- Main builder --}}
        <div class="space-y-6 xl:col-span-2">

            {{-- Basic information --}}
            <div class="rounded-2xl border border-border bg-white shadow-sm">

                <div class="border-b border-border px-6 py-5">
                    <h2 class="font-bold text-accent">
                        Offer Information
                    </h2>

                    <p class="mt-1 text-sm text-muted">
                        Define the commercial details of this offer.
                    </p>
                </div>

                <div class="grid gap-5 p-6 md:grid-cols-2">

                    <div class="md:col-span-2">
                        <label class="mb-2 block text-sm font-semibold text-accent">
                            Offer Name
                        </label>

                        <input
                            wire:model="name"
                            type="text"
                            placeholder="e.g. Buy 2 Get 1 Free"
                            class="w-full rounded-xl border border-border bg-white px-4 py-3 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/10"
                        >

                        @error('name')
                            <p class="mt-1.5 text-xs font-medium text-danger">
                                {{ $message }}
                            </p>
                        @enderror
                    </div>

                    <div>
                        <label class="mb-2 block text-sm font-semibold text-accent">
                            Selling Price
                        </label>

                        <div class="relative">
                            <span class="absolute left-4 top-1/2 -translate-y-1/2 text-sm font-semibold text-muted">
                                ₦
                            </span>

                            <input
                                wire:model="selling_price"
                                type="number"
                                min="0"
                                step="0.01"
                                placeholder="0.00"
                                class="w-full rounded-xl border border-border bg-white py-3 pl-9 pr-4 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/10"
                            >
                        </div>

                        @error('selling_price')
                            <p class="mt-1.5 text-xs font-medium text-danger">
                                {{ $message }}
                            </p>
                        @enderror
                    </div>

                    <div>
                        <label class="mb-2 block text-sm font-semibold text-accent">
                            Original Price
                            <span class="font-normal text-muted">(optional)</span>
                        </label>

                        <div class="relative">
                            <span class="absolute left-4 top-1/2 -translate-y-1/2 text-sm font-semibold text-muted">
                                ₦
                            </span>

                            <input
                                wire:model="original_price"
                                type="number"
                                min="0"
                                step="0.01"
                                placeholder="0.00"
                                class="w-full rounded-xl border border-border bg-white py-3 pl-9 pr-4 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/10"
                            >
                        </div>

                        @error('original_price')
                            <p class="mt-1.5 text-xs font-medium text-danger">
                                {{ $message }}
                            </p>
                        @enderror
                    </div>

                    <div class="md:col-span-2">

                        <label class="mb-2 block text-sm font-semibold text-accent">
                            Description
                        </label>

                        <textarea
                            wire:model="description"
                            rows="4"
                            placeholder="Describe what this offer contains..."
                            class="w-full resize-none rounded-xl border border-border bg-white px-4 py-3 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/10"
                        ></textarea>

                        @error('description')
                            <p class="mt-1.5 text-xs font-medium text-danger">
                                {{ $message }}
                            </p>
                        @enderror

                    </div>

                    <div class="md:col-span-2">

                        <label class="flex cursor-pointer items-center gap-3">

                            <input
                                wire:model="is_active"
                                type="checkbox"
                                class="h-4 w-4 rounded border-border text-primary focus:ring-primary"
                            >

                            <span>
                                <span class="block text-sm font-semibold text-accent">
                                    Active offer
                                </span>

                                <span class="block text-xs text-muted">
                                    Active offers can be used to create customer orders.
                                </span>
                            </span>

                        </label>

                    </div>

                </div>

            </div>

            {{-- Paid Products --}}
            <div class="rounded-2xl border border-border bg-white shadow-sm">

                <div class="flex items-center justify-between border-b border-border px-6 py-5">

                    <div>
                        <h2 class="font-bold text-accent">
                            Paid Products
                        </h2>

                        <p class="mt-1 text-sm text-muted">
                            Products the customer is paying for.
                        </p>
                    </div>

                    <span class="rounded-full bg-primary-light px-3 py-1 text-xs font-bold text-primary">
                        {{ count($paidItems) }}
                        {{ count($paidItems) === 1 ? 'item' : 'items' }}
                    </span>

                </div>

                <div class="space-y-3 p-6">

                    @foreach ($paidItems as $index => $item)

                        <div class="rounded-xl border border-border bg-surface p-4">

                            <div class="grid gap-3 md:grid-cols-[1fr_130px_auto] md:items-end">

                                <div>
                                    <label class="mb-2 block text-xs font-bold uppercase tracking-wide text-muted">
                                        Product
                                    </label>

                                    <select
                                        wire:model="paidItems.{{ $index }}.product_id"
                                        class="w-full rounded-xl border border-border bg-white px-4 py-3 text-sm font-medium text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary/10"
                                    >
                                        <option value="">
                                            Select product
                                        </option>

                                        @foreach ($products as $product)
                                            <option value="{{ $product->id }}">
                                                {{ $product->name }} — {{ $product->sku }}
                                            </option>
                                        @endforeach
                                    </select>

                                    @error("paidItems.$index.product_id")
                                        <p class="mt-1 text-xs font-medium text-danger">
                                            {{ $message }}
                                        </p>
                                    @enderror
                                </div>

                                <div>
                                    <label class="mb-2 block text-xs font-bold uppercase tracking-wide text-muted">
                                        Quantity
                                    </label>

                                    <input
                                        wire:model="paidItems.{{ $index }}.quantity"
                                        type="number"
                                        min="1"
                                        class="w-full rounded-xl border border-border bg-white px-4 py-3 text-sm font-semibold text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary/10"
                                    >
                                </div>

                                <button
                                    type="button"
                                    wire:click="removePaidItem({{ $index }})"
                                    class="inline-flex h-11 items-center justify-center rounded-xl border border-border px-4 text-sm font-semibold text-danger hover:bg-red-50 disabled:opacity-40"
                                    @disabled(count($paidItems) <= 1)
                                >
                                    Remove
                                </button>

                            </div>

                        </div>

                    @endforeach

                    <button
                        type="button"
                        wire:click="addPaidItem"
                        class="inline-flex items-center gap-2 rounded-xl border border-dashed border-primary/40 bg-primary-light px-4 py-2.5 text-sm font-semibold text-primary hover:bg-orange-100"
                    >
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="2"
                                d="M12 4v16m8-8H4"
                            />
                        </svg>

                        Add Paid Product
                    </button>

                </div>

            </div>

            {{-- Gifts --}}
            <div class="rounded-2xl border border-border bg-white shadow-sm">

                <div class="flex items-center justify-between border-b border-border px-6 py-5">

                    <div>
                        <h2 class="font-bold text-accent">
                            Free Gifts
                        </h2>

                        <p class="mt-1 text-sm text-muted">
                            Products included free with this offer.
                        </p>
                    </div>

                    <span class="rounded-full bg-secondary-light px-3 py-1 text-xs font-bold text-secondary">
                        {{ count($giftItems) }}
                        {{ count($giftItems) === 1 ? 'gift' : 'gifts' }}
                    </span>

                </div>

                <div class="space-y-3 p-6">

                    @forelse ($giftItems as $index => $item)

                        <div class="rounded-xl border border-secondary/20 bg-secondary-light/40 p-4">

                            <div class="grid gap-3 md:grid-cols-[1fr_130px_auto] md:items-end">

                                <div>
                                    <label class="mb-2 block text-xs font-bold uppercase tracking-wide text-secondary">
                                        Gift Product
                                    </label>

                                    <select
                                        wire:model="giftItems.{{ $index }}.product_id"
                                        class="w-full rounded-xl border border-border bg-white px-4 py-3 text-sm font-medium text-accent outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/10"
                                    >
                                        <option value="">
                                            Select gift product
                                        </option>

                                        @foreach ($products as $product)
                                            <option value="{{ $product->id }}">
                                                {{ $product->name }} — {{ $product->sku }}
                                            </option>
                                        @endforeach
                                    </select>

                                    @error("giftItems.$index.product_id")
                                        <p class="mt-1 text-xs font-medium text-danger">
                                            {{ $message }}
                                        </p>
                                    @enderror
                                </div>

                                <div>
                                    <label class="mb-2 block text-xs font-bold uppercase tracking-wide text-secondary">
                                        Quantity
                                    </label>

                                    <input
                                        wire:model="giftItems.{{ $index }}.quantity"
                                        type="number"
                                        min="1"
                                        class="w-full rounded-xl border border-border bg-white px-4 py-3 text-sm font-semibold text-accent outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/10"
                                    >
                                </div>

                                <button
                                    type="button"
                                    wire:click="removeGiftItem({{ $index }})"
                                    class="inline-flex h-11 items-center justify-center rounded-xl border border-border bg-white px-4 text-sm font-semibold text-danger hover:bg-red-50"
                                >
                                    Remove
                                </button>

                            </div>

                        </div>

                    @empty

                        <div class="rounded-xl border border-dashed border-border bg-surface px-6 py-8 text-center">

                            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-xl bg-secondary-light text-secondary">

                                <svg
                                    class="h-6 w-6"
                                    fill="none"
                                    stroke="currentColor"
                                    viewBox="0 0 24 24"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="2"
                                        d="M20 12v6a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-6m16-4H4l8-5 8 5Zm-8 0v7"
                                    />
                                </svg>

                            </div>

                            <p class="mt-3 text-sm font-semibold text-accent">
                                No free gifts
                            </p>

                            <p class="mt-1 text-xs text-muted">
                                This can be a regular paid-product offer.
                            </p>

                        </div>

                    @endforelse

                    <button
                        type="button"
                        wire:click="addGiftItem"
                        class="inline-flex items-center gap-2 rounded-xl border border-dashed border-secondary/40 bg-secondary-light px-4 py-2.5 text-sm font-semibold text-secondary hover:bg-teal-100"
                    >
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="2"
                                d="M12 4v16m8-8H4"
                            />
                        </svg>

                        Add Free Gift
                    </button>

                </div>

            </div>

        </div>

        {{-- Summary --}}
        <div class="xl:col-span-1">

            <div class="sticky top-6 space-y-4">

                <div class="rounded-2xl border border-border bg-white shadow-sm">

                    <div class="border-b border-border px-6 py-5">
                        <h2 class="font-bold text-accent">
                            Offer Summary
                        </h2>
                    </div>

                    <div class="space-y-5 p-6">

                        <div>
                            <p class="text-xs font-bold uppercase tracking-wide text-muted">
                                Offer
                            </p>

                            <p class="mt-1 text-lg font-bold text-accent">
                                {{ $name ?: 'Untitled Offer' }}
                            </p>
                        </div>

                        <div class="border-t border-border pt-5">

                            <div class="flex items-center justify-between">
                                <span class="text-sm text-muted">
                                    Selling price
                                </span>

                                <span class="font-bold text-accent">
                                    ₦{{ number_format((float) ($selling_price ?: 0), 2) }}
                                </span>
                            </div>

                            @if ((float) ($original_price ?: 0) > (float) ($selling_price ?: 0))

                                <div class="mt-2 flex items-center justify-between">

                                    <span class="text-sm text-muted">
                                        Discount
                                    </span>

                                    <span class="font-bold text-secondary">
                                        ₦{{ number_format(
                                            max(
                                                0,
                                                (float) $original_price - (float) $selling_price
                                            ),
                                            2
                                        ) }}
                                    </span>

                                </div>

                            @endif

                        </div>

                        <div class="border-t border-border pt-5">

                            <div class="flex items-center justify-between">
                                <span class="text-sm text-muted">
                                    Paid products
                                </span>

                                <span class="font-bold text-accent">
                                    {{ count($paidItems) }}
                                </span>
                            </div>

                            <div class="mt-3 flex items-center justify-between">
                                <span class="text-sm text-muted">
                                    Free gifts
                                </span>

                                <span class="font-bold text-secondary">
                                    {{ count($giftItems) }}
                                </span>
                            </div>

                        </div>

                    </div>

                </div>

                <div class="rounded-2xl border border-primary/20 bg-primary-light p-5">

                    <div class="flex gap-3">

                        <svg
                            class="h-5 w-5 shrink-0 text-primary"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="2"
                                d="M13 16h-1v-4h-1m1-4h.01M12 20a8 8 0 1 0 0-16 8 8 0 0 0 0 16Z"
                            />
                        </svg>

                        <div>
                            <p class="text-sm font-bold text-accent">
                                Offer pricing
                            </p>

                            <p class="mt-1 text-xs leading-5 text-muted">
                                The selling price entered here becomes the authoritative price used when an order is created.
                            </p>
                        </div>

                    </div>

                </div>

                <button
                    type="button"
                    wire:click="save"
                    wire:loading.attr="disabled"
                    class="flex w-full items-center justify-center rounded-xl bg-primary px-5 py-3 text-sm font-bold text-white shadow-sm transition hover:bg-primary-dark disabled:opacity-60"
                >
                    <span wire:loading.remove wire:target="save">
                        Save Offer
                    </span>

                    <span wire:loading wire:target="save">
                        Saving Offer...
                    </span>
                </button>

            </div>

        </div>

    </div>

</div>