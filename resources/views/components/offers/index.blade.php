<?php

use App\Models\Offer;
use Livewire\Attributes\Layout;
use Livewire\WithPagination;
use Livewire\Component;

new
    #[Layout('components.layouts.app')]
    class extends Component
    {
        use WithPagination;

        public string $search = '';

        public string $status = 'all';

        public int $perPage = 10;

        public function updatedSearch(): void
        {
            $this->resetPage();
        }

        public function updatedStatus(): void
        {
            $this->resetPage();
        }

        public function toggleStatus(Offer $offer): void
        {
            $this->authorize('offers.update');

            $offer->update([
                'is_active' => ! $offer->is_active,
            ]);

            session()->flash(
                'success',
                $offer->is_active
                    ? 'Offer activated successfully.'
                    : 'Offer deactivated successfully.'
            );
        }

        public function delete(Offer $offer): void
        {
            $this->authorize('offers.delete');

            $offer->delete();

            session()->flash('success', 'Offer deleted successfully.');
        }

        public function render()
        {
            $offers = Offer::query()
                ->withCount([
                    'paidItems',
                    'giftItems',
                ])
                ->when($this->search, function ($query) {
                    $query->where(function ($query) {
                        $query
                            ->where('name', 'like', '%' . $this->search . '%')
                            ->orWhere('slug', 'like', '%' . $this->search . '%');
                    });
                })
                ->when($this->status === 'active', function ($query) {
                    $query->where('is_active', true);
                })
                ->when($this->status === 'inactive', function ($query) {
                    $query->where('is_active', false);
                })
                ->latest()
                ->paginate($this->perPage);

            return $this->view([
                'offers' => $offers,
            ]);
        }
    };
?>

