<?php

use Livewire\Attributes\Layout;
use Livewire\WithPagination;
use Livewire\Component;
use Spatie\Permission\Models\Role;

new
    #[Layout('components.layouts.app')]
    class extends Component
    {
        use WithPagination;

        public string $search = '';

        public function updatedSearch(): void
        {
            $this->resetPage();
        }

        public function delete(int $id): void
        {
            abort_unless(auth()->user()->can('roles.delete'), 403);

            $role = Role::withCount('users')->findOrFail($id);

            if ($role->name === 'Owner') {
                session()->flash(
                    'error',
                    'The Owner role cannot be deleted.'
                );

                return;
            }

            if ($role->users_count > 0) {
                session()->flash(
                    'error',
                    'This role cannot be deleted because it is assigned to users.'
                );

                return;
            }

            $role->delete();

            session()->flash(
                'success',
                'Role deleted successfully.'
            );
        }

        public function render()
        {
            $roles = Role::query()
                ->withCount('users')
                ->with('permissions')
                ->where('guard_name', 'web')
                ->when($this->search !== '', function ($query) {
                    $query->where(
                        'name',
                        'like',
                        '%' . $this->search . '%'
                    );
                })
                ->orderBy('name')
                ->paginate(10);

            return $this->view([
                'roles' => $roles,
            ]);
        }
    };
?>

