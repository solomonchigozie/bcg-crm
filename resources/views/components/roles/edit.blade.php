<?php

use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

new
    #[Layout('components.layouts.app')]
    class extends Component
    {
        public Role $role;

        public string $name = '';

        public string $description = '';

        public array $selectedPermissions = [];

        public function mount(Role $role): void
        {
            abort_unless(
                $role->guard_name === 'web',
                404
            );

            $this->role = $role;

            /*
        |--------------------------------------------------------------------------
        | Owner is protected
        |--------------------------------------------------------------------------
        */

            if ($this->role->name === 'Owner') {
                abort_unless(
                    auth()->user()->can('roles.view'),
                    403
                );
            } else {
                abort_unless(
                    auth()->user()->can('roles.update'),
                    403
                );
            }

            $this->name = $role->name;

            $this->selectedPermissions = $role
                ->permissions()
                ->pluck('permissions.id')
                ->map(fn($id) => (int) $id)
                ->toArray();
        }

        public function save(): void
        {
            abort_unless(auth()->user()->can('roles.update'), 403);

            /*
        |--------------------------------------------------------------------------
        | Owner protection
        |--------------------------------------------------------------------------
        */

            if ($this->role->name === 'Owner') {
                session()->flash(
                    'error',
                    'The Owner role is protected and cannot be modified.'
                );

                return;
            }

            $validated = $this->validate([
                'name' => [
                    'required',
                    'string',
                    'max:100',
                    'regex:/^[A-Za-z0-9][A-Za-z0-9 _-]*$/',
                ],
                'description' => [
                    'nullable',
                    'string',
                    'max:500',
                ],
                'selectedPermissions' => [
                    'array',
                ],
                'selectedPermissions.*' => [
                    'integer',
                    'exists:permissions,id',
                ],
            ]);

            $roleName = trim($validated['name']);

            $duplicate = Role::query()
                ->where('guard_name', 'web')
                ->where('name', $roleName)
                ->whereKeyNot($this->role->id)
                ->exists();

            if ($duplicate) {
                $this->addError(
                    'name',
                    'A role with this name already exists.'
                );

                return;
            }

            DB::transaction(function () use ($roleName, $validated) {

                $this->role->update([
                    'name' => $roleName,
                ]);

                $descriptions = config('permission_descriptions', []);

            $permissions = Permission::query()
                    ->where('guard_name', 'web')
                    ->whereIn(
                        'id',
                        $validated['selectedPermissions'] ?? []
                    )
                    ->get();

                $this->role->syncPermissions($permissions);
            });

            /*
        |--------------------------------------------------------------------------
        | Force users with this role to re-authenticate
        |--------------------------------------------------------------------------
        |
        | Role permissions have changed. Every user assigned this role should
        | have their current sessions invalidated.
        |
        */

            $users = $this->role
                ->users()
                ->get();

            foreach ($users as $user) {
                $user->increment('session_version');
            }

            session()->flash(
                'success',
                'Role updated successfully. Users assigned to this role will need to log in again.'
            );

            $this->redirect(
                route('roles.index'),
                navigate: true
            );
        }

        public function render()
        {
            $descriptions = config('permission_descriptions', []);

            $permissions = Permission::query()
                ->where('guard_name', 'web')
                ->orderBy('name')
                ->get()
                ->each(function ($permission) use ($descriptions) {
                    $permission->description = $descriptions[$permission->name]
                        ?? 'No description has been added for this permission yet.';
                })
                ->groupBy(function ($permission) {
                    return explode('.', $permission->name)[0];
                });

            return $this->view([
                'permissions' => $permissions,
            ]);
        }
    };
?>

