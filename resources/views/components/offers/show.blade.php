<?php

use App\Models\Offer;
use Livewire\Attributes\Layout;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
class extends Component
{
    public Offer $offer;

    public function mount(Offer $offer): void
    {
        $this->authorize('offers.view');

        $this->offer = $offer->load([
            'items.product',
        ]);
    }

    public function toggleStatus(): void
    {
        $this->authorize('offers.update');

        $this->offer->update([
            'is_active' => ! $this->offer->is_active,
        ]);

        $this->offer->refresh();

        session()->flash(
            'success',
            $this->offer->is_active
                ? 'Offer activated successfully.'
                : 'Offer deactivated successfully.'
        );
    }

    public function delete(): void
    {
        $this->authorize('offers.delete');

        $this->offer->delete();

        session()->flash('success', 'Offer deleted successfully.');

        $this->redirectRoute('offers.index');
    }

    public function render()
    {
        return $this->view();
    }
};
?>

<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">

        <div>

            <a
                href="{{ route('offers.index') }}"
                class="inline-flex items-center gap-2 text-sm font-semibold text-muted transition hover:text-accent"
            >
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
                        d="m15 19-7-7 7-7"
                    />
                </svg>

                Back to Offers
            </a>

            <div class="mt-3 flex flex-wrap items-center gap-3">

                <h1 class="text-2xl font-bold tracking-tight text-accent">
                    {{ $offer->name }}
                </h1>

                @if ($offer->is_active)

                    <span class="rounded-full bg-green-50 px-3 py-1 text-xs font-bold text-green-700">
                        Active
                    </span>

                @else

                    <span class="rounded-full bg-gray-100 px-3 py-1 text-xs font-bold text-gray-600">
                        Inactive
                    </span>

                @endif

            </div>

            <p class="mt-1 text-sm text-muted">
                {{ $offer->description ?: 'No description provided for this offer.' }}
            </p>

        </div>

        <div class="flex flex-wrap gap-2">

            @can('offers.update')

                <a
                    href="{{ route('offers.edit', $offer) }}"
                    class="inline-flex items-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-primary-dark"
                >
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
                            d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13l-3.6 1.2 1.2-3.6a4.5 4.5 0 0 1 1.13-1.897L16.862 4.487Z"
                        />
                    </svg>

                    Edit Offer
                </a>

                <button
                    type="button"
                    wire:click="toggleStatus"
                    class="rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-semibold text-accent hover:bg-surface"
                >
                    {{ $offer->is_active ? 'Deactivate' : 'Activate' }}
                </button>

            @endcan

            @can('offers.delete')

                <button
                    type="button"
                    wire:click="delete"
                    wire:confirm="Are you sure you want to delete this offer? This action cannot be undone."
                    class="rounded-xl border border-red-200 bg-white px-4 py-2.5 text-sm font-semibold text-danger hover:bg-red-50"
                >
                    Delete
                </button>

            @endcan

        </div>

    </div>

    @if (session('success'))

        <div class="rounded-xl border border-secondary/20 bg-secondary-light px-4 py-3 text-sm font-medium text-secondary">
            {{ session('success') }}
        </div>

    @endif


    {{-- Summary cards --}}
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">

        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-xs font-bold uppercase tracking-wide text-muted">
                Selling Price
            </p>

            <p class="mt-2 text-2xl font-bold text-accent">
                ₦{{ number_format((float) $offer->selling_price, 2) }}
            </p>

        </div>

        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-xs font-bold uppercase tracking-wide text-muted">
                Original Price
            </p>

            <p class="mt-2 text-2xl font-bold text-accent">
                @if ($offer->original_price)
                    ₦{{ number_format((float) $offer->original_price, 2) }}
                @else
                    —
                @endif
            </p>

        </div>

        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-xs font-bold uppercase tracking-wide text-muted">
                Discount
            </p>

            <p class="mt-2 text-2xl font-bold text-secondary">
                @if ((float) $offer->discount > 0)
                    ₦{{ number_format((float) $offer->discount, 2) }}
                @else
                    —
                @endif
            </p>

        </div>

        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-xs font-bold uppercase tracking-wide text-muted">
                Created
            </p>

            <p class="mt-2 text-lg font-bold text-accent">
                {{ $offer->created_at->format('d M Y') }}
            </p>

        </div>

    </div>


    {{-- Product breakdown --}}
    <div class="grid gap-6 xl:grid-cols-2">

        {{-- Paid --}}
        <div class="rounded-2xl border border-border bg-white shadow-sm">

            <div class="flex items-center justify-between border-b border-border px-6 py-5">

                <div>
                    <h2 class="font-bold text-accent">
                        Paid Products
                    </h2>

                    <p class="mt-1 text-sm text-muted">
                        Products included in the customer's paid package.
                    </p>
                </div>

                <span class="rounded-full bg-primary-light px-3 py-1 text-xs font-bold text-primary">
                    {{ $offer->paidItems->sum('quantity') }}
                    {{ $offer->paidItems->sum('quantity') === 1 ? 'unit' : 'units' }}
                </span>

            </div>

            <div class="divide-y divide-border">

                @forelse ($offer->paidItems as $item)

                    <div class="flex items-center gap-4 px-6 py-5">

                        <div class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-surface">

                            @if ($item->product->image)

                                <img
                                    src="{{ Storage::url($item->product->image) }}"
                                    alt="{{ $item->product->name }}"
                                    class="h-full w-full object-cover"
                                >

                            @else

                                <svg
                                    class="h-6 w-6 text-muted-light"
                                    fill="none"
                                    stroke="currentColor"
                                    viewBox="0 0 24 24"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="1.8"
                                        d="M20 7.5v9a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-9m16 0-8-4-8 4m16 0-8 4m-8-4 8 4m0 0v9"
                                    />
                                </svg>

                            @endif

                        </div>

                        <div class="min-w-0 flex-1">

                            <p class="truncate font-semibold text-accent">
                                {{ $item->product->name }}
                            </p>

                            <p class="mt-1 text-xs text-muted">
                                SKU: {{ $item->product->sku }}
                            </p>

                        </div>

                        <div class="text-right">

                            <p class="text-sm font-bold text-accent">
                                × {{ $item->quantity }}
                            </p>

                            <p class="mt-1 text-xs text-muted">
                                {{ $item->product->stock_quantity }} in stock
                            </p>

                        </div>

                    </div>

                @empty

                    <div class="px-6 py-10 text-center text-sm text-muted">
                        No paid products configured.
                    </div>

                @endforelse

            </div>

        </div>


        {{-- Gifts --}}
        <div class="rounded-2xl border border-border bg-white shadow-sm">

            <div class="flex items-center justify-between border-b border-border px-6 py-5">

                <div>
                    <h2 class="font-bold text-accent">
                        Free Gifts
                    </h2>

                    <p class="mt-1 text-sm text-muted">
                        Products the customer receives for free.
                    </p>
                </div>

                <span class="rounded-full bg-secondary-light px-3 py-1 text-xs font-bold text-secondary">
                    {{ $offer->giftItems->sum('quantity') }}
                    {{ $offer->giftItems->sum('quantity') === 1 ? 'unit' : 'units' }}
                </span>

            </div>

            <div class="divide-y divide-border">

                @forelse ($offer->giftItems as $item)

                    <div class="flex items-center gap-4 px-6 py-5">

                        <div class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-secondary-light">

                            @if ($item->product->image)

                                <img
                                    src="{{ Storage::url($item->product->image) }}"
                                    alt="{{ $item->product->name }}"
                                    class="h-full w-full object-cover"
                                >

                            @else

                                <svg
                                    class="h-6 w-6 text-secondary"
                                    fill="none"
                                    stroke="currentColor"
                                    viewBox="0 0 24 24"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="1.8"
                                        d="M20 7.5v9a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-9m16 0-8-4-8 4m16 0-8 4m-8-4 8 4m0 0v9"
                                    />
                                </svg>

                            @endif

                        </div>

                        <div class="min-w-0 flex-1">

                            <div class="flex items-center gap-2">

                                <p class="truncate font-semibold text-accent">
                                    {{ $item->product->name }}
                                </p>

                                <span class="shrink-0 rounded-full bg-secondary-light px-2 py-0.5 text-[10px] font-bold uppercase text-secondary">
                                    Gift
                                </span>

                            </div>

                            <p class="mt-1 text-xs text-muted">
                                SKU: {{ $item->product->sku }}
                            </p>

                        </div>

                        <div class="text-right">

                            <p class="text-sm font-bold text-secondary">
                                × {{ $item->quantity }}
                            </p>

                            <p class="mt-1 text-xs text-muted">
                                {{ $item->product->stock_quantity }} in stock
                            </p>

                        </div>

                    </div>

                @empty

                    <div class="px-6 py-10 text-center">

                        <p class="text-sm font-semibold text-accent">
                            No free gifts
                        </p>

                        <p class="mt-1 text-xs text-muted">
                            This offer contains only paid products.
                        </p>

                    </div>

                @endforelse

            </div>

        </div>

    </div>


    {{-- Offer details --}}
    <div class="rounded-2xl border border-border bg-white shadow-sm">

        <div class="border-b border-border px-6 py-5">

            <h2 class="font-bold text-accent">
                Offer Details
            </h2>

        </div>

        <div class="grid gap-6 p-6 sm:grid-cols-2 lg:grid-cols-4">

            <div>
                <p class="text-xs font-bold uppercase tracking-wide text-muted">
                    Offer ID
                </p>

                <p class="mt-1 font-semibold text-accent">
                    #{{ $offer->id }}
                </p>
            </div>

            <div>
                <p class="text-xs font-bold uppercase tracking-wide text-muted">
                    Slug
                </p>

                <p class="mt-1 break-all font-semibold text-accent">
                    {{ $offer->slug }}
                </p>
            </div>

            <div>
                <p class="text-xs font-bold uppercase tracking-wide text-muted">
                    Paid Items
                </p>

                <p class="mt-1 font-semibold text-accent">
                    {{ $offer->paidItems->count() }}
                </p>
            </div>

            <div>
                <p class="text-xs font-bold uppercase tracking-wide text-muted">
                    Gift Items
                </p>

                <p class="mt-1 font-semibold text-secondary">
                    {{ $offer->giftItems->count() }}
                </p>
            </div>

        </div>

    </div>

</div>