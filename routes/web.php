<?php

use Illuminate\Support\Facades\Route;

use App\Models\Order;
use App\Notifications\OrderAssignedNotification;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;

Route::view('/', 'welcome')->name('home');

Route::get('/migrate', function () {
    Artisan::call('migrate', [
        '--force' => true,
    ]);
    // Artisan::call('db:seed', [
    //     '--class' => 'PermissionSeeder',
    //     '--force' => true,
    // ]);

    return nl2br(Artisan::output());
    echo "migration complete";
});


Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');

    // Route::livewire('dashboard', 'dashboard')
    // ->name('dashboard');
    // Route::livewire('dashboard', 'dashboard')->name('dashboard');
});

Route::middleware(['auth'])->group(function () {

    Route::livewire('/products', 'products.index')
        ->middleware('can:products.view')
        ->name('products.index');

    Route::livewire('/products/create', 'products.create')
        ->middleware('can:products.create')
        ->name('products.create');

    Route::livewire('/products/{product}/edit', 'products.edit')
        ->middleware('can:products.update')
        ->name('products.edit');

    Route::livewire('/products/{product}', 'products.show')
        ->middleware('can:products.view')
        ->name('products.show');

    Route::livewire('/offers', 'offers.index')
        ->middleware('can:offers.view')
        ->name('offers.index');

    Route::livewire('/offers/create', 'offers.create')
        ->middleware('can:offers.create')
        ->name('offers.create');

    Route::livewire('/offers/{offer}/edit', 'offers.edit')
        ->middleware('can:offers.update')
        ->name('offers.edit');

    Route::livewire('/offers/{offer}', 'offers.show')
        ->middleware('can:offers.view')
        ->name('offers.show');

    Route::livewire('/orders', 'orders.index')
        ->middleware('can:orders.view')
        ->name('orders.index');

    Route::livewire('/orders/{order}/edit', 'orders.edit')
    ->middleware('can:orders.update')
    ->name('orders.edit');

    Route::livewire('/orders/dispatch-queue', 'orders.dispatch-queue')
        ->middleware('can:orders.view')
        ->name('orders.dispatch-queue');

    Route::livewire('/orders/out-for-delivery', 'orders.out-for-delivery')
        ->middleware('can:orders.view')
        ->name('orders.out-for-delivery');

    Route::livewire('/orders/failed-deliveries', 'orders.failed-deliveries')
        ->middleware('can:orders.view')
        ->name('orders.failed-deliveries');

    Route::livewire('/orders/create', 'orders.create')
        ->middleware('can:orders.create')
        ->name('orders.create');

    Route::livewire('/orders/import', 'orders.import')
        ->middleware('can:orders.create')
        ->name('orders.import');

    Route::livewire('/orders/{order}', 'orders.show')
        ->middleware('can:orders.view')
        ->name('orders.show');

    Route::livewire('/customers', 'customers.index')
        ->middleware('can:customers.view')
        ->name('customers.index');

    Route::livewire('/customers/export', 'customers.export')
        ->middleware('can:customers.view')
        ->name('customers.export');

    Route::livewire('/customers/{customer}', 'customers.show')
        ->middleware('can:customers.view')
        ->name('customers.show');

    Route::livewire('/sales-representatives', 'sales-reps.index')
        ->middleware('can:sales_reps.view')
        ->name('sales-reps.index');

    Route::livewire('/sales-representatives/{salesRep}', 'sales-reps.show')
        ->middleware('can:sales_reps.view')
        ->name('sales-reps.show');

    Route::livewire('/inventory', 'inventory.index')
        ->middleware('can:inventory.view')
        ->name('inventory.index');

    Route::livewire('/inventory/agent-stock', 'inventory.agent-stock')
        ->middleware('can:inventory.view')
        ->name('inventory.agent-stock');

    Route::livewire('/inventory/office-stock', 'inventory.office-stock')
        ->middleware('can:inventory.view')
        ->name('inventory.office-stock');

    Route::livewire('/inventory/received-stock', 'inventory.received-stock')
        ->middleware('can:inventory.view')
        ->name('inventory.received-stock');

    Route::livewire('/inventory/receive', 'inventory.receive')
        ->middleware('can:inventory.adjust')
        ->name('inventory.receive');

    Route::livewire('/inventory/adjust', 'inventory.adjust')
        ->middleware('can:inventory.adjust')
        ->name('inventory.adjust');

    Route::livewire('/inventory/transfers', 'inventory.transfers.index')
        ->middleware('can:inventory.view')
        ->name('inventory.transfers.index');

    Route::livewire('/inventory/transfers/create', 'inventory.transfers.create')
        ->middleware('can:inventory.adjust')
        ->name('inventory.transfers.create');

    Route::livewire('/inventory', 'inventory.index')
        ->middleware('can:inventory.view')
        ->name('inventory.index');

    Route::livewire('/inventory/receive', 'inventory.receive')
        ->middleware('can:inventory.adjust')
        ->name('inventory.receive');

    Route::livewire('/inventory/adjust', 'inventory.adjust')
        ->middleware('can:inventory.adjust')
        ->name('inventory.adjust');

    Route::livewire('/inventory/transfers', 'inventory.transfers.index')
        ->middleware('can:inventory.view')
        ->name('inventory.transfers.index');

    Route::livewire('/inventory/transfers/create', 'inventory.transfers.create')
        ->middleware('can:inventory.adjust')
        ->name('inventory.transfers.create');

    Route::livewire('/inventory/locations', 'inventory.locations.index')
        ->middleware('can:inventory.view')
        ->name('inventory.locations.index');

    Route::livewire('/inventory/locations/{location}', 'inventory.locations.show')
        ->middleware('can:inventory.view')
        ->name('inventory.locations.show');

    Route::livewire('/inventory/transfers/{transfer}', 'inventory.transfers.show')
        ->middleware('can:inventory.view')
        ->name('inventory.transfers.show');

    Route::livewire('/delivery-agents', 'inventory.delivery-agents.index')
        ->middleware('can:delivery.view')
        ->name('delivery-agents.index');

    Route::livewire('/delivery-agents/{deliveryAgent}', 'inventory.delivery-agents.show')
        ->middleware('can:delivery.view')
        ->name('delivery-agents.show');

    Route::livewire('/remittances', 'remittances.index')
        ->middleware('can:remittance.view')
        ->name('remittances.index');

    Route::livewire('/remittances/{deliveryAgent}', 'remittances.show')
        ->middleware('can:remittance.view')
        ->name('remittances.show');

    Route::view('/reports', 'reports.index')
        ->middleware('can:reports.view')
        ->name('reports.index');

    Route::livewire('/reports/sales', 'reports.sales')
        ->middleware('can:reports.view')
        ->name('reports.sales');

    Route::livewire('/reports/delivery', 'reports.delivery')
        ->middleware('can:reports.view')
        ->name('reports.delivery');

    Route::livewire('/reports/product', 'reports.product')
        ->middleware('can:reports.view')
        ->name('reports.product');

    Route::livewire('/reports/offer', 'reports.offer')
        ->middleware('can:reports.view')
        ->name('reports.offer');

    Route::livewire('/reports/customer', 'reports.customer')
        ->middleware('can:reports.view')
        ->name('reports.customer');

    Route::livewire('/reports/marketing', 'reports.marketing')
        ->middleware('can:reports.view')
        ->name('reports.marketing');

    Route::livewire('/reports/inventory', 'reports.inventory')
        ->middleware('can:reports.view')
        ->name('reports.inventory');

    Route::livewire('/settings/business', 'settings.business')
        ->middleware('can:settings.update')
        ->name('settings.business');

    Route::livewire('/settings/profile', 'settings.profile')
        ->name('settings.profile');

    // Payroll
    Route::livewire('/payroll', 'payroll.index')
        ->middleware('can:payroll.view')
        ->name('payroll.index');

    // Finance
    Route::livewire('/finance', 'finance.index')
        ->middleware('can:finance.view')
        ->name('finance.index');

    Route::livewire('/finance/income', 'finance.income')
        ->middleware('can:finance.view')
        ->name('finance.income');

    Route::livewire('/finance/expenses', 'finance.expenses')
        ->middleware('can:finance.view')
        ->name('finance.expenses');

    Route::livewire('/finance/categories', 'finance.categories')
        ->middleware('can:finance.view')
        ->name('finance.categories');

    Route::livewire('/finance/income/create', 'finance.income-create')
        ->middleware('can:finance.create')
        ->name('finance.income.create');

    Route::livewire('/finance/income/{transaction}/edit', 'finance.income-edit')
        ->middleware('can:finance.update')
        ->name('finance.income.edit');

    Route::livewire('/finance/expenses/create', 'finance.expense-create')
        ->middleware('can:finance.create')
        ->name('finance.expenses.create');

    Route::livewire('/finance/expenses/{transaction}/edit', 'finance.expense-edit')
        ->middleware('can:finance.update')
        ->name('finance.expenses.edit');

    Route::livewire('/users', 'users.index')
        ->middleware('can:users.view')
        ->name('users.index');

    Route::livewire('/users/create', 'users.create')
        ->middleware('can:users.create')
        ->name('users.create');

    Route::livewire('/users/{user}/edit', 'users.edit')
        ->middleware('can:users.update')
        ->name('users.edit');

    Route::livewire('/roles', 'roles.index')
        ->middleware('can:roles.view')
        ->name('roles.index');

    Route::livewire('/roles/create', 'roles.create')
        ->middleware('can:roles.create')
        ->name('roles.create');

    Route::livewire('/roles/{role}/edit', 'roles.edit')
        ->middleware('can:roles.update')
        ->name('roles.edit');

    Route::livewire('/permissions', 'permissions.index')
        ->middleware('can:roles.view')
        ->name('permissions.index');

    Route::livewire('/settings/order-assignment', 'settings.order-assignment')
        ->middleware('can:orders.assignment.manage')
        ->name('settings.order-assignment');

    Route::livewire('/settings/order-notifications', 'settings.order-notifications')
        ->middleware('can:settings.update')
        ->name('settings.order-notifications');
    
    Route::livewire('/settings/webhooks', 'settings.webhooks')
    ->middleware('can:settings.update')
    ->name('settings.webhooks');

    Route::livewire('/settings/webhooks/{webhook}/logs', 'settings.webhooks.logs')
    ->middleware('can:settings.update')
    ->name('settings.webhooks.logs');
});
// require __DIR__ . '/settings.php';
