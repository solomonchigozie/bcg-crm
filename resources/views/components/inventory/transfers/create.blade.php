<?php

use App\Models\Location;
use App\Models\Product;
use App\Models\StockTransfer;
use App\Services\InventoryService;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;
use App\Enums\StockTransferStatus;

new
    #[Layout('components.layouts.app')]
    class extends Component
    {
        public ?int $from_location_id = null;

        public ?int $to_location_id = null;

        public ?int $fromLocationId = null;

        public string $notes = '';

        public array $items = [
            [
                'product_id' => '',
                'quantity' => 1,
            ],
        ];

        public function addItem(): void
        {
            $this->items[] = [
                'product_id' => '',
                'quantity' => 1,
            ];
        }

        public function removeItem(int $index): void
        {
            if (count($this->items) <= 1) {
                return;
            }

            unset($this->items[$index]);

            $this->items = array_values($this->items);
        }

        public function save(): void
        {
            $this->authorize('inventory.adjust');

            $validated = $this->validate([
                'from_location_id' => [
                    'required',
                    'integer',
                    'exists:locations,id',
                ],

                'to_location_id' => [
                    'required',
                    'integer',
                    'exists:locations,id',
                    'different:from_location_id',
                ],

                'notes' => [
                    'nullable',
                    'string',
                    'max:2000',
                ],

                'items' => [
                    'required',
                    'array',
                    'min:1',
                ],

                'items.*.product_id' => [
                    'required',
                    'integer',
                    'exists:products,id',
                ],

                'items.*.quantity' => [
                    'required',
                    'integer',
                    'min:1',
                ],
            ]);

            $productIds = collect($validated['items'])
                ->pluck('product_id');

            if ($productIds->duplicates()->isNotEmpty()) {
                $this->addError(
                    'items',
                    'Each product can only appear once in a transfer.'
                );

                return;
            }

            $from = Location::findOrFail(
                $validated['from_location_id']
            );

            $to = Location::findOrFail(
                $validated['to_location_id']
            );

            try {

                $transfer = DB::transaction(function () use (
                    $validated,
                    $from,
                    $to
                ) {

                    $transfer = StockTransfer::create([
                        'transfer_number' => $this->generateTransferNumber(),
                        'from_location_id' => $from->id,
                        'to_location_id' => $to->id,
                        'status' => StockTransferStatus::IN_TRANSIT,
                        'notes' => $validated['notes'] ?: null,
                        'created_by' => auth()->id(),
                        'dispatched_at' => now(),
                    ]);

                    foreach ($validated['items'] as $item) {

                        $product = Product::findOrFail(
                            $item['product_id']
                        );

                        $inventoryStock = $product->inventoryStocks()
                            ->where('location_id', $from->id)
                            ->lockForUpdate()
                            ->first();

                        $available = $inventoryStock
                            ? $inventoryStock->quantity
                            - $inventoryStock->reserved_quantity
                            : 0;

                        if ($item['quantity'] > $available) {

                            throw new \RuntimeException(
                                "Insufficient stock for {$product->name} at {$from->name}. " .
                                    "Available: {$available}, requested: {$item['quantity']}."
                            );
                        }

                        $transfer->items()->create([
                            'product_id' => $product->id,
                            'quantity' => $item['quantity'],
                            'received_quantity' => 0,
                        ]);

                        app(InventoryService::class)->transferOut(
                            product: $product,
                            location: $from,
                            quantity: $item['quantity'],
                            reason: "Transfer {$transfer->transfer_number} to {$to->name}",
                            transferId: $transfer->id,
                        );
                    }

                    return $transfer;
                });

                session()->flash(
                    'success',
                    "Transfer {$transfer->transfer_number} has been dispatched."
                );

                $this->redirectRoute(
                    'inventory.transfers.index'
                );
            } catch (\Throwable $e) {

                report($e);

                $this->addError(
                    'transfer',
                    $e->getMessage()
                );

                return;
            }
        }

        private function generateTransferNumber(): string
        {
            do {
                $number = 'TR-' . now()->format('ymd') . '-' . strtoupper(
                    \Illuminate\Support\Str::random(6)
                );
            } while (
                StockTransfer::where(
                    'transfer_number',
                    $number
                )->exists()
            );

            return $number;
        }

        public function render()
        {
            return $this->view([
                'locations' => Location::where('is_active', true)
                    ->orderBy('name')
                    ->get(),

                'products' => Product::where('is_active', true)
                    ->orderBy('name')
                    ->get(),
            ]);
        }
    }
?>

