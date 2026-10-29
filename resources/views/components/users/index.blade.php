<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\WithPagination;

new #[Layout('components.layouts.app')] class extends \Livewire\Component {
    use WithPagination;

    public string $search = '';
    public string $role = '';
    public string $status = '';

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingRole(): void
    {
        $this->resetPage();
    }

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    public function toggleStatus(int $id): void
    {
        abort_unless(auth()->user()->can('users.update'), 403);

        $user = \App\Models\User::findOrFail($id);

        if ($user->id === auth()->id()) {
            session()->flash(
                'error',
                'You cannot deactivate your own account.'
            );

            return;
        }

        if ($user->hasRole('Owner')) {
            session()->flash(
                'error',
                'The Owner account cannot be deactivated.'
            );

            return;
        }

        $security = app(\App\Services\UserSecurityService::class);

        if ($user->is_active) {
            $security->deactivate($user);

            session()->flash(
                'success',
                "{$user->name} has been deactivated and logged out."
            );
        } else {
            $security->activate($user);

            session()->flash(
                'success',
                "{$user->name} has been activated."
            );
        }
    }

    public function delete(int $id): void
    {
        abort_unless(Auth::user()->can('users.delete'), 403);

        $user = User::query()->findOrFail($id);

        if ($user->id === Auth::id()) {
            session()->flash('error', 'You cannot delete your own account.');

            return;
        }

        if ($user->hasRole('Owner')) {
            session()->flash('error', 'The Owner account cannot be deleted.');

            return;
        }

        $user->delete();

        session()->flash('success', 'User deleted successfully.');
    }

    public function with(): array
    {
        $query = User::query()
            ->with('roles');

        if (trim($this->search) !== '') {
            $search = '%' . trim($this->search) . '%';

            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', $search)
                    ->orWhere('email', 'like', $search);
            });
        }

        if ($this->role !== '') {
            $query->whereHas('roles', function ($q) {
                $q->where('name', $this->role);
            });
        }

        if ($this->status === 'active') {
            $query->where('is_active', true);
        }

        if ($this->status === 'inactive') {
            $query->where('is_active', false);
        }

        return [
            'users' => $query
                ->latest()
                ->paginate(15),

            'roles' => \Spatie\Permission\Models\Role::query()
                ->where('guard_name', 'web')
                ->orderBy('name')
                ->get(),
        ];
    }
};
?>

