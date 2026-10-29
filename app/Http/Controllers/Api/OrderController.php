<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOrderRequest;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;

class OrderController extends Controller
{
    public function store(
        StoreOrderRequest $request,
        OrderService $orderService
    ): JsonResponse {
        $data = $request->validated();

        /*
         * Also support the standard Idempotency-Key HTTP header.
         *
         * This is useful for generated forms and external sales pages.
         */
        $data['idempotency_key'] ??= $request->header('Idempotency-Key');

        $order = $orderService->create($data);

        return response()->json([
            'success' => true,
            'message' => 'Order created successfully.',
            'data' => [
                'order' => [
                    'id' => $order->id,
                    'order_number' => $order->order_number,
                    'status' => $order->status,
                    'status_label' => $order->statusLabel(),
                    'total_amount' => $order->total_amount,
                    'payment_method' => $order->payment_method,
                    'payment_status' => $order->payment_status,

                    'customer' => [
                        'name' => $order->customer->name,
                    ],
                ],
            ],
        ], 201);
    }
}