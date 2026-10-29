<x-layouts::auth :title="__('Log in')">

    <div class="mx-auto w-full max-w-md">

        {{-- Brand --}}
        <div class="mb-8 text-center">

            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-xl bg-primary text-white shadow-sm">

                <svg
                    class="h-6 w-6"
                    fill="none"
                    viewBox="0 0 24 24"
                    stroke="currentColor"
                    stroke-width="1.8">

                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        d="M3 7h18M5 7v10a2 2 0 002 2h10a2 2 0 002-2V7M8 11h8M8 15h5" />

                </svg>

            </div>


            <h1 class="mt-4 text-xl font-black tracking-tight text-accent">
                BORDERSALES CRM
            </h1>

            <p class="mt-1 text-xs font-medium uppercase tracking-widest text-muted">
                Internal Sales Platform
            </p>

        </div>


        {{-- Login Card --}}
        <div class="rounded-2xl border border-border bg-white p-6 shadow-sm sm:p-8">

            {{-- Heading --}}
            <div class="text-center">

                <h2 class="text-2xl font-black tracking-tight text-accent">
                    Log in to your account
                </h2>

                <p class="mt-2 text-sm leading-6 text-muted">
                    Enter your email and password below to log in.
                </p>

            </div>


            {{-- Session Status --}}
            <div class="mt-5">

                <x-auth-session-status
                    class="text-center text-sm"
                    :status="session('status')" />

            </div>


            {{-- Passkey --}}
            <div class="mt-6">

                <x-passkey-verify />

            </div>


            {{-- Login Form --}}
            <form
                method="POST"
                action="{{ route('login.store') }}"
                class="space-y-5">

                @csrf


                {{-- Email --}}
                <div>

                    <flux:input
                        name="email"
                        :label="__('Email address')"
                        :value="old('email')"
                        type="email"
                        required
                        autofocus
                        autocomplete="email"
                        placeholder="email@example.com"
                        class="w-full" />

                </div>


                {{-- Password --}}
                <div class="relative">

                    <flux:input
                        name="password"
                        :label="__('Password')"
                        type="password"
                        required
                        autocomplete="current-password"
                        :placeholder="__('Password')"
                        viewable
                        class="w-full" />


                    @if (Route::has('password.request'))

                    <flux:link
                        class="absolute top-0 text-sm end-0"
                        :href="route('password.request')"
                        wire:navigate>

                        {{ __('Forgot your password?') }}

                    </flux:link>

                    @endif

                </div>


                {{-- Remember Me --}}
                <div>

                    <flux:checkbox
                        name="remember"
                        :label="__('Remember me')"
                        :checked="old('remember')" />

                </div>


                {{-- Login --}}
                <div class="pt-1">

                    <button
                        type="submit"
                        class="flex w-full items-center justify-center gap-2 rounded-xl bg-primary px-4 py-3 text-sm font-semibold text-white shadow-sm transition hover:opacity-90 focus:outline-none focus:ring-2 focus:ring-primary/20 disabled:cursor-not-allowed disabled:opacity-75"
                        data-test="login-button"
                        x-data="{ loading: false }"
                        x-on:click="loading = true"
                        x-bind:disabled="false">

                        {{-- Spinner --}}
                        <svg
                            x-show="loading"
                            x-cloak
                            class="h-4 w-4 animate-spin"
                            xmlns="http://www.w3.org/2000/svg"
                            fill="none"
                            viewBox="0 0 24 24">
                            <circle
                                class="opacity-25"
                                cx="12"
                                cy="12"
                                r="10"
                                stroke="currentColor"
                                stroke-width="4"></circle>

                            <path
                                class="opacity-75"
                                fill="currentColor"
                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                        </svg>

                        {{-- Button Text --}}
                        <span x-text="loading ? 'Logging in...' : 'Log in'"></span>

                    </button>

                </div>

            </form>


            {{-- Internal System Notice --}}
            <div class="mt-7 border-t border-border pt-6">

                <div class="rounded-xl bg-surface px-4 py-3 text-center">

                    <p class="text-xs font-semibold text-accent">
                        Internal system
                    </p>

                    <p class="mt-1 text-xs leading-5 text-muted">
                        User accounts are created by an administrator.
                    </p>

                </div>

            </div>

        </div>


        {{-- Footer --}}
        <p class="mt-6 text-center text-xs text-muted-light">
            © {{ date('Y') }} BORDERSALES CRM
        </p>

    </div>

</x-layouts::auth>