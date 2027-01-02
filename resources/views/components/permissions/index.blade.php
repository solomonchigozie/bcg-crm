<?php

use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Spatie\Permission\Models\Permission;

new #[Layout('components.layouts.app')] class extends \Livewire\Component
{
    public string $search = '';

    public function render()
    {
        $descriptions = config('permission_descriptions', []);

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