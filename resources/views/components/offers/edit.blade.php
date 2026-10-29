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
    public Offer $offer;

    public string $name = '';
    public string $description = '';
    public string $selling_price = '';
    public string $original_price = '';
    public bool $is_active = true;

    public array $paidItems = [];
    public array $giftItems = [];

    public function mount(Offer $offer): void
    {
        $this->authorize('offers.update');

        $this->offer = $offer->load('items');

        $this->name = $offer->name;
        $this->description = $offer->description ?? '';
        $this->selling_price = (string) $offer->selling_price;
        $this->original_price = $offer->original_price !== null
            ? (string) $offer->original_price
            : '';
        $this->is_active = $offer->is_active;

        $this->paidItems = $offer->items
            ->where('item_type', 'paid')
            ->values()
            ->map(fn ($item) => [
                'product_id' => (string) $item->product_id,
                'quantity' => $item->quantity,
            ])
            ->all();

        $this->giftItems = $offer->items
            ->where('item_type', 'gift')
            ->values()
            ->map(fn ($item) => [
                'product_id' => (string) $item->product_id,
                'quantity' => $item->quantity,
            ])
            ->all();

        if (empty($this->paidItems)) {
            $this->paidItems[] = [
                'product_id' => '',
                'quantity' => 1,
            ];
        }
    }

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
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'selling_price' => ['required', 'numeric', 'min:0'],
            'original_price' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['boolean'],

            'paidItems' => ['required', 'array', 'min:1'],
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

            'giftItems' => ['array'],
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

    public function save(): void
    {
        $this->authorize('offers.update');

        $this->validate();

        $slug = Str::slug($this->name);

        $existing = Offer::where('slug', $slug)
            ->where('id', '!=', $this->offer->id)
            ->exists();

        if ($existing) {
            $slug .= '-' . $this->offer->id;
        }

        $sellingPrice = (float) $this->selling_price;
        $originalPrice = (float) ($this->original_price ?: 0);

        $discount = max(0, $originalPrice - $sellingPrice);

        DB::transaction(function () use (
            $slug,
            $sellingPrice,
            $originalPrice,
            $discount
        ) {
            $this->offer->update([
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

            $this->offer->items()->delete();

            foreach ($this->paidItems as $item) {
                $this->offer->items()->create([
                    'product_id' => (int) $item['product_id'],
                    'item_type' => 'paid',
                    'quantity' => (int) $item['quantity'],
                ]);
            }

            foreach ($this->giftItems as $item) {
                $this->offer->items()->create([
                    'product_id' => (int) $item['product_id'],
                    'item_type' => 'gift',
                    'quantity' => (int) $item['quantity'],
                ]);
            }
        });

        session()->flash('success', 'Offer updated successfully.');

        $this->redirectRoute('offers.show', $this->offer);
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

    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <a
                href="{{ route('offers.show', $offer) }}"
                class="inline-flex items-center gap-2 text-sm font-semibold text-muted hover:text-accent"
            >
                ← Back to Offer
            </a>

            <h1 class="mt-2 text-2xl font-bold tracking-tight text-accent">
                Edit Offer
            </h1>

            <p class="mt-1 text-sm text-muted">
                Update pricing, products, quantities and free gifts.
            </p>
        </div>

        <button
            type="button"
            wire:click="save"
            wire:loading.attr="disabled"
            class="rounded-xl bg-primary px-5 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-primary-dark disabled:opacity-60"
        >
            <span wire:loading.remove wire:target="save">Save Changes</span>
            <span wire:loading wire:target="save">Saving...</span>
        </button>
    </div>

    @if ($errors->any())
        <div class="rounded-xl border border-red-200 bg-red-50 p-4">
            <ul class="list-disc space-y-1 pl-5 text-sm text-red-700">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid gap-6 xl:grid-cols-3">

        <div class="space-y-6 xl:col-span-2">

            <div class="rounded-2xl border border-border bg-white shadow-sm">
                <div class="border-b border-border px-6 py-5">
                    <h2 class="font-bold text-accent">Offer Information</h2>
                </div>

                <div class="grid gap-5 p-6 md:grid-cols-2">

                    <div class="md:col-span-2">
                        <label class="mb-2 block text-sm font-semibold text-accent">
                            Offer Name
                        </label>

                        <input
                            wire:model="name"
                            type="text"
                            class="w-full rounded-xl border border-border px-4 py-3 text-sm text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary/10"
                        >
                    </div>

                    <div>
                        <label class="mb-2 block text-sm font-semibold text-accent">
                            Selling Price
                        </label>

                        <input
                            wire:model="selling_price"
                            type="number"
                            min="0"
                            step="0.01"
                            class="w-full rounded-xl border border-border px-4 py-3 text-sm text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary/10"
                        >
                    </div>

                    <div>
                        <label class="mb-2 block text-sm font-semibold text-accent">
                            Original Price
                        </label>

                        <input
                            wire:model="original_price"
                            type="number"
                            min="0"
                            step="0.01"
                            class="w-full rounded-xl border border-border px-4 py-3 text-sm text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary/10"
                        >
                    </div>

                    <div class="md:col-span-2">
                        <label class="mb-2 block text-sm font-semibold text-accent">
                            Description
                        </label>

                        <textarea
                            wire:model="description"
                            rows="4"
                            class="w-full rounded-xl border border-border px-4 py-3 text-sm text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary/10"
                        ></textarea>
                    </div>

                    <label class="flex items-center gap-3 md:col-span-2">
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
                                Allow this offer to be used for new orders.
                            </span>
                        </span>
                    </label>

                </div>
            </div>

            {{-- PAID ITEMS --}}
            <div class="rounded-2xl border border-border bg-white shadow-sm">

                <div class="flex items-center justify-between border-b border-border px-6 py-5">
                    <div>
                        <h2 class="font-bold text-accent">Paid Products</h2>
                        <p class="mt-1 text-sm text-muted">
                            Products included in the customer's paid package.
                        </p>
                    </div>

                    <span class="rounded-full bg-primary-light px-3 py-1 text-xs font-bold text-primary">
                        {{ count($paidItems) }}
                    </span>
                </div>

                <div class="space-y-3 p-6">

                    @foreach ($paidItems as $index => $item)

                        <div class="rounded-xl border border-border bg-surface p-4">

                            <div class="grid gap-3 md:grid-cols-[1fr_130px_auto]">

                                <div>
                                    <label class="mb-2 block text-xs font-bold uppercase tracking-wide text-muted">
                                        Product
                                    </label>

                                    <select
                                        wire:model="paidItems.{{ $index }}.product_id"
                                        class="w-full rounded-xl border border-border bg-white px-4 py-3 text-sm text-accent outline-none focus:border-primary"
                                    >
                                        <option value="">Select product</option>

                                        @foreach ($products as $product)
                                            <option value="{{ $product->id }}">
                                                {{ $product->name }} — {{ $product->sku }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div>
                                    <label class="mb-2 block text-xs font-bold uppercase tracking-wide text-muted">
                                        Quantity
                                    </label>

                                    <input
                                        wire:model="paidItems.{{ $index }}.quantity"
                                        type="number"
                                        min="1"
                                        class="w-full rounded-xl border border-border bg-white px-4 py-3 text-sm text-accent outline-none focus:border-primary"
                                    >
                                </div>

                                <button
                                    type="button"
                                    wire:click="removePaidItem({{ $index }})"
                                    @disabled(count($paidItems) <= 1)
                                    class="self-end rounded-xl border border-border px-4 py-3 text-sm font-semibold text-danger hover:bg-red-50 disabled:opacity-40"
                                >
                                    Remove
                                </button>

                            </div>

                        </div>

                    @endforeach

                    <button
                        type="button"
                        wire:click="addPaidItem"
                        class="rounded-xl border border-dashed border-primary/40 bg-primary-light px-4 py-2.5 text-sm font-semibold text-primary"
                    >
                        + Add Paid Product
                    </button>

                </div>
            </div>

            {{-- GIFTS --}}
            <div class="rounded-2xl border border-border bg-white shadow-sm">

                <div class="border-b border-border px-6 py-5">
                    <h2 class="font-bold text-accent">Free Gifts</h2>
                    <p class="mt-1 text-sm text-muted">
                        Products the customer receives at no additional charge.
                    </p>
                </div>

                <div class="space-y-3 p-6">

                    @forelse ($giftItems as $index => $item)

                        <div class="rounded-xl border border-secondary/20 bg-secondary-light/40 p-4">

                            <div class="grid gap-3 md:grid-cols-[1fr_130px_auto]">

                                <div>
                                    <label class="mb-2 block text-xs font-bold uppercase tracking-wide text-secondary">
                                        Gift Product
                                    </label>

                                    <select
                                        wire:model="giftItems.{{ $index }}.product_id"
                                        class="w-full rounded-xl border border-border bg-white px-4 py-3 text-sm text-accent outline-none focus:border-secondary"
                                    >
                                        <option value="">Select gift product</option>

                                        @foreach ($products as $product)
                                            <option value="{{ $product->id }}">
                                                {{ $product->name }} — {{ $product->sku }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div>
                                    <label class="mb-2 block text-xs font-bold uppercase tracking-wide text-secondary">
                                        Quantity
                                    </label>

                                    <input
                                        wire:model="giftItems.{{ $index }}.quantity"
                                        type="number"
                                        min="1"
                                        class="w-full rounded-xl border border-border bg-white px-4 py-3 text-sm text-accent outline-none focus:border-secondary"
                                    >
                                </div>

                                <button
                                    type="button"
                                    wire:click="removeGiftItem({{ $index }})"
                                    class="self-end rounded-xl border border-border bg-white px-4 py-3 text-sm font-semibold text-danger hover:bg-red-50"
                                >
                                    Remove
                                </button>

                            </div>

                        </div>

                    @empty

                        <div class="rounded-xl border border-dashed border-border bg-surface px-6 py-8 text-center">
                            <p class="text-sm font-semibold text-accent">
                                No free gifts configured
                            </p>

                            <p class="mt-1 text-xs text-muted">
                                Add gifts when this offer includes complimentary products.
                            </p>
                        </div>

                    @endforelse

                    <button
                        type="button"
                        wire:click="addGiftItem"
                        class="rounded-xl border border-dashed border-secondary/40 bg-secondary-light px-4 py-2.5 text-sm font-semibold text-secondary"
                    >
                        + Add Free Gift
                    </button>

                </div>
            </div>

        </div>

        {{-- SUMMARY --}}
        <div>
            <div class="sticky top-6 rounded-2xl border border-border bg-white shadow-sm">

                <div class="border-b border-border px-6 py-5">
                    <h2 class="font-bold text-accent">Offer Summary</h2>
                </div>

                <div class="space-y-5 p-6">

                    <div>
                        <p class="text-xs font-bold uppercase tracking-wide text-muted">
                            Offer
                        </p>

                        <p class="mt-1 font-bold text-accent">
                            {{ $name ?: 'Untitled Offer' }}
                        </p>
                    </div>

                    <div class="border-t border-border pt-5">

                        <div class="flex justify-between">
                            <span class="text-sm text-muted">Selling price</span>

                            <strong class="text-accent">
                                ₦{{ number_format((float) ($selling_price ?: 0), 2) }}
                            </strong>
                        </div>

                        <div class="mt-3 flex justify-between">
                            <span class="text-sm text-muted">Paid products</span>
                            <strong class="text-accent">{{ count($paidItems) }}</strong>
                        </div>

                        <div class="mt-3 flex justify-between">
                            <span class="text-sm text-muted">Free gifts</span>
                            <strong class="text-secondary">{{ count($giftItems) }}</strong>
                        </div>

                    </div>

                    <button
                        type="button"
                        wire:click="save"
                        wire:loading.attr="disabled"
                        class="w-full rounded-xl bg-primary px-5 py-3 text-sm font-bold text-white hover:bg-primary-dark disabled:opacity-60"
                    >
                        <span wire:loading.remove wire:target="save">
                            Save Changes
                        </span>

                        <span wire:loading wire:target="save">
                            Saving...
                        </span>
                    </button>

                </div>

            </div>
        </div>

    </div>

</div>