<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Spatie\Permission\Models\Role;

new #[Layout('components.layouts.app')] class extends Component
{
    public User $user;

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public ?int $role_id = null;

    public bool $is_active = true;

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(User $user): void
    {
        abort_unless(auth()->user()->can('users.update'), 403);

        $this->user = $user;

        $this->name = $user->name;
        $this->email = $user->email;
        $this->phone = $user->phone ?? '';
        $this->is_active = (bool) $user->is_active;

        $role = $user->roles()
            ->where('guard_name', 'web')
            ->first();

        $this->role_id = $role?->id;
    }

    public function save(): void
    {
        abort_unless(auth()->user()->can('users.update'), 403);

        $validated = $this->validate([
            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($this->user->id),
            ],

            'phone' => [
                'nullable',
                'string',
                'max:50',
            ],

            'role_id' => [
                'required',
                'integer',
                Rule::exists('roles', 'id')->where(
                    fn($query) => $query->where('guard_name', 'web')
                ),
            ],

            'is_active' => [
                'boolean',
            ],
        ]);

        $selectedRole = Role::query()
            ->where('id', $validated['role_id'])
            ->where('guard_name', 'web')
            ->firstOrFail();

        $currentRole = $this->user->roles()
            ->where('guard_name', 'web')
            ->first();

        /*
        |--------------------------------------------------------------------------
        | Protect the Owner account
        |--------------------------------------------------------------------------
        */

        if ($currentRole?->name === 'Owner') {
            if (
                $selectedRole->name !== 'Owner' ||
                $validated['is_active'] !== true
            ) {
                $this->addError(
                    'role_id',
                    'The Owner account cannot be reassigned or deactivated.'
                );

                return;
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Prevent self-deactivation
        |--------------------------------------------------------------------------
        */

        if (
            $this->user->id === auth()->id() &&
            $validated['is_active'] !== true
        ) {
            $this->addError(
                'is_active',
                'You cannot deactivate your own account.'
            );

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Update user
        |--------------------------------------------------------------------------
        */
        $securityChanged =
            $this->user->email !== $validated['email']
            || (bool) $this->user->is_active !== (bool) $validated['is_active']
            || $this->user->roles()
            ->where('guard_name', 'web')
            ->value('name') !== $selectedRole->name
            || $this->password !== '';

        $this->user->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?: null,
            'is_active' => $validated['is_active'],
        ]);

        /*
        |--------------------------------------------------------------------------
        | Update role
        |--------------------------------------------------------------------------
        */

        $this->user->syncRoles([$selectedRole]);

        /*
        |--------------------------------------------------------------------------
        | Optional password update
        |--------------------------------------------------------------------------
        */

        if ($this->password !== '') {
            $this->validate([
                'password' => [
                    'required',
                    'string',
                    'min:8',
                    'confirmed',
                ],
            ]);

            $this->user->update([
                'password' => Hash::make($this->password),
            ]);
        }

        if ($securityChanged) {
            app(\App\Services\UserSecurityService::class)
                ->invalidateSessions($this->user);
        }

        session()->flash(
            'success',
            'User updated successfully.'
        );

        $this->redirectRoute(
            'users.index',
            navigate: true
        );
    }

    public function with(): array
    {
        return [
            'roles' => Role::query()
                ->where('guard_name', 'web')
                ->orderBy('name')
                ->get(),
        ];
    }
};
?>

