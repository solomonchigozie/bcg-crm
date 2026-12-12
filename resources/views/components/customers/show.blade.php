<?php

use App\Enums\OrderStatus;
use App\Models\Customer;
use Livewire\Attributes\Layout;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
class extends Component
{
    public Customer $customer;

    public string $reviewStatus = 'none';

    public string $reviewNote = '';

    public function mount(Customer $customer): void
    {
        $this->authorize('customers.view');

        $this->customer = $customer->load('reviewUpdatedBy');
        $this->reviewStatus = $customer->review_status ?? 'none';
        $this->reviewNote = $customer->review_note ?? '';
    }

    public function saveCustomerReview(): void
    {
        $this->authorize('customers.update');

        $validated = $this->validate([
            'reviewStatus' => ['required', 'in:none,watchlist,do_not_accept'],
            'reviewNote' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->customer->update([
            'review_status' => $validated['reviewStatus'] === 'none' ? null : $validated['reviewStatus'],
            'review_note' => $validated['reviewNote'] ?: null,
            'review_updated_by' => auth()->id(),
            'review_updated_at' => now(),
        ]);

        $this->customer->refresh()->load('reviewUpdatedBy');
        session()->flash('success', 'Customer review updated successfully.');
    }

    public function render()
    {
        $this->customer->loadMissing('reviewUpdatedBy');

        $orders = $this->customer
            ->orders()
            ->with(['items'])
            ->latest()
            ->get();

        $totalOrders = $orders->count();

        $deliveredOrders = $orders->where(
            'status',
            OrderStatus::DELIVERED->value
        )->count();

        $failedOrders = $orders->whereIn('status', [
            OrderStatus::FAILED_DELIVERY->value,
            OrderStatus::RETURNED->value,
        ])->count();

        $cancelledOrders = $orders->where(
            'status',
            OrderStatus::CANCELLED->value
        )->count();

        $lifetimeValue = $orders->sum(
            fn ($order) => (float) $order->total_amount
        );

        return $this->view([
            'orders' => $orders,
            'totalOrders' => $totalOrders,
            'deliveredOrders' => $deliveredOrders,
            'failedOrders' => $failedOrders,
            'cancelledOrders' => $cancelledOrders,
            'lifetimeValue' => $lifetimeValue,
        ]);
    }

    private function statusClasses(string $status): string
    {
        return match ($status) {
            OrderStatus::NEW->value =>
                'bg-blue-50 text-blue-700',

            OrderStatus::PENDING_CONFIRMATION->value =>
                'bg-amber-50 text-amber-700',

            OrderStatus::CONFIRMED->value =>
                'bg-emerald-50 text-emerald-700',

            OrderStatus::PROCESSING->value =>
                'bg-purple-50 text-purple-700',

            OrderStatus::ASSIGNED->value =>
                'bg-indigo-50 text-indigo-700',

            OrderStatus::OUT_FOR_DELIVERY->value =>
                'bg-cyan-50 text-cyan-700',

            OrderStatus::DELIVERED->value =>
                'bg-green-50 text-green-700',

            OrderStatus::FAILED_DELIVERY->value =>
                'bg-red-50 text-red-700',

            OrderStatus::RETURNED->value =>
                'bg-orange-50 text-orange-700',

            OrderStatus::CANCELLED->value =>
                'bg-gray-100 text-gray-700',

            default =>
                'bg-gray-100 text-gray-700',
        };
    }
}
?>

<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">

        <div class="flex items-center gap-3">

            <a
                href="{{ route('customers.index') }}"
                class="flex h-10 w-10 items-center justify-center rounded-xl border border-border bg-white text-muted transition hover:border-secondary hover:bg-secondary-light hover:text-secondary"
            >
                <svg
                    class="h-5 w-5"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="m15 19-7-7 7-7"
                    />
                </svg>
            </a>

            <div>

                <h1 class="text-2xl font-bold tracking-tight text-accent">
                    {{ $customer->name }}
                </h1>

                <p class="mt-1 text-sm text-muted">
                    Customer profile and order history
                </p>

            </div>

        </div>

        <a
            href="tel:{{ $customer->phone }}"
            class="inline-flex items-center justify-center gap-2 rounded-xl bg-secondary px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-secondary-dark"
        >

            <svg
                class="h-4 w-4"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
            >
                <path
                    stroke-linecap="round"
                    stroke-width="2"
                    d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.79 19.79 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.12.9.33 1.78.62 2.63a2 2 0 0 1-.45 2.11L8 9.73a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.85.29 1.73.5 2.63.62A2 2 0 0 1 22 16.92z"
                />
            </svg>

            Call Customer

        </a>

    </div>


    {{-- KPI Cards --}}
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">

        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-sm font-medium text-muted">
                Total Orders
            </p>

            <p class="mt-2 text-2xl font-bold text-accent">
                {{ $totalOrders }}
            </p>

        </div>


        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-sm font-medium text-muted">
                Delivered
            </p>

            <p class="mt-2 text-2xl font-bold text-success">
                {{ $deliveredOrders }}
            </p>

        </div>


        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-sm font-medium text-muted">
                Failed / Returned
            </p>

            <p class="mt-2 text-2xl font-bold text-danger">
                {{ $failedOrders }}
            </p>

        </div>


        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-sm font-medium text-muted">
                Lifetime Value
            </p>

            <p class="mt-2 text-xl font-bold text-secondary">
                ₦{{ number_format($lifetimeValue, 2) }}
            </p>

        </div>

    </div>


    <div class="grid gap-6 lg:grid-cols-3">

        {{-- Customer Information --}}
        <div class="rounded-2xl border border-border bg-white shadow-sm">

            <div class="border-b border-border px-6 py-5">

                <h2 class="font-semibold text-accent">
                    Customer Information
                </h2>

            </div>

            <div class="space-y-5 p-6">

                <div>
                    <p class="text-xs font-medium uppercase tracking-wide text-muted">
                        Full Name
                    </p>

                    <p class="mt-1 text-sm font-medium text-accent">
                        {{ $customer->name }}
                    </p>
                </div>


                <div>
                    <p class="text-xs font-medium uppercase tracking-wide text-muted">
                        Phone
                    </p>

                    <a
                        href="tel:{{ $customer->phone }}"
                        class="mt-1 block text-sm font-medium text-secondary hover:underline"
                    >
                        {{ $customer->phone }}
                    </a>
                </div>


                @if($customer->email)

                    <div>
                        <p class="text-xs font-medium uppercase tracking-wide text-muted">
                            Email
                        </p>

                        <p class="mt-1 break-all text-sm text-accent">
                            {{ $customer->email }}
                        </p>
                    </div>

                @endif


                @if($customer->address)

                    <div>
                        <p class="text-xs font-medium uppercase tracking-wide text-muted">
                            Address
                        </p>

                        <p class="mt-1 whitespace-pre-line text-sm text-accent">
                            {{ $customer->address }}
                        </p>
                    </div>

                @endif


                @if($customer->city || $customer->state)

                    <div>
                        <p class="text-xs font-medium uppercase tracking-wide text-muted">
                            Location
                        </p>

                        <p class="mt-1 text-sm text-accent">
                            {{ $customer->city }}

                            @if($customer->city && $customer->state)
                                ,
                            @endif

                            {{ $customer->state }}
                        </p>
                    </div>

                @endif


                @if($customer->landmark)

                    <div>
                        <p class="text-xs font-medium uppercase tracking-wide text-muted">
                            Landmark
                        </p>

                        <p class="mt-1 text-sm text-accent">
                            {{ $customer->landmark }}
                        </p>
                    </div>

                @endif


                @if($customer->notes)

                    <div>

                        <p class="text-xs font-medium uppercase tracking-wide text-muted">
                            Notes
                        </p>

                        <div class="mt-2 rounded-xl bg-surface p-3 text-sm leading-6 text-accent">
                            {{ $customer->notes }}
                        </div>

                    </div>

                @endif


                <div class="border-t border-border pt-5">

                    <p class="text-xs font-medium uppercase tracking-wide text-muted">
                        Customer Since
                    </p>

                    <p class="mt-1 text-sm text-accent">
                        {{ $customer->created_at->format('M d, Y') }}
                    </p>

                </div>

                <div class="border-t border-border pt-5">
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="text-sm font-semibold text-accent">Manual Customer Review</h3>
                        @if($customer->review_status === 'do_not_accept')
                            <span class="rounded-full bg-red-50 px-2.5 py-1 text-xs font-semibold text-red-700">Do Not Accept Orders</span>
                        @elseif($customer->review_status === 'watchlist')
                            <span class="rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-700">Watchlist</span>
                        @else
                            <span class="rounded-full bg-surface px-2.5 py-1 text-xs font-semibold text-muted">No Manual Flag</span>
                        @endif
                    </div>

                    @if($customer->review_note)
                        <div class="mt-3 rounded-xl bg-surface p-3 text-sm leading-6 text-accent">
                            {{ $customer->review_note }}
                        </div>
                    @endif

                    @can('customers.update')
                        <form wire:submit="saveCustomerReview" class="mt-4 space-y-3">
                            <div>
                                <label for="reviewStatus" class="mb-1.5 block text-xs font-medium text-muted">Review status</label>
                                <select id="reviewStatus" wire:model="reviewStatus" class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-secondary focus:outline-none focus:ring-2 focus:ring-secondary/10">
                                    <option value="none">No manual flag</option>
                                    <option value="watchlist">Watchlist</option>
                                    <option value="do_not_accept">Do Not Accept Orders</option>
                                </select>
                                @error('reviewStatus') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="reviewNote" class="mb-1.5 block text-xs font-medium text-muted">Internal review note</label>
                                <textarea id="reviewNote" wire:model="reviewNote" rows="3" maxlength="2000" placeholder="Record delivery issues or important customer context..." class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent placeholder:text-muted-light focus:border-secondary focus:outline-none focus:ring-2 focus:ring-secondary/10"></textarea>
                                @error('reviewNote') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                            </div>
                            <button type="submit" wire:loading.attr="disabled" class="inline-flex items-center justify-center rounded-lg bg-secondary px-4 py-2 text-sm font-semibold text-white transition hover:bg-secondary-dark disabled:opacity-60">
                                <span wire:loading.remove wire:target="saveCustomerReview">Save Review</span>
                                <span wire:loading wire:target="saveCustomerReview">Saving...</span>
                            </button>
                        </form>
                    @endif

                    @if($customer->review_updated_at)
                        <p class="mt-3 text-xs text-muted">
                            Last reviewed
                            @if($customer->reviewUpdatedBy)
                                by {{ $customer->reviewUpdatedBy->name }}
                            @endif
                            on {{ $customer->review_updated_at->format('M d, Y · h:i A') }}
                        </p>
                    @endif

                    <p class="mt-3 text-xs leading-5 text-muted">
                        This is an internal warning flag. It does not automatically block order submissions.
                    </p>
                </div>

            </div>

        </div>


        {{-- Order History --}}
        <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm lg:col-span-2">

            <div class="flex items-center justify-between border-b border-border px-6 py-5">

                <div>

                    <h2 class="font-semibold text-accent">
                        Order History
                    </h2>

                    <p class="mt-1 text-sm text-muted">
                        All orders placed by this customer
                    </p>

                </div>

                <span class="rounded-lg bg-secondary-light px-3 py-1 text-sm font-semibold text-secondary">
                    {{ $totalOrders }} {{ Str::plural('order', $totalOrders) }}
                </span>

            </div>


            <div class="divide-y divide-border">

                @forelse($orders as $order)

                    <a
                        href="{{ route('orders.show', $order) }}"
                        class="block px-6 py-5 transition hover:bg-surface"
                    >

                        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">

                            <div class="flex items-start gap-4">

                                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary-light text-primary">

                                    <svg
                                        class="h-5 w-5"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="1.8"
                                            d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13 5.4 5M7 13l-2 2a1 1 0 0 0 .7 1.7h11.8M10 20a1 1 0 1 1-2 0m10 0a1 1 0 1 1-2 0"
                                        />
                                    </svg>

                                </div>


                                <div>

                                    <p class="font-semibold text-accent">
                                        {{ $order->order_number }}
                                    </p>

                                    <p class="mt-1 text-sm text-muted">
                                        {{ $order->offer_name }}
                                    </p>

                                    <p class="mt-1 text-xs text-muted-light">
                                        {{ $order->created_at->format('M d, Y · h:i A') }}
                                    </p>

                                </div>

                            </div>


                            <div class="flex items-center justify-between gap-5 sm:justify-end">

                                <div class="text-right">

                                    <p class="font-semibold text-accent">
                                        ₦{{ number_format((float) $order->total_amount, 2) }}
                                    </p>

                                    <span class="mt-1 inline-flex rounded-full px-2.5 py-1 text-xs font-semibold {{ $this->statusClasses($order->status) }}">
                                        {{ $order->statusLabel() }}
                                    </span>

                                </div>

                                <svg
                                    class="h-5 w-5 text-muted-light"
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

                            </div>

                        </div>


                        {{-- Items --}}
                        @if($order->items->count())

                            <div class="mt-4 border-t border-border pt-3">

                                <div class="flex flex-wrap gap-2">

                                    @foreach($order->items as $item)

                                        <span class="inline-flex items-center rounded-lg bg-surface px-2.5 py-1 text-xs text-muted">

                                            @if($item->isGift())
                                                🎁
                                            @endif

                                            {{ $item->product_name }}
                                            ×{{ $item->quantity }}

                                        </span>

                                    @endforeach

                                </div>

                            </div>

                        @endif

                    </a>

                @empty

                    <div class="px-6 py-16 text-center">

                        <p class="text-sm font-semibold text-accent">
                            No orders yet
                        </p>

                        <p class="mt-1 text-sm text-muted">
                            This customer has not placed any orders.
                        </p>

                    </div>

                @endforelse

            </div>

        </div>

    </div>

</div>