<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">

        <div>
            <div class="flex items-center gap-2 text-sm text-muted">
                <span>User Management</span>
                <span>/</span>
                <span class="font-medium text-accent">Roles</span>
            </div>

            <h1 class="mt-2 text-2xl font-extrabold tracking-tight text-accent sm:text-3xl">
                Roles
            </h1>

            <p class="mt-1 text-sm text-muted">
                Manage user roles and control what each role can access.
            </p>
        </div>

        @can('roles.create')
        <a
            href="{{ route('roles.create') }}"
            wire:navigate
            class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-primary-dark focus:outline-none focus:ring-2 focus:ring-primary/30">
            <svg
                class="h-5 w-5"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24">
                <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="2"
                    d="M12 4v16m8-8H4" />
            </svg>

            Add Role
        </a>
        @endcan

    </div>

    {{-- Flash messages --}}
    @if (session('success'))
    <div class="rounded-xl border border-secondary/20 bg-secondary-light px-4 py-3 text-sm font-medium text-secondary">
        {{ session('success') }}
    </div>
    @endif

    @if (session('error'))
    <div class="rounded-xl border border-danger/20 bg-red-50 px-4 py-3 text-sm font-medium text-danger">
        {{ session('error') }}
    </div>
    @endif

    {{-- Search --}}
    <div class="rounded-2xl border border-border bg-white p-4 shadow-sm">

        <div class="relative w-full lg:max-w-md">

            <svg
                class="pointer-events-none absolute left-3 top-1/2 h-5 w-5 -translate-y-1/2 text-muted-light"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24">
                <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="1.8"
                    d="m21 21-4.35-4.35m1.35-5.65a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z" />
            </svg>

            <input
                wire:model.live.debounce.300ms="search"
                type="search"
                placeholder="Search roles..."
                class="w-full rounded-xl border border-border bg-surface py-2.5 pl-10 pr-4 text-sm text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary-light">

        </div>

    </div>

    {{-- Roles --}}
    <div class="rounded-2xl border border-border bg-white shadow-sm">

        <div class="overflow-x-auto">

            <table class="w-full min-w-[850px]">

                <thead>
                    <tr class="border-b border-border bg-surface">

                        <th class="px-6 py-4 text-left text-xs font-bold uppercase tracking-wide text-muted">
                            Role
                        </th>

                        <th class="px-6 py-4 text-left text-xs font-bold uppercase tracking-wide text-muted">
                            Users
                        </th>

                        <th class="px-6 py-4 text-left text-xs font-bold uppercase tracking-wide text-muted">
                            Permissions
                        </th>

                        <th class="px-6 py-4 text-right text-xs font-bold uppercase tracking-wide text-muted">
                            Actions
                        </th>

                    </tr>
                </thead>

                <tbody class="divide-y divide-border">

                    @forelse ($roles as $role)

                    <tr class="transition hover:bg-surface/50">

                        {{-- Role --}}
                        <td class="px-6 py-4">

                            <div class="flex items-center gap-3">

                                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary-light text-sm font-bold text-primary">
                                    {{ strtoupper(substr($role->name, 0, 1)) }}
                                </div>

                                <div>

                                    <div class="flex items-center gap-2">

                                        <p class="font-bold text-accent">
                                            {{ $role->name }}
                                        </p>

                                        @if ($role->name === 'Owner')
                                        <span class="rounded-full bg-secondary-light px-2.5 py-1 text-[11px] font-bold text-secondary">
                                            Protected
                                        </span>
                                        @endif

                                    </div>

                                    <p class="mt-0.5 text-xs text-muted">
                                        {{ $role->guard_name }} guard
                                    </p>

                                </div>

                            </div>

                        </td>

                        {{-- Users --}}
                        <td class="px-6 py-4">

                            <span class="inline-flex rounded-full bg-surface px-3 py-1.5 text-xs font-bold text-accent">
                                {{ $role->users_count }}
                                {{ Str::plural('user', $role->users_count) }}
                            </span>

                        </td>

                        {{-- Permissions --}}
                        <td class="px-6 py-4">

                            @if ($role->permissions->count())

                            <div class="flex max-w-xl flex-wrap gap-1.5">

                                @foreach ($role->permissions->take(5) as $permission)

                                <span class="rounded-lg bg-surface px-2.5 py-1 text-[11px] font-semibold text-muted">
                                    {{ $permission->name }}
                                </span>

                                @endforeach

                                @if ($role->permissions->count() > 5)

                                <span class="rounded-lg bg-primary-light px-2.5 py-1 text-[11px] font-bold text-primary">
                                    +{{ $role->permissions->count() - 5 }} more
                                </span>

                                @endif

                            </div>

                            @else

                            <span class="text-sm text-muted">
                                No permissions
                            </span>

                            @endif

                        </td>

                        {{-- Actions --}}
                        <td class="px-6 py-4">

                            <div class="flex items-center justify-end gap-2">

                                @can('roles.update')

                                @if ($role->name !== 'Owner')

                                <a
                                    href="{{ route('roles.edit', $role) }}"
                                    wire:navigate
                                    class="rounded-lg bg-primary-light px-3 py-2 text-xs font-bold text-primary transition hover:bg-orange-100">
                                    Edit
                                </a>

                                @else

                                <span class="rounded-lg bg-surface px-3 py-2 text-xs font-semibold text-muted">
                                    Protected
                                </span>

                                @endif

                                @endcan

                                @can('roles.delete')

                                @if ($role->name !== 'Owner')

                                <button
                                    type="button"
                                    wire:click="delete({{ $role->id }})"
                                    wire:confirm="Are you sure you want to delete this role?"
                                    class="rounded-lg px-3 py-2 text-xs font-bold text-danger transition hover:bg-red-50">
                                    Delete
                                </button>

                                @endif

                                @endcan

                            </div>

                        </td>

                    </tr>

                    @empty

                    <tr>

                        <td colspan="4" class="px-6 py-16 text-center">

                            <div class="mx-auto max-w-sm">

                                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-surface text-muted">
                                    <svg
                                        class="h-7 w-7"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="1.8"
                                            d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m9-10a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm7 2v6m3-3h-6" />
                                    </svg>
                                </div>

                                <h3 class="mt-4 font-bold text-accent">
                                    No roles found
                                </h3>

                                <p class="mt-1 text-sm text-muted">
                                    Create your first role to define access for your team.
                                </p>

                            </div>

                        </td>

                    </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        @if ($roles->hasPages())

        <div class="border-t border-border px-6 py-4">
            {{ $roles->links() }}
        </div>

        @endif

    </div>

</div>