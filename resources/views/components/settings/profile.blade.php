<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('components.layouts.app')] class extends Component
{
    public string $name = '';
    public string $email = '';

    public string $current_password = '';
    public string $password = '';
    public string $password_confirmation = '';

    public bool $showPasswordForm = false;

    public function mount(): void
    {
        /** @var User $user */
        $user = Auth::user();

        $this->name = $user->name;
        $this->email = $user->email;
    }

    public function updateProfile(): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
        ]);

        /** @var User $user */
        $user = Auth::user();

        $user->name = $this->name;
        $user->email = $this->email;
        $user->save();

        session()->flash('profile_success', 'Your profile has been updated successfully.');
    }

    public function updatePassword(): void
    {
        $this->validate([
            'current_password' => ['required', 'current_password'],
            'password' => [
                'required',
                'confirmed',
                Password::min(8),
            ],
        ]);

        /** @var User $user */
        $user = Auth::user();

        $user->password = $this->password;
        $user->save();

        $this->reset([
            'current_password',
            'password',
            'password_confirmation',
        ]);

        $this->showPasswordForm = false;

        session()->flash('password_success', 'Your password has been changed successfully.');
    }

    public function logout()
    {
        Auth::logout();

        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect()->route('login');
    }
};
?>

<div class="min-h-full bg-gray-50">
    <div class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8">

        {{-- Page Header --}}
        <div class="mb-6">
            <div class="flex items-center gap-3">
                <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600">
                    <svg
                        class="h-6 w-6"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke="currentColor"
                        stroke-width="1.8"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z"
                        />
                    </svg>
                </div>

                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-gray-900">
                        My Profile
                    </h1>

                    <p class="mt-1 text-sm text-gray-500">
                        Manage your personal information and account security.
                    </p>
                </div>
            </div>
        </div>

        {{-- Flash Messages --}}
        @if (session()->has('profile_success'))
            <div class="mb-6 rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700">
                <div class="flex items-center gap-2">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M5 13l4 4L19 7"
                        />
                    </svg>

                    {{ session('profile_success') }}
                </div>
            </div>
        @endif

        @if (session()->has('password_success'))
            <div class="mb-6 rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700">
                <div class="flex items-center gap-2">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M5 13l4 4L19 7"
                        />
                    </svg>

                    {{ session('password_success') }}
                </div>
            </div>
        @endif

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">

            {{-- Profile Navigation / Summary --}}
            <div class="lg:col-span-1">
                <div class="rounded-2xl border border-gray-200 bg-white shadow-sm">

                    {{-- User Summary --}}
                    <div class="border-b border-gray-100 p-6">
                        <div class="flex items-center gap-4">

                            <div class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-lg font-semibold text-indigo-700">
                                {{ Auth::user()->initials() }}
                            </div>

                            <div class="min-w-0">
                                <h2 class="truncate text-base font-semibold text-gray-900">
                                    {{ Auth::user()->name }}
                                </h2>

                                <p class="truncate text-sm text-gray-500">
                                    {{ Auth::user()->email }}
                                </p>
                            </div>

                        </div>
                    </div>

                    {{-- Settings Links --}}
                    <div class="p-3">
                        <div class="rounded-xl bg-indigo-50 px-4 py-3">
                            <div class="flex items-center gap-3">
                                <svg
                                    class="h-5 w-5 text-indigo-600"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke="currentColor"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="1.8"
                                        d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z"
                                    />
                                </svg>

                                <span class="text-sm font-semibold text-indigo-700">
                                    Profile
                                </span>
                            </div>
                        </div>

                        <a
                            href="#security"
                            class="mt-1 flex items-center gap-3 rounded-xl px-4 py-3 text-sm font-medium text-gray-600 transition hover:bg-gray-50 hover:text-gray-900"
                        >
                            <svg
                                class="h-5 w-5 text-gray-400"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    stroke-width="1.8"
                                    d="M16.5 10.5V6.75a4.5 4.5 0 00-9 0v3.75m-.75 0h10.5A2.25 2.25 0 0119.5 12.75v6A2.25 2.25 0 0117.25 21h-10.5a2.25 2.25 0 01-2.25-2.25v-6A2.25 2.25 0 016.75 10.5z"
                                />
                            </svg>

                            Security
                        </a>

                        <a
                            href="{{ route('settings.business') }}"
                            class="flex items-center gap-3 rounded-xl px-4 py-3 text-sm font-medium text-gray-600 transition hover:bg-gray-50 hover:text-gray-900"
                        >
                            <svg
                                class="h-5 w-5 text-gray-400"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    stroke-width="1.8"
                                    d="M3 21h18M5 21V5a2 2 0 012-2h10a2 2 0 012 2v16M9 7h2m-2 4h2m2-4h2m-2 4h2M9 21v-4h6v4"
                                />
                            </svg>

                            Business Settings
                        </a>
                    </div>
                </div>
            </div>

            {{-- Main Content --}}
            <div class="space-y-6 lg:col-span-2">

                {{-- Personal Information --}}
                <div class="rounded-2xl border border-gray-200 bg-white shadow-sm">
                    <div class="border-b border-gray-100 px-6 py-5">
                        <h2 class="text-base font-semibold text-gray-900">
                            Personal Information
                        </h2>

                        <p class="mt-1 text-sm text-gray-500">
                            Update the name and email address associated with your account.
                        </p>
                    </div>

                    <form wire:submit="updateProfile" class="p-6">
                        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">

                            {{-- Name --}}
                            <div>
                                <label
                                    for="name"
                                    class="mb-2 block text-sm font-medium text-gray-700"
                                >
                                    Full Name
                                </label>

                                <input
                                    wire:model="name"
                                    type="text"
                                    id="name"
                                    autocomplete="name"
                                    class="block w-full rounded-xl border-gray-300 px-4 py-2.5 text-sm text-gray-900 shadow-sm transition focus:border-indigo-500 focus:ring-indigo-500"
                                />

                                @error('name')
                                    <p class="mt-1.5 text-sm text-red-600">
                                        {{ $message }}
                                    </p>
                                @enderror
                            </div>

                            {{-- Email --}}
                            <div>
                                <label
                                    for="email"
                                    class="mb-2 block text-sm font-medium text-gray-700"
                                >
                                    Email Address
                                </label>

                                <input
                                    wire:model="email"
                                    type="email"
                                    id="email"
                                    autocomplete="email"
                                    class="block w-full rounded-xl border-gray-300 px-4 py-2.5 text-sm text-gray-900 shadow-sm transition focus:border-indigo-500 focus:ring-indigo-500"
                                />

                                @error('email')
                                    <p class="mt-1.5 text-sm text-red-600">
                                        {{ $message }}
                                    </p>
                                @enderror
                            </div>

                        </div>

                        <div class="mt-6 flex justify-end">
                            <button
                                type="submit"
                                wire:loading.attr="disabled"
                                class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-60"
                            >
                                <svg
                                    wire:loading
                                    class="h-4 w-4 animate-spin"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                >
                                    <circle
                                        class="opacity-25"
                                        cx="12"
                                        cy="12"
                                        r="10"
                                        stroke="currentColor"
                                        stroke-width="4"
                                    />

                                    <path
                                        class="opacity-75"
                                        fill="currentColor"
                                        d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"
                                    />
                                </svg>

                                <span wire:loading.remove>
                                    Save Changes
                                </span>

                                <span wire:loading>
                                    Saving...
                                </span>
                            </button>
                        </div>
                    </form>
                </div>

                {{-- Security --}}
                <div
                    id="security"
                    class="rounded-2xl border border-gray-200 bg-white shadow-sm"
                >
                    <div class="border-b border-gray-100 px-6 py-5">
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <h2 class="text-base font-semibold text-gray-900">
                                    Password & Security
                                </h2>

                                <p class="mt-1 text-sm text-gray-500">
                                    Keep your account secure by using a strong password.
                                </p>
                            </div>

                            <div class="hidden h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-600 sm:flex">
                                <svg
                                    class="h-5 w-5"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke="currentColor"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="1.8"
                                        d="M16.5 10.5V6.75a4.5 4.5 0 00-9 0v3.75m-.75 0h10.5A2.25 2.25 0 0119.5 12.75v6A2.25 2.25 0 0117.25 21h-10.5a2.25 2.25 0 01-2.25-2.25v-6A2.25 2.25 0 016.75 10.5z"
                                    />
                                </svg>
                            </div>
                        </div>
                    </div>

                    <div class="p-6">

                        @if (!$showPasswordForm)

                            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <p class="text-sm font-medium text-gray-900">
                                        Change your password
                                    </p>

                                    <p class="mt-1 text-sm text-gray-500">
                                        You will need to enter your current password first.
                                    </p>
                                </div>

                                <button
                                    type="button"
                                    wire:click="$set('showPasswordForm', true)"
                                    class="inline-flex items-center justify-center rounded-xl border border-gray-300 bg-white px-4 py-2.5 text-sm font-semibold text-gray-700 shadow-sm transition hover:bg-gray-50"
                                >
                                    Change Password
                                </button>
                            </div>

                        @else

                            <form wire:submit="updatePassword">

                                <div class="space-y-5">

                                    {{-- Current Password --}}
                                    <div>
                                        <label
                                            for="current_password"
                                            class="mb-2 block text-sm font-medium text-gray-700"
                                        >
                                            Current Password
                                        </label>

                                        <input
                                            wire:model="current_password"
                                            type="password"
                                            id="current_password"
                                            autocomplete="current-password"
                                            class="block w-full rounded-xl border-gray-300 px-4 py-2.5 text-sm text-gray-900 shadow-sm transition focus:border-indigo-500 focus:ring-indigo-500"
                                        />

                                        @error('current_password')
                                            <p class="mt-1.5 text-sm text-red-600">
                                                {{ $message }}
                                            </p>
                                        @enderror
                                    </div>

                                    {{-- New Password --}}
                                    <div>
                                        <label
                                            for="password"
                                            class="mb-2 block text-sm font-medium text-gray-700"
                                        >
                                            New Password
                                        </label>

                                        <input
                                            wire:model="password"
                                            type="password"
                                            id="password"
                                            autocomplete="new-password"
                                            class="block w-full rounded-xl border-gray-300 px-4 py-2.5 text-sm text-gray-900 shadow-sm transition focus:border-indigo-500 focus:ring-indigo-500"
                                        />

                                        @error('password')
                                            <p class="mt-1.5 text-sm text-red-600">
                                                {{ $message }}
                                            </p>
                                        @enderror
                                    </div>

                                    {{-- Confirm Password --}}
                                    <div>
                                        <label
                                            for="password_confirmation"
                                            class="mb-2 block text-sm font-medium text-gray-700"
                                        >
                                            Confirm New Password
                                        </label>

                                        <input
                                            wire:model="password_confirmation"
                                            type="password"
                                            id="password_confirmation"
                                            autocomplete="new-password"
                                            class="block w-full rounded-xl border-gray-300 px-4 py-2.5 text-sm text-gray-900 shadow-sm transition focus:border-indigo-500 focus:ring-indigo-500"
                                        />
                                    </div>

                                </div>

                                <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">

                                    <button
                                        type="button"
                                        wire:click="$set('showPasswordForm', false)"
                                        class="inline-flex items-center justify-center rounded-xl border border-gray-300 bg-white px-4 py-2.5 text-sm font-semibold text-gray-700 shadow-sm transition hover:bg-gray-50"
                                    >
                                        Cancel
                                    </button>

                                    <button
                                        type="submit"
                                        wire:loading.attr="disabled"
                                        class="inline-flex items-center justify-center gap-2 rounded-xl bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-60"
                                    >
                                        <span wire:loading.remove>
                                            Update Password
                                        </span>

                                        <span wire:loading>
                                            Updating...
                                        </span>
                                    </button>

                                </div>

                            </form>

                        @endif

                    </div>
                </div>

                {{-- Session --}}
                <div class="rounded-2xl border border-gray-200 bg-white shadow-sm">
                    <div class="px-6 py-5">
                        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">

                            <div>
                                <h2 class="text-base font-semibold text-gray-900">
                                    Sign Out
                                </h2>

                                <p class="mt-1 text-sm text-gray-500">
                                    Sign out of your BORDERSALES CRM account on this device.
                                </p>
                            </div>

                            <button
                                type="button"
                                wire:click="logout"
                                class="inline-flex items-center justify-center gap-2 rounded-xl border border-red-200 bg-white px-4 py-2.5 text-sm font-semibold text-red-600 shadow-sm transition hover:bg-red-50"
                            >
                                <svg
                                    class="h-4 w-4"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke="currentColor"
                                    stroke-width="1.8"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15M12 15l3-3m0 0l-3-3m3 3H3"
                                    />
                                </svg>

                                Sign Out
                            </button>

                        </div>
                    </div>
                </div>

            </div>
        </div>

    </div>
</div>