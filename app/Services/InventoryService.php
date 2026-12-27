<?php

namespace App\Services;

use App\Enums\StockTransferStatus;
use App\Models\InventoryStock;
use App\Models\InventoryTransaction;
use App\Models\Location;
use App\Models\Product;
use App\Models\StockTransfer;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use App\Models\Order;
use App\Models\OrderInventoryAllocation;

use App\Models\DeliveryAgent;


class InventoryService
{
    public function receive(
        Product $product,
        Location $location,
        int $quantity,
        ?string $reason = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
    ): InventoryStock {
        if ($quantity <= 0) {
            throw new RuntimeException(
                'Received quantity must be greater than zero.'
            );
        }

        return DB::transaction(function () use (
            $product,
            $location,
            $quantity,
            $reason,
            $referenceType,
            $referenceId
        ) {
            $stock = InventoryStock::query()
                ->where('location_id', $location->id)
                ->where('product_id', $product->id)
                ->lockForUpdate()
                ->first();

            if (! $stock) {
                $stock = InventoryStock::create([
                    'location_id' => $location->id,
                    'product_id' => $product->id,
                    'quantity' => 0,
                    'reserved_quantity' => 0,
                ]);

                $stock = InventoryStock::query()
                    ->whereKey($stock->id)
                    ->lockForUpdate()
                    ->first();
            }

            $before = $stock->quantity;

            $stock->increment('quantity', $quantity);
            $stock->refresh();

            $this->transaction(
                product: $product,
                location: $location,
                type: 'stock_received',
                quantity: $quantity,
                before: $before,
                after: $stock->quantity,
                reason: $reason,
                referenceType: $referenceType,
                referenceId: $referenceId,
            );

            return $stock;
        });
    }

    public function remove(
        Product $product,
        Location $location,
        int $quantity,
        ?string $reason = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
    ): InventoryStock {
        if ($quantity <= 0) {
            throw new RuntimeException(
                'Removal quantity must be greater than zero.'
            );
        }

        return DB::transaction(function () use (
            $product,
            $location,
            $quantity,
            $reason,
            $referenceType,
            $referenceId
        ) {
            $stock = InventoryStock::query()
                ->where('location_id', $location->id)
                ->where('product_id', $product->id)
                ->lockForUpdate()
                ->first();

            if (! $stock) {
                throw new RuntimeException(
                    "No inventory record exists for {$product->name} at {$location->name}."
                );
            }

            $available = $stock->quantity - $stock->reserved_quantity;

            if ($quantity > $available) {
                throw new RuntimeException(
                    "Insufficient available stock for {$product->name} at {$location->name}. Available: {$available}."
                );
            }

            $before = $stock->quantity;

            $stock->decrement('quantity', $quantity);
            $stock->refresh();

            $this->transaction(
                product: $product,
                location: $location,
                type: 'stock_removed',
                quantity: -$quantity,
                before: $before,
                after: $stock->quantity,
                reason: $reason,
                referenceType: $referenceType,
                referenceId: $referenceId,
            );

            return $stock;
        });
    }

    public function adjust(
        Product $product,
        Location $location,
        int $newQuantity,
        ?string $reason = null,
    ): InventoryStock {
        if ($newQuantity < 0) {
            throw new RuntimeException(
                'Inventory quantity cannot be negative.'
            );
        }

        return DB::transaction(function () use (
            $product,
            $location,
            $newQuantity,
            $reason
        ) {
            $stock = InventoryStock::query()
                ->where('location_id', $location->id)
                ->where('product_id', $product->id)
                ->lockForUpdate()
                ->first();

            if (! $stock) {
                $stock = InventoryStock::create([
                    'location_id' => $location->id,
                    'product_id' => $product->id,
                    'quantity' => 0,
                    'reserved_quantity' => 0,
                ]);

                $stock = InventoryStock::query()
                    ->whereKey($stock->id)
                    ->lockForUpdate()
                    ->first();
            }

            if ($newQuantity < $stock->reserved_quantity) {
                throw new RuntimeException(
                    'New stock quantity cannot be lower than reserved stock.'
                );
            }

            $before = $stock->quantity;
            $difference = $newQuantity - $before;

            $stock->update([
                'quantity' => $newQuantity,
            ]);

            $this->transaction(
                product: $product,
                location: $location,
                type: 'stock_adjustment',
                quantity: $difference,
                before: $before,
                after: $newQuantity,
                reason: $reason,
            );

            return $stock->refresh();
        });
    }

