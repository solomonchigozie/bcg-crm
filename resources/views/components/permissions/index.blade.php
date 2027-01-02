<?php

use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Spatie\Permission\Models\Permission;

new #[Layout('components.layouts.app')] class extends \Livewire\Component
{
    public string $search = '';

    private function permissionDescriptions(): array
    {
        return [
            'dashboard.view' => 'Allows the user to open the main dashboard and view its business overview and summary metrics.',
            'sales_rep.access' => 'Identifies the user as a sales representative and makes them eligible for sales-rep assignment and sales performance tracking.',
            'sales_reps.view' => 'Allows the user to view the sales representatives team, performance dashboard and individual sales-rep records.',
            'orders.view' => 'Allows the user to view orders and open their details.',
            'orders.create' => 'Allows the user to create new customer orders.',
            'orders.update' => 'Allows the user to edit order information. This does not automatically grant permission to process order statuses.',
            'orders.delete' => 'Allows the user to delete orders.',
            'orders.assignment.manage' => 'Allows the user to manage order-assignment settings, including automatic assignment rules.',
            'orders.assign' => 'Allows the user to assign or reassign orders to sales representatives or other eligible team members.',
            'orders.view_all' => 'Allows the user to view all orders, including orders outside their own assigned workload.',
            'orders.process' => 'Allows the user to process orders and perform the order workflow actions available to their account.',
            'orders.delivery_fee.update' => 'Allows the user to enter or change the delivery fee recorded against an order.',
            'customers.view' => 'Allows the user to view the customer directory and customer profiles.',
            'customers.create' => 'Allows the user to add new customers.',
            'customers.update' => 'Allows the user to edit existing customer information.',
            'products.view' => 'Allows the user to view the product catalogue and product details.',
            'products.create' => 'Allows the user to add products to the catalogue.',
            'products.update' => 'Allows the user to edit existing product information.',
            'products.delete' => 'Allows the user to delete products.',
            'offers.view' => 'Allows the user to view offers and their product/package configurations.',
            'offers.create' => 'Allows the user to create new offers.',
            'offers.update' => 'Allows the user to edit existing offers.',
            'offers.delete' => 'Allows the user to delete offers.',
            'inventory.view' => 'Allows the user to view stock levels, stock locations, inventory movements and inventory reports.',
            'inventory.adjust' => 'Allows the user to make stock adjustments, such as correcting physical quantities.',
            'delivery.view' => 'Allows the user to view delivery operations and delivery-agent information.',
            'delivery.manage' => 'Allows the user to manage delivery operations, including delivery-agent assignments and related actions.',
            'remittance.view' => 'Allows the user to view remittance records and see amounts awaiting reconciliation from delivery agents.',
            'remittance.manage' => 'Allows the user to reconcile and mark delivery-agent remittances as completed, including recording the applicable delivery fee.',
            'reports.view' => 'Allows the user to access business reports and view sales, delivery, product, customer, offer and inventory performance.',
            'settings.view' => 'Allows the user to view business and system settings.',
            'settings.update' => 'Allows the user to change business and system settings.',
            'users.manage' => 'Legacy broad user-management permission. Use the individual users and roles permissions to control access more precisely.',
            'finance.view' => 'Allows the user to view income, expenses, finance transactions and financial summaries.',
            'finance.create' => 'Allows the user to record new income and expense transactions.',
            'finance.update' => 'Allows the user to edit eligible finance transactions.',
            'finance.delete' => 'Allows the user to delete eligible finance transactions.',
            'payroll.view' => 'Allows the user to view pay rates, payroll drafts, processed payroll and payroll history.',
            'payroll.rates.manage' => 'Allows the user to create and change staff pay rates and payroll incentive settings.',
            'payroll.process' => 'Allows the user to refresh draft payroll calculations and finalise payroll, which also records the payroll expense in Finance.',
            'users.view' => 'Allows the user to view the staff directory and individual user profiles.',
            'users.create' => 'Allows the user to create staff user accounts.',
            'users.update' => 'Allows the user to edit staff user details and account settings.',
            'users.delete' => 'Allows the user to delete staff user accounts.',
            'roles.view' => 'Allows the user to view roles and the permissions assigned to each role.',
            'roles.create' => 'Allows the user to create new roles.',
            'roles.update' => 'Allows the user to edit roles and change the permissions granted by those roles.',
            'roles.delete' => 'Allows the user to delete roles.',
        ];
    }

    public function render()
    {
        $descriptions = $this->permissionDescriptions();

        $permissions = Permission::query()
            ->where('guard_name', 'web')
            ->withCount('roles')
            ->orderBy('name')
            ->get()
            ->each(function ($permission) use ($descriptions) {
                $permission->description = $descriptions[$permission->name]
                    ?? 'No description has been added for this permission yet.';
            })
            ->when($this->search !== '', function ($permissions) {
                $search = Str::lower(trim($this->search));

                return $permissions->filter(function ($permission) use ($search) {
                    return Str::contains(Str::lower($permission->name), $search)
                        || Str::contains(Str::lower($permission->description), $search);
                })->values();
            });

        $groupedPermissions = $permissions->groupBy(function ($permission) {
            return Str::before($permission->name, '.');
        });

        return $this->view([
            'permissions' => $permissions,
            'groupedPermissions' => $groupedPermissions,
        ]);
    }
};
?>

