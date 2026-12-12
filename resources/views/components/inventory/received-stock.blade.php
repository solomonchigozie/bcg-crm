<?php

use App\Models\InventoryTransaction;
use App\Models\Location;
use App\Models\Product;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

new
    #[Layout('components.layouts.app')]
    class extends Component
    {
        use WithPagination;

        public string $search = '';
        public string $productId = '';
        public string $locationId = '';
        public string $dateFrom = '';
        public string $dateTo = '';

        public function updatedSearch(): void { $this->resetPage(); }
        public function updatedProductId(): void { $this->resetPage(); }
        public function updatedLocationId(): void { $this->resetPage(); }
        public function updatedDateFrom(): void { $this->resetPage(); }
        public function updatedDateTo(): void { $this->resetPage(); }

        public function clearFilters(): void
        {
            $this->reset(['search', 'productId', 'locationId', 'dateFrom', 'dateTo']);
            $this->resetPage();
        }

        public function render()
        {
            $query = InventoryTransaction::query()
                ->where('type', 'stock_received')
                ->with(['product', 'location.deliveryAgent', 'user'])
                ->when($this->productId !== '', fn ($q) => $q->where('product_id', $this->productId))
                ->when($this->locationId !== '', fn ($q) => $q->where('location_id', $this->locationId))
                ->when($this->dateFrom !== '', fn ($q) => $q->whereDate('created_at', '>=', $this->dateFrom))
                ->when($this->dateTo !== '', fn ($q) => $q->whereDate('created_at', '<=', $this->dateTo))
                ->when(trim($this->search) !== '', function ($q) {
                    $term = '%' . trim($this->search) . '%';
                    $q->where(function ($nested) use ($term) {
                        $nested->whereHas('product', fn ($p) => $p->where('name', 'like', $term)->orWhere('sku', 'like', $term))
                            ->orWhereHas('location', fn ($l) => $l->where('name', 'like', $term)->orWhere('city', 'like', $term)->orWhere('state', 'like', $term))
                            ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $term))
                            ->orWhere('reason', 'like', $term)
                            ->orWhere('reference_type', 'like', $term)
                            ->orWhere('reference_id', 'like', $term);
                    });
                });

            $summary = (clone $query)->toBase()
                ->selectRaw('COUNT(*) as entries, COALESCE(SUM(quantity), 0) as units')
                ->first();

            return $this->view([
                'transactions' => $query->latest('created_at')->paginate(25),
                'products' => Product::query()->orderBy('name')->get(['id', 'name', 'sku']),
                'locations' => Location::query()->orderBy('name')->get(['id', 'name']),
                'entryCount' => (int) ($summary->entries ?? 0),
                'receivedUnits' => (int) ($summary->units ?? 0),
            ]);
        }
    }
?>

<div class="space-y-5">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <div class="mb-1 text-xs font-semibold uppercase tracking-wider text-primary">Inventory history</div>
            <h1 class="text-2xl font-bold tracking-tight text-accent">Received Stock Logs</h1>
            <p class="mt-1 text-sm text-muted">A complete record of stock received into your office, warehouses and delivery-agent locations.</p>
        </div>
        <a href="{{ route('inventory.receive') }}" class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-dark">
            <span class="text-lg leading-none">+</span> Receive Stock
        </a>
    </div>

    <div class="grid grid-cols-2 gap-3 sm:grid-cols-2">
        <div class="rounded-xl border border-border bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-muted">Total Units Received</p>
            <p class="mt-2 text-2xl font-bold text-accent">{{ number_format($receivedUnits) }}</p>
        </div>
        <div class="rounded-xl border border-border bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-muted">Receipt Entries</p>
            <p class="mt-2 text-2xl font-bold text-accent">{{ number_format($entryCount) }}</p>
        </div>
    </div>

    <div class="rounded-2xl border border-border bg-white p-4 shadow-sm sm:p-5">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-semibold text-accent">Filter receipts</h2>
            <button type="button" wire:click="clearFilters" class="text-sm font-semibold text-secondary hover:underline">Clear filters</button>
        </div>
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search product, SKU, location, reference..." class="rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/10">
            <select wire:model.live="productId" class="rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent">
                <option value="">All products</option>
                @foreach($products as $product)
                    <option value="{{ $product->id }}">{{ $product->name }} ({{ $product->sku }})</option>
                @endforeach
            </select>
            <select wire:model.live="locationId" class="rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent">
                <option value="">All locations</option>
                @foreach($locations as $location)
                    <option value="{{ $location->id }}">{{ $location->name }}</option>
                @endforeach
            </select>
            <input type="date" wire:model.live="dateFrom" aria-label="From date" class="rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent">
            <input type="date" wire:model.live="dateTo" aria-label="To date" class="rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent">
        </div>
    </div>

    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-border px-5 py-4">
            <div>
                <h2 class="font-semibold text-accent">Receipt history</h2>
                <p class="mt-1 text-xs text-muted">Newest receipts appear first. Includes stock received through completed transfer deliveries.</p>
            </div>
            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700">{{ $transactions->total() }} records</span>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="whitespace-nowrap px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-muted">Date &amp; Time</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-muted">Product</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-muted">Destination</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-muted">Received</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-muted">Stock Movement</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-muted">Reference / Reason</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-muted">Recorded By</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse($transactions as $transaction)
                        <tr class="hover:bg-slate-50/70">
                            <td class="whitespace-nowrap px-4 py-4 text-sm text-accent">
                                {{ $transaction->created_at->format('d M Y') }}
                                <p class="mt-1 text-xs text-muted">{{ $transaction->created_at->format('h:i A') }}</p>
                            </td>
                            <td class="px-4 py-4">
                                <p class="text-sm font-semibold text-accent">{{ $transaction->product?->name ?? 'Deleted product' }}</p>
                                <p class="mt-1 text-xs text-muted">{{ $transaction->product?->sku ?? '—' }}</p>
                            </td>
                            <td class="px-4 py-4">
                                <p class="text-sm font-medium text-accent">{{ $transaction->location?->name ?? 'Deleted location' }}</p>
                                <p class="mt-1 text-xs text-muted">
                                    {{ $transaction->location ? ucwords(str_replace('_', ' ', $transaction->location->type)) : '—' }}
                                    @if($transaction->location?->type === 'delivery_agent' && $transaction->location->deliveryAgent)
                                        · {{ $transaction->location->deliveryAgent->name }}
                                    @endif
                                </p>
                            </td>
                            <td class="whitespace-nowrap px-4 py-4 text-right text-sm font-bold text-emerald-700">+{{ number_format($transaction->quantity) }}</td>
                            <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-accent">{{ number_format($transaction->quantity_before) }} <span class="text-muted">→</span> <strong>{{ number_format($transaction->quantity_after) }}</strong></td>
                            <td class="max-w-xs px-4 py-4 text-sm text-accent">
                                {{ $transaction->reason ?: ($transaction->reference_type ? str($transaction->reference_type)->replace('_', ' ')->title() . ' #' . $transaction->reference_id : '—') }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-4 text-sm text-muted">{{ $transaction->user?->name ?? 'System' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-5 py-12 text-center text-sm text-muted">No stock receipts found for the selected filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($transactions->hasPages())
            <div class="border-t border-border px-5 py-4">{{ $transactions->links() }}</div>
        @endif
    </div>
</div>