    public function transferOut(
        Product $product,
        Location $location,
        int $quantity,
        ?string $reason = null,
        ?int $transferId = null,
    ): InventoryStock {
        return $this->remove(
            product: $product,
            location: $location,
            quantity: $quantity,
            reason: $reason ?? 'Stock transfer out',
            referenceType: 'stock_transfer',
            referenceId: $transferId,
        );
    }

    public function transferIn(
        Product $product,
        Location $location,
        int $quantity,
        ?string $reason = null,
        ?int $transferId = null,
    ): InventoryStock {
        return $this->receive(
            product: $product,
            location: $location,
            quantity: $quantity,
            reason: $reason ?? 'Stock transfer in',
            referenceType: 'stock_transfer',
            referenceId: $transferId,
        );
    }

    /**
     * Receive stock against an existing transfer.
     *
     * $receivedQuantities format:
     *
     * [
     *     product_id => received_quantity,
     * ]
     */
    public function receiveTransfer(
        StockTransfer $transfer,
        array $receivedQuantities,
        array $discrepancyReasons = [],
    ): StockTransfer {
        return DB::transaction(function () use (
            $transfer,
            $receivedQuantities,
            $discrepancyReasons
        ) {
            $transfer = StockTransfer::query()
                ->whereKey($transfer->id)
                ->lockForUpdate()
                ->first();

            if (! $transfer->isInTransit()) {
                throw new RuntimeException(
                    'Only transfers currently in transit can be received.'
                );
            }

            $transfer->load([
                'items.product',
                'toLocation',
            ]);

            foreach ($transfer->items as $item) {
                $productId = $item->product_id;

                $received = isset($receivedQuantities[$productId])
                    ? (int) $receivedQuantities[$productId]
                    : 0;

                if ($received < 0) {
                    throw new RuntimeException(
                        "Received quantity cannot be negative for {$item->product->name}."
                    );
                }

                $remaining = $item->quantity - $item->received_quantity;

                if ($received > $remaining) {
                    throw new RuntimeException(
                        "Received quantity for {$item->product->name} cannot exceed the remaining quantity of {$remaining}."
                    );
                }

                if ($received > 0) {
                    $this->transferIn(
                        product: $item->product,
                        location: $transfer->toLocation,
                        quantity: $received,
                        reason: "Received from transfer {$transfer->transfer_number}",
                        transferId: $transfer->id,
                    );

                    $item->received_quantity += $received;
                }

                $item->save();
            }

            $fullyReceived = true;

            foreach ($transfer->items as $item) {
                if ($item->received_quantity < $item->quantity) {
                    $fullyReceived = false;
                    break;
                }
            }

            if ($fullyReceived) {
                $transfer->status = StockTransferStatus::RECEIVED;
                $transfer->received_by = auth()->id();
                $transfer->received_at = now();
            } else {
                $transfer->status = StockTransferStatus::IN_TRANSIT;
            }

            $transfer->save();

            return $transfer->fresh([
                'items.product',
                'fromLocation',
                'toLocation',
                'creator',
                'receiver',
            ]);
        });
    }

