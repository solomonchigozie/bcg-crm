<?php

use App\Enums\OrderStatus;
use App\Models\DeliveryAgent;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

new
    #[Layout('components.layouts.app')]
    class extends Component
    {
        use WithPagination;

        public DeliveryAgent $deliveryAgent;

        public string $search = '';

        public ?int $selectedOrderId = null;

        public string $deliveryFee = '0';

        public bool $showRemittanceModal = false;

        public function mount(DeliveryAgent $deliveryAgent): void
        {
            $this->authorize('remittance.view');
            $this->deliveryAgent = $deliveryAgent;
        }

        public function updatedSearch(): void
        {
            $this->resetPage();
        }

        public function openRemittanceModal(int $orderId): void
        {
            $this->authorize('remittance.manage');

            $order = Order::query()
                ->whereKey($orderId)
                ->where('delivery_agent_id', $this->deliveryAgent->id)
                ->where('status', OrderStatus::DELIVERED->value)
                ->where('remittance_status', 'pending')
                ->firstOrFail();

            $this->selectedOrderId = $order->id;
            $this->deliveryFee = (string) ((float) ($order->delivery_fee ?? 0));
            $this->resetErrorBag();
            $this->showRemittanceModal = true;
        }

        public function closeRemittanceModal(): void
        {
            $this->showRemittanceModal = false;
            $this->selectedOrderId = null;
            $this->deliveryFee = '0';
            $this->resetErrorBag();
        }

        public function confirmRemittance(): void
        {
            $this->authorize('remittance.manage');

            $validated = $this->validate([
                'deliveryFee' => ['required', 'numeric', 'min:0', 'max:999999999.99'],
            ]);

            try {
                DB::transaction(function () use ($validated) {
                    $order = Order::query()
                        ->whereKey($this->selectedOrderId)
                        ->where('delivery_agent_id', $this->deliveryAgent->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($order->status !== OrderStatus::DELIVERED->value) {
                        throw new \DomainException('Only delivered orders can be marked as remitted.');
                    }

                    if ($order->remittance_status !== 'pending') {
                        throw new \DomainException('This order has already been reconciled.');
                    }

                    app(\App\Services\OrderDeliveryFeeService::class)->save(
                        $order,
                        (float) $validated['deliveryFee'],
                        auth()->id()
                    );

                    $remittance = round(
                        (float) $order->total_amount - (float) $order->delivery_fee,
                        2
                    );

                    if ($remittance < 0) {
                        throw new \DomainException(
                            'The delivery fee cannot be greater than the order amount.'
                        );
                    }

                    $order->forceFill([
                        'remittance_status' => 'remitted',
                        'remitted_amount' => $remittance,
                        'remitted_at' => now(),
                        'remitted_by' => auth()->id(),
                    ])->save();
                });

                $this->closeRemittanceModal();
                session()->flash('success', 'Delivery fee saved and remittance confirmed successfully.');
            } catch (\DomainException $e) {
                $this->addError('deliveryFee', $e->getMessage());
            } catch (\Throwable $e) {
                report($e);
                $this->addError('deliveryFee', 'The remittance could not be confirmed. Please try again.');
            }
        }

        public function render()
        {
            $orders = Order::query()
                ->with('customer')
                ->where('delivery_agent_id', $this->deliveryAgent->id)
                ->where('status', OrderStatus::DELIVERED->value)
                ->where('remittance_status', 'pending')
                ->when(trim($this->search) !== '', function (Builder $query) {
                    $search = trim($this->search);

                    $query->where(function (Builder $query) use ($search) {
                        $query->where('order_number', 'like', "%{$search}%")
                            ->orWhereHas('customer', function (Builder $query) use ($search) {
                                $query->where('name', 'like', "%{$search}%")
                                    ->orWhere('phone', 'like', "%{$search}%");
                            });
                    });
                })
                ->latest('delivered_at')
                ->paginate(15);

            $pendingTotal = (float) Order::query()
                ->where('delivery_agent_id', $this->deliveryAgent->id)
                ->where('status', OrderStatus::DELIVERED->value)
                ->where('remittance_status', 'pending')
                ->sum(DB::raw('total_amount - delivery_fee'));

            $selectedOrder = $this->selectedOrderId
                ? Order::query()->with('customer')->find($this->selectedOrderId)
                : null;

            return $this->view([
                'orders' => $orders,
                'pendingTotal' => $pendingTotal,
                'selectedOrder' => $selectedOrder,
            ]);
        }
    };
?>

<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <div class="text-sm text-muted">
                <a href="{{ route('remittances.index') }}" wire:navigate class="hover:text-primary">Remittance</a>
                <span class="mx-1">/</span>
                <span class="text-accent">{{ $deliveryAgent->name }}</span>
            </div>
            <h1 class="mt-2 text-2xl font-bold tracking-tight text-accent">{{ $deliveryAgent->name }}</h1>
            <p class="mt-1 text-sm text-muted">Review delivered orders and confirm the amount handed over by this agent.</p>
        </div>
        <a href="{{ route('remittances.index') }}" wire:navigate class="rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-semibold text-accent hover:bg-surface">Back to remittances</a>
    </div>

    @if (session('success'))
        <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-medium text-green-700">{{ session('success') }}</div>
    @endif

    @error('remittance')
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">{{ $message }}</div>
    @enderror

    <div class="rounded-2xl border border-border bg-white p-5">
        <p class="text-sm font-medium text-muted">Total pending remittance</p>
        <p class="mt-2 text-3xl font-bold text-accent">₦{{ number_format($pendingTotal, 2) }}</p>
    </div>

    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">
        <div class="border-b border-border p-5">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="font-bold text-accent">Pending delivered orders</h2>
                    <p class="mt-1 text-sm text-muted">Enter or confirm the delivery fee when reconciling each order.</p>
                </div>
                <input
                    type="search"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Search order or customer"
                    class="w-full rounded-xl border border-border px-3 py-2.5 text-sm text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary-light sm:max-w-xs"
                />
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[760px] text-left text-sm">
                <thead class="bg-surface text-xs uppercase tracking-wide text-muted">
                    <tr>
                        <th class="px-5 py-3 font-semibold">Order</th>
                        <th class="px-5 py-3 font-semibold">Customer</th>
                        <th class="px-5 py-3 text-right font-semibold">Order Amount</th>
                        <th class="px-5 py-3 text-right font-semibold">Delivery Fee</th>
                        <th class="px-5 py-3 text-right font-semibold">To Remit</th>
                        @can('remittance.manage')
                            <th class="px-5 py-3 text-right font-semibold">Action</th>
                            @endcan
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($orders as $order)
                        <tr wire:key="pending-remittance-{{ $order->id }}" class="hover:bg-surface/60">
                            <td class="px-5 py-4">
                                @can('orders.view')
                                    <a href="{{ route('orders.show', $order) }}" wire:navigate class="font-semibold text-primary hover:underline">{{ $order->order_number }}</a>
                                @else
                                    <span class="font-semibold text-accent">{{ $order->order_number }}</span>
                                @endcan
                                <p class="mt-1 text-xs text-muted">{{ $order->delivered_at?->format('d M Y') ?: '—' }}</p>
                            </td>
                            <td class="px-5 py-4">
                                <p class="font-semibold text-accent">{{ $order->customer?->name ?: '—' }}</p>
                                <p class="mt-1 text-xs text-muted">{{ $order->customer?->phone ?: '' }}</p>
                            </td>
                            <td class="px-5 py-4 text-right font-medium text-accent">₦{{ number_format((float) $order->total_amount, 2) }}</td>
                            <td class="px-5 py-4 text-right text-accent">₦{{ number_format((float) $order->delivery_fee, 2) }}</td>
                            <td class="px-5 py-4 text-right font-bold text-accent">₦{{ number_format((float) $order->total_amount - (float) $order->delivery_fee, 2) }}</td>
                            @can('remittance.manage')
                            <td class="px-5 py-4 text-right">
                                <button
                                    type="button"
                                    wire:click="openRemittanceModal({{ $order->id }})"
                                    wire:loading.attr="disabled"
                                    class="rounded-lg bg-primary px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-primary-dark disabled:opacity-50"
                                >Mark as Remitted</button>
                            </td>
                            @endcan
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ auth()->user()->can('remittance.manage') ? 6 : 5 }}" class="px-5 py-12 text-center">
                                <p class="font-semibold text-accent">No pending orders</p>
                                <p class="mt-1 text-sm text-muted">All delivered orders assigned to this agent have been reconciled.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($orders->hasPages())
            <div class="border-t border-border px-5 py-4">{{ $orders->links() }}</div>
        @endif
    </div>

    @if ($showRemittanceModal && $selectedOrder)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" wire:keydown.escape="closeRemittanceModal">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl" @click.stop>
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-lg font-bold text-accent">Confirm remittance</h2>
                        <p class="mt-1 text-sm text-muted">Order {{ $selectedOrder->order_number }}</p>
                    </div>
                    <button type="button" wire:click="closeRemittanceModal" class="rounded-lg px-2 py-1 text-xl text-muted hover:bg-surface" aria-label="Close">×</button>
                </div>

                <div class="mt-5 rounded-xl bg-surface p-4">
                    <div class="flex justify-between gap-3 text-sm">
                        <span class="text-muted">Order amount</span>
                        <span class="font-semibold text-accent">₦{{ number_format((float) $selectedOrder->total_amount, 2) }}</span>
                    </div>
                    <div class="mt-2 flex justify-between gap-3 text-sm">
                        <span class="text-muted">Delivery fee</span>
                        <span class="font-semibold text-accent">₦{{ number_format((float) $deliveryFee, 2) }}</span>
                    </div>
                    <div class="mt-3 border-t border-border pt-3 text-sm">
                        <p class="text-muted">Estimated amount to remit</p>
                        <p class="mt-1 text-xl font-bold text-accent">₦{{ number_format(max(0, (float) $selectedOrder->total_amount - (float) $deliveryFee), 2) }}</p>
                    </div>
                </div>

                <div class="mt-5">
                    <label for="remittanceDeliveryFee" class="mb-2 block text-sm font-semibold text-accent">Delivery fee (₦)</label>
                    <input
                        id="remittanceDeliveryFee"
                        type="number"
                        min="0"
                        step="0.01"
                        wire:model.live="deliveryFee"
                        class="w-full rounded-xl border border-border px-3 py-3 text-sm text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary-light"
                        placeholder="Enter delivery fee or 0"
                    />
                    <p class="mt-1.5 text-xs text-muted">Enter 0 if no delivery fee was charged. Saving a fee also updates the linked Delivery expense.</p>
                    @error('deliveryFee')
                        <p class="mt-2 text-sm font-medium text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <button type="button" wire:click="closeRemittanceModal" class="rounded-xl border border-border px-4 py-2.5 text-sm font-semibold text-accent hover:bg-surface">Cancel</button>
                    <button
                        type="button"
                        wire:click="confirmRemittance"
                        wire:loading.attr="disabled"
                        class="rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-white hover:bg-primary-dark disabled:opacity-50"
                    >
                        <span wire:loading.remove wire:target="confirmRemittance">Confirm remittance</span>
                        <span wire:loading wire:target="confirmRemittance">Saving...</span>
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
