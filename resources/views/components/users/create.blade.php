<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Spatie\Permission\Models\Role;

new #[Layout('components.layouts.app')] class extends Component
{
    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $password = '';

    public string $password_confirmation = '';

    public ?int $role_id = null;

    public bool $is_active = true;

    public function save(): void
    {
        abort_unless(auth()->user()->can('users.create'), 403);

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
                Rule::unique('users', 'email'),
            ],

            'phone' => [
                'nullable',
                'string',
                'max:50',
            ],

            'password' => [
                'required',
                'string',
                'min:8',
                'confirmed',
            ],

            'role_id' => [
                'required',
                'integer',
                Rule::exists('roles', 'id')->where(
                    fn ($query) => $query->where('guard_name', 'web')
                ),
            ],

            'is_active' => [
                'boolean',
            ],
        ]);

        $role = Role::query()
            ->where('id', $validated['role_id'])
            ->where('guard_name', 'web')
            ->firstOrFail();

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?: null,
            'password' => Hash::make($validated['password']),
            'is_active' => $validated['is_active'],
        ]);

        $user->assignRole($role);

        session()->flash(
            'success',
            'User created successfully.'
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
                    class="hover:text-accent"
                >
                    User Management
                </a>

                <span>/</span>

                <span class="font-medium text-accent">
                    Add User
                </span>
            </div>

            <h1 class="mt-2 text-2xl font-extrabold tracking-tight text-accent sm:text-3xl">
                Add User
            </h1>

            <p class="mt-1 text-sm text-muted">
                Create a team member and give them the appropriate CRM access.
            </p>
        </div>

        <a
            href="{{ route('users.index') }}"
            wire:navigate
            class="inline-flex items-center justify-center gap-2 rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-bold text-accent shadow-sm transition hover:bg-surface"
        >
            <svg
                class="h-5 w-5"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
            >
                <path
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    d="M19 12H5m7 7-7-7 7-7"
                />
            </svg>

            Back to Users
        </a>

    </div>


    {{-- Flash Messages --}}
    @if (session('success'))
        <div class="rounded-xl border border-secondary/20 bg-secondary-light px-4 py-3 text-sm font-semibold text-secondary">
            {{ session('success') }}
        </div>
    @endif


    {{-- Validation Summary --}}
    @if ($errors->any())
        <div class="rounded-xl border border-danger/20 bg-red-50 px-4 py-3">

            <div class="flex gap-3">

                <svg
                    class="mt-0.5 h-5 w-5 shrink-0 text-danger"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                >
                    <path
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        d="M12 8v4m0 4h.01M10.3 3.9 2.6 17.2A2 2 0 0 0 4.3 20h15.4a2 2 0 0 0 1.7-2.8L13.7 3.9a2 2 0 0 0-3.4 0Z"
                    />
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
        class="space-y-6"
    >

        {{-- Personal Information --}}
        <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

            <div class="border-b border-border px-5 py-5 sm:px-6">

                <div class="flex items-start gap-3">

                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary-light text-primary">
                        <svg
                            class="h-5 w-5"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24"
                        >
                            <path
                                fill="none"
                                stroke-width="1.8"
                                d="M15 20a6 6 0 0 0-12 0m6-9a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm7-4v6m3-3h-6"
                            />
                        </svg>
                    </div>

                    <div>
                        <h2 class="font-bold text-accent">
                            Personal Information
                        </h2>

                        <p class="mt-1 text-sm text-muted">
                            Basic information about this team member.
                        </p>
                    </div>

                </div>

            </div>


            <div class="grid grid-cols-1 gap-5 p-5 sm:p-6 md:grid-cols-2">

                {{-- Name --}}
                <div>
                    <label
                        for="name"
                        class="mb-1.5 block text-sm font-semibold text-accent"
                    >
                        Full Name
                        <span class="text-danger">*</span>
                    </label>

                    <input
                        id="name"
                        type="text"
                        wire:model="name"
                        autocomplete="name"
                        placeholder="e.g. John Doe"
                        class="h-11 w-full rounded-xl border border-border bg-surface px-3 text-sm text-accent outline-none transition placeholder:text-muted-light focus:border-primary focus:bg-white focus:ring-2 focus:ring-primary/10"
                    >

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
                        class="mb-1.5 block text-sm font-semibold text-accent"
                    >
                        Email Address
                        <span class="text-danger">*</span>
                    </label>

                    <input
                        id="email"
                        type="email"
                        wire:model="email"
                        autocomplete="email"
                        placeholder="e.g. john@example.com"
                        class="h-11 w-full rounded-xl border border-border bg-surface px-3 text-sm text-accent outline-none transition placeholder:text-muted-light focus:border-primary focus:bg-white focus:ring-2 focus:ring-primary/10"
                    >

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
                        class="mb-1.5 block text-sm font-semibold text-accent"
                    >
                        Phone Number
                    </label>

                    <input
                        id="phone"
                        type="text"
                        wire:model="phone"
                        autocomplete="tel"
                        placeholder="e.g. 08012345678"
                        class="h-11 w-full rounded-xl border border-border bg-surface px-3 text-sm text-accent outline-none transition placeholder:text-muted-light focus:border-primary focus:bg-white focus:ring-2 focus:ring-primary/10"
                    >

                    @error('phone')
                        <p class="mt-1.5 text-xs font-medium text-danger">
                            {{ $message }}
                        </p>
                    @enderror
                </div>

            </div>

        </div>


        {{-- Access & Security --}}
        <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

            <div class="border-b border-border px-5 py-5 sm:px-6">

                <div class="flex items-start gap-3">

                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-secondary-light text-secondary">
                        <svg
                            class="h-5 w-5"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24"
                        >
                            <path
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.8"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M12 15v2m-6 3h12a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2Zm3-8V8a3 3 0 0 1 6 0v2"
                            />
                        </svg>
                    </div>

                    <div>
                        <h2 class="font-bold text-accent">
                            Access & Security
                        </h2>

                        <p class="mt-1 text-sm text-muted">
                            Set login credentials and system access.
                        </p>
                    </div>

                </div>

            </div>


            <div class="grid grid-cols-1 gap-5 p-5 sm:p-6 md:grid-cols-2">

                {{-- Password --}}
                <div>
                    <label
                        for="password"
                        class="mb-1.5 block text-sm font-semibold text-accent"
                    >
                        Password
                        <span class="text-danger">*</span>
                    </label>

                    <input
                        id="password"
                        type="password"
                        wire:model="password"
                        autocomplete="new-password"
                        placeholder="Minimum 8 characters"
                        class="h-11 w-full rounded-xl border border-border bg-surface px-3 text-sm text-accent outline-none transition placeholder:text-muted-light focus:border-primary focus:bg-white focus:ring-2 focus:ring-primary/10"
                    >

                    @error('password')
                        <p class="mt-1.5 text-xs font-medium text-danger">
                            {{ $message }}
                        </p>
                    @enderror
                </div>


                {{-- Confirm Password --}}
                <div>
                    <label
                        for="password_confirmation"
                        class="mb-1.5 block text-sm font-semibold text-accent"
                    >
                        Confirm Password
                        <span class="text-danger">*</span>
                    </label>

                    <input
                        id="password_confirmation"
                        type="password"
                        wire:model="password_confirmation"
                        autocomplete="new-password"
                        placeholder="Enter password again"
                        class="h-11 w-full rounded-xl border border-border bg-surface px-3 text-sm text-accent outline-none transition placeholder:text-muted-light focus:border-primary focus:bg-white focus:ring-2 focus:ring-primary/10"
                    >

                    @error('password_confirmation')
                        <p class="mt-1.5 text-xs font-medium text-danger">
                            {{ $message }}
                        </p>
                    @enderror
                </div>


                {{-- Role --}}
                <div>
                    <label
                        for="role_id"
                        class="mb-1.5 block text-sm font-semibold text-accent"
                    >
                        Role
                        <span class="text-danger">*</span>
                    </label>

                    <select
                        id="role_id"
                        wire:model="role_id"
                        class="h-11 w-full rounded-xl border border-border bg-surface px-3 text-sm text-accent outline-none transition focus:border-primary focus:bg-white focus:ring-2 focus:ring-primary/10"
                    >
                        <option value="">
                            Select a role
                        </option>

                        @foreach ($roles as $role)
                            <option value="{{ $role->id }}">
                                {{ $role->name }}
                            </option>
                        @endforeach
                    </select>

                    <p class="mt-1.5 text-xs text-muted">
                        The role determines what this user can access.
                    </p>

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

                    <label class="flex min-h-11 cursor-pointer items-center gap-3 rounded-xl border border-border bg-surface px-3 py-2.5 transition hover:bg-white">

                        <input
                            type="checkbox"
                            wire:model="is_active"
                            class="h-4 w-4 rounded border-border text-primary focus:ring-primary/20"
                        >

                        <span>
                            <span class="block text-sm font-semibold text-accent">
                                Active account
                            </span>

                            <span class="block text-xs text-muted">
                                User can log in and use the CRM.
                            </span>
                        </span>

                    </label>

                </div>

            </div>

        </div>


        {{-- Bottom Actions --}}
        <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-end">

            <a
                href="{{ route('users.index') }}"
                wire:navigate
                class="inline-flex h-11 items-center justify-center rounded-xl border border-border bg-white px-5 text-sm font-bold text-accent transition hover:bg-surface"
            >
                Cancel
            </a>

            <button
                type="submit"
                wire:loading.attr="disabled"
                class="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-primary px-5 text-sm font-bold text-white shadow-sm transition hover:bg-primary-dark focus:outline-none focus:ring-2 focus:ring-primary/30 disabled:cursor-not-allowed disabled:opacity-60"
            >

                <svg
                    wire:loading.remove
                    wire:target="save"
                    class="h-5 w-5"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                >
                    <path
                        fill="none"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        d="M12 5v14m-7-7h14"
                    />
                </svg>

                <span wire:loading.remove wire:target="save">
                    Create User
                </span>

                <span wire:loading wire:target="save">
                    Creating...
                </span>

            </button>

        </div>

    </form>

</div>