    /**
     * Close a transfer with a discrepancy.
     *
     * Any quantity that has not physically arrived is recorded
     * as a discrepancy and will no longer remain in transit.
     */
    public function finalizeTransferWithDiscrepancy(
        StockTransfer $transfer,
        array $discrepancyReasons = [],
    ): StockTransfer {
        return DB::transaction(function () use (
            $transfer,
            $discrepancyReasons
        ) {
            $transfer = StockTransfer::query()
                ->whereKey($transfer->id)
                ->lockForUpdate()
                ->first();

            if (! $transfer->isInTransit()) {
                throw new RuntimeException(
                    'Only transfers currently in transit can be finalized.'
                );
            }

            $transfer->load('items.product');

            foreach ($transfer->items as $item) {
                $remaining = max(
                    0,
                    $item->quantity - $item->received_quantity
                );

                if ($remaining > 0) {
                    $item->discrepancy_quantity = $remaining;

                    $item->discrepancy_reason =
                        $discrepancyReasons[$item->product_id]
                        ?? 'Quantity not received.';

                    $item->save();
                }
            }

            $transfer->status = StockTransferStatus::RECEIVED;
            $transfer->received_by = auth()->id();
            $transfer->received_at = now();

            $transfer->save();

            return $transfer->fresh([
                'items.product',
                'fromLocation',
                'toLocation',
                'creator',
                'receiver',
            ]);
        });
    }

    /**
     * Cancel an in-transit transfer.
     *
     * Any quantity that has not been received is returned
     * to the source location.
     */
    public function cancelTransfer(
        StockTransfer $transfer,
        ?string $reason = null,
    ): StockTransfer {
        return DB::transaction(function () use ($transfer, $reason) {
            $transfer = StockTransfer::query()
                ->whereKey($transfer->id)
                ->lockForUpdate()
                ->first();

            if (! $transfer->isInTransit()) {
                throw new RuntimeException(
                    'Only transfers currently in transit can be cancelled.'
                );
            }

            $transfer->load([
                'items.product',
                'fromLocation',
            ]);

            foreach ($transfer->items as $item) {
                $remaining = max(
                    0,
                    $item->quantity - $item->received_quantity
                );

                if ($remaining <= 0) {
                    continue;
                }

                $this->transferIn(
                    product: $item->product,
                    location: $transfer->fromLocation,
                    quantity: $remaining,
                    reason: $reason
                        ?? "Returned from cancelled transfer {$transfer->transfer_number}",
                    transferId: $transfer->id,
                );
            }

            $transfer->status = StockTransferStatus::CANCELLED;
            $transfer->save();

            return $transfer->fresh([
                'items.product',
                'fromLocation',
                'toLocation',
                'creator',
                'receiver',
            ]);
        });
    }

    public function reserveForOrder(
        Order $order,
        ?int $locationId = null,
    ): void {
        DB::transaction(function () use ($order, $locationId) {
            $order = Order::query()
                ->lockForUpdate()
                ->findOrFail($order->id);

            $order->load('items');

            $requiredProducts = $order->items
                ->groupBy('product_id')
                ->map(fn($items) => (int) $items->sum('quantity'));

            $allocationsByProduct = OrderInventoryAllocation::query()
                ->where('order_id', $order->id)
                ->lockForUpdate()
                ->get()
                ->groupBy('product_id');

            foreach ($requiredProducts as $productId => $requiredQuantity) {
                if ($requiredQuantity <= 0) {
                    continue;
                }

                $allocations = $allocationsByProduct->get($productId, collect());

                // Only currently reserved units and net-consumed units count
                // toward the order requirement. Released units can be reserved again.
                $activeReserved = (int) $allocations->sum(function ($allocation) {
                    return max(
                        0,
                        (int) $allocation->reserved_quantity
                            - (int) $allocation->consumed_quantity
                            - (int) $allocation->released_quantity
                    );
                });

                $netConsumed = max(
                    0,
                    (int) $allocations->sum('consumed_quantity')
                        - (int) $allocations->sum('returned_quantity')
                );

                $remaining = max(0, (int) $requiredQuantity - $activeReserved - $netConsumed);

                if ($remaining <= 0) {
                    continue;
                }

                $stocks = InventoryStock::query()
                    ->with(['location', 'product'])
                    ->where('product_id', $productId)
                    ->where('quantity', '>', 0)
                    ->when(
                        $locationId !== null,
                        fn($query) => $query->where('location_id', $locationId)
                    )
                    ->lockForUpdate()
                    ->get()
                    ->sortByDesc(fn(InventoryStock $stock) => (int) $stock->available_quantity);

                foreach ($stocks as $stock) {
                    if ($remaining <= 0) {
                        break;
                    }

                    $available = max(0, (int) $stock->quantity - (int) $stock->reserved_quantity);
                    if ($available <= 0) {
                        continue;
                    }

                    $reserveQuantity = min($available, $remaining);
                    $stock->increment('reserved_quantity', $reserveQuantity);

                    OrderInventoryAllocation::create([
                        'order_id' => $order->id,
                        'product_id' => $productId,
                        'location_id' => $stock->location_id,
                        'source_location_id' => $stock->location_id,
                        'quantity' => $reserveQuantity,
                        'reserved_quantity' => $reserveQuantity,
                        'consumed_quantity' => 0,
                        'released_quantity' => 0,
                        'returned_quantity' => 0,
                    ]);

                    $remaining -= $reserveQuantity;
                }

                if ($remaining > 0) {
                    throw new RuntimeException(
                        "Insufficient available inventory for product ID {$productId}. Missing: {$remaining}."
                    );
                }
            }
        });
    }

