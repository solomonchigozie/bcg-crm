<?php

use App\Models\StockTransfer;
use Livewire\Attributes\Layout;
use Livewire\Component;

new
    #[Layout('components.layouts.app')]
    class extends Component
    {
        public string $status = '';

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
                ->latest()
                ->paginate(20);

            return $this->view([
                'transfers' => $transfers,
            ]);
        }
    }
?>

<div class="space-y-6">

    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">

        <div>
            <h1 class="text-2xl font-bold text-accent">
                Stock Transfers
            </h1>

            <p class="mt-1 text-sm text-muted">
                Track stock moving between locations and delivery agents.
            </p>
        </div>

        <a
            href="{{ route('inventory.transfers.create') }}"
            class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-white hover:bg-primary-dark">
            + New Transfer
        </a>

    </div>


    <div class="rounded-2xl border border-border bg-white p-4 shadow-sm">

        <select
            wire:model.live="status"
            class="rounded-xl border border-border bg-white px-4 py-2.5 text-sm text-accent outline-none focus:border-secondary">
            <option value="">All Transfers</option>
            <option value="pending">Pending</option>
            <option value="dispatched">Dispatched</option>
            <option value="received">Received</option>
            <option value="cancelled">Cancelled</option>
        </select>

    </div>


    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

        <div class="overflow-x-auto">

            <table class="min-w-full divide-y divide-border">

                <thead class="bg-surface">

                    <tr>
                        <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-muted">Transfer</th>
                        <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-muted">From</th>
                        <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-muted">To</th>
                        <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-muted">Items</th>
                        <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-muted">Status</th>
                        <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-muted">Date</th>
                        <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-muted">Action</th>
                    </tr>

                </thead>

                <tbody class="divide-y divide-border">

                    @forelse($transfers as $transfer)

                    <tr class="hover:bg-surface/70">

                        <td class="px-6 py-5">

                            <!-- <p class="font-semibold text-accent">
                                {{ $transfer->transfer_number }}
                            </p> -->
                            <a
                                href="{{ route('inventory.transfers.show', $transfer) }}"
                                wire:navigate
                                class="font-semibold text-accent hover:text-primary">
                                {{ $transfer->transfer_number }}
                            </a>

                            @if($transfer->creator)
                            <p class="mt-1 text-xs text-muted">
                                Created by {{ $transfer->creator->name }}
                            </p>
                            @endif

                        </td>


                        <td class="px-6 py-5 text-sm text-accent">
                            {{ $transfer->fromLocation->name }}
                        </td>


                        <td class="px-6 py-5 text-sm text-accent">
                            {{ $transfer->toLocation->name }}
                        </td>


                        <td class="px-6 py-5">

                            <p class="text-sm font-semibold text-accent">
                                {{ $transfer->items->sum('quantity') }} units
                            </p>

                            <p class="mt-1 text-xs text-muted">
                                {{ $transfer->items->count() }}
                                {{ Str::plural('product', $transfer->items->count()) }}
                            </p>

                        </td>


                        <td class="px-6 py-5">

                            @php
                            $status = $transfer->status->value;
                            @endphp

                            @if ($status === 'in_transit')
                            <span class="inline-flex rounded-full bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-700">
                                In Transit
                            </span>
                            @elseif ($status === 'received')
                            <span class="inline-flex rounded-full bg-green-50 px-2.5 py-1 text-xs font-semibold text-green-700">
                                Received
                            </span>
                            @elseif ($status === 'cancelled')
                            <span class="inline-flex rounded-full bg-red-50 px-2.5 py-1 text-xs font-semibold text-red-700">
                                Cancelled
                            </span>
                            @else
                            <span class="inline-flex rounded-full bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-700">
                                Pending
                            </span>
                            @endif

                        </td>


                        <td class="whitespace-nowrap px-6 py-5 text-sm text-muted">
                            {{ $transfer->created_at->format('M d, Y · h:i A') }}

                        </td>
                        <td>
                            <a
                                href="{{ route('inventory.transfers.show', $transfer) }}"
                                wire:navigate
                                class="rounded-lg px-3 py-1.5 text-sm font-semibold text-secondary hover:bg-secondary-light">
                                View
                            </a>
                        </td>

                    </tr>

                    @empty

                    <tr>
                        <td colspan="6" class="px-6 py-16 text-center text-sm text-muted">
                            No stock transfers yet.
                        </td>
                    </tr>

                    @endforelse

                </tbody>

            </table>

        </div>


        @if($transfers->hasPages())
        <div class="border-t border-border px-6 py-4">
            {{ $transfers->links() }}
        </div>
        @endif

    </div>

</div>