<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">

        <div>

            <div class="flex items-center gap-2 text-sm text-muted">

                <a
                    href="{{ route('users.index') }}"
                    wire:navigate
                    class="hover:text-accent">
                    User Management
                </a>

                <span>/</span>

                <span class="font-medium text-accent">
                    Edit User
                </span>

            </div>

            <h1 class="mt-2 text-2xl font-extrabold tracking-tight text-accent sm:text-3xl">
                Edit User
            </h1>

            <p class="mt-1 text-sm text-muted">
                Update {{ $user->name }}'s account, role and access settings.
            </p>

        </div>


        <a
            href="{{ route('users.index') }}"
            wire:navigate
            class="inline-flex items-center justify-center gap-2 rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-bold text-accent shadow-sm transition hover:bg-surface">
            <svg
                class="h-5 w-5"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24">
                <path
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    d="M19 12H5m7 7-7-7 7-7" />
            </svg>

            Back to Users
        </a>

    </div>


    {{-- Validation Summary --}}
    @if ($errors->any())

    <div class="rounded-xl border border-danger/20 bg-red-50 px-4 py-3">

        <div class="flex gap-3">

            <svg
                class="mt-0.5 h-5 w-5 shrink-0 text-danger"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24">
                <path
                    fill="none"
                    stroke-width="1.8"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    d="M12 8v4m0 4h.01M10.3 3.9 2.6 17.2A2 2 0 0 0 4.3 20h15.4a2 2 0 0 0 1.7-2.8L13.7 3.9a2 2 0 0 0-3.4 0Z" />
            </svg>

            <div>

                <p class="text-sm font-bold text-danger">
                    Please fix the following:
                </p>

                <ul class="mt-1 list-disc space-y-1 pl-5 text-sm text-danger">

                    @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                    @endforeach

                </ul>

            </div>

        </div>

    </div>

    @endif


    <form
        wire:submit="save"
        class="space-y-6">

        {{-- Personal Information --}}
        <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

            <div class="border-b border-border px-5 py-5 sm:px-6">

                <div class="flex items-start gap-3">

                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary-light text-primary">

                        <svg
                            class="h-5 w-5"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path
                                fill="none"
                                stroke-width="1.8"
                                d="M15 20a6 6 0 0 0-12 0m6-9a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm7-4v6m3-3h-6" />
                        </svg>

                    </div>

                    <div>

                        <h2 class="font-bold text-accent">
                            Personal Information
                        </h2>

                        <p class="mt-1 text-sm text-muted">
                            Update this team member's basic information.
                        </p>

                    </div>

                </div>

            </div>


            <div class="grid grid-cols-1 gap-5 p-5 sm:p-6 md:grid-cols-2">

                {{-- Name --}}
                <div>

                    <label
                        for="name"
                        class="mb-1.5 block text-sm font-semibold text-accent">
                        Full Name
                        <span class="text-danger">*</span>
                    </label>

                    <input
                        id="name"
                        type="text"
                        wire:model="name"
                        autocomplete="name"
                        class="h-11 w-full rounded-xl border border-border bg-surface px-3 text-sm text-accent outline-none transition placeholder:text-muted-light focus:border-primary focus:bg-white focus:ring-2 focus:ring-primary/10">

                    @error('name')
                    <p class="mt-1.5 text-xs font-medium text-danger">
                        {{ $message }}
                    </p>
                    @enderror

                </div>


                {{-- Email --}}
                <div>

                    <label
                        for="email"
                        class="mb-1.5 block text-sm font-semibold text-accent">
                        Email Address
                        <span class="text-danger">*</span>
                    </label>

                    <input
                        id="email"
                        type="email"
                        wire:model="email"
                        autocomplete="email"
                        class="h-11 w-full rounded-xl border border-border bg-surface px-3 text-sm text-accent outline-none transition placeholder:text-muted-light focus:border-primary focus:bg-white focus:ring-2 focus:ring-primary/10">

                    @error('email')
                    <p class="mt-1.5 text-xs font-medium text-danger">
                        {{ $message }}
                    </p>
                    @enderror

                </div>


                {{-- Phone --}}
                <div>

                    <label
                        for="phone"
                        class="mb-1.5 block text-sm font-semibold text-accent">
                        Phone Number
                    </label>

                    <input
                        id="phone"
                        type="text"
                        wire:model="phone"
                        autocomplete="tel"
                        placeholder="e.g. 08012345678"
                        class="h-11 w-full rounded-xl border border-border bg-surface px-3 text-sm text-accent outline-none transition placeholder:text-muted-light focus:border-primary focus:bg-white focus:ring-2 focus:ring-primary/10">

                    @error('phone')
                    <p class="mt-1.5 text-xs font-medium text-danger">
                        {{ $message }}
                    </p>
                    @enderror

                </div>

            </div>

        </div>


        {{-- Access --}}
        <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

            <div class="border-b border-border px-5 py-5 sm:px-6">

                <div class="flex items-start gap-3">

                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-secondary-light text-secondary">

                        <svg
                            class="h-5 w-5"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.8"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M12 15v2m-6 3h12a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2Zm3-8V8a3 3 0 0 1 6 0v2" />
                        </svg>

                    </div>

                    <div>

                        <h2 class="font-bold text-accent">
                            Access & Security
                        </h2>

                        <p class="mt-1 text-sm text-muted">
                            Manage this user's role, account status and password.
                        </p>

                    </div>

                </div>

            </div>


            <div class="space-y-6 p-5 sm:p-6">

                {{-- Role + Status --}}
                <div class="grid grid-cols-1 gap-5 md:grid-cols-2">

                    {{-- Role --}}
                    <div>

                        <label
                            for="role_id"
                            class="mb-1.5 block text-sm font-semibold text-accent">
                            Role
                            <span class="text-danger">*</span>
                        </label>

                        <select
                            id="role_id"
                            wire:model="role_id"
                            @disabled($user->hasRole('Owner'))
                            class="h-11 w-full rounded-xl border border-border bg-surface px-3 text-sm text-accent outline-none transition focus:border-primary focus:bg-white focus:ring-2 focus:ring-primary/10 disabled:cursor-not-allowed disabled:bg-gray-100 disabled:text-muted"
                            >

                            @foreach ($roles as $role)

                            <option value="{{ $role->id }}">
                                {{ $role->name }}
                            </option>

                            @endforeach

                        </select>

                        @if ($user->hasRole('Owner'))

                        <p class="mt-1.5 text-xs font-medium text-muted">
                            The Owner role is protected and cannot be changed.
                        </p>

                        @else

                        <p class="mt-1.5 text-xs text-muted">
                            The role controls this user's CRM permissions.
                        </p>

                        @endif

                        @error('role_id')
                        <p class="mt-1.5 text-xs font-medium text-danger">
                            {{ $message }}
                        </p>
                        @enderror

                    </div>


                    {{-- Status --}}
                    <div>

                        <label class="mb-1.5 block text-sm font-semibold text-accent">
                            Account Status
                        </label>

                        @if ($user->hasRole('Owner'))

                        <div class="flex min-h-11 items-center gap-3 rounded-xl border border-border bg-gray-100 px-3 py-2.5">

                            <div class="h-2.5 w-2.5 rounded-full bg-secondary"></div>

                            <div>

                                <p class="text-sm font-semibold text-accent">
                                    Active
                                </p>

                                <p class="text-xs text-muted">
                                    Owner accounts cannot be deactivated.
                                </p>

                            </div>

                        </div>

                        @else

                        <label class="flex min-h-11 cursor-pointer items-center gap-3 rounded-xl border border-border bg-surface px-3 py-2.5 transition hover:bg-white">

                            <input
                                type="checkbox"
                                wire:model="is_active"
                                class="h-4 w-4 rounded border-border text-primary focus:ring-primary/20">

                            <span>

                                <span class="block text-sm font-semibold text-accent">
                                    Active account
                                </span>

                                <span class="block text-xs text-muted">
                                    User can log in and use the CRM.
                                </span>

                            </span>

                        </label>

                        @error('is_active')
                        <p class="mt-1.5 text-xs font-medium text-danger">
                            {{ $message }}
                        </p>
                        @enderror

                        @endif

                    </div>

                </div>


                {{-- Password --}}
                <div class="border-t border-border pt-6">

                    <div class="mb-4">

                        <h3 class="text-sm font-bold text-accent">
                            Change Password
                        </h3>

                        <p class="mt-1 text-xs text-muted">
                            Leave these fields empty if you do not want to change the password.
                        </p>

                    </div>


                    <div class="grid grid-cols-1 gap-5 md:grid-cols-2">

                        <div>

                            <label
                                for="password"
                                class="mb-1.5 block text-sm font-semibold text-accent">
                                New Password
                            </label>

                            <input
                                id="password"
                                type="password"
                                wire:model="password"
                                autocomplete="new-password"
                                placeholder="Minimum 8 characters"
                                class="h-11 w-full rounded-xl border border-border bg-surface px-3 text-sm text-accent outline-none transition placeholder:text-muted-light focus:border-primary focus:bg-white focus:ring-2 focus:ring-primary/10">

                            @error('password')
                            <p class="mt-1.5 text-xs font-medium text-danger">
                                {{ $message }}
                            </p>
                            @enderror

                        </div>


                        <div>

                            <label
                                for="password_confirmation"
                                class="mb-1.5 block text-sm font-semibold text-accent">
                                Confirm New Password
                            </label>

                            <input
                                id="password_confirmation"
                                type="password"
                                wire:model="password_confirmation"
                                autocomplete="new-password"
                                placeholder="Enter password again"
                                class="h-11 w-full rounded-xl border border-border bg-surface px-3 text-sm text-accent outline-none transition placeholder:text-muted-light focus:border-primary focus:bg-white focus:ring-2 focus:ring-primary/10">

                            @error('password_confirmation')
                            <p class="mt-1.5 text-xs font-medium text-danger">
                                {{ $message }}
                            </p>
                            @enderror

                        </div>

                    </div>

                </div>

            </div>

        </div>


        {{-- Actions --}}
        <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-end">

            <a
                href="{{ route('users.index') }}"
                wire:navigate
                class="inline-flex h-11 items-center justify-center rounded-xl border border-border bg-white px-5 text-sm font-bold text-accent transition hover:bg-surface">
                Cancel
            </a>

            <button
                type="submit"
                wire:loading.attr="disabled"
                class="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-primary px-5 text-sm font-bold text-white shadow-sm transition hover:bg-primary-dark focus:outline-none focus:ring-2 focus:ring-primary/30 disabled:cursor-not-allowed disabled:opacity-60">

                <svg
                    wire:loading.remove
                    wire:target="save"
                    class="h-5 w-5"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24">
                    <path
                        fill="none"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        d="M5 12h14m-7-7 7 7-7 7" />
                </svg>

                <span wire:loading.remove wire:target="save">
                    Save Changes
                </span>

                <span wire:loading wire:target="save">
                    Saving...
                </span>

            </button>

        </div>

    </form>

</div>