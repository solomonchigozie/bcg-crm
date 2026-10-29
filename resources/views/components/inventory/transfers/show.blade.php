<?php

use App\Enums\StockTransferStatus;
use App\Models\StockTransfer;
use App\Services\InventoryService;
use Livewire\Attributes\Layout;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
class extends Component
{
    public StockTransfer $transfer;

    public array $receivedQuantities = [];

    public array $discrepancyReasons = [];

    public string $receiveMode = 'partial';

    public function mount(StockTransfer $transfer): void
    {
        $this->authorize('inventory.view');

        $this->transfer = $transfer->load([
            'items.product',
            'fromLocation',
            'toLocation',
            'creator',
            'receiver',
        ]);

        foreach ($this->transfer->items as $item) {
            $this->receivedQuantities[$item->product_id] = 0;
            $this->discrepancyReasons[$item->product_id] = '';
        }
    }

    public function receiveAll(): void
    {
        foreach ($this->transfer->items as $item) {
            $this->receivedQuantities[$item->product_id] =
                $item->remaining_quantity;
        }
    }

    public function receiveStock(): void
    {
        $this->authorize('inventory.adjust');

        $this->validate([
            'receivedQuantities.*' => [
                'required',
                'integer',
                'min:0',
            ],
        ]);

        try {
            app(InventoryService::class)->receiveTransfer(
                transfer: $this->transfer,
                receivedQuantities: $this->receivedQuantities,
                discrepancyReasons: $this->discrepancyReasons,
            );

            session()->flash(
                'success',
                'Stock receipt recorded successfully.'
            );

            $this->redirect(
                route('inventory.transfers.show', $this->transfer),
                navigate: true
            );
        } catch (\Throwable $e) {
            $this->addError(
                'receivedQuantities',
                $e->getMessage()
            );
        }
    }

    public function finalizeWithDiscrepancy(): void
    {
        $this->authorize('inventory.adjust');

        foreach ($this->transfer->items as $item) {
            $remaining = $item->remaining_quantity;

            if ($remaining > 0 &&
                empty(trim($this->discrepancyReasons[$item->product_id] ?? ''))
            ) {
                $this->addError(
                    "discrepancyReasons.{$item->product_id}",
                    "Please provide a reason for the missing {$remaining} unit(s)."
                );

                return;
            }
        }

        try {
            app(InventoryService::class)->finalizeTransferWithDiscrepancy(
                transfer: $this->transfer,
                discrepancyReasons: $this->discrepancyReasons,
            );

            session()->flash(
                'success',
                'Transfer closed and discrepancies recorded.'
            );

            $this->redirect(
                route('inventory.transfers.show', $this->transfer),
                navigate: true
            );
        } catch (\Throwable $e) {
            $this->addError(
                'receivedQuantities',
                $e->getMessage()
            );
        }
    }

    public function cancelTransfer(): void
    {
        $this->authorize('inventory.adjust');

        try {
            app(InventoryService::class)->cancelTransfer(
                transfer: $this->transfer,
                reason: 'Transfer cancelled by ' . auth()->user()->name,
            );

            session()->flash(
                'success',
                'Transfer cancelled and remaining stock returned to the source location.'
            );

            $this->redirect(
                route('inventory.transfers.show', $this->transfer),
                navigate: true
            );
        } catch (\Throwable $e) {
            $this->addError(
                'receivedQuantities',
                $e->getMessage()
            );
        }
    }

    public function render()
    {
        return $this->view();
    }
}
?>