<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">

        <div>
            <h1 class="text-2xl font-bold tracking-tight text-accent">
                Users
            </h1>

            <p class="mt-1 text-sm text-muted">
                Manage staff accounts and their system access.
            </p>
        </div>

        @can('users.create')
        <a
            href="{{ route('users.create') }}"
            wire:navigate
            class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-dark">
            <svg
                class="h-4 w-4"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24">
                <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="2"
                    d="M12 4v16m8-8H4" />
            </svg>

            Add User
        </a>
        @endcan

    </div>

    {{-- Flash Messages --}}
    @if (session()->has('success'))
    <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-medium text-green-700">
        {{ session('success') }}
    </div>
    @endif

    @if (session()->has('error'))
    <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
        {{ session('error') }}
    </div>
    @endif

    {{-- Filters --}}
    <div class="rounded-2xl border border-border bg-surface p-4 shadow-sm">

        <div class="grid grid-cols-1 gap-3 md:grid-cols-3">

            {{-- Search --}}
            <div class="relative">

                <svg
                    class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24">
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="m21 21-4.35-4.35m1.35-5.65a7 7 0 1 1-14 0 7 7 0 0 1 14 0Z" />
                </svg>

                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Search name or email..."
                    class="w-full rounded-xl border border-border bg-white py-2.5 pl-10 pr-4 text-sm text-accent placeholder:text-muted-light outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/10">

            </div>

            {{-- Role --}}
            <select
                wire:model.live="role"
                class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/10">
                <option value="">
                    All Roles
                </option>

                @foreach ($roles as $availableRole)
                <option value="{{ $availableRole->name }}">
                    {{ $availableRole->name }}
                </option>
                @endforeach
            </select>

            {{-- Status --}}
            <select
                wire:model.live="status"
                class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/10">
                <option value="">
                    All Statuses
                </option>

                <option value="active">
                    Active
                </option>

                <option value="inactive">
                    Inactive
                </option>
            </select>

        </div>

    </div>

    {{-- Desktop Table --}}
    <div class="hidden overflow-hidden rounded-2xl border border-border bg-surface shadow-sm lg:block">

        <div class="overflow-x-auto">

            <table class="min-w-full divide-y divide-border">

                <thead class="bg-surface-muted">
                    <tr>

                        <th class="px-5 py-3 text-left text-xs font-bold uppercase tracking-wider text-muted">
                            User
                        </th>

                        <th class="px-5 py-3 text-left text-xs font-bold uppercase tracking-wider text-muted">
                            Role
                        </th>

                        <th class="px-5 py-3 text-center text-xs font-bold uppercase tracking-wider text-muted">
                            Status
                        </th>

                        <th class="px-5 py-3 text-left text-xs font-bold uppercase tracking-wider text-muted">
                            Joined
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-bold uppercase tracking-wider text-muted">
                            Actions
                        </th>

                    </tr>
                </thead>

                <tbody class="divide-y divide-border bg-white">

                    @forelse ($users as $user)

                    <tr class="transition hover:bg-surface-muted">

                        {{-- User --}}
                        <td class="px-5 py-4">

                            <div class="flex items-center gap-3">

                                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-primary-light text-sm font-bold text-primary">
                                    {{ strtoupper(substr($user->name, 0, 1)) }}
                                </div>

                                <div class="min-w-0">

                                    <p class="font-semibold text-accent">
                                        {{ $user->name }}

                                        @if ($user->id === Auth::id())
                                        <span class="ml-1 text-xs font-medium text-muted">
                                            (You)
                                        </span>
                                        @endif
                                    </p>

                                    <p class="mt-0.5 truncate text-sm text-muted">
                                        {{ $user->email }}
                                    </p>

                                </div>

                            </div>

                        </td>

                        {{-- Role --}}
                        <td class="px-5 py-4">

                            @forelse ($user->roles as $userRole)

                            <span class="inline-flex rounded-lg bg-surface-muted px-2.5 py-1 text-xs font-semibold text-accent">
                                {{ $userRole->name }}
                            </span>

                            @empty

                            <span class="text-sm text-muted">
                                No role
                            </span>

                            @endforelse

                        </td>

                        {{-- Status --}}
                        <td class="px-5 py-4 text-center">

                            @if ($user->is_active)

                            <span class="inline-flex rounded-lg bg-green-50 px-2.5 py-1 text-xs font-semibold text-green-700">
                                Active
                            </span>

                            @else

                            <span class="inline-flex rounded-lg bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-600">
                                Inactive
                            </span>

                            @endif

                        </td>

                        {{-- Joined --}}
                        <td class="whitespace-nowrap px-5 py-4 text-sm text-muted">
                            {{ $user->created_at?->format('d M Y') ?? '—' }}
                        </td>

                        {{-- Actions --}}
                        <td class="px-5 py-4">

                            <div class="flex justify-end gap-2">

                                @can('users.update')

                                <a
                                    href="{{ route('users.edit', $user) }}"
                                    wire:navigate
                                    class="rounded-lg border border-border px-3 py-1.5 text-xs font-semibold text-accent transition hover:bg-surface-muted">
                                    Edit
                                </a>

                                @if ($user->id !== Auth::id() && ! $user->hasRole('Owner'))

                                <button
                                    type="button"
                                    wire:click="toggleStatus({{ $user->id }})"
                                    class="rounded-lg border border-border px-3 py-1.5 text-xs font-semibold text-accent transition hover:bg-surface-muted">
                                    {{ $user->is_active ? 'Deactivate' : 'Activate' }}
                                </button>

                                @endif

                                @endcan

                                @can('users.delete')

                                @if ($user->id !== Auth::id() && ! $user->hasRole('Owner'))

                                <button
                                    type="button"
                                    wire:click="delete({{ $user->id }})"
                                    wire:confirm="Are you sure you want to delete this user?"
                                    class="rounded-lg border border-red-200 px-3 py-1.5 text-xs font-semibold text-red-600 transition hover:bg-red-50">
                                    Delete
                                </button>

                                @endif

                                @endcan

                            </div>

                        </td>

                    </tr>

                    @empty

                    <tr>
                        <td colspan="5" class="px-5 py-12 text-center">

                            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-surface-muted">
                                <svg
                                    class="h-6 w-6 text-muted"
                                    fill="none"
                                    stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="2"
                                        d="M12 8v4l3 2m6-2a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                </svg>
                            </div>

                            <p class="mt-3 text-sm font-semibold text-accent">
                                No users found
                            </p>

                            <p class="mt-1 text-sm text-muted">
                                Try changing your search or filters.
                            </p>

                        </td>
                    </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        @if ($users->hasPages())
        <div class="border-t border-border px-5 py-4">
            {{ $users->links() }}
        </div>
        @endif

    </div>

    {{-- Mobile --}}
    <div class="space-y-3 lg:hidden">

        @forelse ($users as $user)

        <div class="rounded-2xl border border-border bg-surface p-4 shadow-sm">

            <div class="flex items-start gap-3">

                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-primary-light text-sm font-bold text-primary">
                    {{ strtoupper(substr($user->name, 0, 1)) }}
                </div>

                <div class="min-w-0 flex-1">

                    <div class="flex items-start justify-between gap-3">

                        <div>
                            <p class="font-semibold text-accent">
                                {{ $user->name }}
                            </p>

                            <p class="mt-0.5 break-all text-sm text-muted">
                                {{ $user->email }}
                            </p>
                        </div>

                        @if ($user->is_active)
                        <span class="shrink-0 rounded-lg bg-green-50 px-2.5 py-1 text-xs font-semibold text-green-700">
                            Active
                        </span>
                        @else
                        <span class="shrink-0 rounded-lg bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-600">
                            Inactive
                        </span>
                        @endif

                    </div>

                    <div class="mt-3 flex flex-wrap gap-2">

                        @forelse ($user->roles as $userRole)

                        <span class="rounded-lg bg-surface-muted px-2.5 py-1 text-xs font-semibold text-accent">
                            {{ $userRole->name }}
                        </span>

                        @empty

                        <span class="text-xs text-muted">
                            No role
                        </span>

                        @endforelse

                    </div>

                    <p class="mt-3 text-xs text-muted">
                        Joined {{ $user->created_at?->format('d M Y') ?? '—' }}
                    </p>

                </div>

            </div>

            <div class="mt-4 flex flex-wrap gap-2 border-t border-border pt-3">

                @can('users.update')

                <a
                    href="{{ route('users.edit', $user) }}"
                    wire:navigate
                    class="flex-1 rounded-lg border border-border px-3 py-2 text-center text-xs font-semibold text-accent">
                    Edit
                </a>

                @if ($user->id !== Auth::id() && ! $user->hasRole('Owner'))

                <button
                    type="button"
                    wire:click="toggleStatus({{ $user->id }})"
                    class="flex-1 rounded-lg border border-border px-3 py-2 text-xs font-semibold text-accent">
                    {{ $user->is_active ? 'Deactivate' : 'Activate' }}
                </button>

                @endif

                @endcan

                @can('users.delete')

                @if ($user->id !== Auth::id() && ! $user->hasRole('Owner'))

                <button
                    type="button"
                    wire:click="delete({{ $user->id }})"
                    wire:confirm="Are you sure you want to delete this user?"
                    class="flex-1 rounded-lg border border-red-200 px-3 py-2 text-xs font-semibold text-red-600">
                    Delete
                </button>

                @endif

                @endcan

            </div>

        </div>

        @empty

        <div class="rounded-2xl border border-border bg-surface px-5 py-12 text-center shadow-sm">

            <p class="text-sm font-semibold text-accent">
                No users found
            </p>

            <p class="mt-1 text-sm text-muted">
                Try changing your search or filters.
            </p>

        </div>

        @endforelse

        @if ($users->hasPages())
        <div>
            {{ $users->links() }}
        </div>
        @endif

    </div>

</div>