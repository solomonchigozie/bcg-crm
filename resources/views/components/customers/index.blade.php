<?php

use App\Enums\OrderStatus;
use App\Models\Customer;
use Livewire\Attributes\Layout;
use Livewire\WithPagination;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
class extends Component
{
    use WithPagination;

    public string $search = '';

    public string $reviewFilter = 'all';

    public int $perPage = 20;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->resetPage();
    }

    public function updatedReviewFilter(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $customers = Customer::query()
            ->withCount([
                'orders',
                'orders as delivered_orders_count' => function ($query) {
                    $query->where('status', OrderStatus::DELIVERED->value);
                },
                'orders as failed_orders_count' => function ($query) {
                    $query->whereIn('status', [
                        OrderStatus::FAILED_DELIVERY->value,
                        OrderStatus::RETURNED->value,
                    ]);
                },
            ])
            ->withSum('orders', 'total_amount')
            ->when($this->reviewFilter === 'watchlist', fn ($query) => $query->where('review_status', 'watchlist'))
            ->when($this->reviewFilter === 'do_not_accept', fn ($query) => $query->where('review_status', 'do_not_accept'))
            ->when($this->reviewFilter === 'unflagged', fn ($query) => $query->whereNull('review_status'))
            ->when($this->search !== '', function ($query) {
                $search = '%' . trim($this->search) . '%';

                $query->where(function ($query) use ($search) {
                    $query
                        ->where('name', 'like', $search)
                        ->orWhere('phone', 'like', $search)
                        ->orWhere('email', 'like', $search)
                        ->orWhere('city', 'like', $search)
                        ->orWhere('state', 'like', $search);
                });
            })
            ->orderByDesc('last_order_at')
            ->orderByDesc('created_at')
            ->paginate($this->perPage);

        return $this->view([
            'customers' => $customers,
        ]);
    }
}
?>