<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">

        <div>
            <div class="flex items-center gap-3">
                <a
                    href="{{ route('inventory.transfers.index') }}"
                    wire:navigate
                    class="flex h-9 w-9 items-center justify-center rounded-xl border border-gray-200 bg-white text-gray-500 hover:bg-gray-50"
                >
                    ←
                </a>

                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-accent">
                        {{ $transfer->transfer_number }}
                    </h1>

                    <p class="mt-1 text-sm text-muted">
                        Stock transfer details and receiving
                    </p>
                </div>
            </div>
        </div>

        <div class="flex items-center gap-2">
            @if ($transfer->status === StockTransferStatus::IN_TRANSIT)
                <span class="rounded-full bg-blue-50 px-3 py-1.5 text-sm font-semibold text-blue-700">
                    In Transit
                </span>
            @elseif ($transfer->status === StockTransferStatus::RECEIVED)
                <span class="rounded-full bg-green-50 px-3 py-1.5 text-sm font-semibold text-green-700">
                    Received
                </span>
            @elseif ($transfer->status === StockTransferStatus::CANCELLED)
                <span class="rounded-full bg-red-50 px-3 py-1.5 text-sm font-semibold text-red-700">
                    Cancelled
                </span>
            @else
                <span class="rounded-full bg-gray-100 px-3 py-1.5 text-sm font-semibold text-gray-700">
                    Pending
                </span>
            @endif
        </div>
    </div>

    @if (session('success'))
        <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-medium text-green-700">
            {{ session('success') }}
        </div>
    @endif

    @error('receivedQuantities')
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
            {{ $message }}
        </div>
    @enderror

    {{-- Transfer overview --}}
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">

        <div class="rounded-2xl border border-border bg-white p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-muted">
                From
            </p>

            <p class="mt-2 font-semibold text-accent">
                {{ $transfer->fromLocation->name }}
            </p>

            <p class="mt-1 text-sm text-muted">
                {{ $transfer->fromLocation->city }}
                @if ($transfer->fromLocation->state)
                    · {{ $transfer->fromLocation->state }}
                @endif
            </p>
        </div>

        <div class="rounded-2xl border border-border bg-white p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-muted">
                To
            </p>

            <p class="mt-2 font-semibold text-accent">
                {{ $transfer->toLocation->name }}
            </p>

            <p class="mt-1 text-sm text-muted">
                {{ $transfer->toLocation->city }}
                @if ($transfer->toLocation->state)
                    · {{ $transfer->toLocation->state }}
                @endif
            </p>
        </div>

        <div class="rounded-2xl border border-border bg-white p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-muted">
                Total Units
            </p>

            <p class="mt-2 text-2xl font-bold text-accent">
                {{ number_format($transfer->total_quantity) }}
            </p>
        </div>

        <div class="rounded-2xl border border-border bg-white p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-muted">
                Remaining
            </p>

            <p class="mt-2 text-2xl font-bold text-primary">
                {{ number_format($transfer->total_remaining_quantity) }}
            </p>
        </div>

    </div>

    {{-- Timeline/meta --}}
    <div class="rounded-2xl border border-border bg-white p-5">
        <div class="grid gap-5 md:grid-cols-4">

            <div>
                <p class="text-xs text-muted">Created By</p>
                <p class="mt-1 font-medium text-accent">
                    {{ $transfer->creator?->name ?? 'System' }}
                </p>
            </div>

            <div>
                <p class="text-xs text-muted">Dispatched</p>
                <p class="mt-1 font-medium text-accent">
                    {{ $transfer->dispatched_at?->format('d M Y, h:i A') ?? '—' }}
                </p>
            </div>

            <div>
                <p class="text-xs text-muted">Received By</p>
                <p class="mt-1 font-medium text-accent">
                    {{ $transfer->receiver?->name ?? '—' }}
                </p>
            </div>

            <div>
                <p class="text-xs text-muted">Received</p>
                <p class="mt-1 font-medium text-accent">
                    {{ $transfer->received_at?->format('d M Y, h:i A') ?? '—' }}
                </p>
            </div>

        </div>

        @if ($transfer->notes)
            <div class="mt-5 border-t border-gray-100 pt-5">
                <p class="text-xs text-muted">Transfer Notes</p>
                <p class="mt-1 text-sm text-accent">
                    {{ $transfer->notes }}
                </p>
            </div>
        @endif
    </div>

    {{-- Items --}}
    <div class="overflow-hidden rounded-2xl border border-border bg-white">

        <div class="flex flex-col gap-3 border-b border-border px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="font-semibold text-accent">
                    Transfer Items
                </h2>

                <p class="mt-1 text-sm text-muted">
                    Confirm the quantity physically received.
                </p>
            </div>

            @if ($transfer->isInTransit())
                <button
                    type="button"
                    wire:click="receiveAll"
                    class="rounded-xl bg-secondary px-4 py-2 text-sm font-semibold text-white transition hover:bg-secondary-dark"
                >
                    Receive All Remaining
                </button>
            @endif
        </div>

        <div class="overflow-x-auto">

            <table class="min-w-full">
                <thead class="bg-surface text-left">
                    <tr>
                        <th class="px-5 py-3 text-xs font-semibold uppercase tracking-wider text-muted">
                            Product
                        </th>

                        <th class="px-5 py-3 text-xs font-semibold uppercase tracking-wider text-muted">
                            Sent
                        </th>

                        <th class="px-5 py-3 text-xs font-semibold uppercase tracking-wider text-muted">
                            Received
                        </th>

                        <th class="px-5 py-3 text-xs font-semibold uppercase tracking-wider text-muted">
                            Remaining
                        </th>

                        @if ($transfer->isInTransit())
                            <th class="px-5 py-3 text-xs font-semibold uppercase tracking-wider text-muted">
                                Receive Now
                            </th>
                        @endif
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-100">

                    @foreach ($transfer->items as $item)

                        <tr>

                            <td class="px-5 py-4">
                                <div class="font-medium text-accent">
                                    {{ $item->product->name }}
                                </div>

                                <div class="mt-1 text-xs text-muted">
                                    {{ $item->product->sku }}
                                </div>

                                @if ($item->discrepancy_quantity > 0)
                                    <div class="mt-2 inline-flex rounded-full bg-red-50 px-2.5 py-1 text-xs font-semibold text-red-700">
                                        Discrepancy:
                                        {{ $item->discrepancy_quantity }}
                                    </div>

                                    @if ($item->discrepancy_reason)
                                        <p class="mt-1 text-xs text-red-600">
                                            {{ $item->discrepancy_reason }}
                                        </p>
                                    @endif
                                @endif
                            </td>

                            <td class="px-5 py-4 text-sm font-medium text-accent">
                                {{ number_format($item->quantity) }}
                            </td>

                            <td class="px-5 py-4 text-sm font-medium text-green-700">
                                {{ number_format($item->received_quantity) }}
                            </td>

                            <td class="px-5 py-4 text-sm font-semibold text-primary">
                                {{ number_format($item->remaining_quantity) }}
                            </td>

                            @if ($transfer->isInTransit())

                                <td class="px-5 py-4">

                                    <input
                                        type="number"
                                        min="0"
                                        max="{{ $item->remaining_quantity }}"
                                        wire:model="receivedQuantities.{{ $item->product_id }}"
                                        class="w-32 rounded-xl border border-border bg-white px-3 py-2 text-sm text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary-light"
                                    />

                                    @error("receivedQuantities.{$item->product_id}")
                                        <p class="mt-1 text-xs text-red-600">
                                            {{ $message }}
                                        </p>
                                    @enderror

                                </td>

                            @endif

                        </tr>

                    @endforeach

                </tbody>
            </table>

        </div>

        @if ($transfer->isInTransit())

            <div class="border-t border-border bg-surface p-5">

                <div class="mb-5">
                    <h3 class="font-semibold text-accent">
                        Discrepancy Reasons
                    </h3>

                    <p class="mt-1 text-sm text-muted">
                        Only required if you close the transfer with units that were not received.
                    </p>
                </div>

                <div class="space-y-4">

                    @foreach ($transfer->items as $item)

                        @if ($item->remaining_quantity > 0)

                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-accent">
                                    {{ $item->product->name }}
                                    <span class="text-muted">
                                        · {{ $item->remaining_quantity }} still outstanding
                                    </span>
                                </label>

                                <input
                                    type="text"
                                    wire:model="discrepancyReasons.{{ $item->product_id }}"
                                    placeholder="e.g. damaged, missing, short delivered..."
                                    class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary-light"
                                />

                                @error("discrepancyReasons.{$item->product_id}")
                                    <p class="mt-1 text-xs text-red-600">
                                        {{ $message }}
                                    </p>
                                @enderror
                            </div>

                        @endif

                    @endforeach

                </div>

            </div>

            <div class="flex flex-col gap-3 border-t border-border px-5 py-4 sm:flex-row sm:justify-end">

                <button
                    type="button"
                    wire:click="cancelTransfer"
                    wire:confirm="Cancel this transfer? Any stock not yet received will be returned to the source location."
                    class="rounded-xl border border-red-200 bg-white px-4 py-2.5 text-sm font-semibold text-red-600 hover:bg-red-50"
                >
                    Cancel Transfer
                </button>

                <button
                    type="button"
                    wire:click="finalizeWithDiscrepancy"
                    wire:confirm="Close this transfer and record all remaining quantities as discrepancies?"
                    class="rounded-xl border border-amber-200 bg-white px-4 py-2.5 text-sm font-semibold text-amber-700 hover:bg-amber-50"
                >
                    Close With Discrepancy
                </button>

                <button
                    type="button"
                    wire:click="receiveStock"
                    class="rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-primary-dark"
                >
                    Confirm Receipt
                </button>

            </div>

        @endif

    </div>

</div>