    public function releaseOrderReservation(Order $order): void
    {
        DB::transaction(function () use ($order) {

            $allocations = OrderInventoryAllocation::query()
                ->where('order_id', $order->id)
                ->lockForUpdate()
                ->get();

            foreach ($allocations as $allocation) {

                $remainingReserved =
                    $allocation->reserved_quantity
                    - $allocation->consumed_quantity
                    - $allocation->released_quantity;

                if ($remainingReserved <= 0) {
                    continue;
                }

                $stock = InventoryStock::query()
                    ->where('location_id', $allocation->location_id)
                    ->where('product_id', $allocation->product_id)
                    ->lockForUpdate()
                    ->first();

                if (! $stock) {
                    throw new RuntimeException(
                        "Inventory record missing for allocation #{$allocation->id} while releasing its reservation."
                    );
                }

                if ((int) $stock->reserved_quantity < $remainingReserved) {
                    throw new RuntimeException(
                        "Reserved inventory mismatch for allocation #{$allocation->id}."
                    );
                }

                $stock->decrement(
                    'reserved_quantity',
                    $remainingReserved
                );

                $allocation->increment(
                    'released_quantity',
                    $remainingReserved
                );
            }
        });
    }

    public function consumeOrderStock(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $order = Order::query()
                ->lockForUpdate()
                ->with('items')
                ->findOrFail($order->id);

            $allocations = OrderInventoryAllocation::query()
                ->where('order_id', $order->id)
                ->with(['product', 'location'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($allocations->isEmpty()) {
                throw new RuntimeException(
                    "Order {$order->order_number} has no inventory allocations to consume."
                );
            }

            $requiredByProduct = $order->items
                ->groupBy('product_id')
                ->map(fn($items) => (int) $items->sum('quantity'));

            $allocationsByProduct = $allocations->groupBy('product_id');
            $neededByProduct = [];

            // Validate every product before changing any stock counter.
            foreach ($requiredByProduct as $productId => $requiredQuantity) {
                $productAllocations = $allocationsByProduct->get($productId, collect());
                $netConsumed = max(
                    0,
                    (int) $productAllocations->sum('consumed_quantity')
                        - (int) $productAllocations->sum('returned_quantity')
                );
                $needed = max(0, (int) $requiredQuantity - $netConsumed);
                $activeReserved = (int) $productAllocations->sum(function ($allocation) {
                    return max(
                        0,
                        (int) $allocation->reserved_quantity
                            - (int) $allocation->consumed_quantity
                            - (int) $allocation->released_quantity
                    );
                });

                if ($activeReserved < $needed) {
                    throw new RuntimeException(
                        "Insufficient active reservation for product ID {$productId}. " .
                            "Reserved: {$activeReserved}; required: {$needed}."
                    );
                }

                $neededByProduct[$productId] = $needed;
            }

            foreach ($allocations as $allocation) {
                $productId = (int) $allocation->product_id;
                $needed = $neededByProduct[$productId] ?? 0;
                if ($needed <= 0) {
                    continue;
                }

                $allocationRemaining = max(
                    0,
                    (int) $allocation->reserved_quantity
                        - (int) $allocation->consumed_quantity
                        - (int) $allocation->released_quantity
                );
                $consumeQuantity = min($allocationRemaining, $needed);
                if ($consumeQuantity <= 0) {
                    continue;
                }

                $stock = InventoryStock::query()
                    ->where('location_id', $allocation->location_id)
                    ->where('product_id', $allocation->product_id)
                    ->lockForUpdate()
                    ->first();

                if (! $stock) {
                    throw new RuntimeException(
                        "Inventory record missing for allocation #{$allocation->id}."
                    );
                }

                if (
                    (int) $stock->reserved_quantity < $consumeQuantity ||
                    (int) $stock->quantity < $consumeQuantity
                ) {
                    throw new RuntimeException(
                        "Inventory quantity mismatch for product ID {$allocation->product_id}."
                    );
                }

                $before = (int) $stock->quantity;
                $stock->decrement('quantity', $consumeQuantity);
                $stock->decrement('reserved_quantity', $consumeQuantity);
                $stock->refresh();

                $allocation->increment('consumed_quantity', $consumeQuantity);
                $neededByProduct[$productId] -= $consumeQuantity;

                $this->transaction(
                    product: $allocation->product,
                    location: $allocation->location,
                    type: 'order_stock_consumed',
                    quantity: -$consumeQuantity,
                    before: $before,
                    after: (int) $stock->quantity,
                    reason: "Inventory consumed for order {$order->order_number}",
                    referenceType: 'order',
                    referenceId: $order->id,
                );
            }

            foreach ($neededByProduct as $productId => $remaining) {
                if ($remaining > 0) {
                    throw new RuntimeException(
                        "Could not consume the full reserved quantity for product ID {$productId}. Missing: {$remaining}."
                    );
                }
            }
        });
    }

