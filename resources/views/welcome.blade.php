<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>{{ config('app.name', 'BORDERSALES CRM') }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="min-h-screen bg-surface text-accent antialiased">

    {{-- Header --}}
    <header class="border-b border-border bg-white">
        <div class="mx-auto flex max-w-7xl items-center justify-between px-6 py-5 lg:px-8">

            <div class="flex items-center gap-3">

                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-primary text-white shadow-sm">
                    <svg
                        class="h-5 w-5"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke="currentColor"
                        stroke-width="2">
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M3 7h18M5 7v10a2 2 0 002 2h10a2 2 0 002-2V7M8 11h8M8 15h5" />
                    </svg>
                </div>

                <div>
                    <p class="text-sm font-extrabold tracking-tight text-accent">
                        BORDERSALES
                    </p>

                    <p class="text-[10px] font-bold uppercase tracking-widest text-muted">
                        CRM
                    </p>
                </div>

            </div>

            <a
                href="{{ route('login') }}"
                class="inline-flex items-center justify-center rounded-xl bg-primary px-5 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-primary-dark focus:outline-none focus:ring-2 focus:ring-primary/30">
                Sign In
            </a>

        </div>
    </header>


    {{-- Hero --}}
    <main>

        <section class="relative overflow-hidden">

            {{-- Background decoration --}}
            <div class="pointer-events-none absolute inset-0 overflow-hidden">
                <div class="absolute -right-32 -top-32 h-96 w-96 rounded-full bg-primary-light opacity-60 blur-3xl"></div>
                <div class="absolute -bottom-40 -left-40 h-96 w-96 rounded-full bg-secondary-light opacity-50 blur-3xl"></div>
            </div>


            <div class="relative mx-auto max-w-7xl px-6 pb-20 pt-16 lg:px-8 lg:pb-28 lg:pt-24">

                <div class="grid items-center gap-14 lg:grid-cols-2 lg:gap-20">

                    {{-- Copy --}}
                    <div>

                        <div class="mb-6 inline-flex items-center gap-2 rounded-full border border-primary/20 bg-primary-light px-3.5 py-2 text-xs font-bold text-primary-dark">

                            <span class="h-2 w-2 rounded-full bg-primary"></span>

                            Internal Sales & Order Management
                        </div>


                        <h1 class="max-w-2xl text-4xl font-black leading-[1.08] tracking-tight text-accent sm:text-5xl lg:text-6xl">

                            Manage every order.

                            <span class="text-primary">
                                From sale to delivery.
                            </span>

                        </h1>


                        <p class="mt-6 max-w-xl text-base leading-7 text-muted sm:text-lg">
                            BORDERSALES CRM gives your team one place to manage customers,
                            orders, products, inventory, sales assignments and deliveries.
                        </p>


                        <div class="mt-8 flex flex-col gap-3 sm:flex-row">

                            <a
                                href="{{ route('login') }}"
                                class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-6 py-3.5 text-sm font-bold text-white shadow-lg shadow-primary/20 transition hover:bg-primary-dark focus:outline-none focus:ring-2 focus:ring-primary/30">

                                Sign in to CRM

                                <svg
                                    class="h-4 w-4"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke="currentColor"
                                    stroke-width="2">
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="M5 12h14m-6-6 6 6-6 6" />
                                </svg>

                            </a>

                        </div>

                    </div>


                    {{-- Dashboard preview --}}
                    <div class="relative">

                        <div class="rounded-3xl border border-border bg-white p-3 shadow-2xl shadow-accent/10">

                            <div class="overflow-hidden rounded-2xl border border-border bg-surface">

                                {{-- Fake browser bar --}}
                                <div class="flex items-center gap-2 border-b border-border bg-white px-4 py-3">

                                    <span class="h-2.5 w-2.5 rounded-full bg-red-300"></span>
                                    <span class="h-2.5 w-2.5 rounded-full bg-amber-300"></span>
                                    <span class="h-2.5 w-2.5 rounded-full bg-green-300"></span>

                                    <div class="ml-3 flex-1 rounded-lg bg-surface px-3 py-1.5">
                                        <span class="text-[10px] text-muted">
                                            BORDERSALES CRM
                                        </span>
                                    </div>

                                </div>


                                {{-- Preview --}}
                                <div class="p-5">

                                    <div class="flex items-center justify-between">

                                        <div>
                                            <p class="text-[10px] font-semibold text-muted">
                                                Welcome back
                                            </p>

                                            <p class="mt-1 text-sm font-extrabold text-accent">
                                                Today's overview
                                            </p>
                                        </div>

                                        <div class="h-8 w-8 rounded-full bg-primary-light"></div>

                                    </div>


                                    <div class="mt-5 grid grid-cols-2 gap-3">

                                        <div class="rounded-xl border border-border bg-white p-4">
                                            <p class="text-[10px] font-semibold text-muted">
                                                Today's Orders
                                            </p>

                                            <p class="mt-2 text-xl font-black text-accent">
                                                128
                                            </p>
                                        </div>


                                        <div class="rounded-xl border border-border bg-white p-4">
                                            <p class="text-[10px] font-semibold text-muted">
                                                Delivered
                                            </p>

                                            <p class="mt-2 text-xl font-black text-accent">
                                                94
                                            </p>
                                        </div>

                                    </div>


                                    <div class="mt-3 rounded-xl border border-border bg-white p-4">

                                        <div class="flex items-center justify-between">

                                            <div>
                                                <p class="text-[10px] font-semibold text-muted">
                                                    Order Pipeline
                                                </p>

                                                <p class="mt-1 text-xs font-bold text-accent">
                                                    Sales & Delivery
                                                </p>
                                            </div>

                                            <span class="rounded-lg bg-primary-light px-2 py-1 text-[9px] font-bold text-primary">
                                                Live
                                            </span>

                                        </div>


                                        <div class="mt-4 space-y-3">

                                            <div>
                                                <div class="mb-1 flex justify-between text-[9px]">
                                                    <span class="font-semibold text-muted">New Orders</span>
                                                    <span class="font-bold text-accent">32</span>
                                                </div>

                                                <div class="h-1.5 overflow-hidden rounded-full bg-surface">
                                                    <div class="h-full w-3/4 rounded-full bg-primary"></div>
                                                </div>
                                            </div>


                                            <div>
                                                <div class="mb-1 flex justify-between text-[9px]">
                                                    <span class="font-semibold text-muted">Processing</span>
                                                    <span class="font-bold text-accent">21</span>
                                                </div>

                                                <div class="h-1.5 overflow-hidden rounded-full bg-surface">
                                                    <div class="h-full w-1/2 rounded-full bg-secondary"></div>
                                                </div>
                                            </div>


                                            <div>
                                                <div class="mb-1 flex justify-between text-[9px]">
                                                    <span class="font-semibold text-muted">Delivered</span>
                                                    <span class="font-bold text-accent">94</span>
                                                </div>

                                                <div class="h-1.5 overflow-hidden rounded-full bg-surface">
                                                    <div class="h-full w-[88%] rounded-full bg-primary"></div>
                                                </div>
                                            </div>

                                        </div>

                                    </div>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>

        </section>


        {{-- Features --}}
        <section class="border-y border-border bg-white">

            <div class="mx-auto max-w-7xl px-6 py-16 lg:px-8">

                <div class="mx-auto max-w-2xl text-center">

                    <p class="text-xs font-bold uppercase tracking-widest text-primary">
                        Everything in one place
                    </p>

                    <h2 class="mt-3 text-2xl font-black tracking-tight text-accent sm:text-3xl">
                        Built for the way your sales team works
                    </h2>

                    <p class="mt-3 text-sm leading-6 text-muted">
                        Keep your sales, orders, stock and delivery operations connected
                        without jumping between different systems.
                    </p>

                </div>


                <div class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">

                    @php
                        $features = [
                            [
                                'title' => 'Order Management',
                                'description' => 'Create, confirm, process and track customer orders from one place.',
                                'icon' => 'M9 5h6m-8 4h10m-10 4h10m-10 4h6',
                            ],
                            [
                                'title' => 'Sales Assignment',
                                'description' => 'Assign orders manually or automatically to your sales team.',
                                'icon' => 'M17 20h5v-2a4 4 0 00-4-4h-1M9 20H4v-2a4 4 0 014-4h1m4-8a4 4 0 11-8 0 4 4 0 018 0zm5 4a3 3 0 10-6 0',
                            ],
                            [
                                'title' => 'Inventory',
                                'description' => 'Keep track of products, stock levels, locations and transfers.',
                                'icon' => 'M3 7l9-4 9 4-9 4-9-4zm0 0v10l9 4 9-4V7M12 11v10',
                            ],
                            [
                                'title' => 'Delivery Tracking',
                                'description' => 'Move orders through delivery and keep failed and returned orders visible.',
                                'icon' => 'M3 7h11v10H3V7zm11 3h4l3 3v4h-7v-7zM7 20a2 2 0 100-4 2 2 0 000 4zm11 0a2 2 0 100-4 2 2 0 000 4z',
                            ],
                        ];
                    @endphp


                    @foreach ($features as $feature)

                        <div class="rounded-2xl border border-border bg-surface p-5 transition hover:-translate-y-0.5 hover:shadow-md">

                            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-primary-light text-primary">

                                <svg
                                    class="h-5 w-5"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke="currentColor"
                                    stroke-width="1.8">
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="{{ $feature['icon'] }}" />
                                </svg>

                            </div>


                            <h3 class="mt-4 text-sm font-extrabold text-accent">
                                {{ $feature['title'] }}
                            </h3>

                            <p class="mt-2 text-sm leading-6 text-muted">
                                {{ $feature['description'] }}
                            </p>

                        </div>

                    @endforeach

                </div>

            </div>

        </section>


        {{-- Bottom CTA --}}
        <section>

            <div class="mx-auto max-w-7xl px-6 py-16 lg:px-8">

                <div class="rounded-3xl bg-accent px-6 py-12 text-center shadow-xl sm:px-12">

                    <h2 class="text-2xl font-black tracking-tight text-white sm:text-3xl">
                        Ready to get to work?
                    </h2>

                    <p class="mx-auto mt-3 max-w-xl text-sm leading-6 text-white/70">
                        Sign in to access your BORDERSALES CRM workspace.
                    </p>

                    <a
                        href="{{ route('login') }}"
                        class="mt-7 inline-flex items-center justify-center rounded-xl bg-primary px-6 py-3 text-sm font-bold text-white transition hover:bg-primary-dark focus:outline-none focus:ring-2 focus:ring-primary/30">
                        Sign In
                    </a>

                </div>

            </div>

        </section>

    </main>


    {{-- Footer --}}
    <footer class="border-t border-border bg-white">

        <div class="mx-auto flex max-w-7xl flex-col gap-2 px-6 py-6 text-center sm:flex-row sm:items-center sm:justify-between sm:text-left lg:px-8">

            <p class="text-xs font-medium text-muted">
                © {{ date('Y') }} BORDERSALES CRM
            </p>

            <p class="text-xs text-muted">
                Internal business management system
            </p>

        </div>

    </footer>

</body>

</html>