<div class="mx-auto max-w-5xl space-y-6">

    {{-- Header --}}
    <div class="flex items-center gap-3">

        <a
            href="{{ route('roles.index') }}"
            wire:navigate
            class="flex h-10 w-10 items-center justify-center rounded-xl border border-border bg-white text-muted transition hover:bg-surface">
            ←
        </a>

        <div>

            <div class="flex items-center gap-2 text-sm text-muted">
                <span>User Management</span>
                <span>/</span>
                <span>Roles</span>
                <span>/</span>
                <span class="font-medium text-accent">
                    Edit
                </span>
            </div>

            <div class="mt-1 flex items-center gap-3">

                <h1 class="text-2xl font-bold text-accent">
                    Edit {{ $role->name }}
                </h1>

                @if ($role->name === 'Owner')
                <span class="rounded-full bg-secondary-light px-2.5 py-1 text-xs font-bold text-secondary">
                    Protected
                </span>
                @endif

            </div>

            <p class="mt-1 text-sm text-muted">
                Update this role's permissions.
            </p>

        </div>

    </div>

    @if (session('error'))
    <div class="rounded-xl border border-danger/20 bg-red-50 px-4 py-3 text-sm font-medium text-danger">
        {{ session('error') }}
    </div>
    @endif

    {{-- Owner protection --}}
    @if ($role->name === 'Owner')

    <div class="rounded-2xl border border-secondary/20 bg-secondary-light p-5">

        <div class="flex gap-3">

            <div class="mt-0.5 text-secondary">
                <svg
                    class="h-5 w-5"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24">
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="1.8"
                        d="M12 9v4m0 4h.01M10.3 3.5 2.9 16a2 2 0 0 0 1.73 3h14.74a2 2 0 0 0 1.73-3L13.7 3.5a2 2 0 0 0-3.4 0Z" />
                </svg>
            </div>

            <div>

                <p class="font-bold text-secondary">
                    Owner role is protected
                </p>

                <p class="mt-1 text-sm text-secondary/80">
                    The Owner role cannot be renamed or have its permissions changed.
                </p>

            </div>

        </div>

    </div>

    @else

    <form wire:submit="save" class="space-y-6">

        {{-- Role information --}}
        <div class="rounded-2xl border border-border bg-white shadow-sm">

            <div class="border-b border-border px-6 py-5">

                <h2 class="font-bold text-accent">
                    Role Information
                </h2>

                <p class="mt-1 text-sm text-muted">
                    Update the role name and description.
                </p>

            </div>

            <div class="grid gap-5 p-6 md:grid-cols-2">

                <div>

                    <label class="mb-2 block text-sm font-semibold text-accent">
                        Role Name <span class="text-danger">*</span>
                    </label>

                    <input
                        type="text"
                        wire:model="name"
                        class="w-full rounded-xl border border-border bg-white px-4 py-3 text-sm text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary-light">

                    @error('name')
                    <p class="mt-1.5 text-xs font-medium text-danger">
                        {{ $message }}
                    </p>
                    @enderror

                </div>

                <div>

                    <label class="mb-2 block text-sm font-semibold text-accent">
                        Description
                    </label>

                    <input
                        type="text"
                        wire:model="description"
                        placeholder="Short description of this role"
                        class="w-full rounded-xl border border-border bg-white px-4 py-3 text-sm text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary-light">

                    @error('description')
                    <p class="mt-1.5 text-xs font-medium text-danger">
                        {{ $message }}
                    </p>
                    @enderror

                </div>

            </div>

        </div>

        {{-- Permissions --}}
        <div class="rounded-2xl border border-border bg-white shadow-sm">

            <div class="border-b border-border px-6 py-5">

                <h2 class="font-bold text-accent">
                    Permissions
                </h2>

                <p class="mt-1 text-sm text-muted">
                    Choose exactly what users with this role can access.
                </p>

            </div>

            <div class="divide-y divide-border">

                @foreach ($permissions as $group => $groupPermissions)

                <div class="p-6">

                    <h3 class="mb-4 text-sm font-bold capitalize text-accent">
                        {{ str_replace('_', ' ', $group) }}
                    </h3>

                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">

                        @foreach ($groupPermissions as $permission)

                        <label
                            class="flex cursor-pointer items-start gap-3 rounded-xl border border-border bg-surface p-3 transition hover:border-primary/40 hover:bg-primary-light/30">

                            <input
                                type="checkbox"
                                wire:model="selectedPermissions"
                                value="{{ $permission->id }}"
                                class="mt-0.5 h-4 w-4 rounded border-gray-300 text-primary focus:ring-primary">

                            <span class="min-w-0">

                                <span class="block text-sm font-semibold text-accent">
                                    {{ $permission->name }}
                                </span>

                                <span class="mt-1 block text-xs leading-5 text-muted">
                                    {{ $permission->description }}
                                </span>

                            </span>

                        </label>

                        @endforeach

                    </div>

                </div>

                @endforeach

            </div>

        </div>

        {{-- Actions --}}
        <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">

            <a
                href="{{ route('roles.index') }}"
                wire:navigate
                class="inline-flex items-center justify-center rounded-xl border border-border bg-white px-5 py-3 text-sm font-bold text-accent transition hover:bg-surface">
                Cancel
            </a>

            <button
                type="submit"
                wire:loading.attr="disabled"
                class="inline-flex items-center justify-center rounded-xl bg-primary px-5 py-3 text-sm font-bold text-white shadow-sm transition hover:bg-primary-dark disabled:cursor-not-allowed disabled:opacity-60">
                <span wire:loading.remove>
                    Save Changes
                </span>

                <span wire:loading>
                    Saving...
                </span>
            </button>

        </div>

    </form>

    @endif

</div>