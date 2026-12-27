<?php

use App\Models\StockTransfer;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

new
    #[Layout('components.layouts.app')]
    class extends Component
    {
        use WithPagination;

        public string $status = '';
        public string $dateFrom = '';
        public string $dateTo = '';

        private const PAGINATION_PAGE_NAME = 'transfersPage';

        public function updatedStatus(): void
        {
            $this->resetPage(self::PAGINATION_PAGE_NAME);
        }

        public function updatedDateFrom(): void
        {
            $this->resetPage(self::PAGINATION_PAGE_NAME);
        }

        public function updatedDateTo(): void
        {
            $this->resetPage(self::PAGINATION_PAGE_NAME);
        }

        public function render()
        {
            $transfers = StockTransfer::query()
                ->with([
                    'fromLocation',
                    'toLocation',
                    'items.product',
                    'creator',
                ])
                ->when($this->status !== '', function ($query) {
                    $query->where('status', $this->status);
                })
                ->when($this->dateFrom !== '', function ($query) {
                    $query->whereDate('created_at', '>=', $this->dateFrom);
                })
                ->when($this->dateTo !== '', function ($query) {
                    $query->whereDate('created_at', '<=', $this->dateTo);
                })
                ->latest()
                ->paginate(20, ['*'], self::PAGINATION_PAGE_NAME);

            return $this->view([
                'transfers' => $transfers,
            ]);
        }
    }
?>

