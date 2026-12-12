<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\FinanceCategory;
use App\Models\FinanceTransaction;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;
use App\Services\OrderWhatsAppFormatter;
use App\Models\DeliveryAgent;
use App\Services\OrderAssignmentService;

new
    #[Layout('components.layouts.app')]
    class extends Component
    {
        public Order $order;

        public string $status = '';

        public string $statusNote = '';

        public string $deliveryFee = '0';

        public string $reviewStatus = 'none';

        public string $reviewNote = '';

        public bool $showAssignmentModal = false;

        public ?int $selectedDeliveryAgentId = null;

        public bool $showSalesAssignmentModal = false;

        public ?int $selectedSalesAssigneeId = null;

        public bool $showReassignmentModal = false;

        public ?int $selectedReassignmentAgentId = null;

        public string $reassignmentNote = '';



        public function mount(Order $order): void
        {
            $this->authorize('orders.view');

            if (
                ! auth()->user()->can('orders.view_all')
                && $order->assigned_user_id !== auth()->id()
            ) {
                abort(403);
            }

            $this->order->load([
                'customer.reviewUpdatedBy',
                'offer',
                'items.product',
                'statusHistory.user',
                'inventoryAllocations.product',
                'inventoryAllocations.location',
                'assignedTo',
                'salesAssignedBy',
                'deliveryAgent.location',
                'assignedBy',
            ]);

            $this->status = $this->order->status instanceof OrderStatus
                ? $this->order->status->value
                : $this->order->status;

            $this->deliveryFee = (string) ((float) ($this->order->delivery_fee ?? 0));
            $this->reviewStatus = $this->order->customer->review_status ?: 'none';
            $this->reviewNote = (string) ($this->order->customer->review_note ?? '');
        }

        public function openReassignmentModal(): void
        {
            $this->authorize('orders.update');

            if (!$this->order->delivery_agent_id) {
                $this->addError(
                    'reassignment',
                    'This order does not currently have a delivery agent assigned.'
                );

                return;
            }

            $this->selectedReassignmentAgentId = null;
            $this->reassignmentNote = '';
            $this->resetErrorBag('reassignment');

            $this->showReassignmentModal = true;
        }

        public function closeReassignmentModal(): void
        {
            $this->showReassignmentModal = false;
            $this->selectedReassignmentAgentId = null;
            $this->reassignmentNote = '';
            $this->resetErrorBag('reassignment');
        }

        public function reassignAgent(): void
        {
            $this->authorize('orders.update');

            $this->validate([
                'selectedReassignmentAgentId' => ['required', 'integer', 'exists:delivery_agents,id'],
            ]);

            try {
                $this->order->loadMissing('deliveryAgent.location');

                if (!$this->order->delivery_agent_id) {
                    throw new \RuntimeException(
                        'This order does not currently have a delivery agent assigned.'
                    );
                }

                $fromAgent = $this->order->deliveryAgent;

                if (!$fromAgent) {
                    throw new \RuntimeException(
                        'The current delivery agent could not be found.'
                    );
                }

                $toAgent = \App\Models\DeliveryAgent::query()
                    ->with('location')
                    ->where('id', $this->selectedReassignmentAgentId)
                    ->where('is_active', true)
                    ->first();

                if (!$toAgent) {
                    throw new \RuntimeException(
                        'The selected delivery agent is not available.'
                    );
                }

                if ($fromAgent->id === $toAgent->id) {
                    throw new \RuntimeException(
                        'Please select a different delivery agent.'
                    );
                }

                app(\App\Services\OrderInventoryService::class)
                    ->reassignDeliveryAgent(
                        $this->order,
                        $fromAgent,
                        $toAgent
                    );

                $this->order->refresh();

                $this->showReassignmentModal = false;
                $this->selectedReassignmentAgentId = null;
                $this->reassignmentNote = '';

                session()->flash(
                    'success',
                    "Order reassigned to {$toAgent->name} successfully."
                );
            } catch (\RuntimeException $e) {
                $this->addError('reassignment', $e->getMessage());
            } catch (\Throwable $e) {
                report($e);

                $this->addError(
                    'reassignment',
                    'We could not reassign this order. Please try again.'
                );
            }
        }

        public function saveCustomerReview(): void
        {
            $this->authorize('customers.update');

            $this->validate([
                'reviewStatus' => ['required', 'in:none,watchlist,do_not_accept'],
                'reviewNote' => ['nullable', 'string', 'max:2000'],
            ]);

            $customer = $this->order->customer;
            $customer->review_status = $this->reviewStatus === 'none' ? null : $this->reviewStatus;
            $customer->review_note = $this->reviewNote ?: null;
            $customer->review_updated_by = auth()->id();
            $customer->review_updated_at = now();
            $customer->save();

            $this->order->setRelation('customer', $customer->fresh(['reviewUpdatedBy']));

            session()->flash('success', 'Customer review status saved successfully.');
        }

        public function updateStatus(): void
        {
            $this->authorize('orders.process');

            $this->validate([
                'status' => [
                    'required',
                    'in:' . implode(',', OrderStatus::values()),
                ],
                'statusNote' => [
                    'nullable',
                    'string',
                    'max:1000',
                ],
            ]);

            try {
                $newStatus = OrderStatus::from($this->status);

                $this->order = app(
                    \App\Services\OrderStatusService::class
                )->update(
                    order: $this->order,
                    newStatus: $newStatus,
                    note: $this->statusNote ?: null,
                );

                $this->order->load([
                    'customer',
                    'offer',
                    'items.product',
                    'statusHistory.user',
                    'inventoryAllocations.product',
                    'inventoryAllocations.location',
                    'deliveryAgent.location',
                    'assignedBy',
                ]);

                $this->status = $this->order->status instanceof OrderStatus
                    ? $this->order->status->value
                    : $this->order->status;

                $this->statusNote = '';

                session()->flash(
                    'success',
                    'Order status updated successfully.'
                );
            } catch (\Throwable $e) {
                $this->addError(
                    'status',
                    $e->getMessage()
                );
            }
        }

        public function openSalesAssignmentModal(): void
        {
            $this->authorize('orders.assign');

            $this->selectedSalesAssigneeId = $this->order->assigned_user_id;
            $this->resetErrorBag('salesAssignment');
            $this->showSalesAssignmentModal = true;
        }

        public function closeSalesAssignmentModal(): void
        {
            $this->showSalesAssignmentModal = false;
            $this->selectedSalesAssigneeId = null;
            $this->resetErrorBag('salesAssignment');
        }

        public function assignSalesUser(): void
        {
            $this->authorize('orders.assign');

            $this->validate([
                'selectedSalesAssigneeId' => [
                    'required',
                    'integer',
                    'exists:users,id',
                ],
            ]);

            try {
                $assignedUser = \App\Models\User::query()
                    ->where('id', $this->selectedSalesAssigneeId)
                    ->where('is_active', true)
                    ->first();

                if (! $assignedUser) {
                    throw new \RuntimeException(
                        'The selected user is not active or could not be found.'
                    );
                }

                if (! $assignedUser->can('orders.process')) {
                    throw new \RuntimeException(
                        'The selected user is not permitted to process orders.'
                    );
                }

                if ($this->order->assigned_user_id === $assignedUser->id) {
                    throw new \RuntimeException(
                        'This order is already assigned to this user.'
                    );
                }

                app(OrderAssignmentService::class)->assignManually(
                    order: $this->order,
                    assignedUser: $assignedUser,
                    assignedBy: auth()->id(),
                );

                $this->order->refresh();

                $this->order->load([
                    'customer',
                    'offer',
                    'items.product',
                    'statusHistory.user',
                    'inventoryAllocations.product',
                    'inventoryAllocations.location',
                    'assignedTo',
                    'salesAssignedBy',
                    'deliveryAgent.location',
                    'assignedBy',
                ]);

                $this->selectedSalesAssigneeId = null;
                $this->showSalesAssignmentModal = false;

                session()->flash(
                    'success',
                    "Order assigned to {$assignedUser->name} successfully."
                );
            } catch (\Throwable $e) {
                report($e);

                $this->addError(
                    'salesAssignment',
                    $e->getMessage()
                );
            }
        }

        public function copyWhatsAppMessage(): void
        {
            $message = app(OrderWhatsAppFormatter::class)->format($this->order);

            $this->dispatch(
                'copy-whatsapp-order',
                message: $message
            );
        }

        public function cancelOrder(): void
        {
            $this->authorize('orders.update');

            if (in_array($this->order->status, [
                OrderStatus::DELIVERED->value,
                OrderStatus::CANCELLED->value,
                OrderStatus::RETURNED->value,
            ], true)) {
                session()->flash(
                    'error',
                    'This order cannot be cancelled from its current status.'
                );

                return;
            }

            $this->status = OrderStatus::CANCELLED->value;

            $this->statusNote = 'Order cancelled manually.';

            $this->updateStatus();
        }


        public function saveDeliveryFee(): void
        {
            $this->authorize('orders.update');
            abort_unless(auth()->user()->can('finance.create'), 403);

            $validated = $this->validate([
                'deliveryFee' => ['required', 'numeric', 'min:0', 'max:999999999.99'],
            ]);

            try {
                DB::transaction(function () use ($validated) {
                    $order = Order::query()
                        ->whereKey($this->order->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $status = $order->status instanceof OrderStatus
                        ? $order->status->value
                        : (string) $order->status;

                    if ($status !== OrderStatus::DELIVERED->value) {
                        throw new \DomainException(
                            'A delivery fee can only be recorded after the order is delivered.'
                        );
                    }

                    $amount = round((float) $validated['deliveryFee'], 2);

                    // Keep a stable identifier so we can find the expense
                    // even if the customer's state or address changes.
                    $orderReference = 'ORDER-DELIVERY-FEE-' . $order->id;

                    $transactions = FinanceTransaction::query()
                        ->where('type', 'expense')
                        ->where(function ($query) use ($orderReference) {
                            $query->where('reference', $orderReference)
                                ->orWhere('reference', 'like', '% | ' . $orderReference);
                        })
                        ->lockForUpdate()
                        ->get();

                    $order->delivery_fee = $amount;
                    $order->save();

                    // A zero fee removes any previously linked delivery expense.
                    if ($amount <= 0) {
                        foreach ($transactions as $transaction) {
                            $transaction->delete();
                        }

                        return;
                    }

                    $category = FinanceCategory::query()
                        ->whereRaw('LOWER(name) = ?', ['delivery'])
                        ->where('type', 'expense')
                        ->lockForUpdate()
                        ->first();

                    if ($category && ! $category->is_active) {
                        throw new \DomainException(
                            'The Delivery expense category is inactive. Activate it in Finance Categories and try again.'
                        );
                    }

                    if (! $category) {
                        $category = FinanceCategory::create([
                            'name' => 'Delivery',
                            'type' => 'expense',
                            'description' => 'Delivery and courier costs',
                            'is_active' => true,
                        ]);
                    }

                    // Get the customer's delivery location.
                    $state = trim((string) ($order->customer?->state ?? ''));
                    $address = trim((string) ($order->customer?->address ?? ''));

                    $state = $state !== '' ? $state : 'Unknown state';
                    $address = $address !== '' ? $address : 'Address not provided';

                    // Put location first so it is visible during financial reviews.
                    // Keep the order identifier at the end for reliable matching.
                    $location = $state . ' - ' . $address;
                    $suffix = ' | ' . $orderReference;

                    // Finance transaction references are typically limited to
                    // 255 characters. Preserve the complete order identifier.
                    $maxLocationLength = 255 - strlen($suffix);
                    $location = substr($location, 0, $maxLocationLength);

                    $reference = $location . $suffix;

                    $transaction = $transactions->first();

                    if (! $transaction) {
                        $transaction = new FinanceTransaction();
                        $transaction->created_by = auth()->id();
                    }

                    $transaction->category_id = $category->id;
                    $transaction->type = 'expense';
                    $transaction->amount = $amount;
                    $transaction->transaction_date = now()->toDateString();
                    $transaction->reference = $reference;
                    $transaction->description =
                        'Delivery fee for order ' . $order->order_number;
                    $transaction->notes =
                        'Automatically recorded from order details. Order ID: '
                        . $order->id;
                    $transaction->save();

                    // Remove any duplicate expenses linked to this order.
                    foreach ($transactions->skip(1) as $duplicate) {
                        $duplicate->delete();
                    }
                });

                $this->order->refresh();
                $this->deliveryFee = (string) ((float) $this->order->delivery_fee);

                session()->flash(
                    'success',
                    (float) $this->order->delivery_fee > 0
                        ? 'Delivery fee saved and recorded under Expenses → Delivery.'
                        : 'Delivery fee cleared and its linked expense removed.'
                );
            } catch (\DomainException $e) {
                $this->addError('deliveryFee', $e->getMessage());
            } catch (\Throwable $e) {
                report($e);

                $this->addError(
                    'deliveryFee',
                    'We could not save the delivery fee. No changes were saved. Please try again.'
                );
            }
        }


        public function render()
        {
            $currentStatus = $this->order->status instanceof OrderStatus
                ? $this->order->status->value
                : (string) $this->order->status;

            // Only show statuses allowed from the current workflow stage.
            $currentOrderStatus = OrderStatus::tryFrom($currentStatus);
            $availableStatuses = $currentOrderStatus
                ? collect($currentOrderStatus->allowedTransitions((bool) $this->order->delivery_agent_id))
                : collect();

            $visibleOrders = Order::query()
                ->when(
                    ! auth()->user()->can('orders.view_all'),
                    fn ($query) => $query->where('assigned_user_id', auth()->id())
                );

            // Match the Orders list's newest-first ordering: Previous is the
            // row immediately above this order; Next is the row immediately below.
            $previousOrder = (clone $visibleOrders)
                ->where(function ($query) {
                    $query->where('created_at', '>', $this->order->created_at)
                        ->orWhere(function ($sameTime) {
                            $sameTime->where('created_at', $this->order->created_at)
                                ->where('id', '>', $this->order->id);
                        });
                })
                ->orderBy('created_at')
                ->orderBy('id')
                ->first(['id', 'order_number']);

            $nextOrder = (clone $visibleOrders)
                ->where(function ($query) {
                    $query->where('created_at', '<', $this->order->created_at)
                        ->orWhere(function ($sameTime) {
                            $sameTime->where('created_at', $this->order->created_at)
                                ->where('id', '<', $this->order->id);
                        });
                })
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->first(['id', 'order_number']);

            // Build customer history from both current order statuses and
            // recorded status transitions. This preserves past failed/returned
            // outcomes even when an order is later rescheduled or reprocessed.
            $customerHistory = DB::table('orders')
                ->leftJoin('order_status_histories', 'order_status_histories.order_id', '=', 'orders.id')
                ->where('orders.customer_id', $this->order->customer_id)
                ->selectRaw('COUNT(DISTINCT orders.id) as total_orders')
                ->selectRaw(
                    "COUNT(DISTINCT CASE WHEN orders.status = 'delivered' OR order_status_histories.status = 'delivered' THEN orders.id END) as delivered_orders"
                )
                ->selectRaw(
                    "COUNT(DISTINCT CASE WHEN orders.status IN ('failed_delivery', 'returned') OR order_status_histories.status IN ('failed_delivery', 'returned') THEN orders.id END) as failed_orders"
                )
                ->selectRaw(
                    "COUNT(DISTINCT CASE WHEN orders.status = 'cancelled' OR order_status_histories.status = 'cancelled' THEN orders.id END) as cancelled_orders"
                )
                ->first();

            $customerHistory = [
                'total' => (int) ($customerHistory->total_orders ?? 0),
                'delivered' => (int) ($customerHistory->delivered_orders ?? 0),
                'failed' => (int) ($customerHistory->failed_orders ?? 0),
                'cancelled' => (int) ($customerHistory->cancelled_orders ?? 0),
            ];

            $customerHistory['classification'] = match (true) {
                $customerHistory['failed'] >= 2 || $customerHistory['cancelled'] >= 3 => 'High Risk',
                $customerHistory['failed'] > 0 || $customerHistory['cancelled'] > 0 => 'Caution',
                $customerHistory['total'] <= 1 => 'New Customer',
                $customerHistory['delivered'] > 0 => 'Good Customer',
                default => 'Repeat Customer',
            };

            $customerHistory['badgeClass'] = match ($customerHistory['classification']) {
                'Good Customer' => 'border-green-200 bg-green-50 text-green-800',
                'Caution' => 'border-amber-200 bg-amber-50 text-amber-800',
                'High Risk' => 'border-red-200 bg-red-50 text-red-800',
                'New Customer' => 'border-blue-200 bg-blue-50 text-blue-800',
                default => 'border-gray-200 bg-gray-50 text-gray-700',
            };

            return $this->view([
                'statuses' => $availableStatuses,
                'previousOrder' => $previousOrder,
                'nextOrder' => $nextOrder,
                'customerHistory' => $customerHistory,
            ]);
        }
        public function getAvailableDeliveryAgentsProperty()
        {
            return DeliveryAgent::query()
                ->where('is_active', true)
                ->with('location')
                ->orderBy('name')
                ->get();
        }

        public function getAvailableSalesAssigneesProperty()
        {
            return \App\Models\User::query()
                ->where('is_active', true)
                ->whereHas('roles', function ($query) {
                    $query->where('guard_name', 'web');
                })
                ->get()
                ->filter(
                    fn(\App\Models\User $user) => $user->can('orders.process')
                )
                ->sortBy('name')
                ->values();
        }

        public function assignDeliveryAgent(): void
        {
            $this->authorize('orders.update');

            $this->validate([
                'selectedDeliveryAgentId' => [
                    'required',
                    'integer',
                    'exists:delivery_agents,id',
                ],
            ]);

            try {
                $agent = DeliveryAgent::query()
                    ->where('is_active', true)
                    ->with('location')
                    ->findOrFail($this->selectedDeliveryAgentId);

                app(OrderAssignmentService::class)->assign(
                    order: $this->order,
                    deliveryAgent: $agent,
                    userId: auth()->id(),
                );

                $this->order->refresh();

                $this->order->load([
                    'customer',
                    'offer',
                    'items.product',
                    'statusHistory.user',
                    'inventoryAllocations.product',
                    'inventoryAllocations.location',
                    'deliveryAgent.location',
                    'assignedBy',
                ]);

                $this->status = $this->order->status instanceof OrderStatus
                    ? $this->order->status->value
                    : $this->order->status;

                $this->selectedDeliveryAgentId = null;
                $this->showAssignmentModal = false;

                session()->flash(
                    'success',
                    'Order assigned to delivery agent successfully.'
                );
            } catch (\Throwable $e) {

                report($e);

                $this->addError(
                    'selectedDeliveryAgentId',
                    $e->getMessage()
                );
            }
        }
    };
?>

@php
$statusClasses = match ($order->status) {
'new' => 'bg-primary-light text-primary-dark',
'pending_confirmation' => 'bg-amber-50 text-amber-700',
'not_picking_calls' => 'bg-amber-50 text-amber-700',
'switched_off' => 'bg-orange-50 text-orange-700',
'rescheduled' => 'bg-purple-50 text-purple-700',
'confirmed' => 'bg-secondary-light text-secondary-dark',
'processing' => 'bg-blue-50 text-blue-700',
'assigned' => 'bg-violet-50 text-violet-700',
'out_for_delivery' => 'bg-indigo-50 text-indigo-700',
'delivered_not_remitted' => 'bg-amber-50 text-amber-700',
'delivered' => 'bg-green-50 text-green-700',
'failed_delivery' => 'bg-red-50 text-red-700',
'returned' => 'bg-orange-50 text-orange-700',
'cancelled' => 'bg-gray-100 text-gray-600',
default => 'bg-gray-100 text-gray-600',
};
@endphp

<div class="space-y-3">

    {{-- Header --}}
    <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">

        <div>
            <div class="flex items-center gap-2 text-sm text-muted">
                <a
                    href="{{ route('orders.index') }}"
                    class="transition hover:text-accent">
                    Orders
                </a>

                <span>/</span>

                <span class="text-accent">
                    {{ $order->order_number }}
                </span>
            </div>

            <div class="mt-2 flex flex-wrap items-center gap-2">

                <h1 class="text-xl font-bold tracking-tight text-accent">
                    {{ $order->order_number }}
                </h1>

                <span class="inline-flex rounded-full px-3 py-1 text-xs font-bold {{ $statusClasses }}">
                    {{ $order->statusLabel() }}
                </span>

            </div>

            <p class="mt-1 text-sm text-muted">
                Created {{ $order->created_at->format('d M Y, h:i A') }}
            </p>
            <button
                id="copy-whatsapp-order-button"
                type="button"
                wire:click="copyWhatsAppMessage"
                class="inline-flex items-center gap-2 rounded-lg bg-secondary px-3 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-secondary-dark focus:outline-none focus:ring-2 focus:ring-secondary/30">
                <svg
                    class="h-4 w-4"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24">
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-4 12h6a2 2 0 002-2v-6a2 2 0 00-2-2h-6a2 2 0 00-2 2v6a2 2 0 002 2z" />
                </svg>

                Copy for WhatsApp
            </button>

        </div>


        <div class="flex flex-wrap items-center gap-2 lg:justify-end">
            @php
            $status = $order->status instanceof \App\Enums\OrderStatus
            ? $order->status->value
            : $order->status;
            @endphp

            @if (
            auth()->user()->can('orders.update') &&
            in_array($status, [
            'new',
            'pending_confirmation',
            'not_picking_calls',
            'switched_off',
            'rescheduled',
            'confirmed',
            'processing',
            'assigned',
            'out_for_delivery',
            'delivered_not_remitted',
            ], true)
            )
            <a href="{{ route('orders.edit', $order) }}"
                wire:navigate
                class="inline-flex items-center justify-center rounded-lg border border-border bg-white px-3 py-2 text-sm font-semibold text-accent transition hover:bg-surface">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M16.862 4.487l2.651 2.651M8 16l8.5-8.5a2.121 2.121 0 013 3L11 19H8v-3z" />
                </svg>
                Edit Order
            </a>
            @endif

            <div class="flex flex-wrap items-center gap-2">
                @if ($previousOrder)
                    <a href="{{ route('orders.show', $previousOrder) }}" wire:navigate
                        class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-border bg-white px-3 py-2 text-sm font-semibold text-accent transition hover:bg-surface"
                        title="Previous order: {{ $previousOrder->order_number }}">
                        <span aria-hidden="true">←</span> Previous
                    </a>
                @else
                    <span class="inline-flex cursor-not-allowed items-center gap-1.5 rounded-lg border border-border bg-slate-50 px-3 py-2 text-sm text-muted-light" aria-disabled="true">← Previous</span>
                @endif
                @if ($nextOrder)
                    <a href="{{ route('orders.show', $nextOrder) }}" wire:navigate
                        class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-border bg-white px-3 py-2 text-sm font-semibold text-accent transition hover:bg-surface"
                        title="Next order: {{ $nextOrder->order_number }}">
                        Next <span aria-hidden="true">→</span>
                    </a>
                @else
                    <span class="inline-flex cursor-not-allowed items-center gap-1.5 rounded-lg border border-border bg-slate-50 px-3 py-2 text-sm text-muted-light" aria-disabled="true">Next →</span>
                @endif
            </div>
            <a
                href="{{ route('orders.index') }}"
                class="inline-flex items-center justify-center rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-semibold text-accent transition hover:bg-surface">
                ← Back to Orders
            </a>

        </div>

    </div>

    {{-- Flash --}}
    @if (session('success'))
    <div class="rounded-xl border border-secondary/20 bg-secondary-light px-4 py-3 text-sm font-medium text-secondary-dark">
        {{ session('success') }}
    </div>
    @endif

    @if (session('error'))
    <div class="rounded-xl border border-danger/20 bg-red-50 px-4 py-3 text-sm font-medium text-danger">
        {{ session('error') }}
    </div>
    @endif

            {{-- Customer --}}
            <div class="rounded-xl border border-border bg-white shadow-sm">

                <div class="border-b border-border px-4 py-3">
                    <h2 class="font-bold text-accent">
                        Customer Information
                    </h2>
                </div>

                <div class="grid gap-3 p-4 sm:grid-cols-3">

                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                            Name
                        </p>

                        <p class="mt-1 font-semibold text-accent">
                            {{ $order->customer->name }}
                        </p>
                    </div>

                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                            Phone
                        </p>

                        <a
                            href="tel:{{ $order->customer->phone }}"
                            class="mt-1 block font-semibold text-primary-dark">
                            {{ $order->customer->phone }}
                        </a>
                    </div>

                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                            WhatsApp
                        </p>

                        @if ($order->whatsapp_number)
                        @php
                        $whatsappPhone = preg_replace('/\D/', '', $order->whatsapp_number);

                        if (str_starts_with($whatsappPhone, '0')) {
                        $whatsappPhone = '234' . substr($whatsappPhone, 1);
                        }
                        @endphp

                        <a
                            href="https://wa.me/{{ $whatsappPhone }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="mt-1 inline-flex items-center gap-2 font-semibold text-green-700 hover:underline">
                            {{ $order->whatsapp_number }}
                            <span class="text-xs">↗</span>
                        </a>
                        @else
                        <p class="mt-1 font-semibold text-muted">—</p>
                        @endif
                    </div>

                    @if ($order->customer->email)
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                            Email
                        </p>

                        <p class="mt-1 font-medium text-accent">
                            {{ $order->customer->email }}
                        </p>
                    </div>
                    @endif

                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                            State
                        </p>

                        <p class="mt-1 font-semibold text-accent">
                            {{ $order->customer->state }}
                        </p>
                    </div>

                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                            City
                        </p>

                        <p class="mt-1 font-semibold text-accent">
                            {{ $order->customer->city }}
                        </p>
                    </div>

                    <div class="sm:col-span-2">
                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                            Delivery Address
                        </p>

                        <p class="mt-1 leading-6 text-accent">
                            {{ $order->customer->address }}
                        </p>
                    </div>

                    @if ($order->customer->landmark)
                    <div class="sm:col-span-2">
                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                            Landmark
                        </p>

                        <p class="mt-1 text-accent">
                            {{ $order->customer->landmark }}
                        </p>
                    </div>
                    @endif
                    @if ($order->notes)
                    <div class="sm:col-span-2">
                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                            Notes
                        </p>

                        <div class="mt-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3">
                            <p class="whitespace-pre-line text-sm leading-6 text-amber-900">
                                {{ $order->notes }}
                            </p>
                        </div>
                    </div>
                    @endif

                    @if ($order->other_notes)
                    <div class="sm:col-span-2">
                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                            Other Notes
                        </p>

                        <div class="mt-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3">
                            <p class="whitespace-pre-line text-sm leading-6 text-amber-900">
                                {{ $order->other_notes }}
                            </p>
                        </div>
                    </div>
                    @endif

                </div>



            </div>

            {{-- Manual customer review --}}
            <div class="rounded-xl border border-border bg-white p-4 shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <h2 class="font-bold text-accent">Manual Customer Review</h2>
                        <p class="mt-0.5 text-xs text-muted">Management override, independent of automatic delivery history.</p>
                    </div>
                    @if ($order->customer->review_status === 'do_not_accept')
                        <span class="rounded-full border border-red-200 bg-red-50 px-3 py-1 text-xs font-bold text-red-800">Do Not Accept Orders</span>
                    @elseif ($order->customer->review_status === 'watchlist')
                        <span class="rounded-full border border-amber-200 bg-amber-50 px-3 py-1 text-xs font-bold text-amber-800">Watchlist</span>
                    @else
                        <span class="rounded-full border border-gray-200 bg-gray-50 px-3 py-1 text-xs font-semibold text-gray-700">No Manual Flag</span>
                    @endif
                </div>

                @if (auth()->user()->can('customers.update'))
                    <form wire:submit="saveCustomerReview" class="mt-3 space-y-3">
                        <div class="grid gap-3 sm:grid-cols-[220px_minmax(0,1fr)]">
                            <div>
                                <label for="customer-review-status" class="mb-1 block text-xs font-semibold text-muted">Review Status</label>
                                <select id="customer-review-status" wire:model="reviewStatus"
                                    class="w-full rounded-lg border border-border bg-white px-3 py-2 text-sm text-accent focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary">
                                    <option value="none">No manual flag</option>
                                    <option value="watchlist">Watchlist</option>
                                    <option value="do_not_accept">Do Not Accept Orders</option>
                                </select>
                                @error('reviewStatus') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="customer-review-note" class="mb-1 block text-xs font-semibold text-muted">Internal Review Note</label>
                                <textarea id="customer-review-note" wire:model="reviewNote" rows="2" maxlength="2000"
                                    placeholder="Record why this customer was flagged or any instructions for the team..."
                                    class="w-full rounded-lg border border-border bg-white px-3 py-2 text-sm text-accent placeholder:text-muted focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"></textarea>
                                @error('reviewNote') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            @if ($order->customer->reviewUpdatedBy)
                                <p class="text-xs text-muted">Last updated by {{ $order->customer->reviewUpdatedBy->name }}
                                    @if ($order->customer->review_updated_at) · {{ $order->customer->review_updated_at->format('M j, Y g:i A') }} @endif
                                </p>
                            @else
                                <span></span>
                            @endif
                            <button type="submit" wire:loading.attr="disabled" wire:target="saveCustomerReview"
                                class="inline-flex items-center rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-primary-dark disabled:opacity-60">
                                <span wire:loading.remove wire:target="saveCustomerReview">Save Review</span>
                                <span wire:loading wire:target="saveCustomerReview">Saving...</span>
                            </button>
                        </div>
                    </form>
                @else
                    @if ($order->customer->review_note)
                        <p class="mt-3 whitespace-pre-line rounded-lg bg-surface px-3 py-2 text-sm text-accent">{{ $order->customer->review_note }}</p>
                    @endif
                    @if ($order->customer->reviewUpdatedBy)
                        <p class="mt-2 text-xs text-muted">Last updated by {{ $order->customer->reviewUpdatedBy->name }}</p>
                    @endif
                @endif
            </div>

            {{-- Customer delivery history --}}
            <div class="rounded-xl border border-border bg-white p-4 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="font-bold text-accent">Customer Delivery History</h2>
                        <p class="mt-0.5 text-xs text-muted">Based on all recorded orders for this customer.</p>
                    </div>
                    <span class="inline-flex items-center rounded-full border px-3 py-1 text-xs font-bold {{ $customerHistory['badgeClass'] }}">
                        {{ $customerHistory['classification'] }}
                    </span>
                </div>

                <div class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4">
                    <div class="rounded-lg bg-surface px-3 py-2">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-muted">Total Orders</p>
                        <p class="mt-1 text-xl font-bold text-accent">{{ number_format($customerHistory['total']) }}</p>
                    </div>
                    <div class="rounded-lg bg-green-50 px-3 py-2">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-green-700">Delivered</p>
                        <p class="mt-1 text-xl font-bold text-green-800">{{ number_format($customerHistory['delivered']) }}</p>
                    </div>
                    <div class="rounded-lg bg-red-50 px-3 py-2">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-red-700">Failed / Returned</p>
                        <p class="mt-1 text-xl font-bold text-red-800">{{ number_format($customerHistory['failed']) }}</p>
                    </div>
                    <div class="rounded-lg bg-amber-50 px-3 py-2">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-amber-700">Cancelled</p>
                        <p class="mt-1 text-xl font-bold text-amber-800">{{ number_format($customerHistory['cancelled']) }}</p>
                    </div>
                </div>

                @if ($customerHistory['classification'] === 'High Risk')
                    <p class="mt-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs font-medium text-red-800">
                        Review this customer's previous delivery outcomes carefully before confirming another order.
                    </p>
                @elseif ($customerHistory['classification'] === 'Caution')
                    <p class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800">
                        This customer has a previous failed delivery, return, or cancellation. Review the history before confirmation.
                    </p>
                @elseif ($customerHistory['classification'] === 'New Customer')
                    <p class="mt-3 text-xs text-muted">This is the first recorded order for this customer.</p>
                @endif
            </div>

    <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_320px]">

        {{-- Main --}}
        <div class="space-y-3">

            {{-- Order summary --}}
            <div class="rounded-xl border border-border bg-white shadow-sm">

                <div class="border-b border-border px-4 py-3">
                    <h2 class="font-bold text-accent">
                        Order Summary
                    </h2>
                </div>

                <div class="grid gap-3 p-3 sm:grid-cols-3">

                    <div class="rounded-lg bg-surface p-3">
                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                            Offer
                        </p>

                        <p class="mt-2 font-bold text-accent">
                            {{ $order->offer_name }}
                        </p>
                    </div>

                    <div class="rounded-lg bg-surface p-3">
                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                            Payment
                        </p>

                        <p class="mt-2 font-bold text-accent">
                            Pay on Delivery
                        </p>

                        <p class="mt-1 text-xs text-muted">
                            {{ ucfirst($order->payment_status) }}
                        </p>
                    </div>

                    <div class="rounded-lg bg-primary-light p-3">
                        <p class="text-xs font-semibold uppercase tracking-wide text-primary-dark">
                            Order Total
                        </p>

                        <p class="mt-2 text-xl font-bold text-primary-dark">
                            ₦{{ number_format((float) $order->total_amount, 2) }}
                        </p>
                    </div>

                </div>

            </div>

            {{-- Items --}}
            <div class="overflow-hidden rounded-xl border border-border bg-white shadow-sm">

                <div class="border-b border-border px-4 py-3">
                    <h2 class="font-bold text-accent">
                        Order Items
                    </h2>
                </div>

                <div class="divide-y divide-border">

                    @foreach ($order->items as $item)

                    <div class="flex items-center gap-3 px-4 py-3">

                        <div class="flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-surface">

                            @if ($item->product?->image)
                            <img
                                src="{{ Storage::url($item->product->image) }}"
                                alt="{{ $item->product_name }}"
                                class="h-full w-full object-cover">
                            @else
                            <svg
                                class="h-6 w-6 text-muted-light"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.7">
                                <path d="M20 7H4" />
                                <path d="M6 7V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v2" />
                                <path d="M5 7h14l-1 13H6L5 7Z" />
                            </svg>
                            @endif

                        </div>

                        <div class="min-w-0 flex-1">

                            <div class="flex flex-wrap items-center gap-2">

                                <p class="font-semibold text-accent">
                                    {{ $item->product_name }}
                                </p>

                                @if ($item->isGift())
                                <span class="rounded-full bg-secondary-light px-2 py-0.5 text-[11px] font-bold text-secondary-dark">
                                    FREE GIFT
                                </span>
                                @else
                                <span class="rounded-full bg-primary-light px-2 py-0.5 text-[11px] font-bold text-primary-dark">
                                    PAID
                                </span>
                                @endif

                            </div>

                            <p class="mt-1 text-xs text-muted">
                                SKU: {{ $item->sku ?: '—' }}
                                · Qty: {{ $item->quantity }}
                            </p>

                        </div>

                        <div class="text-right">

                            @if ($item->isGift())
                            <p class="font-bold text-secondary-dark">
                                FREE
                            </p>
                            @else
                            <p class="font-bold text-accent">
                                ₦{{ number_format((float) $item->total_price, 2) }}
                            </p>
                            @endif

                        </div>

                    </div>

                    @endforeach

                </div>

                <div class="border-t border-border bg-surface px-4 py-3">

                    <div class="flex items-center justify-between">
                        <span class="text-sm text-muted">
                            Order Total
                        </span>

                        <span class="text-lg font-bold text-accent">
                            ₦{{ number_format((float) $order->total_amount, 2) }}
                        </span>
                    </div>

                </div>

            </div>

            {{-- Sales Assignment --}}
            <div class="rounded-xl border border-border bg-white shadow-sm">

                <div class="border-b border-border px-4 py-3">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">

                        <div>
                            <h2 class="font-bold text-accent">
                                Sales Assignment
                            </h2>

                            <p class="mt-1 text-sm text-muted">
                                Assign this order to the staff member responsible for processing it.
                            </p>
                        </div>

                        @if ($order->assignedTo)
                        <span class="inline-flex w-fit rounded-full bg-secondary-light px-3 py-1 text-xs font-bold text-secondary-dark">
                            Assigned
                        </span>
                        @else
                        <span class="inline-flex w-fit rounded-full bg-amber-50 px-3 py-1 text-xs font-bold text-amber-700">
                            Unassigned
                        </span>
                        @endif

                    </div>
                </div>

                <div class="p-4">

                    @if ($order->assignedTo)

                    <div class="grid gap-4 sm:grid-cols-3">

                        {{-- Assigned User --}}
                        <div class="rounded-lg bg-surface p-3">
                            <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                                Assigned To
                            </p>

                            <p class="mt-2 font-bold text-accent">
                                {{ $order->assignedTo->name }}
                            </p>

                            @if ($order->assignedTo->email)
                            <p class="mt-1 text-xs text-muted">
                                {{ $order->assignedTo->email }}
                            </p>
                            @endif
                        </div>

                        {{-- Assigned At --}}
                        <div class="rounded-lg bg-surface p-3">
                            <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                                Assigned At
                            </p>

                            <p class="mt-2 font-semibold text-accent">
                                {{ $order->sales_assigned_at?->format('d M Y, h:i A') ?: '—' }}
                            </p>
                        </div>

                        {{-- Assigned By --}}
                        <div class="rounded-lg bg-surface p-3">
                            <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                                Assigned By
                            </p>

                            <p class="mt-2 font-semibold text-accent">
                                {{ $order->salesAssignedBy?->name ?: 'Automatic Assignment' }}
                            </p>
                        </div>

                    </div>

                    @can('orders.assign')
                    <div class="mt-4 flex justify-end">
                        <button
                            type="button"
                            wire:click="openSalesAssignmentModal"
                            class="inline-flex items-center gap-2 rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-semibold text-accent transition hover:bg-surface focus:outline-none focus:ring-2 focus:ring-primary/20">

                            <svg
                                class="h-4 w-4"
                                fill="none"
                                stroke="currentColor"
                                viewBox="0 0 24 24">
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    stroke-width="2"
                                    d="M8 7h12M8 7l4-4m-4 4l4 4M16 17H4m12 0l-4-4m4 4l-4 4" />
                            </svg>

                            Reassign
                        </button>
                    </div>
                    @endcan

                    @else

                    <div class="flex flex-col gap-4 rounded-xl border border-amber-200 bg-amber-50 p-4 sm:flex-row sm:items-center sm:justify-between">

                        <div>
                            <p class="font-semibold text-amber-800">
                                No sales staff assigned
                            </p>

                            <p class="mt-1 text-sm text-amber-700">
                                This order is currently waiting to be assigned to a staff member.
                            </p>
                        </div>

                        @can('orders.assign')
                        <button
                            type="button"
                            wire:click="openSalesAssignmentModal"
                            class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-bold text-white transition hover:bg-primary-dark focus:outline-none focus:ring-2 focus:ring-primary/20">

                            <svg
                                class="h-4 w-4"
                                fill="none"
                                stroke="currentColor"
                                viewBox="0 0 24 24">
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    stroke-width="2"
                                    d="M12 4v16m8-8H4" />
                            </svg>

                            Assign Sales Staff
                        </button>
                        @endcan

                    </div>

                    @endif

                </div>

            </div>

            {{-- Delivery Assignment --}}
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <div class="flex items-center justify-between gap-4">
                    <div>
                        <h2 class="text-lg font-semibold text-[#1F2A2A]">
                            Delivery Assignment
                        </h2>

                        <p class="mt-1 text-sm text-gray-500">
                            Assign this order to a delivery agent and hand over the prepared stock.
                        </p>
                    </div>

                    @if ($order->deliveryAgent)
                    <span class="rounded-full bg-[#0E7C7B]/10 px-3 py-1 text-xs font-semibold text-[#0E7C7B]">
                        Assigned
                    </span>
                    @endif
                </div>

                @if ($order->deliveryAgent)
                <div class="mt-3 grid gap-3 sm:grid-cols-3">

                    <div class="rounded-lg bg-gray-50 p-3">
                        <p class="text-xs font-medium uppercase tracking-wide text-gray-500">
                            Delivery Agent
                        </p>

                        <p class="mt-1 font-semibold text-[#1F2A2A]">
                            {{ $order->deliveryAgent->name }}
                        </p>
                    </div>

                    <div class="rounded-lg bg-gray-50 p-3">
                        <p class="text-xs font-medium uppercase tracking-wide text-gray-500">
                            Phone
                        </p>

                        <p class="mt-1 font-semibold text-[#1F2A2A]">
                            {{ $order->deliveryAgent->phone }}
                        </p>
                    </div>

                    <div class="rounded-xl bg-gray-50 p-4">
                        <p class="text-xs font-medium uppercase tracking-wide text-gray-500">
                            Assigned At
                        </p>

                        <p class="mt-1 font-semibold text-[#1F2A2A]">
                            {{ $order->assigned_at?->format('d M Y, h:i A') }}
                        </p>
                    </div>

                </div>

                @if ($order->deliveryAgent->location)
                <div class="mt-3 rounded-lg border border-[#0E7C7B]/20 bg-[#0E7C7B]/5 p-3">
                    <p class="text-xs font-medium uppercase tracking-wide text-[#0E7C7B]">
                        Agent Inventory Location
                    </p>

                    <p class="mt-1 font-semibold text-[#1F2A2A]">
                        {{ $order->deliveryAgent->location->name }}
                    </p>

                    <p class="mt-1 text-sm text-gray-600">
                        {{ $order->deliveryAgent->location->city }},
                        {{ $order->deliveryAgent->location->state }}
                    </p>
                </div>
                <div class="mt-3">
                    <button
                        type="button"
                        wire:click="openReassignmentModal"
                        class="inline-flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm font-semibold text-accent hover:bg-gray-50">
                        <svg
                            class="h-4 w-4"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="2"
                                d="M8 7h12M8 7l4-4m-4 4l4 4M16 17H4m12 0l-4-4m4 4l-4 4" />
                        </svg>

                        Reassign Agent
                    </button>
                </div>
                @endif

                @elseif ($status === \App\Enums\OrderStatus::PROCESSING->value)

                <div class="mt-5">
                    <button
                        type="button"
                        wire:click="$set('showAssignmentModal', true)"
                        class="inline-flex items-center rounded-xl bg-[#FF7A3D] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#e9682f]">
                        Assign Delivery Agent
                    </button>
                </div>

                @else

                <div class="mt-3 rounded-lg bg-gray-50 p-3 text-sm text-gray-600">
                    Order must reach
                    <span class="font-semibold text-[#1F2A2A]">PROCESSING</span>
                    before it can be assigned to a delivery agent.
                </div>

                @endif
            </div>

            {{-- Attribution --}}
            <div class="rounded-xl border border-border bg-white shadow-sm">

                <div class="border-b border-border px-4 py-3">
                    <h2 class="font-bold text-accent">
                        Marketing Attribution
                    </h2>
                </div>

                <div class="grid gap-3 p-4 sm:grid-cols-3 lg:grid-cols-3">

                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                            Source
                        </p>

                        <p class="mt-1 font-semibold text-accent">
                            {{ $order->source ?: 'Direct' }}
                        </p>
                    </div>

                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                            UTM Source
                        </p>

                        <p class="mt-1 text-sm text-accent">
                            {{ $order->utm_source ?: '—' }}
                        </p>
                    </div>

                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                            UTM Medium
                        </p>

                        <p class="mt-1 text-sm text-accent">
                            {{ $order->utm_medium ?: '—' }}
                        </p>
                    </div>

                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                            Campaign
                        </p>

                        <p class="mt-1 text-sm text-accent">
                            {{ $order->utm_campaign ?: '—' }}
                        </p>
                    </div>

                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                            Content
                        </p>

                        <p class="mt-1 text-sm text-accent">
                            {{ $order->utm_content ?: '—' }}
                        </p>
                    </div>

                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                            FBCLID
                        </p>

                        <p class="mt-1 break-all text-sm text-accent">
                            {{ $order->fbclid ?: '—' }}
                        </p>
                    </div>

                </div>

            </div>

        </div>

        {{-- Sidebar --}}
        <div class="space-y-3">

            {{-- Status control --}}
            <div class="rounded-xl border border-border bg-white shadow-sm">

                <div class="border-b border-border px-4 py-3">
                    <h2 class="font-bold text-accent">
                        Update Order
                    </h2>
                </div>

                <div class="space-y-3 p-4">

                    <div>
                        <label class="mb-1.5 block text-sm font-semibold text-accent">
                            Order Status
                        </label>

                        @if (count($statuses) > 0)

                        <select
                            wire:model="status"
                            class="h-11 w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/10">
                            <option value="{{ $order->status }}">
                                {{ $order->statusLabel() }}
                            </option>

                            @foreach ($statuses as $status)
                            <option value="{{ $status->value }}">
                                {{ $status->label() }}
                            </option>
                            @endforeach
                        </select>

                        @else

                        <div class="rounded-xl border border-border bg-surface px-4 py-3 text-sm text-muted">
                            This order has reached a final status.
                        </div>

                        @endif

                        @error('status')
                        <p class="mt-1.5 text-sm font-medium text-danger">
                            {{ $message }}
                        </p>
                        @enderror
                    </div>

                    <div>
                        <label class="mb-1.5 block text-sm font-semibold text-accent">
                            Note
                        </label>

                        <textarea
                            wire:model="statusNote"
                            rows="3"
                            placeholder="Optional status note..."
                            class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent outline-none transition placeholder:text-muted-light focus:border-primary focus:ring-2 focus:ring-primary/10"></textarea>
                    </div>

                    @if (count($statuses) > 0)

                    <button
                        type="button"
                        wire:click="updateStatus"
                        wire:loading.attr="disabled"
                        class="w-full rounded-xl bg-primary px-4 py-3 text-sm font-bold text-white transition hover:bg-primary-dark disabled:opacity-60">
                        <span wire:loading.remove>
                            Update Status
                        </span>

                        <span wire:loading>
                            Updating...
                        </span>
                    </button>

                    @endif

                    @if (!in_array($order->status, [
                    OrderStatus::DELIVERED->value,
                    OrderStatus::CANCELLED->value,
                    OrderStatus::RETURNED->value,
                    ], true))
                    <button
                        type="button"
                        wire:click="cancelOrder"
                        wire:confirm="Are you sure you want to cancel this order?"
                        class="w-full rounded-xl border border-red-200 bg-white px-4 py-3 text-sm font-bold text-danger transition hover:bg-red-50">
                        Cancel Order
                    </button>
                    @endif

                </div>

            </div>

            {{-- Timeline --}}
            <div class="rounded-xl border border-border bg-white shadow-sm">

                <div class="border-b border-border px-4 py-3">
                    <h2 class="font-bold text-accent">
                        Order Timeline
                    </h2>
                </div>

                <div class="p-4">

                    <div class="space-y-0">

                        @foreach ($order->statusHistory->sortByDesc('created_at') as $history)

                        <div class="relative flex gap-3 pb-4 last:pb-0">

                            @if (! $loop->last)
                            <div class="absolute left-[7px] top-4 h-full w-px bg-border"></div>
                            @endif

                            <div class="relative z-10 mt-1 h-4 w-4 shrink-0 rounded-full border-2 border-primary bg-white"></div>

                            <div class="min-w-0 flex-1">

                                <p class="font-semibold text-accent">
                                    {{ $history->statusLabel() }}
                                </p>

                                <p class="mt-1 text-xs leading-5 text-muted">
                                    {{ $history->note ?: 'Status updated.' }}
                                </p>

                                <p class="mt-1 text-[11px] text-muted-light">
                                    {{ $history->created_at->format('d M Y, h:i A') }}

                                    @if ($history->user)
                                    · {{ $history->user->name }}
                                    @endif
                                </p>

                            </div>

                        </div>

                        @endforeach

                    </div>

                </div>

            </div>

            {{-- Order metadata --}}
            <div class="rounded-xl border border-border bg-white shadow-sm">

                <div class="border-b border-border px-4 py-3">
                    <h2 class="font-bold text-accent">
                        Order Details
                    </h2>
                </div>

                <div class="divide-y divide-border">

                    <div class="flex items-center justify-between px-4 py-2.5">
                        <span class="text-sm text-muted">Order ID</span>
                        <span class="text-sm font-semibold text-accent">
                            #{{ $order->id }}
                        </span>
                    </div>

                    <div class="flex items-center justify-between px-4 py-2.5">
                        <span class="text-sm text-muted">Payment</span>
                        <span class="text-sm font-semibold text-accent">
                            Pay on Delivery
                        </span>
                    </div>

                    <div class="px-4 py-3">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-sm text-muted">Delivery Fee</span>
                            <span class="text-sm font-semibold text-accent">
                                ₦{{ number_format((float) $order->delivery_fee, 2) }}
                            </span>
                        </div>

                        @if ($status === OrderStatus::DELIVERED->value && auth()->user()->can('orders.update') && auth()->user()->can('finance.create'))
                        <form wire:submit="saveDeliveryFee" class="mt-4 space-y-3">
                            <div>
                                <label for="deliveryFee" class="mb-1.5 block text-xs font-semibold text-accent">
                                    Add or update delivery expense
                                </label>
                                <div class="relative">
                                    <span class="absolute left-3 top-1/2 -translate-y-1/2 text-sm font-semibold text-muted">₦</span>
                                    <input
                                        id="deliveryFee"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        wire:model="deliveryFee"
                                        class="w-full rounded-xl border border-border bg-white py-2.5 pl-8 pr-3 text-sm text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary/10"
                                        placeholder="0.00">
                                </div>
                                @error('deliveryFee')
                                <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                                @enderror
                                <p class="mt-1.5 text-xs text-muted">
                                    Saving creates or updates one expense in the Delivery category. Enter 0 to remove it.
                                </p>
                            </div>
                            <button
                                type="submit"
                                wire:loading.attr="disabled"
                                wire:target="saveDeliveryFee"
                                class="w-full rounded-xl bg-primary px-4 py-2.5 text-sm font-bold text-white transition hover:bg-primary-dark disabled:opacity-60">
                                <span wire:loading.remove wire:target="saveDeliveryFee">Save Delivery Fee</span>
                                <span wire:loading wire:target="saveDeliveryFee">Saving...</span>
                            </button>
                        </form>
                        @endif
                    </div>

                    <div class="flex items-center justify-between px-4 py-2.5">
                        <span class="text-sm text-muted">Created</span>
                        <span class="text-sm font-semibold text-accent">
                            {{ $order->created_at->format('d M Y') }}
                        </span>
                    </div>

                </div>

            </div>

        </div>

    </div>

    {{-- Inventory --}}
    <div class="rounded-xl border border-border bg-white">

        <div class="border-b border-border px-4 py-3">
            <h2 class="font-semibold text-accent">
                Inventory Allocation
            </h2>

            <p class="mt-1 text-sm text-muted">
                Stock reserved for this order and its source locations.
            </p>
        </div>

        <div class="overflow-x-auto">

            <table class="min-w-full">

                <thead class="bg-surface text-left">
                    <tr>
                        <th class="px-4 py-2.5 text-xs font-semibold uppercase tracking-wider text-muted">
                            Product
                        </th>

                        <th class="px-4 py-2.5 text-xs font-semibold uppercase tracking-wider text-muted">
                            Location
                        </th>

                        <th class="px-4 py-2.5 text-xs font-semibold uppercase tracking-wider text-muted">
                            Allocated
                        </th>

                        <th class="px-4 py-2.5 text-xs font-semibold uppercase tracking-wider text-muted">
                            Reserved
                        </th>

                        <th class="px-4 py-2.5 text-xs font-semibold uppercase tracking-wider text-muted">
                            Consumed
                        </th>

                        <th class="px-4 py-2.5 text-xs font-semibold uppercase tracking-wider text-muted">
                            Released
                        </th>

                        <th class="px-4 py-2.5 text-xs font-semibold uppercase tracking-wider text-muted">
                            Returned
                        </th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-100">

                    @forelse ($order->inventoryAllocations as $allocation)

                    <tr>

                        <td class="px-4 py-3">
                            <div class="font-medium text-accent">
                                {{ $allocation->product->name }}
                            </div>

                            <div class="mt-1 text-xs text-muted">
                                {{ $allocation->product->sku }}
                            </div>
                        </td>

                        <td class="px-4 py-3 text-sm text-accent">
                            {{ $allocation->location->name }}
                        </td>

                        <td class="px-4 py-3 text-sm font-semibold text-accent">
                            {{ number_format($allocation->quantity) }}
                        </td>

                        <td class="px-4 py-3 text-sm text-blue-700">
                            {{ number_format($allocation->reserved_quantity) }}
                        </td>

                        <td class="px-4 py-3 text-sm text-green-700">
                            {{ number_format($allocation->consumed_quantity) }}
                        </td>

                        <td class="px-4 py-3 text-sm text-orange-700">
                            {{ number_format($allocation->released_quantity) }}
                        </td>

                        <td class="px-4 py-3 text-sm text-purple-700">
                            {{ number_format($allocation->returned_quantity) }}
                        </td>

                    </tr>

                    @empty

                    <tr>
                        <td
                            colspan="7"
                            class="px-5 py-8 text-center text-sm text-muted">
                            No inventory has been allocated to this order yet.
                        </td>
                    </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

    </div>
    @if ($showAssignmentModal)
    <div
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
        wire:keydown.escape="$set('showAssignmentModal', false)">
        <div
            class="w-full max-w-lg rounded-xl bg-white shadow-2xl"
            @click.stop>
            <div class="border-b border-gray-100 px-6 py-5">
                <h3 class="text-lg font-semibold text-[#1F2A2A]">
                    Assign Delivery Agent
                </h3>

                <p class="mt-1 text-sm text-gray-500">
                    The prepared stock for this order will be handed over to the selected agent.
                </p>
            </div>

            <div class="space-y-5 px-6 py-6">

                <div>
                    <label class="mb-2 block text-sm font-medium text-[#1F2A2A]">
                        Delivery Agent
                    </label>

                    <select
                        wire:model="selectedDeliveryAgentId"
                        class="w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-sm text-gray-900 outline-none focus:border-[#FF7A3D] focus:ring-2 focus:ring-[#FF7A3D]/20">
                        <option value="">
                            Select delivery agent
                        </option>

                        @foreach ($this->availableDeliveryAgents as $agent)
                        <option value="{{ $agent->id }}">
                            {{ $agent->name }}
                            @if ($agent->phone)
                            — {{ $agent->phone }}
                            @endif
                        </option>
                        @endforeach
                    </select>

                    @error('selectedDeliveryAgentId')
                    <p class="mt-1 text-sm text-red-600">
                        {{ $message }}
                    </p>
                    @enderror
                </div>

                <div class="rounded-xl bg-[#0E7C7B]/5 p-4 text-sm text-gray-700">
                    <p class="font-semibold text-[#1F2A2A]">
                        Stock handoff
                    </p>

                    <p class="mt-1">
                        The order's prepared inventory will be recorded at the
                        delivery agent's inventory location and reserved against
                        this order.
                    </p>
                </div>

            </div>

            <div class="flex justify-end gap-3 border-t border-gray-100 px-6 py-5">

                <button
                    type="button"
                    wire:click="$set('showAssignmentModal', false)"
                    class="rounded-xl border border-gray-300 px-4 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                    Cancel
                </button>

                <button
                    type="button"
                    wire:click="assignDeliveryAgent"
                    wire:loading.attr="disabled"
                    class="rounded-xl bg-[#FF7A3D] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#e9682f] disabled:opacity-50">
                    <span wire:loading.remove wire:target="assignDeliveryAgent">
                        Assign Agent
                    </span>

                    <span wire:loading wire:target="assignDeliveryAgent">
                        Assigning...
                    </span>
                </button>

            </div>
        </div>
    </div>
    @endif
    {{-- Reassign Delivery Agent Modal --}}
    @if ($showReassignmentModal)

    <div
        class="fixed inset-0 z-50 flex items-center justify-center px-4"
        wire:keydown.escape="closeReassignmentModal">

        {{-- Backdrop --}}
        <div
            class="absolute inset-0 bg-black/40"
            wire:click="closeReassignmentModal"></div>

        {{-- Modal --}}
        <div
            class="relative w-full max-w-lg rounded-xl bg-white shadow-2xl"
            wire:click.stop>

            {{-- Header --}}
            <div class="border-b border-gray-200 px-6 py-5">

                <div class="flex items-start justify-between gap-4">

                    <div>
                        <h2 class="text-lg font-bold text-accent">
                            Reassign Delivery Agent
                        </h2>

                        <p class="mt-1 text-sm text-muted">
                            Move this order and its allocated inventory to another agent.
                        </p>
                    </div>

                    <button
                        type="button"
                        wire:click="closeReassignmentModal"
                        class="rounded-lg p-2 text-gray-400 hover:bg-gray-100 hover:text-accent">
                        <svg
                            class="h-5 w-5"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="2"
                                d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>

                </div>

            </div>


            {{-- Body --}}
            <div class="space-y-5 px-6 py-6">

                {{-- Current Agent --}}
                <div>
                    <div class="mb-2 text-xs font-semibold uppercase tracking-wide text-muted">
                        Current Agent
                    </div>

                    @if ($order->deliveryAgent)

                    <div class="flex items-center justify-between rounded-xl border border-gray-200 bg-gray-50 px-4 py-3">

                        <div>
                            <div class="font-semibold text-accent">
                                {{ $order->deliveryAgent->name }}
                            </div>

                            @if ($order->deliveryAgent->phone)
                            <div class="mt-1 text-xs text-muted">
                                {{ $order->deliveryAgent->phone }}
                            </div>
                            @endif
                        </div>

                        <span class="rounded-full bg-gray-200 px-2.5 py-1 text-xs font-semibold text-gray-600">
                            Current
                        </span>

                    </div>

                    @else

                    <div class="rounded-xl border border-yellow-200 bg-yellow-50 px-4 py-3 text-sm text-yellow-700">
                        No delivery agent is currently assigned.
                    </div>

                    @endif
                </div>


                {{-- New Agent --}}
                <div>

                    <label
                        for="selectedReassignmentAgentId"
                        class="mb-2 block text-sm font-semibold text-accent">
                        Assign To
                    </label>

                    <select
                        id="selectedReassignmentAgentId"
                        wire:model="selectedReassignmentAgentId"
                        class="w-full rounded-lg border border-gray-200 bg-white px-4 py-3 text-sm text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary/10">
                        <option value="">
                            Select a delivery agent
                        </option>

                        @foreach (
                        \App\Models\DeliveryAgent::query()
                        ->where('is_active', true)
                        ->where('id', '!=', $order->delivery_agent_id)
                        ->orderBy('name')
                        ->get()
                        as $agent
                        )
                        <option value="{{ $agent->id }}">
                            {{ $agent->name }}
                            @if ($agent->phone)
                            — {{ $agent->phone }}
                            @endif
                        </option>
                        @endforeach

                    </select>

                    @error('selectedReassignmentAgentId')
                    <p class="mt-1.5 text-sm text-red-600">
                        {{ $message }}
                    </p>
                    @enderror

                </div>


                {{-- Inventory Warning --}}
                <div class="rounded-xl border border-orange-200 bg-orange-50 p-4">

                    <div class="flex gap-3">

                        <svg
                            class="mt-0.5 h-5 w-5 shrink-0 text-orange-600"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="2"
                                d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z" />
                        </svg>

                        <div>
                            <div class="text-sm font-semibold text-orange-800">
                                Inventory will be transferred
                            </div>

                            <p class="mt-1 text-xs leading-5 text-orange-700">
                                The stock allocated to this order will be moved from the
                                current agent's inventory location to the new agent's
                                inventory location.
                            </p>
                        </div>

                    </div>

                </div>


                {{-- Optional Note --}}
                <div>

                    <label
                        for="reassignmentNote"
                        class="mb-2 block text-sm font-semibold text-accent">
                        Note
                        <span class="font-normal text-muted">(optional)</span>
                    </label>

                    <textarea
                        id="reassignmentNote"
                        wire:model="reassignmentNote"
                        rows="3"
                        placeholder="Why is this order being reassigned?"
                        class="w-full rounded-lg border border-gray-200 bg-white px-4 py-3 text-sm text-accent outline-none placeholder:text-gray-400 focus:border-primary focus:ring-2 focus:ring-primary/10"></textarea>

                </div>


                {{-- General Error --}}
                @error('reassignment')
                <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    {{ $message }}
                </div>
                @enderror

            </div>


            {{-- Footer --}}
            <div class="flex items-center justify-end gap-3 border-t border-gray-200 px-6 py-4">

                <button
                    type="button"
                    wire:click="closeReassignmentModal"
                    wire:loading.attr="disabled"
                    class="rounded-lg border border-gray-200 bg-white px-4 py-2.5 text-sm font-semibold text-accent hover:bg-gray-50 disabled:opacity-50">
                    Cancel
                </button>

                <button
                    type="button"
                    wire:click="reassignAgent"
                    wire:loading.attr="disabled"
                    class="inline-flex items-center gap-2 rounded-lg bg-primary px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-50">

                    <svg
                        wire:loading
                        wire:target="reassignAgent"
                        class="h-4 w-4 animate-spin"
                        fill="none"
                        viewBox="0 0 24 24">
                        <circle
                            class="opacity-25"
                            cx="12"
                            cy="12"
                            r="10"
                            stroke="currentColor"
                            stroke-width="4" />
                        <path
                            class="opacity-75"
                            fill="currentColor"
                            d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />
                    </svg>

                    <span wire:loading.remove wire:target="reassignAgent">
                        Reassign Agent
                    </span>

                    <span wire:loading wire:target="reassignAgent">
                        Reassigning...
                    </span>

                </button>

            </div>

        </div>

    </div>

    @endif

    {{-- Sales Assignment Modal --}}
    @if ($showSalesAssignmentModal)

    <div
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
        wire:keydown.escape="closeSalesAssignmentModal">

        <div
            class="w-full max-w-lg rounded-xl bg-white shadow-2xl"
            @click.stop>

            {{-- Header --}}
            <div class="border-b border-gray-200 px-6 py-5">

                <div class="flex items-start justify-between gap-4">

                    <div>
                        <h2 class="text-lg font-bold text-accent">
                            Assign Sales Staff
                        </h2>

                        <p class="mt-1 text-sm text-muted">
                            Select an active staff member who has permission to process orders.
                        </p>
                    </div>

                    <button
                        type="button"
                        wire:click="closeSalesAssignmentModal"
                        class="rounded-lg p-2 text-gray-400 hover:bg-gray-100 hover:text-accent">

                        <svg
                            class="h-5 w-5"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="2"
                                d="M6 18L18 6M6 6l12 12" />
                        </svg>

                    </button>

                </div>

            </div>

            {{-- Body --}}
            <div class="space-y-5 px-6 py-6">

                <div>

                    <label
                        for="selectedSalesAssigneeId"
                        class="mb-2 block text-sm font-semibold text-accent">
                        Assign To
                    </label>

                    <select
                        id="selectedSalesAssigneeId"
                        wire:model="selectedSalesAssigneeId"
                        class="w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-sm text-gray-900 outline-none focus:border-primary focus:ring-2 focus:ring-primary/10">

                        <option value="">
                            Select sales staff
                        </option>

                        @foreach ($this->availableSalesAssignees as $user)

                        <option value="{{ $user->id }}">
                            {{ $user->name }}
                            @if ($user->email)
                            — {{ $user->email }}
                            @endif
                        </option>

                        @endforeach

                    </select>

                    @error('selectedSalesAssigneeId')
                    <p class="mt-1.5 text-sm text-red-600">
                        {{ $message }}
                    </p>
                    @enderror

                </div>

                {{-- Information --}}
                <div class="rounded-xl border border-primary/20 bg-primary-light p-4">

                    <div class="flex gap-3">

                        <svg
                            class="mt-0.5 h-5 w-5 shrink-0 text-primary-dark"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24">

                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="2"
                                d="M13 16h-1v-4h-1m1-4h.01M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20z" />

                        </svg>

                        <div>

                            <p class="text-sm font-semibold text-primary-dark">
                                Sales assignment
                            </p>

                            <p class="mt-1 text-xs leading-5 text-primary-dark/80">
                                The selected staff member will become responsible for processing this order.
                                Only active users with the
                                <span class="font-semibold">orders.process</span>
                                permission are available.
                            </p>

                        </div>

                    </div>

                </div>

                @error('salesAssignment')
                <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    {{ $message }}
                </div>
                @enderror

            </div>

            {{-- Footer --}}
            <div class="flex items-center justify-end gap-3 border-t border-gray-200 px-6 py-5">

                <button
                    type="button"
                    wire:click="closeSalesAssignmentModal"
                    wire:loading.attr="disabled"
                    class="rounded-xl border border-gray-300 bg-white px-4 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50 disabled:opacity-50">
                    Cancel
                </button>

                <button
                    type="button"
                    wire:click="assignSalesUser"
                    wire:loading.attr="disabled"
                    class="rounded-xl bg-primary px-4 py-2.5 text-sm font-bold text-white transition hover:bg-primary-dark disabled:cursor-not-allowed disabled:opacity-50">

                    <span wire:loading.remove wire:target="assignSalesUser">
                        Assign Staff
                    </span>

                    <span wire:loading wire:target="assignSalesUser">
                        Assigning...
                    </span>

                </button>

            </div>

        </div>

    </div>

    @endif

</div>

@script
<script>
    $wire.on('copy-whatsapp-order', async (event) => {
        try {
            await navigator.clipboard.writeText(event.message);

            const button = document.getElementById('copy-whatsapp-order-button');

            if (button) {
                const original = button.innerHTML;

                button.innerHTML = `
                    <svg
                        class="h-4 w-4"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M5 13l4 4L19 7"
                        />
                    </svg>

                    Copied!
                `;

                setTimeout(() => {
                    button.innerHTML = original;
                }, 2000);
            }
        } catch (error) {
            console.error('Unable to copy order:', error);
        }
    });
</script>
@endscript