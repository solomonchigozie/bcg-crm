<?php

use App\Http\Controllers\Api\OrderController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\WebhookController;


Route::post('/orders', [OrderController::class, 'store'])
    ->middleware('throttle:orders')
    ->name('api.orders.store');

Route::post('/webhooks/{token}', [WebhookController::class, 'receive'])
    ->middleware('throttle:orders')
    ->where('token', '[A-Za-z0-9_-]+')
    ->name('api.webhooks.receive');