<div class="space-y-6">

    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">

        <div>
            <h1 class="text-2xl font-bold tracking-tight text-accent">
                Offers
            </h1>

            <p class="mt-1 text-sm text-muted">
                Create and manage the product packages your customers can order.
            </p>
        </div>

        @can('offers.create')
        <a
            href="{{ route('offers.create') }}"
            class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-dark">
            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
            </svg>

            Create Offer
        </a>
        @endcan

    </div>

    @if (session('success'))
    <div class="rounded-xl border border-secondary/20 bg-secondary-light px-4 py-3 text-sm font-medium text-secondary">
        {{ session('success') }}
    </div>
    @endif

    <div class="rounded-2xl border border-border bg-white shadow-sm">

        <div class="flex flex-col gap-4 border-b border-border p-4 lg:flex-row lg:items-center lg:justify-between">

            <div class="relative w-full lg:max-w-md">
                <svg
                    class="pointer-events-none absolute left-3 top-1/2 h-5 w-5 -translate-y-1/2 text-muted-light"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="m21 21-4.35-4.35m1.35-5.65a7 7 0 1 1-14 0 7 7 0 0 1 14 0Z" />
                </svg>

                <input
                    wire:model.live.debounce.300ms="search"
                    type="search"
                    placeholder="Search offers..."
                    class="w-full rounded-xl border border-border bg-surface py-2.5 pl-10 pr-4 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/10">
            </div>

            <div class="flex gap-3">

                <select
                    wire:model.live="status"
                    class="rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-medium text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary/10">
                    <option value="all">All Offers</option>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </select>

                <select
                    wire:model.live="perPage"
                    class="rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-medium text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary/10">
                    <option value="10">10 / page</option>
                    <option value="25">25 / page</option>
                    <option value="50">50 / page</option>
                </select>

            </div>

        </div>

        <div class="overflow-x-auto">

            <table class="min-w-full text-left">

                <thead class="border-b border-border bg-surface">
                    <tr>
                        <th class="px-6 py-4 text-xs font-bold uppercase tracking-wider text-muted">
                            Offer
                        </th>

                        <th class="px-6 py-4 text-xs font-bold uppercase tracking-wider text-muted">
                            Price
                        </th>

                        <th class="px-6 py-4 text-xs font-bold uppercase tracking-wider text-muted">
                            Items
                        </th>

                        <th class="px-6 py-4 text-xs font-bold uppercase tracking-wider text-muted">
                            Status
                        </th>

                        <th class="px-6 py-4 text-right text-xs font-bold uppercase tracking-wider text-muted">
                            Actions
                        </th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-border">

                    @forelse ($offers as $offer)

                    <tr class="transition hover:bg-surface/70">

                        <td class="px-6 py-4">
                            <div>
                                <a
                                    href="{{ route('offers.show', $offer) }}"
                                    class="font-semibold text-accent hover:text-primary">
                                    {{ $offer->name }}
                                </a>

                                <p class="mt-1 text-xs text-muted">
                                    {{ $offer->slug }}
                                </p>
                            </div>
                        </td>

                        <td class="px-6 py-4">

                            <div class="font-bold text-accent">
                                ₦{{ number_format($offer->selling_price, 2) }}
                            </div>

                            @if ($offer->original_price)
                            <div class="text-xs text-muted line-through">
                                ₦{{ number_format($offer->original_price, 2) }}
                            </div>
                            @endif

                        </td>

                        <td class="px-6 py-4">

                            <div class="flex flex-wrap gap-2">

                                <span class="rounded-lg bg-primary-light px-2.5 py-1 text-xs font-semibold text-primary">
                                    {{ $offer->paid_items_count }} paid
                                </span>

                                <span class="rounded-lg bg-secondary-light px-2.5 py-1 text-xs font-semibold text-secondary">
                                    {{ $offer->gift_items_count }} gifts
                                </span>

                            </div>

                        </td>

                        <td class="px-6 py-4">

                            @if ($offer->is_active)

                            <span class="inline-flex rounded-full bg-green-50 px-2.5 py-1 text-xs font-bold text-green-700">
                                Active
                            </span>

                            @else

                            <span class="inline-flex rounded-full bg-gray-100 px-2.5 py-1 text-xs font-bold text-gray-600">
                                Inactive
                            </span>

                            @endif

                        </td>

                        <td class="px-6 py-4">

                            <div class="flex items-center justify-end gap-2">

                                @can('offers.view')
                                <a
                                    href="{{ route('offers.show', $offer) }}"
                                    class="rounded-lg border border-border px-3 py-2 text-xs font-semibold text-accent hover:bg-surface">
                                    View
                                </a>
                                @endcan

                                @can('offers.update')
                                <a
                                    href="{{ route('offers.edit', $offer) }}"
                                    class="rounded-lg bg-primary-light px-3 py-2 text-xs font-semibold text-primary hover:bg-orange-100">
                                    Edit
                                </a>
                                @endcan

                                @can('offers.update')
                                <button
                                    wire:click="toggleStatus({{ $offer->id }})"
                                    class="rounded-lg border border-border px-3 py-2 text-xs font-semibold text-accent hover:bg-surface">
                                    {{ $offer->is_active ? 'Deactivate' : 'Activate' }}
                                </button>
                                @endcan

                                @can('offers.delete')
                                <button
                                    wire:click="delete({{ $offer->id }})"
                                    wire:confirm="Are you sure you want to delete this offer?"
                                    class="rounded-lg px-3 py-2 text-xs font-semibold text-danger hover:bg-red-50">
                                    Delete
                                </button>
                                @endcan

                            </div>

                        </td>

                    </tr>

                    @empty

                    <tr>
                        <td colspan="5" class="px-6 py-16 text-center">

                            <div class="mx-auto max-w-sm">

                                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-primary-light text-primary">
                                    <svg class="h-7 w-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M20 12v6a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-6m16-4H4l8-5 8 5Zm-8 0v7" />
                                    </svg>
                                </div>

                                <h3 class="mt-4 text-base font-bold text-accent">
                                    No offers found
                                </h3>

                                <p class="mt-1 text-sm text-muted">
                                    Create your first offer to start selling product packages.
                                </p>

                                @can('offers.create')
                                <a
                                    href="{{ route('offers.create') }}"
                                    class="mt-5 inline-flex rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-white hover:bg-primary-dark">
                                    Create Offer
                                </a>
                                @endcan

                            </div>

                        </td>
                    </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        @if ($offers->hasPages())
        <div class="border-t border-border p-4">
            {{ $offers->links() }}
        </div>
        @endif

    </div>

</div>