<div class="space-y-6">
    <div class="flex flex-col gap-4 rounded-2xl border border-border bg-white p-5 shadow-sm sm:flex-row sm:items-center sm:justify-between sm:p-6">
        <div class="flex items-start gap-3">
            <a
                href="{{ route('inventory.index') }}"
                aria-label="Back to inventory"
                class="mt-1 flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-white text-lg text-accent transition hover:bg-slate-50"
            >
                ←
            </a>
            <div>
                <div class="mb-1 inline-flex items-center gap-2 rounded-full bg-violet-50 px-3 py-1 text-xs font-semibold text-violet-700">
                    <span class="h-1.5 w-1.5 rounded-full bg-violet-500"></span>
                    Inventory movement
                </div>
                <h1 class="text-2xl font-bold tracking-tight text-accent sm:text-3xl">Stock Transfers</h1>
                <p class="mt-1 text-sm leading-6 text-muted">Monitor stock dispatched between warehouses, locations and delivery agents.</p>
            </div>
        </div>

        <a
            href="{{ route('inventory.transfers.create') }}"
            class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-5 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-dark focus:outline-none focus:ring-4 focus:ring-primary/20"
        >
            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
            New Transfer
        </a>
    </div>

    <div class="rounded-2xl border border-border bg-white p-4 shadow-sm sm:flex sm:items-center sm:justify-between sm:px-5">
        <div class="mb-3 sm:mb-0">
            <h2 class="text-sm font-semibold text-accent">Filter transfers</h2>
            <p class="mt-1 text-xs text-muted">Filter transfers by status and creation date.</p>
        </div>
        <div class="grid w-full grid-cols-1 gap-3 sm:w-auto sm:grid-cols-[11rem_11rem_11rem]">
            <div>
                <label for="transfer-status" class="mb-1.5 block text-xs font-medium text-muted">Status</label>
                <select
                    id="transfer-status"
                wire:model.live="status"
                aria-label="Filter transfers by status"
                class="w-full rounded-xl border border-border bg-white px-3 py-3 text-sm text-accent shadow-sm outline-none transition focus:border-secondary focus:ring-4 focus:ring-secondary/10"
            >
                <option value="">All Transfers</option>
                <option value="pending">Pending</option>
                <option value="dispatched">Dispatched</option>
                <option value="in_transit">In Transit</option>
                <option value="received">Received</option>
                <option value="cancelled">Cancelled</option>
                </select>
            </div>
            <div>
                <label for="transfer-date-from" class="mb-1.5 block text-xs font-medium text-muted">From date</label>
                <input
                    id="transfer-date-from"
                    type="date"
                    wire:model.live="dateFrom"
                    aria-label="Filter transfers from date"
                    class="w-full rounded-xl border border-border bg-white px-3 py-3 text-sm text-accent shadow-sm outline-none transition focus:border-secondary focus:ring-4 focus:ring-secondary/10"
                >
            </div>
            <div>
                <label for="transfer-date-to" class="mb-1.5 block text-xs font-medium text-muted">To date</label>
                <input
                    id="transfer-date-to"
                    type="date"
                    wire:model.live="dateTo"
                    aria-label="Filter transfers to date"
                    class="w-full rounded-xl border border-border bg-white px-3 py-3 text-sm text-accent shadow-sm outline-none transition focus:border-secondary focus:ring-4 focus:ring-secondary/10"
                >
            </div>
        </div>
    </div>

    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">
        <div class="border-b border-border px-5 py-4 sm:px-6">
            <h2 class="font-semibold text-accent">Transfer history</h2>
            <p class="mt-1 text-sm text-muted">Review each transfer, its route, contents and current status.</p>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border">
                <thead class="bg-slate-50/90">
                    <tr>
                        <th class="whitespace-nowrap px-5 py-4 text-left text-xs font-semibold uppercase tracking-wide text-muted">Transfer</th>
                        <th class="whitespace-nowrap px-5 py-4 text-left text-xs font-semibold uppercase tracking-wide text-muted">From</th>
                        <th class="whitespace-nowrap px-5 py-4 text-left text-xs font-semibold uppercase tracking-wide text-muted">To</th>
                        <th class="whitespace-nowrap px-5 py-4 text-left text-xs font-semibold uppercase tracking-wide text-muted">Items</th>
                        <th class="whitespace-nowrap px-5 py-4 text-left text-xs font-semibold uppercase tracking-wide text-muted">Status</th>
                        <th class="whitespace-nowrap px-5 py-4 text-left text-xs font-semibold uppercase tracking-wide text-muted">Date</th>
                        <th class="px-5 py-4 text-right text-xs font-semibold uppercase tracking-wide text-muted">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse($transfers as $transfer)
                        <tr class="transition-colors hover:bg-slate-50/80">
                            <td class="px-5 py-4">
                                <a
                                    href="{{ route('inventory.transfers.show', $transfer) }}"
                                    wire:navigate
                                    class="font-semibold text-accent transition hover:text-primary"
                                >
                                    {{ $transfer->transfer_number }}
                                </a>
                                @if($transfer->creator)
                                    <p class="mt-1 text-xs text-muted">Created by {{ $transfer->creator->name }}</p>
                                @endif
                            </td>
                            <td class="px-5 py-4">
                                <div class="flex items-center gap-2 text-sm font-medium text-accent">
                                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-600">↗</span>
                                    {{ $transfer->fromLocation->name }}
                                </div>
                            </td>
                            <td class="px-5 py-4">
                                <div class="flex items-center gap-2 text-sm font-medium text-accent">
                                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-emerald-50 text-emerald-700">↙</span>
                                    {{ $transfer->toLocation->name }}
                                </div>
                            </td>
                            <td class="px-5 py-4">
                                <p class="text-sm font-semibold tabular-nums text-accent">{{ $transfer->items->sum('quantity') }} units</p>
                                <p class="mt-1 text-xs text-muted">{{ $transfer->items->count() }} {{ Str::plural('product', $transfer->items->count()) }}</p>
                            </td>
                            <td class="px-5 py-4">
                                @php
                                    $status = $transfer->status->value;
                                @endphp
                                @if ($status === 'in_transit')
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-700"><span class="h-1.5 w-1.5 rounded-full bg-blue-500"></span>In Transit</span>
                                @elseif ($status === 'received')
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-700"><span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>Received</span>
                                @elseif ($status === 'cancelled')
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-red-50 px-3 py-1.5 text-xs font-semibold text-red-700"><span class="h-1.5 w-1.5 rounded-full bg-red-500"></span>Cancelled</span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-700"><span class="h-1.5 w-1.5 rounded-full bg-slate-500"></span>Pending</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-5 py-4 text-sm text-muted">{{ $transfer->created_at->format('M d, Y · h:i A') }}</td>
                            <td class="px-5 py-4 text-right">
                                <a
                                    href="{{ route('inventory.transfers.show', $transfer) }}"
                                    wire:navigate
                                    class="inline-flex items-center rounded-lg px-3 py-2 text-sm font-semibold text-secondary transition hover:bg-secondary-light"
                                >
                                    View details
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-16 text-center">
                                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-500">
                                    <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 7h16M4 12h16M4 17h16"/></svg>
                                </div>
                                <p class="mt-3 text-sm font-semibold text-accent">No stock transfers found</p>
                                <p class="mt-1 text-sm text-muted">New transfers will appear here once stock is dispatched.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($transfers->hasPages())
            <div class="border-t border-border bg-white px-5 py-4 sm:px-6">
                {{ $transfers->links() }}
            </div>
        @endif
    </div>
</div>