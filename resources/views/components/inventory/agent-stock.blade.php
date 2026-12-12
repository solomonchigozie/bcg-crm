<?php

use App\Models\DeliveryAgent;
use App\Models\InventoryStock;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

new
#[Layout('components.layouts.app')]
class extends Component
{
    use WithPagination;

    public string $search = '';

    public string $agentSearch = '';

    public string $state = '';

    public string $productId = '';

    public string $stockStatus = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedAgentSearch(): void
    {
        $this->resetPage();
    }

    public function updatedState(): void
    {
        $this->resetPage();
    }

    public function updatedProductId(): void
    {
        $this->resetPage();
    }

    public function updatedStockStatus(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset([
            'search',
            'agentSearch',
            'state',
            'productId',
            'stockStatus',
        ]);

        $this->resetPage();
    }

    public function render()
    {
        $baseQuery = InventoryStock::query()
            ->join('products', 'products.id', '=', 'inventory_stocks.product_id')
            ->join('locations', 'locations.id', '=', 'inventory_stocks.location_id')
            ->where('locations.type', 'delivery_agent')
            ->when(trim($this->agentSearch) !== '', function (Builder $query) {
                $agentSearch = '%' . trim($this->agentSearch) . '%';

                $query->whereHas('location.deliveryAgent', function (Builder $query) use ($agentSearch) {
                    $query->where('name', 'like', $agentSearch);
                });
            })
            ->when($this->state !== '', function (Builder $query) {
                $query->where('locations.state', $this->state);
            })
            ->when($this->productId !== '', function (Builder $query) {
                $query->where('inventory_stocks.product_id', $this->productId);
            })
            ->when(trim($this->search) !== '', function (Builder $query) {
                $search = '%' . trim($this->search) . '%';

                $query->where(function (Builder $query) use ($search) {
                    $query
                        ->where('products.name', 'like', $search)
                        ->orWhere('products.sku', 'like', $search)
                        ->orWhere('locations.name', 'like', $search)
                        ->orWhere('locations.city', 'like', $search)
                        ->orWhere('locations.state', 'like', $search)
                        ->orWhereHas('location.deliveryAgent', function (Builder $query) use ($search) {
                            $query
                                ->where('name', 'like', $search)
                                ->orWhere('phone', 'like', $search);
                        });
                });
            });

        $thresholdSql = 'COALESCE(inventory_stocks.low_stock_threshold, products.low_stock_threshold)';
        $availableSql = 'GREATEST(inventory_stocks.quantity - inventory_stocks.reserved_quantity, 0)';

        $filteredQuery = clone $baseQuery;

        if ($this->stockStatus === 'out') {
            $filteredQuery->whereRaw("{$availableSql} <= 0");
        } elseif ($this->stockStatus === 'low') {
            $filteredQuery->whereRaw("{$availableSql} > 0 AND {$availableSql} <= {$thresholdSql}");
        } elseif ($this->stockStatus === 'healthy') {
            $filteredQuery->whereRaw("{$availableSql} > {$thresholdSql}");
        }

        $stocks = (clone $filteredQuery)
            ->select('inventory_stocks.*')
            ->with(['product', 'location.deliveryAgent'])
            ->orderBy('locations.name')
            ->orderBy('products.name')
            ->paginate(25);

        $totalUnits = (int) (clone $filteredQuery)->sum('inventory_stocks.quantity');
        $reservedUnits = (int) (clone $filteredQuery)->sum('inventory_stocks.reserved_quantity');
        $availableUnits = max(0, $totalUnits - $reservedUnits);

        $lowStockCount = (clone $baseQuery)
            ->whereRaw("{$availableSql} > 0 AND {$availableSql} <= {$thresholdSql}")
            ->count();

        $outOfStockCount = (clone $baseQuery)
            ->whereRaw("{$availableSql} <= 0")
            ->count();

        return $this->view([
            'stocks' => $stocks,
            'agents' => DeliveryAgent::query()
                ->whereHas('location')
                ->orderBy('name')
                ->get(),
            'states' => InventoryStock::query()
                ->join('locations', 'locations.id', '=', 'inventory_stocks.location_id')
                ->where('locations.type', 'delivery_agent')
                ->whereNotNull('locations.state')
                ->where('locations.state', '<>', '')
                ->distinct()
                ->orderBy('locations.state')
                ->pluck('locations.state'),
            'products' => Product::query()
                ->orderBy('name')
                ->get(),
            'totalUnits' => $totalUnits,
            'reservedUnits' => $reservedUnits,
            'availableUnits' => $availableUnits,
            'lowStockCount' => $lowStockCount,
            'outOfStockCount' => $outOfStockCount,
        ]);
    }
}
?>

