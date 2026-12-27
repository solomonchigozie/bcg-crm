<?php

use App\Models\Location;
use App\Models\OrderInventoryAllocation;
use Livewire\Attributes\Layout;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
class extends Component
{
    public Location $location;

    public function mount(Location $location): void
    {
        $this->authorize('inventory.view');

        $this->location = $location->load([
            'deliveryAgent',
            'stocks.product',
        ]);
    }

    public function render()
    {
        $reservations = OrderInventoryAllocation::query()
            ->with(['product', 'order.customer'])
            ->where('location_id', $this->location->id)
            ->latest()
            ->get();

        return $this->view([
            'reservations' => $reservations,
        ]);
    }
}
?>

<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <a href="{{ route('inventory.locations.index') }}" class="inline-flex items-center gap-2 text-sm font-semibold text-secondary hover:text-primary">
                <span aria-hidden="true">&larr;</span>
                Back to Locations
            </a>
            <h1 class="mt-3 text-2xl font-bold tracking-tight text-accent">{{ $location->name }}</h1>
            <p class="mt-1 text-sm text-muted">
                {{ $location->code }} · {{ ucwords(str_replace('_', ' ', $location->type)) }}
                @if ($location->deliveryAgent)
                    · {{ $location->deliveryAgent->name }}
                @endif
            </p>
            <p class="mt-1 text-sm text-muted">
                {{ collect([$location->city, $location->state, $location->country])->filter()->join(', ') ?: 'Location details not provided' }}
            </p>
        </div>
        <span class="inline-flex self-start rounded-full px-3 py-1.5 text-xs font-semibold {{ $location->is_active ? 'bg-green-50 text-green-700' : 'bg-gray-100 text-gray-600' }}">
            {{ $location->is_active ? 'Active' : 'Inactive' }}
        </span>
    </div>

    @php
        $physicalQuantity = (int) $location->stocks->sum('quantity');
        $reservedQuantity = (int) $location->stocks->sum('reserved_quantity');
        $availableQuantity = max(0, $physicalQuantity - $reservedQuantity);
    @endphp

    <div class="grid gap-3 sm:grid-cols-3">
        <div class="rounded-2xl border border-border bg-white p-5">
            <p class="text-sm text-muted">Physical stock</p>
            <p class="mt-2 text-2xl font-semibold text-accent">{{ number_format($physicalQuantity) }}</p>
        </div>
        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5">
            <p class="text-sm text-amber-700">Currently reserved</p>
            <p class="mt-2 text-2xl font-semibold text-amber-800">{{ number_format($reservedQuantity) }}</p>
        </div>
        <div class="rounded-2xl border border-green-200 bg-green-50 p-5">
            <p class="text-sm text-green-700">Available stock</p>
            <p class="mt-2 text-2xl font-semibold text-green-800">{{ number_format($availableQuantity) }}</p>
        </div>
    </div>

    <section class="overflow-hidden rounded-2xl border border-border bg-white">
        <div class="border-b border-border px-5 py-4">
            <h2 class="text-base font-semibold text-accent">Products in this location</h2>
            <p class="mt-1 text-sm text-muted">{{ $location->stocks->count() }} product records</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-left">
                <thead class="bg-surface">
                    <tr>
                        <th class="px-5 py-3 text-xs font-semibold uppercase tracking-wider text-muted">Product</th>
                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-muted">Physical</th>
                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-muted">Reserved</th>
                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-muted">Available</th>
                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-muted">Low-stock level</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($location->stocks->sortBy(fn ($stock) => $stock->product?->name) as $stock)
                        <tr>
                            <td class="px-5 py-4">
                                <p class="text-sm font-semibold text-accent">{{ $stock->product?->name ?? 'Product unavailable' }}</p>
                                @if ($stock->product?->sku)
                                    <p class="mt-0.5 text-xs text-muted">SKU: {{ $stock->product->sku }}</p>
                                @endif
                            </td>
                            <td class="px-5 py-4 text-right text-sm tabular-nums text-accent">{{ number_format($stock->quantity) }}</td>
                            <td class="px-5 py-4 text-right text-sm font-medium tabular-nums {{ $stock->reserved_quantity > 0 ? 'text-amber-700' : 'text-muted' }}">{{ number_format($stock->reserved_quantity) }}</td>
                            <td class="px-5 py-4 text-right text-sm font-semibold tabular-nums text-accent">{{ number_format($stock->available_quantity) }}</td>
                            <td class="px-5 py-4 text-right text-sm tabular-nums text-muted">{{ number_format($stock->low_stock_threshold) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-5 py-10 text-center text-sm text-muted">No inventory records exist in this location.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="overflow-hidden rounded-2xl border border-border bg-white">
        <div class="border-b border-border px-5 py-4">
            <h2 class="text-base font-semibold text-accent">Reservation history</h2>
            <p class="mt-1 text-sm text-muted">{{ $reservations->count() }} reservation records for this location</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-left">
                <thead class="bg-surface">
                    <tr>
                        <th class="px-5 py-3 text-xs font-semibold uppercase tracking-wider text-muted">Order / Customer</th>
                        <th class="px-5 py-3 text-xs font-semibold uppercase tracking-wider text-muted">Product</th>
                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-muted">Reserved</th>
                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-muted">Consumed</th>
                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-muted">Released</th>
                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-muted">Returned</th>
                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-muted">Still reserved</th>
                        <th class="px-5 py-3 text-xs font-semibold uppercase tracking-wider text-muted">Order status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($reservations as $allocation)
                        @php $remainingReserved = $allocation->remaining_reserved_quantity; @endphp
                        <tr>
                            <td class="px-5 py-4">
                                <p class="text-sm font-semibold text-accent">{{ $allocation->order?->order_number ?? 'Order unavailable' }}</p>
                                <p class="mt-0.5 text-xs text-muted">{{ $allocation->order?->customer?->name ?? 'Customer unavailable' }}</p>
                            </td>
                            <td class="px-5 py-4 text-sm font-medium text-accent">{{ $allocation->product?->name ?? 'Product unavailable' }}</td>
                            <td class="px-5 py-4 text-right text-sm tabular-nums text-accent">{{ number_format($allocation->reserved_quantity) }}</td>
                            <td class="px-5 py-4 text-right text-sm tabular-nums text-accent">{{ number_format($allocation->consumed_quantity) }}</td>
                            <td class="px-5 py-4 text-right text-sm tabular-nums text-accent">{{ number_format($allocation->released_quantity) }}</td>
                            <td class="px-5 py-4 text-right text-sm tabular-nums text-accent">{{ number_format($allocation->returned_quantity) }}</td>
                            <td class="px-5 py-4 text-right text-sm font-semibold tabular-nums {{ $remainingReserved > 0 ? 'text-amber-700' : 'text-muted' }}">{{ number_format($remainingReserved) }}</td>
                            <td class="px-5 py-4 text-sm text-accent">{{ $allocation->order?->status ? ucwords(str_replace('_', ' ', $allocation->order->status)) : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-5 py-10 text-center text-sm text-muted">No reservation records have been recorded for this location.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="border-t border-border px-5 py-3 text-xs text-muted">Still reserved is calculated as reserved quantity less consumed and released quantities. Historical records remain visible for audit purposes.</p>
    </section>
</div>
