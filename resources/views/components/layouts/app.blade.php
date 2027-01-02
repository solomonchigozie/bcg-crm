<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>
        {{ $title ?? 'Dashboard' }} — BORDERSALES CRM
    </title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    @livewireStyles
</head>

<body class="min-h-screen bg-surface antialiased">

    <div
        x-data="{ sidebarOpen: false }"
        class="min-h-screen">

        {{-- Mobile backdrop --}}
        <div
            x-show="sidebarOpen"
            x-transition.opacity
            @click="sidebarOpen = false"
            class="fixed inset-0 z-40 bg-accent/40 lg:hidden"></div>

        {{-- Sidebar --}}
        <aside
            :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
            class="fixed inset-y-0 left-0 z-50 flex w-64 flex-col border-r border-border bg-white transition-transform duration-200 ease-in-out">

            {{-- Brand --}}
            <div class="flex h-16 items-center border-b border-border px-5">

                <a
                    href="{{ route('dashboard') }}"
                    class="flex items-center gap-3">
                    <div
                        class="flex h-10 w-10 items-center justify-center rounded-xl bg-primary text-lg font-black text-white shadow-sm">
                        B
                    </div>

                    <div>
                        <div class="text-lg font-extrabold tracking-tight text-accent">
                            BORDERSALES
                        </div>

                        <div class="text-[10px] font-semibold uppercase tracking-[0.18em] text-muted">
                            CRM
                        </div>
                    </div>
                </a>

                {{-- Mobile close --}}
                <button
                    @click="sidebarOpen = false"
                    class="ml-auto rounded-lg p-2 text-muted hover:bg-surface hover:text-accent lg:hidden">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>

            </div>

            {{-- Navigation --}}
            <nav class="flex-1 overflow-y-auto px-3 py-4">

                {{-- =========================  WORKSPACE ========================== --}}
                @can('dashboard.view')
                <p class="mb-2 px-3 text-[11px] font-bold uppercase tracking-wider text-muted-light">
                    Workspace
                </p>

                <div class="space-y-0.5">

                    <a
                        href="{{ route('dashboard') }}"
                        class="group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold transition
                        {{ request()->routeIs('dashboard')
                            ? 'bg-primary-light text-primary'
                            : 'text-muted hover:bg-surface hover:text-accent' }}">
                        <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="1.8"
                                d="M3 13h8V3H3v10Zm10 8h8V3h-8v18ZM3 21h8v-6H3v6Z" />
                        </svg>

                        <span>Dashboard</span>
                    </a>

                </div>
                @endcan


                {{-- =========================
         SALES
    ========================== --}}
                @if(auth()->user()->can('orders.view') || auth()->user()->can('customers.view') || auth()->user()->can('remittance.view') || auth()->user()->can('sales_reps.view'))
                <p class="mb-2 mt-5 px-3 text-[11px] font-bold uppercase tracking-wider text-muted-light">
                    Sales
                </p>

                <div class="space-y-0.5">

                    {{-- Orders --}}
                    @can('orders.view')
                    <a
                        href="{{ route('orders.index') }}"
                        class="group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold transition
                    {{ request()->routeIs('orders.*')
                        ? 'bg-primary-light text-primary-dark'
                        : 'text-muted hover:bg-surface hover:text-accent' }}">
                        <svg
                            class="h-5 w-5 shrink-0"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8">
                            <path d="M6 2h12l2 5H4l2-5Z" />
                            <path d="M4 7v13a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7" />
                            <path d="M9 11h6" />
                        </svg>

                        <span>Orders</span>
                    </a>
                    @endcan

                    {{-- Customers --}}
                    @can('customers.view')
                    <a
                        href="{{ route('customers.index') }}"
                        class="group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold transition
                    {{ request()->routeIs('customers.*')
                        ? 'bg-primary-light text-primary-dark'
                        : 'text-muted hover:bg-surface hover:text-accent' }}">
                        <svg
                            class="h-5 w-5 shrink-0"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8">
                            <circle cx="9" cy="8" r="4" />
                            <path d="M3 21c0-3.3 2.7-6 6-6s6 2.7 6 6" />
                            <path d="M16 11c2.8 0 5 2.2 5 5" />
                            <path d="M16 4.5a3.5 3.5 0 0 1 0 7" />
                        </svg>

                        <span>Customers</span>
                    </a>
                    @endcan

                    {{-- Remittance --}}
                    @can('remittance.view')
                    @php
                        $pendingRemittanceCount = \App\Models\Order::query()
                            ->where('status', 'delivered')
                            ->where('remittance_status', 'pending')
                            ->count();
                    @endphp
                    <a
                        href="{{ route('remittances.index') }}"
                        wire:navigate
                        class="{{ request()->routeIs('remittances.*')
                            ? 'bg-primary-light text-primary'
                            : 'text-muted hover:bg-surface hover:text-accent' }}
                        flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold transition">
                        <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                d="M3 7h18M5 7v13h14V7M8 11h8M8 15h5M7 4h10" />
                        </svg>
                        <span class="flex-1">Remittance</span>
                        @if ($pendingRemittanceCount > 0)
                            <span class="inline-flex min-w-5 items-center justify-center rounded-full bg-primary px-1.5 py-0.5 text-[10px] font-bold leading-none text-white">
                                {{ $pendingRemittanceCount > 99 ? '99+' : $pendingRemittanceCount }}
                            </span>
                        @endif
                    </a>
                    @endcan

                </div>
                @endif


                {{-- =========================
         CATALOG
    ========================== --}}
                @if(auth()->user()->can('products.view') || auth()->user()->can('offers.view'))
                <p class="mb-2 mt-5 px-3 text-[11px] font-bold uppercase tracking-wider text-muted-light">
                    Catalog
                </p>

                <div class="space-y-0.5">

                    {{-- Products --}}
                    @can('products.view')
                    <a
                        href="{{ route('products.index') }}"
                        class="group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold transition
                    {{ request()->routeIs('products.*')
                        ? 'bg-primary-light text-primary'
                        : 'text-muted hover:bg-surface hover:text-accent' }}">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.8"
                                d="m20 12-8 8-8-8 8-8 8 8Zm-8-3v6m-3-3h6" />
                        </svg>

                        <span>Products</span>
                    </a>
                    @endcan


                    {{-- Offers --}}
                    @can('offers.view')
                    <a
                        href="{{ route('offers.index') }}"
                        class="group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold transition
                    {{ request()->routeIs('offers.*')
                        ? 'bg-primary-light text-primary'
                        : 'text-muted hover:bg-surface hover:text-accent' }}">
                        <svg
                            class="h-5 w-5 shrink-0"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="1.8"
                                d="M20 12v6a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-6m16-4H4l8-5 8 5Zm-8 0v7" />
                        </svg>

                        <span>Offers</span>
                    </a>
                    @endcan

                </div>
                @endif


                {{-- =========================
         OPERATIONS
    ========================== --}}
                @if(
                auth()->user()->can('inventory.view') ||
                auth()->user()->can('orders.view') ||
                auth()->user()->can('delivery.view')
                )
                <p class="mb-2 mt-5 px-3 text-[11px] font-bold uppercase tracking-wider text-muted-light">
                    Operations
                </p>

                <div class="space-y-0.5">

                    {{-- Inventory menu --}}
                    @can('inventory.view')
                    <div x-data="{ inventoryOpen: {{ request()->routeIs('inventory.*') ? 'true' : 'false' }} }" class="space-y-0.5">
                        <button
                            type="button"
                            @click="inventoryOpen = !inventoryOpen"
                            :aria-expanded="inventoryOpen"
                            class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold transition
                            {{ request()->routeIs('inventory.*') ? 'bg-secondary-light text-secondary' : 'text-muted hover:bg-surface hover:text-accent' }}">
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M20 7 12 3 4 7v10l8 4 8-4V7Z M4 7l8 4 8-4M12 11v10"/>
                            </svg>
                            <span class="flex-1 text-left">Inventory</span>
                            <svg class="h-4 w-4 shrink-0 transition-transform" :class="inventoryOpen ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m6 9 6 6 6-6"/>
                            </svg>
                        </button>

                        <div x-show="inventoryOpen" x-transition class="ml-3 space-y-0.5 border-l border-border py-1 pl-3">
                            <a href="{{ route('inventory.index') }}" wire:navigate class="flex items-center rounded-lg px-3 py-2 text-sm transition {{ request()->routeIs('inventory.index') ? 'bg-primary-light font-semibold text-primary' : 'text-muted hover:bg-surface hover:text-accent' }}">Overview</a>
                            @can('inventory.adjust')
                                <a href="{{ route('inventory.receive') }}" wire:navigate class="flex items-center rounded-lg px-3 py-2 text-sm transition {{ request()->routeIs('inventory.receive') ? 'bg-primary-light font-semibold text-primary' : 'text-muted hover:bg-surface hover:text-accent' }}">Receive Stock</a>
                            @endcan
                            <a href="{{ route('inventory.received-stock') }}" wire:navigate class="flex items-center rounded-lg px-3 py-2 text-sm transition {{ request()->routeIs('inventory.received-stock') ? 'bg-primary-light font-semibold text-primary' : 'text-muted hover:bg-surface hover:text-accent' }}">Received Stock Logs</a>
                            <a href="{{ route('inventory.transfers.index') }}" wire:navigate class="flex items-center rounded-lg px-3 py-2 text-sm transition {{ request()->routeIs('inventory.transfers.*') ? 'bg-primary-light font-semibold text-primary' : 'text-muted hover:bg-surface hover:text-accent' }}">Stock Transfers</a>
                            <a href="{{ route('inventory.office-stock') }}" wire:navigate class="flex items-center rounded-lg px-3 py-2 text-sm transition {{ request()->routeIs('inventory.office-stock') ? 'bg-primary-light font-semibold text-primary' : 'text-muted hover:bg-surface hover:text-accent' }}">Stock in Office</a>
                            <a href="{{ route('inventory.agent-stock') }}" wire:navigate class="flex items-center rounded-lg px-3 py-2 text-sm transition {{ request()->routeIs('inventory.agent-stock') ? 'bg-primary-light font-semibold text-primary' : 'text-muted hover:bg-surface hover:text-accent' }}">Stock with Agents</a>
                            <a href="{{ route('inventory.locations.index') }}" wire:navigate class="flex items-center rounded-lg px-3 py-2 text-sm transition {{ request()->routeIs('inventory.locations.*') ? 'bg-primary-light font-semibold text-primary' : 'text-muted hover:bg-surface hover:text-accent' }}">Locations</a>
                        </div>
                    </div>
                    @endcan


                    {{-- Dispatch Queue --}}
                    @can('orders.view')
                    <a
                        href="{{ route('orders.dispatch-queue') }}"
                        wire:navigate
                        class="{{ request()->routeIs('orders.dispatch-queue')
                        ? 'bg-primary-light text-primary'
                        : 'text-muted hover:bg-surface hover:text-accent' }}
                        flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold transition">
                        <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.8"
                                d="M3 7h13v10H3V7Zm13 4h3l2 2v4h-5v-6Zm-9 6h.01M18 17h.01" />
                        </svg>

                        <span>Dispatch Queue</span>
                    </a>
                    @endcan


                    {{-- Out for Delivery --}}
                    @can('orders.view')
                    <a
                        href="{{ route('orders.out-for-delivery') }}"
                        wire:navigate
                        class="{{ request()->routeIs('orders.out-for-delivery')
                        ? 'bg-primary-light text-primary'
                        : 'text-muted hover:bg-surface hover:text-accent' }}
                        flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold transition">
                        <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.8"
                                d="M3 7h11v10H3V7Zm11 4h3l3 3v3h-6v-6Zm-8 6h.01M17 17h.01" />
                        </svg>

                        <span>Out for Delivery</span>
                    </a>
                    @endcan


                    {{-- Failed Deliveries --}}
                    @can('orders.view')
                    <a
                        href="{{ route('orders.failed-deliveries') }}"
                        wire:navigate
                        class="{{ request()->routeIs('orders.failed-deliveries')
                        ? 'bg-primary-light text-primary'
                        : 'text-muted hover:bg-surface hover:text-accent' }}
                        flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold transition">
                        <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.8"
                                d="M12 3 4 6v5c0 5 3.4 8.7 8 10 4.6-1.3 8-5 8-10V6l-8-3Zm0 5v4m0 3h.01" />
                        </svg>

                        <span>Failed Deliveries</span>
                    </a>
                    @endcan


                    {{-- Delivery Agents --}}
                    @can('delivery.view')
                    <a
                        href="{{ route('delivery-agents.index') }}"
                        wire:navigate
                        class="{{ request()->routeIs('delivery-agents.*')
                        ? 'bg-primary-light text-primary'
                        : 'text-gray-600 hover:bg-gray-50 hover:text-accent' }}
                        flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition">
                        <svg
                            class="h-5 w-5"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path
                                stroke="currentColor"
                                stroke-width="1.8"
                                stroke-linecap="round"
                                d="M2 7h3M1.5 11.5h2.5M3 16h2" />

                            <path
                                stroke="currentColor"
                                stroke-width="1.8"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M13.5 10a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5ZM14 5h3.5M10.5 20.5c0-3.5 3-5.5 6-5.5s6 2 6 5.5" />

                            <path
                                stroke="currentColor"
                                stroke-width="1.8"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M6.5 9.5h5v5h-5z" />
                        </svg>

                        <span>Delivery Agents</span>
                    </a>
                    @endcan

                </div>
                @endif


                {{-- =========================
         FINANCE
    ========================== --}}
                @can('finance.view')

                <p class="mb-2 mt-5 px-3 text-[11px] font-bold uppercase tracking-wider text-muted-light">
                    Finance
                </p>

                <div class="space-y-0.5">

                    {{-- Overview --}}
                    <a
                        href="{{ route('finance.index') }}"
                        wire:navigate
                        class="group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold transition
                {{ request()->routeIs('finance.index')
                    ? 'bg-primary-light text-primary'
                    : 'text-muted hover:bg-surface hover:text-accent' }}">
                        <svg
                            class="h-5 w-5 shrink-0"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                            stroke-width="1.8">
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M12 6v12m-3-9h4.5a2.25 2.25 0 010 4.5H9.75a2.25 2.25 0 000 4.5H15M6.75 3.75h10.5A2.25 2.25 0 0119.5 6v12a2.25 2.25 0 01-2.25 2.25H6.75A2.25 2.25 0 014.5 18V6a2.25 2.25 0 012.25-2.25z" />
                        </svg>

                        <span>Overview</span>
                    </a>


                    {{-- Income --}}
                    @can('finance.create')
                    <a
                        href="{{ route('finance.income') }}"
                        wire:navigate
                        class="group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold transition
                    {{ request()->routeIs('finance.income')
                        ? 'bg-primary-light text-primary'
                        : 'text-muted hover:bg-surface hover:text-accent' }}">
                        <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M12 18V6m0 0L7.5 10.5M12 6l4.5 4.5" />
                        </svg>

                        <span>Income</span>
                    </a>
                    @endcan


                    {{-- Expenses --}}
                    @can('finance.create')
                    <a
                        href="{{ route('finance.expenses') }}"
                        wire:navigate
                        class="group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold transition
                    {{ request()->routeIs('finance.expenses')
                        ? 'bg-primary-light text-primary'
                        : 'text-muted hover:bg-surface hover:text-accent' }}">
                        <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M12 6v12m0 0l4.5-4.5M12 18l-4.5-4.5" />
                        </svg>

                        <span>Expenses</span>
                    </a>
                    @endcan


                    {{-- Categories --}}
                    @can('finance.update')
                    <a
                        href="{{ route('finance.categories') }}"
                        wire:navigate
                        class="group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold transition
                    {{ request()->routeIs('finance.categories')
                        ? 'bg-primary-light text-primary'
                        : 'text-muted hover:bg-surface hover:text-accent' }}">
                        <svg
                            class="h-5 w-5 shrink-0"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                            stroke-width="1.8">
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M9 5.25A2.25 2.25 0 0111.25 3h1.5A2.25 2.25 0 0115 5.25v1.5A2.25 2.25 0 0112.75 9h-1.5A2.25 2.25 0 019 6.75v-1.5zM3 12.75A2.25 2.25 0 015.25 10.5h1.5A2.25 2.25 0 019 12.75v1.5a2.25 2.25 0 01-2.25 2.25h-1.5A2.25 2.25 0 013 14.25v-1.5zM15 12.75a2.25 2.25 0 012.25-2.25h1.5A2.25 2.25 0 0121 12.75v1.5a2.25 2.25 0 01-2.25 2.25h-1.5A2.25 2.25 0 0115 14.25v-1.5zM9 20.25A2.25 2.25 0 0111.25 18h1.5A2.25 2.25 0 0115 20.25v1.5" />
                        </svg>

                        <span>Categories</span>
                    </a>
                    @endcan

                    {{-- Payroll --}}
                    @can('payroll.view')
                    <a
                        href="{{ route('payroll.index') }}"
                        wire:navigate
                        class="group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold transition
                        {{ request()->routeIs('payroll.*')
                            ? 'bg-primary-light text-primary'
                            : 'text-muted hover:bg-surface hover:text-accent' }}">
                        <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m-3-9h4.5a2.25 2.25 0 010 4.5H9.75a2.25 2.25 0 000 4.5H15M6.75 3.75h10.5A2.25 2.25 0 0119.5 6v12a2.25 2.25 0 01-2.25 2.25H6.75A2.25 2.25 0 014.5 18V6a2.25 2.25 0 012.25-2.25z" />
                        </svg>
                        <span>Payroll</span>
                    </a>
                    @endcan

                </div>

                @endcan


                {{-- =========================
         INSIGHTS
    ========================== --}}
                @can('reports.view')

                <p class="mb-2 mt-5 px-3 text-[11px] font-bold uppercase tracking-wider text-muted-light">
                    Insights
                </p>

                <div x-data="{ reportsOpen: {{ request()->routeIs('reports.*') ? 'true' : 'false' }} }" class="space-y-0.5">
                    <button
                        type="button"
                        @click="reportsOpen = !reportsOpen"
                        :aria-expanded="reportsOpen"
                        class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold transition {{ request()->routeIs('reports.*') ? 'bg-primary-light text-primary' : 'text-muted hover:bg-surface hover:text-accent' }}">
                        <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 19V5m0 14h16M8 16v-4m4 4V8m4 8v-7" />
                        </svg>
                        <span class="flex-1 text-left">Reports</span>
                        <svg class="h-4 w-4 shrink-0 transition-transform" :class="reportsOpen ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m6 9 6 6 6-6" />
                        </svg>
                    </button>

                    <div x-show="reportsOpen" x-transition class="ml-3 space-y-0.5 border-l border-border py-1 pl-3">
                        <a href="{{ route('reports.index') }}" wire:navigate class="flex items-center rounded-lg px-3 py-2 text-sm transition {{ request()->routeIs('reports.index') ? 'bg-primary-light font-semibold text-primary' : 'text-muted hover:bg-surface hover:text-accent' }}">Overview</a>
                        <a href="{{ route('reports.sales') }}" wire:navigate class="flex items-center rounded-lg px-3 py-2 text-sm transition {{ request()->routeIs('reports.sales') ? 'bg-primary-light font-semibold text-primary' : 'text-muted hover:bg-surface hover:text-accent' }}">Sales Report</a>
                        <a href="{{ route('reports.delivery') }}" wire:navigate class="flex items-center rounded-lg px-3 py-2 text-sm transition {{ request()->routeIs('reports.delivery') ? 'bg-primary-light font-semibold text-primary' : 'text-muted hover:bg-surface hover:text-accent' }}">Delivery Report</a>
                        <a href="{{ route('reports.product') }}" wire:navigate class="flex items-center rounded-lg px-3 py-2 text-sm transition {{ request()->routeIs('reports.product') ? 'bg-primary-light font-semibold text-primary' : 'text-muted hover:bg-surface hover:text-accent' }}">Product Report</a>
                        <a href="{{ route('reports.offer') }}" wire:navigate class="flex items-center rounded-lg px-3 py-2 text-sm transition {{ request()->routeIs('reports.offer') ? 'bg-primary-light font-semibold text-primary' : 'text-muted hover:bg-surface hover:text-accent' }}">Offer Report</a>
                        <a href="{{ route('reports.customer') }}" wire:navigate class="flex items-center rounded-lg px-3 py-2 text-sm transition {{ request()->routeIs('reports.customer') ? 'bg-primary-light font-semibold text-primary' : 'text-muted hover:bg-surface hover:text-accent' }}">Customer Report</a>
                        <a href="{{ route('reports.marketing') }}" wire:navigate class="flex items-center rounded-lg px-3 py-2 text-sm transition {{ request()->routeIs('reports.marketing') ? 'bg-primary-light font-semibold text-primary' : 'text-muted hover:bg-surface hover:text-accent' }}">Marketing Report</a>
                        <a href="{{ route('reports.inventory') }}" wire:navigate class="flex items-center rounded-lg px-3 py-2 text-sm transition {{ request()->routeIs('reports.inventory') ? 'bg-primary-light font-semibold text-primary' : 'text-muted hover:bg-surface hover:text-accent' }}">Inventory Report</a>
                    </div>
                </div>

                @endcan


                {{-- =========================
         USER MANAGEMENT
    ========================== --}}
                @if(
                auth()->user()->can('users.view') ||
                auth()->user()->can('roles.view') ||
                auth()->user()->can('sales_reps.view')
                )

                <p class="mb-2 mt-5 px-3 text-[11px] font-bold uppercase tracking-wider text-muted-light">
                    User Management
                </p>

                <div class="space-y-0.5">

                    {{-- Users --}}
                    @can('users.view')
                    <a
                        href="{{ route('users.index') }}"
                        wire:navigate
                        class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold transition
                    {{ request()->routeIs('users.*')
                        ? 'bg-primary-light text-primary'
                        : 'text-muted hover:bg-surface hover:text-accent' }}">
                        <svg
                            class="h-5 w-5"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.8"
                                d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m9-10a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm7 2v6m3-3h-6" />
                        </svg>

                        <span>Users</span>
                    </a>
                    @endcan


                    {{-- Sales Reps --}}
                    @can('sales_reps.view')
                    <a
                        href="{{ route('sales-reps.index') }}"
                        wire:navigate
                        class="group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold transition
                        {{ request()->routeIs('sales-reps.*')
                            ? 'bg-primary-light text-primary-dark'
                            : 'text-muted hover:bg-surface hover:text-accent' }}">
                        <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M10 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm10 10v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75" />
                        </svg>
                        <span>Sales Reps</span>
                    </a>
                    @endcan

                    {{-- Roles --}}
                    @can('roles.view')
                    <a
                        href="{{ route('roles.index') }}"
                        wire:navigate
                        class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold transition
                    {{ request()->routeIs('roles.*')
                        ? 'bg-primary-light text-primary'
                        : 'text-muted hover:bg-surface hover:text-accent' }}">
                        <svg
                            class="h-5 w-5"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.8"
                                d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Zm8-3a8 8 0 0 0-.12-1.4l1.42-1.1-2-3.46-1.7.68a8 8 0 0 0-2.4-1.4L15 3h-4l-.2 2.32a8 8 0 0 0-2.4 1.4l-1.7-.68-2 3.46 1.42 1.1A8 8 0 0 0 6 12c0 .48.04.95.12 1.4L4.7 14.5l2 3.46 1.7-.68a8 8 0 0 0 2.4 1.4L11 21h4l.2-2.32a8 8 0 0 0 2.4-1.4l1.7.68 2-3.46-1.42-1.1c.08-.45.12-.92.12-1.4Z" />
                        </svg>

                        <span>Roles</span>
                    </a>
                    @endcan


                    {{-- Permissions --}}
                    @can('roles.view')
                    <a
                        href="{{ route('permissions.index') }}"
                        wire:navigate
                        class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold transition
                    {{ request()->routeIs('permissions.*')
                        ? 'bg-primary-light text-primary'
                        : 'text-muted hover:bg-surface hover:text-accent' }}">
                        <svg
                            class="h-5 w-5"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path
                                stroke="currentColor"
                                stroke-width="1.8"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" />
                        </svg>

                        <span>Permissions</span>
                    </a>
                    @endcan

                </div>

                @endif

                {{-- ========================= SETTINGS========================== --}}
                <p class="mb-2 mt-5 px-3 text-[11px] font-bold uppercase tracking-wider text-muted-light">
                    Settings
                </p>

                <div class="space-y-0.5">

                    {{-- My Profile --}}
                    <a
                        href="{{ route('settings.profile') }}"
                        wire:navigate
                        class="group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold transition
            {{ request()->routeIs('settings.profile')
                ? 'bg-primary-light text-primary'
                : 'text-muted hover:bg-surface hover:text-accent' }}">
                        <svg
                            class="h-5 w-5 shrink-0"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                            stroke-width="1.8">
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z" />
                        </svg>

                        <span>My Profile</span>
                    </a>


                    {{-- Business Settings --}}
                    @can('orders.assignment.manage')
                    <a
                        href="{{ route('settings.order-assignment') }}"
                        class="{{ request()->routeIs('settings.order-assignment')
                        ? 'bg-primary-light text-primary'
                            : 'text-muted hover:bg-surface hover:text-accent' }}
                        group flex items-center rounded-lg px-3 py-2 text-sm font-medium">
                        <svg
                            class="mr-3 h-5 w-5 shrink-0"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="2"
                                d="M12 6V4m0 16v-2m8-6h-2M6 12H4m13.657-5.657-1.414 1.414M7.757 16.243l-1.414 1.414m0-11.314L7.757 7.757m8.486 8.486 1.414 1.414" />
                        </svg>

                        Order Assignment
                    </a>
                    @endcan

                    @can('settings.update')
                    <a
                        href="{{ route('settings.business') }}"
                        wire:navigate
                        class="group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold transition
                        {{ request()->routeIs('settings.business')
                            ? 'bg-primary-light text-primary'
                            : 'text-muted hover:bg-surface hover:text-accent' }}">
                        <svg
                            class="h-5 w-5 shrink-0"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                            stroke-width="1.8">
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M3 21h18M5 21V5a2 2 0 012-2h10a2 2 0 012 2v16M9 7h2m-2 4h2m2-4h2m-2 4h2M9 21v-4h6v4" />
                        </svg>

                        <span>Business Settings</span>
                    </a>
                    @endcan
                    @can('settings.update')
                    <a
                        href="{{ route('settings.order-notifications') }}"
                        class="{{ request()->routeIs('settings.order-notifications') ? 'bg-primary/10 text-primary' : 'text-muted hover:bg-gray-50 hover:text-accent' }} flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 8l9 6 9-6M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                        </svg>

                        Order Notifications
                    </a>
                    @endcan
                    @can('settings.update')
                    <a
                        href="{{ route('settings.webhooks') }}"
                        wire:navigate
                        class="group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold transition
                        {{ request()->routeIs('settings.webhooks')
                            ? 'bg-primary-light text-primary'
                            : 'text-muted hover:bg-surface hover:text-accent' }}">
                        <svg
                            class="h-5 w-5 shrink-0"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                            stroke-width="1.8">
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M12 3v4m0 0a3 3 0 1 0 3 3h-3m0-3a3 3 0 1 1-3 3H6m6-3v7m0 0a3 3 0 1 0 3 3h3m-6-3a3 3 0 1 1-3 3H6" />
                            <circle cx="12" cy="3" r="1.5" fill="currentColor" stroke="none" />
                            <circle cx="6" cy="10" r="1.5" fill="currentColor" stroke="none" />
                            <circle cx="18" cy="17" r="1.5" fill="currentColor" stroke="none" />
                        </svg>

                        <span>Webhooks</span>
                    </a>
                    @endcan

                </div>

            </nav>
            {{-- User --}}
            <div class="border-t border-border p-4">

                <div class="flex items-center gap-3 rounded-xl p-2">

                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-secondary-light font-bold text-secondary">
                        {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                    </div>

                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-bold text-accent">
                            {{ auth()->user()->name }}
                        </p>

                        <p class="truncate text-xs text-muted">
                            {{ auth()->user()->email }}
                        </p>
                    </div>

                </div>

                <form method="POST" action="{{ route('logout') }}" class="mt-2">
                    @csrf

                    <button
                        type="submit"
                        class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold text-muted transition hover:bg-red-50 hover:text-danger">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path fill="none" stroke="currentColor" stroke-width="1.8"
                                d="M15 12H3m0 0 4-4m-4 4 4 4m5-9V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4a2 2 0 0 1-2-2v-1" />
                        </svg>

                        Sign out
                    </button>
                </form>

            </div>

        </aside>

        {{-- Main --}}
        <div class="lg:pl-64">

            {{-- Topbar --}}
            <header class="sticky top-0 z-30 flex h-20 items-center justify-between border-b border-border bg-white/95 px-4 backdrop-blur sm:px-6 lg:px-8">

                <div class="flex items-center gap-3">

                    <button
                        @click="sidebarOpen = true"
                        class="rounded-xl p-2 text-muted hover:bg-surface hover:text-accent lg:hidden">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path fill="none" stroke="currentColor" stroke-width="2"
                                d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                    </button>

                    <div>
                        <h1 class="text-lg font-bold text-accent">
                            {{ $heading ?? 'Dashboard' }}
                        </h1>

                        <p class="hidden text-xs text-muted sm:block">
                            Manage your e-commerce operations.
                        </p>
                    </div>

                </div>

                <div class="flex items-center gap-2">

                    <button
                        class="relative rounded-xl p-2.5 text-muted transition hover:bg-surface hover:text-accent"
                        title="Notifications">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path fill="none" stroke="currentColor" stroke-width="1.8"
                                d="M15 17h5l-1.5-2V10a6.5 6.5 0 0 0-13 0v5L4 17h5m6 0a3 3 0 0 1-6 0" />
                        </svg>

                        <span class="absolute right-2 top-2 h-2 w-2 rounded-full bg-primary"></span>
                    </button>

                </div>

            </header>

            {{-- Page --}}
            <main class="p-4 sm:p-6 lg:p-8">
                {{ $slot }}
            </main>

        </div>

    </div>

    @livewireScripts

</body>

</html>