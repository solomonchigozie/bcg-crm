<?php

namespace App\Services;

use App\Models\DeliveryAgent;
use App\Models\Order;
use Illuminate\Support\Facades\DB;

class OrderInventoryService
{
    public function __construct(
        protected InventoryService $inventoryService
    ) {}

    /**
     * Reconcile an order's reservation against its outstanding requirement.
     * Historical allocations are retained; released allocations do not block
     * a new reservation for the quantity that is still required.
     */
    public function reserve(Order $order): void
    {
        $this->inventoryService->reserveForOrder($order);
    }

    public function release(Order $order): void
    {
        $this->inventoryService->releaseOrderReservation($order);
    }

    public function consume(Order $order): void
    {
        $this->inventoryService->consumeOrderStock($order);
    }

    public function return(Order $order): void
    {
        $this->inventoryService->returnOrderStock($order);
    }

    public function returnFromDeliveryAgent(Order $order): void
    {
        $this->inventoryService->returnOrderFromDeliveryAgent($order);
    }

    public function reassignDeliveryAgent(
        Order $order,
        DeliveryAgent $fromAgent,
        DeliveryAgent $toAgent,
    ): void {
        DB::transaction(function () use ($order, $fromAgent, $toAgent) {
            $lockedOrder = Order::query()
                ->lockForUpdate()
                ->findOrFail($order->id);

            $this->inventoryService->reassignOrderToDeliveryAgent(
                $lockedOrder,
                $fromAgent,
                $toAgent
            );

            $lockedOrder->delivery_agent_id = $toAgent->id;
            $lockedOrder->assigned_at = now();
            $lockedOrder->assigned_by = auth()->id();
            $lockedOrder->save();
        });
    }
}