    public function returnOrderStock(Order $order): void
    {
        DB::transaction(function () use ($order) {

            $allocations = OrderInventoryAllocation::query()
                ->where('order_id', $order->id)
                ->lockForUpdate()
                ->get();

            foreach ($allocations as $allocation) {

                $returnable =
                    $allocation->consumed_quantity
                    - $allocation->returned_quantity;

                if ($returnable <= 0) {
                    continue;
                }

                $stock = InventoryStock::query()
                    ->where('location_id', $allocation->location_id)
                    ->where('product_id', $allocation->product_id)
                    ->lockForUpdate()
                    ->first();

                if (! $stock) {
                    $stock = InventoryStock::create([
                        'location_id' => $allocation->location_id,
                        'product_id' => $allocation->product_id,
                        'quantity' => 0,
                        'reserved_quantity' => 0,
                    ]);

                    $stock = InventoryStock::query()
                        ->whereKey($stock->id)
                        ->lockForUpdate()
                        ->first();
                }

                $before = $stock->quantity;

                $stock->increment(
                    'quantity',
                    $returnable
                );

                $stock->refresh();

                $allocation->increment(
                    'returned_quantity',
                    $returnable
                );

                $this->transaction(
                    product: $allocation->product,
                    location: $allocation->location,
                    type: 'order_stock_returned',
                    quantity: $returnable,
                    before: $before,
                    after: $stock->quantity,
                    reason: "Stock returned for order {$order->order_number}",
                    referenceType: 'order',
                    referenceId: $order->id,
                );
            }
        });
    }