<div class="space-y-6">
    <div class="flex flex-col gap-4 rounded-2xl border border-border bg-white p-5 shadow-sm sm:flex-row sm:items-center sm:justify-between sm:p-6">
        <div class="flex items-start gap-3">
            <a href="{{ route('inventory.index') }}" aria-label="Back to inventory" class="mt-1 flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border text-lg text-accent transition hover:bg-slate-50">←</a>
            <div>
                <div class="mb-1 inline-flex items-center gap-2 rounded-full bg-indigo-50 px-3 py-1 text-xs font-semibold text-indigo-700">
                    <span class="h-1.5 w-1.5 rounded-full bg-indigo-500"></span>
                    Agent inventory
                </div>
                <h1 class="text-2xl font-bold tracking-tight text-accent sm:text-3xl">Stock with Agents</h1>
                <p class="mt-1 max-w-2xl text-sm leading-6 text-muted">See exactly which products are held by each delivery agent, how much is reserved, and what is available or running low.</p>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-5">
        <div class="rounded-2xl border border-border bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-muted">Physical Units</p>
            <p class="mt-3 text-2xl font-bold tabular-nums text-accent">{{ number_format($totalUnits) }}</p>
            <p class="mt-1 text-xs text-muted">Held by selected agents</p>
        </div>
        <div class="rounded-2xl border border-emerald-100 bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-muted">Available</p>
            <p class="mt-3 text-2xl font-bold tabular-nums text-emerald-700">{{ number_format($availableUnits) }}</p>
            <p class="mt-1 text-xs text-muted">Not reserved</p>
        </div>
        <div class="rounded-2xl border border-blue-100 bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-muted">Reserved</p>
            <p class="mt-3 text-2xl font-bold tabular-nums text-blue-700">{{ number_format($reservedUnits) }}</p>
            <p class="mt-1 text-xs text-muted">Allocated to orders</p>
        </div>
        <div class="rounded-2xl border border-amber-100 bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-muted">Low Stock</p>
            <p class="mt-3 text-2xl font-bold tabular-nums text-amber-700">{{ number_format($lowStockCount) }}</p>
            <p class="mt-1 text-xs text-muted">Agent-product records</p>
        </div>
        <div class="rounded-2xl border border-red-100 bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-muted">Out of Stock</p>
            <p class="mt-3 text-2xl font-bold tabular-nums text-red-700">{{ number_format($outOfStockCount) }}</p>
            <p class="mt-1 text-xs text-muted">No available units</p>
        </div>
    </div>

    <section class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">
        <div class="border-b border-border bg-slate-50/70 px-5 py-4 sm:px-6">
            <h2 class="font-semibold text-accent">Find agent stock</h2>
            <p class="mt-1 text-sm text-muted">Filter by agent name, state, product or stock condition. You can combine filters.</p>
        </div>

        <div class="grid gap-4 p-5 sm:grid-cols-2 xl:grid-cols-5 sm:p-6">
            <div class="space-y-1.5">
                <label class="block text-xs font-semibold uppercase tracking-wide text-muted">Delivery agent</label>
                <input type="text" wire:model.live.debounce.300ms="agentSearch" list="delivery-agent-options" placeholder="Type an agent name..." autocomplete="off" class="w-full rounded-xl border border-border bg-white px-3 py-3 text-sm text-accent outline-none transition focus:border-secondary focus:ring-4 focus:ring-secondary/10">
                <datalist id="delivery-agent-options">
                    @foreach($agents as $agent)
                        <option value="{{ $agent->name }}"></option>
                    @endforeach
                </datalist>
            </div>

            <div class="space-y-1.5">
                <label class="block text-xs font-semibold uppercase tracking-wide text-muted">State</label>
                <select wire:model.live="state" class="w-full rounded-xl border border-border bg-white px-3 py-3 text-sm text-accent outline-none transition focus:border-secondary focus:ring-4 focus:ring-secondary/10">
                    <option value="">All states</option>
                    @foreach($states as $stateOption)
                        <option value="{{ $stateOption }}">{{ $stateOption }}</option>
                    @endforeach
                </select>
            </div>

            <div class="space-y-1.5">
                <label class="block text-xs font-semibold uppercase tracking-wide text-muted">Product</label>
                <select wire:model.live="productId" class="w-full rounded-xl border border-border bg-white px-3 py-3 text-sm text-accent outline-none transition focus:border-secondary focus:ring-4 focus:ring-secondary/10">
                    <option value="">All products</option>
                    @foreach($products as $product)
                        <option value="{{ $product->id }}">{{ $product->name }} — {{ $product->sku }}</option>
                    @endforeach
                </select>
            </div>

            <div class="space-y-1.5">
                <label class="block text-xs font-semibold uppercase tracking-wide text-muted">Stock status</label>
                <select wire:model.live="stockStatus" class="w-full rounded-xl border border-border bg-white px-3 py-3 text-sm text-accent outline-none transition focus:border-secondary focus:ring-4 focus:ring-secondary/10">
                    <option value="">All statuses</option>
                    <option value="low">Low stock</option>
                    <option value="out">Out of stock</option>
                    <option value="healthy">Healthy</option>
                </select>
            </div>

            <div class="space-y-1.5">
                <label class="block text-xs font-semibold uppercase tracking-wide text-muted">Search</label>
                <div class="relative">
                    <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m21 21-4.35-4.35m2.35-5.65a8 8 0 1 1-16 0 8 8 0 0 1 16 0z"/></svg>
                    <input type="text" wire:model.live.debounce.300ms="search" placeholder="Agent, product, SKU, state..." class="w-full rounded-xl border border-border bg-white py-3 pl-9 pr-3 text-sm text-accent outline-none transition focus:border-secondary focus:ring-4 focus:ring-secondary/10">
                </div>
            </div>
        </div>

        <div class="flex flex-col gap-3 border-t border-border bg-slate-50/50 px-5 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <p class="text-xs text-muted">Showing {{ $stocks->firstItem() ?? 0 }}–{{ $stocks->lastItem() ?? 0 }} of {{ $stocks->total() }} stock records</p>
            <button type="button" wire:click="clearFilters" class="text-left text-sm font-semibold text-secondary transition hover:underline sm:text-right">Clear all filters</button>
        </div>
    </section>

    <section class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">
        <div class="border-b border-border px-5 py-4 sm:px-6">
            <h2 class="font-semibold text-accent">Agent stock breakdown</h2>
            <p class="mt-1 text-sm text-muted">Each row represents one product held at one agent's inventory location.</p>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border">
                <thead class="bg-slate-50/90">
                    <tr>
                        <th class="px-5 py-4 text-left text-xs font-semibold uppercase tracking-wide text-muted">Delivery agent</th>
                        <th class="px-5 py-4 text-left text-xs font-semibold uppercase tracking-wide text-muted">Contact</th>
                        <th class="px-5 py-4 text-left text-xs font-semibold uppercase tracking-wide text-muted">Product</th>
                        <th class="px-5 py-4 text-right text-xs font-semibold uppercase tracking-wide text-muted">Physical</th>
                        <th class="px-5 py-4 text-right text-xs font-semibold uppercase tracking-wide text-muted">Reserved</th>
                        <th class="px-5 py-4 text-right text-xs font-semibold uppercase tracking-wide text-muted">Available</th>
                        <th class="px-5 py-4 text-right text-xs font-semibold uppercase tracking-wide text-muted">Alert at</th>
                        <th class="px-5 py-4 text-center text-xs font-semibold uppercase tracking-wide text-muted">Status</th>
                        <th class="px-5 py-4 text-right text-xs font-semibold uppercase tracking-wide text-muted">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse($stocks as $stock)
                        @php
                            $available = $stock->available_quantity;
                            $threshold = $stock->low_stock_threshold ?? $stock->product->low_stock_threshold;
                            $status = $available <= 0 ? 'out' : ($available <= $threshold ? 'low' : 'healthy');
                        @endphp
                        <tr class="transition-colors hover:bg-slate-50/80">
                            <td class="px-5 py-4">
                                <p class="font-semibold text-accent">{{ $stock->location->deliveryAgent?->name ?? $stock->location->name }}</p>
                                <p class="mt-1 text-xs text-muted">{{ $stock->location->city }}@if($stock->location->city && $stock->location->state), @endif{{ $stock->location->state }}</p>
                            </td>
                            <td class="px-5 py-4">
                                <p class="text-sm font-medium text-accent">{{ $stock->location->deliveryAgent?->phone ?? '—' }}</p>
                                <p class="mt-1 text-xs text-muted">{{ $stock->location->deliveryAgent?->email ?? '' }}</p>
                            </td>
                            <td class="px-5 py-4">
                                <p class="font-semibold text-accent">{{ $stock->product->name }}</p>
                                <p class="mt-1 text-xs text-muted">{{ $stock->product->sku }}</p>
                            </td>
                            <td class="px-5 py-4 text-right text-sm font-semibold tabular-nums text-accent">{{ number_format($stock->quantity) }}</td>
                            <td class="px-5 py-4 text-right text-sm tabular-nums text-muted">{{ number_format($stock->reserved_quantity) }}</td>
                            <td class="px-5 py-4 text-right text-sm font-bold tabular-nums text-emerald-700">{{ number_format($available) }}</td>
                            <td class="px-5 py-4 text-right text-sm tabular-nums text-muted">{{ number_format($threshold) }}</td>
                            <td class="px-5 py-4 text-center">
                                @if($status === 'out')
                                    <span class="inline-flex rounded-full bg-red-50 px-2.5 py-1 text-xs font-semibold text-red-700">Out of stock</span>
                                @elseif($status === 'low')
                                    <span class="inline-flex rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-700">Low stock</span>
                                @else
                                    <span class="inline-flex rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700">Healthy</span>
                                @endif
                            </td>
                            <td class="px-5 py-4 text-right">
                                <a href="{{ route('inventory.adjust', ['product' => $stock->product_id, 'location' => $stock->location_id]) }}" class="whitespace-nowrap text-sm font-semibold text-secondary hover:underline">Adjust stock</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-6 py-16 text-center">
                                <p class="text-sm font-semibold text-accent">No agent stock found</p>
                                <p class="mt-1 text-sm text-muted">Try changing or clearing your filters.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($stocks->hasPages())
            <div class="border-t border-border px-5 py-4 sm:px-6">{{ $stocks->links() }}</div>
        @endif
    </section>
</div>