<div class="mx-auto max-w-4xl space-y-6">

    <div class="flex items-center gap-3">

        <a
            href="{{ route('inventory.transfers.index') }}"
            class="flex h-10 w-10 items-center justify-center rounded-xl border border-border bg-white text-muted hover:bg-surface">
            ←
        </a>

        <div>
            <h1 class="text-2xl font-bold text-accent">
                Transfer Stock
            </h1>

            <p class="mt-1 text-sm text-muted">
                Move stock from one location to another.
            </p>
        </div>

    </div>


    @if(session('error'))

    <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-danger">
        {{ session('error') }}
    </div>

    @endif

    @if ($errors->has('transfer'))
    <div class="flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <svg
            class="mt-0.5 h-5 w-5 shrink-0"
            fill="none"
            stroke="currentColor"
            viewBox="0 0 24 24">
            <path
                stroke-linecap="round"
                stroke-linejoin="round"
                stroke-width="2"
                d="M12 9v4m0 4h.01M10.29 3.86l-7.82 13a2 2 0 001.71 2.64h15.64a2 2 0 001.71-2.64l-7.82-13a2 2 0 00-3.42 0z" />
        </svg>

        <div>
            <p class="font-semibold">Transfer could not be completed</p>
            <p class="mt-1">
                {{ $errors->first('transfer') }}
            </p>
        </div>
    </div>
    @endif



    <div class="rounded-2xl border border-border bg-white p-6 shadow-sm">

        <form wire:submit="save" class="space-y-7">

            {{-- Locations --}}
            <div>

                <h2 class="mb-4 font-semibold text-accent">
                    Transfer Locations
                </h2>

                <div class="grid gap-5 sm:grid-cols-2">

                    <div>
                        <label class="mb-2 block text-sm font-medium text-accent">
                            From
                        </label>

                        <select
                            wire:model="from_location_id"
                            class="w-full rounded-xl border border-border bg-white px-4 py-3 text-sm text-accent outline-none focus:border-secondary">
                            <option value="">Select source location</option>

                            @foreach($locations as $location)
                            <option value="{{ $location->id }}">
                                {{ $location->name }}
                            </option>
                            @endforeach

                        </select>

                        @error('from_location_id')
                        <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                        @enderror
                    </div>


                    <div>
                        <label class="mb-2 block text-sm font-medium text-accent">
                            To
                        </label>

                        <select
                            wire:model="to_location_id"
                            class="w-full rounded-xl border border-border bg-white px-4 py-3 text-sm text-accent outline-none focus:border-secondary">
                            <option value="">Select destination</option>

                            @foreach($locations as $location)
                            <option value="{{ $location->id }}">
                                {{ $location->name }}
                            </option>
                            @endforeach

                        </select>

                        @error('to_location_id')
                        <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                </div>

            </div>


            {{-- Products --}}
            <div>

                <div class="mb-4 flex items-center justify-between">

                    <div>
                        <h2 class="font-semibold text-accent">
                            Products
                        </h2>

                        <p class="mt-1 text-sm text-muted">
                            Add every product and quantity being transferred.
                        </p>
                    </div>

                    <button
                        type="button"
                        wire:click="addItem"
                        class="rounded-lg border border-secondary px-3 py-2 text-sm font-semibold text-secondary hover:bg-secondary-light">
                        + Add Product
                    </button>

                </div>


                <div class="space-y-3">

                    @foreach($items as $index => $item)

                    <div class="grid gap-3 rounded-xl bg-surface p-3 sm:grid-cols-[1fr_160px_auto]">

                        <div>

                            <select
                                wire:model="items.{{ $index }}.product_id"
                                class="w-full rounded-lg border border-border bg-white px-3 py-2.5 text-sm text-accent outline-none focus:border-secondary">
                                <option value="">Select product</option>

                                @foreach($products as $product)

                                <option value="{{ $product->id }}">
                                    {{ $product->name }} — {{ $product->sku }}
                                </option>

                                @endforeach

                            </select>

                            @error("items.{$index}.product_id")
                            <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                            @enderror

                        </div>


                        <div>

                            <input
                                type="number"
                                min="1"
                                wire:model="items.{{ $index }}.quantity"
                                placeholder="Quantity"
                                class="w-full rounded-lg border border-border bg-white px-3 py-2.5 text-sm text-accent outline-none focus:border-secondary">

                            @error("items.{$index}.quantity")
                            <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                            @enderror

                        </div>


                        <button
                            type="button"
                            wire:click="removeItem({{ $index }})"
                            class="flex h-10 w-10 items-center justify-center rounded-lg text-danger hover:bg-red-50"
                            title="Remove">
                            ×
                        </button>

                    </div>

                    @endforeach

                </div>

                @error('items')
                <p class="mt-2 text-sm text-danger">{{ $message }}</p>
                @enderror

            </div>


            {{-- Notes --}}
            <div>

                <label class="mb-2 block text-sm font-medium text-accent">
                    Notes
                </label>

                <textarea
                    wire:model="notes"
                    rows="3"
                    placeholder="e.g. Sending stock to Lagos delivery agent for next week's orders"
                    class="w-full rounded-xl border border-border bg-white px-4 py-3 text-sm text-accent outline-none focus:border-secondary"></textarea>

            </div>


            {{-- Submit --}}
            <div class="flex justify-end gap-3 border-t border-border pt-5">

                <a
                    href="{{ route('inventory.transfers.index') }}"
                    class="rounded-xl border border-border px-5 py-2.5 text-sm font-semibold text-muted hover:bg-surface">
                    Cancel
                </a>

                <button
                    type="submit"
                    class="rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white hover:bg-primary-dark">
                    Dispatch Stock
                </button>

            </div>

        </form>

    </div>

</div>