<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">

        <div>
            <div class="flex items-center gap-2 text-sm text-gray-500">
                <a href="{{ route('users.index') }}"
                    class="hover:text-gray-700">
                    User Management
                </a>

                <span>/</span>

                <span class="text-gray-700">Permissions</span>
            </div>

            <h1 class="mt-2 text-2xl font-semibold text-gray-900">
                Permissions
            </h1>

            <p class="mt-1 text-sm text-gray-500">
                Understand what each permission allows before assigning it to a role.
            </p>
        </div>

    </div>

    {{-- Search --}}
    <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">

        <div class="relative max-w-md">

            <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                <svg class="h-5 w-5 text-gray-400"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24">
                    <path stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="m21 21-4.35-4.35m0 0A7.5 7.5 0 1 0 6.04 6.04a7.5 7.5 0 0 0 10.61 10.61Z" />
                </svg>
            </div>

            <input
                type="text"
                wire:model.live.debounce.300ms="search"
                placeholder="Search by permission or description..."
                class="w-full rounded-lg border border-gray-300 bg-white py-2.5 pl-10 pr-4 text-sm text-gray-900 placeholder-gray-400 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20">

        </div>

    </div>

    {{-- Permissions --}}
    <div class="space-y-6">

        @forelse($groupedPermissions as $group => $groupPermissions)

        <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">

            {{-- Group Header --}}
            <div class="border-b border-gray-200 bg-gray-50 px-5 py-4">

                <div class="flex items-center justify-between">

                    <div>
                        <h2 class="text-base font-semibold capitalize text-gray-900">
                            {{ $group }}
                        </h2>

                        <p class="mt-1 text-xs text-gray-500">
                            {{ $groupPermissions->count() }}
                            {{ Str::plural('permission', $groupPermissions->count()) }}
                        </p>
                    </div>

                </div>

            </div>

            {{-- Permission Rows --}}
            <div class="divide-y divide-gray-100">

                @foreach($groupPermissions as $permission)

                <div class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">

                    <div class="min-w-0">
                        <p class="font-medium text-gray-900">
                            {{ $permission->name }}
                        </p>

                        <p class="mt-1 max-w-3xl text-sm leading-6 text-gray-600">
                            {{ $permission->description }}
                        </p>

                        <p class="mt-1 text-xs text-gray-400">
                            Guard: {{ $permission->guard_name }}
                        </p>
                    </div>

                    <div class="flex shrink-0 items-center gap-3">

                        <span class="inline-flex items-center rounded-full bg-gray-100 px-3 py-1 text-xs font-medium text-gray-700">
                            {{ $permission->roles_count }}
                            {{ Str::plural('role', $permission->roles_count) }}
                        </span>

                    </div>

                </div>

                @endforeach

            </div>

        </div>

        @empty

        <div class="rounded-xl border border-gray-200 bg-white px-6 py-12 text-center shadow-sm">

            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-gray-100">
                <svg class="h-6 w-6 text-gray-400"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24">
                    <path stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M9 12h6m-3-3v6m9-3a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                </svg>
            </div>

            <h3 class="mt-4 text-sm font-semibold text-gray-900">
                No permissions found
            </h3>

            <p class="mt-1 text-sm text-gray-500">
                Try adjusting your search.
            </p>

        </div>

        @endforelse

    </div>


</div>