    public function handoffOrderToDeliveryAgent(
        Order $order,
        DeliveryAgent $deliveryAgent,
        int $userId
    ): void {
        DB::transaction(function () use ($order, $deliveryAgent, $userId) {
            $deliveryAgent->loadMissing('location');
            $agentLocation = $deliveryAgent->location;

            if (! $agentLocation || ! $agentLocation->is_active) {
                throw new RuntimeException(
                    'The delivery agent must have an active inventory location.'
                );
            }

            $allocations = OrderInventoryAllocation::query()
                ->where('order_id', $order->id)
                ->with('product')
                ->lockForUpdate()
                ->get();

            $hasActiveAllocations = $allocations->contains(function ($allocation) {
                return (int) $allocation->reserved_quantity
                    - (int) $allocation->consumed_quantity
                    - (int) $allocation->released_quantity > 0;
            });

            if ($allocations->isEmpty() || ! $hasActiveAllocations) {
                // A returned order may retain historical, fully released
                // allocations. Rebuild only its outstanding requirement at
                // the explicitly selected delivery agent's location.
                $requiredProducts = $order->items()
                    ->select('product_id')
                    ->selectRaw('SUM(quantity) as required_quantity')
                    ->groupBy('product_id')
                    ->get();

                if ($requiredProducts->isEmpty()) {
                    throw new RuntimeException(
                        "Order {$order->order_number} has no items."
                    );
                }

                // Validate all required stock at the assigned agent's location
                // before reserving anything.
                $stocks = [];

                foreach ($requiredProducts as $item) {
                    $productId = (int) $item->product_id;
                    $productAllocations = $allocations->where('product_id', $productId);
                    $netConsumed = max(
                        0,
                        (int) $productAllocations->sum('consumed_quantity')
                            - (int) $productAllocations->sum('returned_quantity')
                    );
                    $required = max(
                        0,
                        (int) $item->required_quantity - $netConsumed
                    );

                    if ($required <= 0) {
                        continue;
                    }

                    $stock = InventoryStock::query()
                        ->where('product_id', $productId)
                        ->where('location_id', $agentLocation->id)
                        ->lockForUpdate()
                        ->first();

                    if (! $stock) {
                        throw new RuntimeException(
                            "No inventory record exists for product ID {$productId} " .
                                "at {$agentLocation->name}."
                        );
                    }

                    $available = (int) $stock->quantity
                        - (int) $stock->reserved_quantity;

                    if ($available < $required) {
                        throw new RuntimeException(
                            "Insufficient available stock for product ID {$productId} " .
                                "at {$agentLocation->name}. Available: {$available}; " .
                                "required: {$required}."
                        );
                    }

                    $stocks[$productId] = [
                        'stock' => $stock,
                        'quantity' => $required,
                    ];
                }

                // Reserve stock and create allocations only after every product
                // has passed validation.
                foreach ($stocks as $productId => $data) {
                    $stock = $data['stock'];
                    $quantity = $data['quantity'];

                    $stock->increment('reserved_quantity', $quantity);

                    OrderInventoryAllocation::create([
                        'order_id' => $order->id,
                        'product_id' => $productId,
                        'location_id' => $agentLocation->id,
                        'quantity' => $quantity,
                        'reserved_quantity' => $quantity,
                        'consumed_quantity' => 0,
                        'released_quantity' => 0,
                        'returned_quantity' => 0,
                    ]);
                }

                // Initial reservation is complete. No physical stock was moved.
                return;
            }

            $moveByProduct = [];
            $alreadyAtAgentByProduct = [];

            // Separate reservations already at this agent from reservations
            // that actually need to move here.
            foreach ($allocations as $allocation) {
                $remaining = (int) $allocation->reserved_quantity
                    - (int) $allocation->consumed_quantity
                    - (int) $allocation->released_quantity;

                if ($remaining <= 0) {
                    continue;
                }

                $productId = (int) $allocation->product_id;

                if ((int) $allocation->location_id === (int) $agentLocation->id) {
                    $alreadyAtAgentByProduct[$productId] =
                        ($alreadyAtAgentByProduct[$productId] ?? 0) + $remaining;
                } else {
                    $moveByProduct[$productId] =
                        ($moveByProduct[$productId] ?? 0) + $remaining;
                }
            }

            $productIds = array_unique(array_merge(
                array_keys($moveByProduct),
                array_keys($alreadyAtAgentByProduct)
            ));

            $agentStocks = [];

            // Lock and validate the assigned agent's stock.
            foreach ($productIds as $productId) {
                $stock = InventoryStock::query()
                    ->where('product_id', $productId)
                    ->where('location_id', $agentLocation->id)
                    ->lockForUpdate()
                    ->first();

                if (! $stock) {
                    throw new RuntimeException(
                        "No inventory record exists at {$agentLocation->name} " .
                            "for product ID {$productId}."
                    );
                }

                $alreadyReservedHere = $alreadyAtAgentByProduct[$productId] ?? 0;

                if ((int) $stock->reserved_quantity < $alreadyReservedHere) {
                    throw new RuntimeException(
                        "Reservation mismatch for product ID {$productId} " .
                            "at {$agentLocation->name}."
                    );
                }

                $requiredToMove = $moveByProduct[$productId] ?? 0;
                $available = (int) $stock->quantity
                    - (int) $stock->reserved_quantity;

                if ($available < $requiredToMove) {
                    throw new RuntimeException(
                        "Insufficient available stock for product ID {$productId} " .
                            "at {$agentLocation->name}. Available: {$available}; " .
                            "required: {$requiredToMove}."
                    );
                }

                $agentStocks[$productId] = $stock;
            }

            // Release reservations at previous locations.
            // Never change physical quantities.
            foreach ($allocations as $allocation) {
                $remaining = (int) $allocation->reserved_quantity
                    - (int) $allocation->consumed_quantity
                    - (int) $allocation->released_quantity;

                if ($remaining <= 0) {
                    continue;
                }

                if ((int) $allocation->location_id === (int) $agentLocation->id) {
                    // Already reserved at this agent: do not reserve it again.
                    continue;
                }

                $oldStock = InventoryStock::query()
                    ->where('product_id', $allocation->product_id)
                    ->where('location_id', $allocation->location_id)
                    ->lockForUpdate()
                    ->first();

                if (
                    ! $oldStock ||
                    (int) $oldStock->reserved_quantity < $remaining
                ) {
                    throw new RuntimeException(
                        "Reservation mismatch for product " .
                            "{$allocation->product_id}."
                    );
                }

                $oldStock->decrement('reserved_quantity', $remaining);

                $allocation->update([
                    'location_id' => $agentLocation->id,
                    'source_location_id' => null,
                ]);
            }

            // Reserve only quantities moved from another location.
            // Existing reservations at this agent are left untouched.
            foreach ($moveByProduct as $productId => $quantity) {
                $agentStocks[$productId]->increment(
                    'reserved_quantity',
                    $quantity
                );
            }
        });
    }