<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">

        <div>
            <h1 class="text-2xl font-bold tracking-tight text-accent">
                Customers
            </h1>

            <p class="mt-1 text-sm text-muted">
                Manage customers and view their complete order history.
            </p>
        </div>

        <a
            href="{{ route('customers.export') }}"
            wire:navigate
            class="inline-flex h-10 items-center justify-center gap-2 rounded-xl bg-primary px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-primary/90"
        >
            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v12m0 0 4-4m-4 4-4-4M5 17v3h14v-3"/>
            </svg>
            Export Contacts
        </a>

    </div>


    {{-- Search / Filters --}}
    <div class="rounded-2xl border border-border bg-white p-4 shadow-sm">

        <div class="flex flex-col gap-3 sm:flex-row sm:items-center">

            <div class="relative flex-1">

                <svg
                    class="pointer-events-none absolute left-3 top-1/2 h-5 w-5 -translate-y-1/2 text-muted-light"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="m21 21-4.35-4.35m2.35-5.65a8 8 0 1 1-16 0 8 8 0 0 1 16 0z"
                    />
                </svg>

                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Search customers by name, phone, email or location..."
                    class="w-full rounded-xl border border-border bg-surface py-2.5 pl-10 pr-4 text-sm text-accent outline-none transition placeholder:text-muted-light focus:border-secondary focus:ring-2 focus:ring-secondary/10"
                >

            </div>

            <select
                wire:model.live="reviewFilter"
                class="rounded-xl border border-border bg-white px-4 py-2.5 text-sm text-accent outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/10"
            >
                <option value="all">All review statuses</option>
                <option value="watchlist">Watchlist</option>
                <option value="do_not_accept">Do Not Accept Orders</option>
                <option value="unflagged">No manual flag</option>
            </select>

            <select
                wire:model.live="perPage"
                class="rounded-xl border border-border bg-white px-4 py-2.5 text-sm text-accent outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/10"
            >
                <option value="10">10 per page</option>
                <option value="20">20 per page</option>
                <option value="50">50 per page</option>
                <option value="100">100 per page</option>
            </select>

        </div>

    </div>


    {{-- Customer Table --}}
    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

        <div class="overflow-x-auto">

            <table class="min-w-full divide-y divide-border">

                <thead class="bg-surface">

                    <tr>

                        <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-muted">
                            Customer
                        </th>

                        <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-muted">
                            Location
                        </th>

                        <th class="px-6 py-4 text-center text-xs font-semibold uppercase tracking-wider text-muted">
                            Orders
                        </th>

                        <th class="px-6 py-4 text-center text-xs font-semibold uppercase tracking-wider text-muted">
                            Delivered
                        </th>

                        <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-muted">
                            Customer Review
                        </th>

                        <th class="px-6 py-4 text-center text-xs font-semibold uppercase tracking-wider text-muted">
                            Failed / Returned
                        </th>

                        <th class="px-6 py-4 text-right text-xs font-semibold uppercase tracking-wider text-muted">
                            Order Value
                        </th>

                        <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-muted">
                            Last Order
                        </th>

                        <th class="px-6 py-4"></th>

                    </tr>

                </thead>

                <tbody class="divide-y divide-border">

                    @forelse($customers as $customer)

                        <tr class="transition hover:bg-surface/70">

                            {{-- Customer --}}
                            <td class="whitespace-nowrap px-6 py-4">

                                <div class="flex items-center gap-3">

                                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-primary-light text-sm font-bold text-primary">
                                        {{ strtoupper(substr($customer->name, 0, 1)) }}
                                    </div>

                                    <div>

                                        <a
                                            href="{{ route('customers.show', $customer) }}"
                                            class="font-semibold text-accent hover:text-secondary"
                                        >
                                            {{ $customer->name }}
                                        </a>

                                        <p class="mt-0.5 text-sm text-muted">
                                            {{ $customer->phone }}
                                        </p>

                                        @if($customer->email)
                                            <p class="mt-0.5 text-xs text-muted-light">
                                                {{ $customer->email }}
                                            </p>
                                        @endif

                                    </div>

                                </div>

                            </td>


                            {{-- Location --}}
                            <td class="px-6 py-4">

                                @if($customer->city || $customer->state)

                                    <p class="text-sm font-medium text-accent">
                                        {{ $customer->city ?: '—' }}
                                    </p>

                                    @if($customer->state)
                                        <p class="mt-0.5 text-xs text-muted">
                                            {{ $customer->state }}
                                        </p>
                                    @endif

                                @else

                                    <span class="text-sm text-muted-light">
                                        —
                                    </span>

                                @endif

                            </td>


                            {{-- Orders --}}
                            <td class="whitespace-nowrap px-6 py-4 text-center">

                                <span class="inline-flex min-w-8 items-center justify-center rounded-lg bg-secondary-light px-2.5 py-1 text-sm font-semibold text-secondary">
                                    {{ $customer->orders_count }}
                                </span>

                            </td>


                            {{-- Delivered --}}
                            <td class="whitespace-nowrap px-6 py-4 text-center">

                                <span class="inline-flex min-w-8 items-center justify-center rounded-lg bg-green-50 px-2.5 py-1 text-sm font-semibold text-success">
                                    {{ $customer->delivered_orders_count }}
                                </span>

                            </td>


                            {{-- Customer Review --}}
                            <td class="whitespace-nowrap px-6 py-4">
                                @if($customer->review_status === 'do_not_accept')
                                    <span class="inline-flex rounded-full bg-red-50 px-2.5 py-1 text-xs font-semibold text-red-700">Do Not Accept</span>
                                @elseif($customer->review_status === 'watchlist')
                                    <span class="inline-flex rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-700">Watchlist</span>
                                @else
                                    <span class="text-sm text-muted-light">—</span>
                                @endif
                            </td>

                            {{-- Failed --}}
                            <td class="whitespace-nowrap px-6 py-4 text-center">

                                @if($customer->failed_orders_count > 0)

                                    <span class="inline-flex min-w-8 items-center justify-center rounded-lg bg-red-50 px-2.5 py-1 text-sm font-semibold text-danger">
                                        {{ $customer->failed_orders_count }}
                                    </span>

                                @else

                                    <span class="text-sm text-muted-light">
                                        0
                                    </span>

                                @endif

                            </td>


                            {{-- Lifetime Value --}}
                            <td class="whitespace-nowrap px-6 py-4 text-right">

                                <span class="text-sm font-semibold text-accent">
                                    ₦{{ number_format((float) ($customer->orders_sum_total_amount ?? 0), 2) }}
                                </span>

                            </td>


                            {{-- Last Order --}}
                            <td class="whitespace-nowrap px-6 py-4">

                                @if($customer->last_order_at)

                                    <p class="text-sm text-accent">
                                        {{ $customer->last_order_at->format('M d, Y') }}
                                    </p>

                                    <p class="mt-0.5 text-xs text-muted">
                                        {{ $customer->last_order_at->diffForHumans() }}
                                    </p>

                                @else

                                    <span class="text-sm text-muted-light">
                                        No orders
                                    </span>

                                @endif

                            </td>


                            {{-- Action --}}
                            <td class="whitespace-nowrap px-6 py-4 text-right">

                                <a
                                    href="{{ route('customers.show', $customer) }}"
                                    class="inline-flex h-9 items-center gap-2 rounded-lg border border-border bg-white px-3 text-sm font-medium text-muted transition hover:border-secondary hover:bg-secondary-light hover:text-secondary"
                                >

                                    View

                                    <svg
                                        class="h-4 w-4"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="2"
                                            d="m9 5 7 7-7 7"
                                        />
                                    </svg>

                                </a>

                            </td>

                        </tr>

                    @empty

                        <tr>

                            <td colspan="9" class="px-6 py-16 text-center">

                                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-surface">

                                    <svg
                                        class="h-7 w-7 text-muted-light"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="1.5"
                                            d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m9-10a4 4 0 1 0 0-8 4 4 0 0 0 0 8zm7 10v-2a4 4 0 0 0-3-3.87m-1-12a4 4 0 0 1 0 7.75"
                                        />
                                    </svg>

                                </div>

                                <h3 class="mt-4 text-sm font-semibold text-accent">
                                    No customers found
                                </h3>

                                <p class="mt-1 text-sm text-muted">
                                    @if($search)
                                        Try changing your search.
                                    @else
                                        Customers will appear here when orders are created.
                                    @endif
                                </p>

                            </td>

                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>


        {{-- Pagination --}}
        @if($customers->hasPages())

            <div class="border-t border-border px-6 py-4">
                {{ $customers->links() }}
            </div>

        @endif

    </div>

</div>