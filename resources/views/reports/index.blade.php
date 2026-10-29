<x-layouts.app
    title="Reports"
    heading="Reports">
    <div class="space-y-8">

        {{-- Header --}}
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
            <div>
                <p class="text-sm font-medium text-secondary">
                    Business performance and operational insights
                </p>

                <h2 class="mt-1 text-2xl font-extrabold tracking-tight text-accent sm:text-3xl">
                    Reports
                </h2>

                <p class="mt-2 max-w-2xl text-sm text-muted">
                    Review sales, delivery, products, customers and marketing performance
                    from one place.
                </p>
            </div>
        </div>


        {{-- Report Cards --}}
        <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">

            {{-- Sales --}}
            <a
                href="{{ route('reports.sales') }}"
                class="group rounded-2xl border border-border bg-surface p-6 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
                <div class="flex items-start justify-between">
                    <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-primary-light text-primary">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="1.8"
                                d="M3 3v18h18M7 16l3-4 3 2 5-7" />
                        </svg>
                    </div>

                    <span class="text-muted transition group-hover:translate-x-1">
                        →
                    </span>
                </div>

                <h3 class="mt-5 text-lg font-bold text-accent">
                    Sales Report
                </h3>

                <p class="mt-2 text-sm leading-6 text-muted">
                    Analyse orders, delivered revenue, average order value,
                    cancellations, returns and sales trends.
                </p>

                <div class="mt-5 text-sm font-semibold text-primary">
                    View sales report
                </div>
            </a>


            {{-- Delivery --}}
            <a
                href="{{ route('reports.delivery') }}"
                class="group rounded-2xl border border-border bg-surface p-6 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
                <div class="flex items-start justify-between">
                    <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-secondary-light text-secondary">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="1.8"
                                d="M3 7h11v10H3zM14 10h4l3 3v4h-7zM7 17a2 2 0 1 0 4 0M17 17a2 2 0 1 0 4 0" />
                        </svg>
                    </div>

                    <span class="text-muted transition group-hover:translate-x-1">
                        →
                    </span>
                </div>

                <h3 class="mt-5 text-lg font-bold text-accent">
                    Delivery Report
                </h3>

                <p class="mt-2 text-sm leading-6 text-muted">
                    Track delivered orders, failed deliveries, returns and
                    delivery performance by agent.
                </p>

                <div class="mt-5 text-sm font-semibold text-secondary">
                    View delivery report
                </div>
            </a>


            {{-- Products --}}
            <a
                href="{{ route('reports.product') }}"
                class="group rounded-2xl border border-border bg-surface p-6 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
                <div class="flex items-start justify-between">
                    <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-primary-light text-primary">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="1.8"
                                d="M20 7l-8-4-8 4m16 0v10l-8 4-8-4V7m16 0l-8 4m-8-4l8 4m0 0v10" />
                        </svg>
                    </div>

                    <span class="text-muted transition group-hover:translate-x-1">
                        →
                    </span>
                </div>

                <h3 class="mt-5 text-lg font-bold text-accent">
                    Product Report
                </h3>

                <p class="mt-2 text-sm leading-6 text-muted">
                    See products sold, quantities, paid items, gifts,
                    revenue and product performance.
                </p>

                <div class="mt-5 text-sm font-semibold text-primary">
                    View product report
                </div>
            </a>


            {{-- Offers --}}
            <a
                href="{{ route('reports.offer') }}"
                class="group rounded-2xl border border-border bg-surface p-6 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
                <div class="flex items-start justify-between">
                    <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-secondary-light text-secondary">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="1.8"
                                d="M20 12v7a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-7M3 7h18v5H3zM12 7v14M8 7a3 3 0 1 1 4-3 3 3 0 1 1 4 3" />
                        </svg>
                    </div>

                    <span class="text-muted transition group-hover:translate-x-1">
                        →
                    </span>
                </div>

                <h3 class="mt-5 text-lg font-bold text-accent">
                    Offer Report
                </h3>

                <p class="mt-2 text-sm leading-6 text-muted">
                    Compare offers by orders, revenue, quantities sold and
                    overall commercial performance.
                </p>

                <div class="mt-5 text-sm font-semibold text-secondary">
                    View offer report
                </div>
            </a>


            {{-- Customers --}}
            <a
                href="{{ route('reports.customer') }}"
                class="group rounded-2xl border border-border bg-surface p-6 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
                <div class="flex items-start justify-between">
                    <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-primary-light text-primary">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="1.8"
                                d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75" />
                        </svg>
                    </div>

                    <span class="text-muted transition group-hover:translate-x-1">
                        →
                    </span>
                </div>

                <h3 class="mt-5 text-lg font-bold text-accent">
                    Customer Report
                </h3>

                <p class="mt-2 text-sm leading-6 text-muted">
                    Understand customer growth, repeat purchases, order
                    frequency and customer revenue.
                </p>

                <div class="mt-5 text-sm font-semibold text-primary">
                    View customer report
                </div>
            </a>


            {{-- Inventory --}}
            <a
                href="{{ route('reports.inventory') }}"
                class="group rounded-2xl border border-border bg-surface p-6 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
                <div class="flex items-start justify-between">
                    <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-secondary-light text-secondary">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="1.8"
                                d="M11 5.88L17 3v18l-6-2.88M11 5.88v12.24M17 3l4 2v14l-4 2M7 8v8M3 9v6" />
                        </svg>
                    </div>

                    <span class="text-muted transition group-hover:translate-x-1">
                        →
                    </span>
                </div>

                <h3 class="mt-5 text-lg font-bold text-accent">
                    Inventory Report
                </h3>

                <p class="mt-2 text-sm leading-6 text-muted">
                    Track inventory levels, stock movements, and supply chain performance.
                </p>

                <div class="mt-5 text-sm font-semibold text-secondary">
                    View inventory report
                </div>
            </a>

        </div>


        {{-- Reporting principles --}}
        <div class="rounded-2xl border border-border bg-surface p-6 shadow-sm">
            <div class="flex items-start gap-4">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary-light text-primary">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="1.8"
                            d="M12 9v4m0 4h.01M10.3 3.8L2.9 17a2 2 0 0 0 1.75 3h14.7a2 2 0 0 0 1.75-3L13.7 3.8a2 2 0 0 0-3.4 0z" />
                    </svg>
                </div>

                <div>
                    <h3 class="font-bold text-accent">
                        How reports are calculated
                    </h3>

                    <p class="mt-1 text-sm leading-6 text-muted">
                        Reports use the CRM's actual order, delivery and inventory
                        records. Delivered revenue is based on delivered orders,
                        while failed deliveries, returns and cancellations are
                        reported separately.
                    </p>
                </div>
            </div>
        </div>

    </div>
</x-layouts.app>