    public function returnOrderFromDeliveryAgent(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $allocations = OrderInventoryAllocation::query()
                ->where('order_id', $order->id)
                ->lockForUpdate()
                ->get();

            if ($allocations->isEmpty()) {
                throw new RuntimeException(
                    "Order {$order->order_number} has no inventory allocation."
                );
            }

            foreach ($allocations as $allocation) {
                $remaining = (int) $allocation->reserved_quantity
                    - (int) $allocation->consumed_quantity
                    - (int) $allocation->released_quantity;

                if ($remaining <= 0) {
                    continue;
                }

                $stock = InventoryStock::query()
                    ->where('product_id', $allocation->product_id)
                    ->where('location_id', $allocation->location_id)
                    ->lockForUpdate()
                    ->first();

                if (
                    ! $stock ||
                    (int) $stock->reserved_quantity < $remaining
                ) {
                    throw new RuntimeException(
                        "Reservation mismatch for order {$order->order_number}."
                    );
                }

                // Return the units to available stock at this same location.
                // Physical quantity does not change.
                $stock->decrement('reserved_quantity', $remaining);

                $allocation->increment('released_quantity', $remaining);
            }
        });
    }




    public function reassignOrderToDeliveryAgent(
        Order $order,
        DeliveryAgent $fromAgent,
        DeliveryAgent $toAgent,
    ): void {
        if ((int) $fromAgent->id === (int) $toAgent->id) {
            throw new RuntimeException(
                'The order is already assigned to this delivery agent.'
            );
        }

        $fromAgent->loadMissing('location');
        $toAgent->loadMissing('location');

        if (! $fromAgent->location || ! $fromAgent->location->is_active) {
            throw new RuntimeException(
                'The current delivery agent must have an active inventory location.'
            );
        }

        if (! $toAgent->location || ! $toAgent->location->is_active) {
            throw new RuntimeException(
                'The new delivery agent must have an active inventory location.'
            );
        }

        if (! $toAgent->is_active) {
            throw new RuntimeException(
                'The new delivery agent is not active.'
            );
        }

        DB::transaction(function () use ($order, $fromAgent, $toAgent) {
            $allocations = OrderInventoryAllocation::query()
                ->where('order_id', $order->id)
                ->with('product')
                ->lockForUpdate()
                ->get();

            if ($allocations->isEmpty()) {
                throw new RuntimeException(
                    'No inventory allocation was found for this order.'
                );
            }

            $sourceLocationId = (int) $fromAgent->location->id;
            $destinationLocationId = (int) $toAgent->location->id;

            // Validate all allocations and destination availability first.
            $moves = [];

            foreach ($allocations as $allocation) {
                $remainingReserved =
                    (int) $allocation->reserved_quantity
                    - (int) $allocation->consumed_quantity
                    - (int) $allocation->released_quantity;

                if ($remainingReserved <= 0) {
                    continue;
                }

                $product = $allocation->product;

                if (! $product) {
                    throw new RuntimeException(
                        "Product for allocation #{$allocation->id} could not be found."
                    );
                }

                if ((int) $allocation->location_id !== $sourceLocationId) {
                    throw new RuntimeException(
                        "The allocation for {$product->name} is not held by {$fromAgent->name}."
                    );
                }

                $sourceStock = InventoryStock::query()
                    ->where('product_id', $product->id)
                    ->where('location_id', $sourceLocationId)
                    ->lockForUpdate()
                    ->first();

                if (! $sourceStock) {
                    throw new RuntimeException(
                        "No inventory record exists for {$product->name} at {$fromAgent->location->name}."
                    );
                }

                if ((int) $sourceStock->reserved_quantity < $remainingReserved) {
                    throw new RuntimeException(
                        "The reservation for {$product->name} at {$fromAgent->location->name} is inconsistent."
                    );
                }

                $destinationStock = InventoryStock::query()
                    ->where('product_id', $product->id)
                    ->where('location_id', $destinationLocationId)
                    ->lockForUpdate()
                    ->first();

                if (! $destinationStock) {
                    throw new RuntimeException(
                        "No inventory record exists for {$product->name} at {$toAgent->location->name}. Receive stock at this location before assigning the order."
                    );
                }

                $destinationAvailable =
                    (int) $destinationStock->quantity
                    - (int) $destinationStock->reserved_quantity;

                if ($destinationAvailable < $remainingReserved) {
                    throw new RuntimeException(
                        "Insufficient available stock for {$product->name} at {$toAgent->location->name}. Available: {$destinationAvailable}; required: {$remainingReserved}."
                    );
                }

                $moves[] = [
                    'allocation' => $allocation,
                    'product' => $product,
                    'quantity' => $remainingReserved,
                    'source_stock' => $sourceStock,
                    'destination_stock' => $destinationStock,
                ];
            }

            // Transfer reservations only. Physical quantities never change.
            foreach ($moves as $move) {
                $quantity = $move['quantity'];
                $sourceStock = $move['source_stock'];
                $destinationStock = $move['destination_stock'];
                $product = $move['product'];
                $allocation = $move['allocation'];

                $sourceStock->decrement('reserved_quantity', $quantity);
                $destinationStock->increment('reserved_quantity', $quantity);

                // Update the allocation to the new agent's location.
                // Keep source_location_id unchanged for any existing return logic.
                $allocation->update([
                    'location_id' => $destinationLocationId,
                ]);
            }
        });
    }


    public function transaction(
        Product $product,
        Location $location,
        string $type,
        int $quantity,
        int $before,
        int $after,
        ?string $reason = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
    ): void {
        InventoryTransaction::create([
            'product_id' => $product->id,
            'location_id' => $location->id,
            'type' => $type,
            'quantity' => $quantity,
            'quantity_before' => $before,
            'quantity_after' => $after,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'reason' => $reason,
            'created_by' => auth()->id(),
        ]);
    }
}
