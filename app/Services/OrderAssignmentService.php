<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\DeliveryAgent;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use RuntimeException;
// use App\Models\Order;
use App\Models\OrderAssignmentSetting;
use App\Models\User;
// use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use App\Models\OrderNotificationSetting;
use App\Notifications\OrderAssignedNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class OrderAssignmentService
{
    public function __construct(
        protected OrderStatusService $orderStatusService,
        protected InventoryService $inventoryService,
    ) {}

    public function assign(
        Order $order,
        DeliveryAgent $deliveryAgent,
        int $userId
    ): Order {
        return DB::transaction(function () use (
            $order,
            $deliveryAgent,
            $userId
        ) {
            $order = Order::query()
                ->lockForUpdate()
                ->findOrFail($order->id);

            $deliveryAgent = DeliveryAgent::query()
                ->with('location')
                ->lockForUpdate()
                ->findOrFail($deliveryAgent->id);

            if (!$deliveryAgent->is_active) {
                throw new RuntimeException(
                    'This delivery agent is inactive.'
                );
            }

            if (!$deliveryAgent->location) {
                throw new RuntimeException(
                    'This delivery agent does not have a linked inventory location.'
                );
            }

            if (!$deliveryAgent->location->is_active) {
                throw new RuntimeException(
                    'The delivery agent inventory location is inactive.'
                );
            }

            $orderStatus = $order->status instanceof OrderStatus
                ? $order->status
                : OrderStatus::from($order->status);

            if ($orderStatus !== OrderStatus::PROCESSING) {
                throw new RuntimeException(
                    'Only orders in PROCESSING status can be assigned to a delivery agent.'
                );
            }

            if ($order->delivery_agent_id) {
                throw new RuntimeException(
                    'This order is already assigned to a delivery agent.'
                );
            }

            /*
             * Hand the prepared inventory over to the delivery agent.
             */
            $this->inventoryService->handoffOrderToDeliveryAgent(
                order: $order,
                deliveryAgent: $deliveryAgent,
                userId: $userId,
            );

            /*
             * Assign the delivery agent to the order.
             */
            $order->delivery_agent_id = $deliveryAgent->id;
            $order->assigned_at = now();
            $order->assigned_by = $userId;
            $order->save();

            /*
             * Move the order from PROCESSING to ASSIGNED.
             */
            $order = $this->orderStatusService->update(
                order: $order,
                newStatus: OrderStatus::ASSIGNED,
                note: "Order assigned to {$deliveryAgent->name}.",
            );

            return $order->fresh([
                'customer',
                'offer',
                'items.product',
                'statusHistory.user',
                'inventoryAllocations.product',
                'inventoryAllocations.location',
                'deliveryAgent.location',
                'assignedBy',
            ]);
        });
    }

    /**
     * Manually assign an order to a user who is allowed
     * to process orders.
     *
     * This is for Sales Rep / Closer / selected order processor
     * assignment only.
     */
    public function assignManually(
        Order $order,
        User $assignedUser,
        int $assignedBy
    ): Order {
        $updatedOrder = DB::transaction(function () use (
            $order,
            $assignedUser,
            $assignedBy
        ) {
            $order = Order::query()
                ->lockForUpdate()
                ->findOrFail($order->id);

            if ($order->assigned_user_id) {
                throw ValidationException::withMessages([
                    'assigned_user_id' => 'This order is already assigned.',
                ]);
            }

            if (! $assignedUser->is_active) {
                throw ValidationException::withMessages([
                    'assigned_user_id' => 'The selected user is inactive.',
                ]);
            }

            if (! $assignedUser->can('orders.process')) {
                throw ValidationException::withMessages([
                    'assigned_user_id' => 'The selected user cannot process orders.',
                ]);
            }

            if (! $assignedUser->can('sales_rep.access')) {
                throw ValidationException::withMessages([
                    'assigned_user_id' => 'The selected user is not configured as a sales representative.',
                ]);
            }

            $order->update([
                'assigned_user_id' => $assignedUser->id,
                'sales_assigned_at' => now(),
                'sales_assigned_by' => $assignedBy,
            ]);

            return $order->fresh([
                'customer',
                'offer',
                'assignedTo',
                'salesAssignedBy',
            ]);
        });

        $this->sendAssignmentNotification(
            $updatedOrder,
            $assignedUser,
            'Manual Assignment'
        );

        return $updatedOrder;
    }

    /**
     * Automatically assign an order according to the
     * current assignment settings.
     *
     * Returns the assigned user, or null when the order
     * should remain unassigned.
     */
    /**
     * Automatically assign an order according to the
     * current assignment settings.
     *
     * This is for Sales Rep / Closer / selected role assignment.
     *
     * Delivery Agent assignment is handled separately by assign().
     */
    /**
     * Automatically assign an order according to the
     * current assignment settings.
     *
     * This is for Sales Rep / Closer / selected role assignment.
     *
     * The caller is responsible for the surrounding transaction.
     */
    public function assignAutomatically(Order $order): ?User
    {
        $assignedUser = DB::transaction(function () use ($order) {
            $order = Order::query()
                ->with('items')
                ->lockForUpdate()
                ->findOrFail($order->id);

            if ($order->assigned_user_id) {
                return null;
            }

            $settings = OrderAssignmentSetting::query()
                ->lockForUpdate()
                ->firstOrCreate([], [
                    'mode' => 'manual',
                    'assignment_role_id' => null,
                    'last_assigned_user_id' => null,
                    'assignment_strategy' => 'general',
                ]);

            if (! $settings->isAutomatic() || ! $settings->assignment_role_id) {
                return null;
            }

            $baseUsers = User::query()
                ->permission('sales_rep.access')
                ->permission('orders.process')
                ->where('is_active', true)
                ->whereHas('roles', function ($query) use ($settings) {
                    $query->where('roles.id', $settings->assignment_role_id);
                })
                ->orderBy('id');

            $nextUser = null;

            // Product-based routing uses the first paid product on the order.
            // Gift items never determine the sales representative pool.
            if ($settings->assignment_strategy === 'product') {
                $primaryProductId = $order->items
                    ->where('item_type', 'paid')
                    ->sortBy('id')
                    ->first()?->product_id;

                if ($primaryProductId) {
                    $product = Product::query()
                        ->lockForUpdate()
                        ->find($primaryProductId);

                    if ($product) {
                        $productUsers = (clone $baseUsers)
                            ->whereHas('assignedSalesProducts', function ($query) use ($product) {
                                $query->where('products.id', $product->id);
                            })
                            ->get();

                        // A configured product pool takes priority. If it has no
                        // currently eligible members, fall back to the general team.
                        if ($productUsers->isNotEmpty()) {
                            $nextUser = $this->getNextUser(
                                $productUsers,
                                $product->last_assigned_sales_rep_id
                            );

                            if ($nextUser) {
                                $product->forceFill([
                                    'last_assigned_sales_rep_id' => $nextUser->id,
                                ])->save();
                            }
                        }
                    }
                }
            }

            // General mode, or product with no currently eligible configured reps.
            if (! $nextUser) {
                $users = (clone $baseUsers)->get();

                if ($users->isEmpty()) {
                    return null;
                }

                $nextUser = $this->getNextUser(
                    $users,
                    $settings->last_assigned_user_id
                );

                if (! $nextUser) {
                    return null;
                }

                $settings->update([
                    'last_assigned_user_id' => $nextUser->id,
                ]);
            }

            $order->update([
                'assigned_user_id' => $nextUser->id,
                'sales_assigned_at' => now(),
                'sales_assigned_by' => null,
            ]);

            return $nextUser;
        });

        if ($assignedUser) {
            $this->sendAssignmentNotification(
                $order,
                $assignedUser,
                'Automatic Assignment'
            );
        }

        return $assignedUser;
    }

    private function sendAssignmentNotification(
        Order $order,
        User $assignedUser,
        string $assignmentType
    ): void {
        $settings = OrderNotificationSetting::current();

        if (! $settings->enabled) {
            return;
        }

        if (! $settings->notify_assigned_user) {
            return;
        }

        if (! filled($assignedUser->email)) {
            return;
        }

        Notification::route(
            'mail',
            $assignedUser->email
        )->notify(
            new OrderAssignedNotification(
                $order,
                $assignmentType
            )
        );
    }


    /**
     * Perform automatic assignment using the current
     * database transaction.
     */
    protected function assignAutomaticallyWithinTransaction(
        Order $order,
        OrderAssignmentSetting $settings
    ): ?User {
        /*
     * The order is already inside the caller's transaction.
     *
     * Lock it so another process cannot assign the same
     * order simultaneously.
     */
        $order = Order::query()
            ->lockForUpdate()
            ->findOrFail($order->id);

        /*
     * Never reassign an order that already has
     * a Sales Rep / Closer.
     */
        if ($order->assigned_user_id) {
            return $order->assignedTo;
        }

        /*
     * Lock the settings row so two simultaneous
     * assignments cannot use the same round-robin position.
     */
        $settings = OrderAssignmentSetting::query()
            ->lockForUpdate()
            ->findOrFail($settings->id);

        /*
     * Make sure automatic mode is still enabled.
     */
        if (! $settings->isAutomatic()) {
            return null;
        }

        if (! $settings->assignment_role_id) {
            return null;
        }

        /*
     * Get the selected role.
     */
        $role = Role::query()
            ->whereKey($settings->assignment_role_id)
            ->where('guard_name', 'web')
            ->first();

        if (! $role) {
            return null;
        }

        /*
     * Get active users belonging to the selected role.
     */
        $users = User::query()
            ->where('is_active', true)
            ->role($role->name, 'web')
            ->orderBy('id')
            ->get();

        /*
     * No eligible users.
     *
     * Leave the order unassigned.
     */
        if ($users->isEmpty()) {
            return null;
        }

        /*
     * Determine the next user in the rotation.
     */
        $nextUser = $this->getNextUser(
            $users,
            $settings->last_assigned_user_id
        );

        if (! $nextUser) {
            return null;
        }

        /*
     * Assign the Sales Rep / Closer.
     */
        $order->update([
            'assigned_user_id' => $nextUser->id,
            'sales_assigned_at' => now(),
            'sales_assigned_by' => null,
        ]);

        /*
     * Save the round-robin position.
     */
        $settings->update([
            'last_assigned_user_id' => $nextUser->id,
        ]);

        return $nextUser;
    }

    /**
     * Select the next user in the round-robin rotation.
     */
    protected function getNextUser(
        $users,
        ?int $lastAssignedUserId
    ): ?User {
        /*
     * First automatic assignment.
     */
        if (! $lastAssignedUserId) {
            return $users->first();
        }

        /*
     * Find the position of the previous user
     * in the current eligible user list.
     */
        $lastIndex = $users->search(
            fn(User $user) => $user->id === $lastAssignedUserId
        );

        /*
     * The previous user may no longer be active
     * or may no longer have the selected role.
     *
     * Start again from the first eligible user.
     */
        if ($lastIndex === false) {
            return $users->first();
        }

        /*
     * Move to the next user.
     *
     * The modulo operator makes the rotation wrap
     * back to the beginning.
     */
        $nextIndex = ($lastIndex + 1) % $users->count();

        return $users->get($nextIndex);
    }
}
