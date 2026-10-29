<?php

use App\Models\FinanceTransaction;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\WithPagination;

new #[Layout('components.layouts.app')] class extends \Livewire\Component {
    use WithPagination;

    public string $search = '';
    public string $dateFrom = '';
    public string $dateTo = '';

    public function mount(): void
    {
        $this->dateFrom = now()->startOfMonth()->format('Y-m-d');
        $this->dateTo = now()->format('Y-m-d');
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatingDateTo(): void
    {
        $this->resetPage();
    }

    public function delete(int $id): void
    {
        abort_unless(Auth::user()->can('finance.delete'), 403);

        $transaction = FinanceTransaction::query()
            ->where('id', $id)
            ->where('type', 'expense')
            ->firstOrFail();

        $transaction->delete();

        session()->flash('success', 'Expense record deleted successfully.');
    }

    public function with(): array
    {
        $query = FinanceTransaction::query()
            ->with(['category', 'creator'])
            ->where('type', 'expense');

        if ($this->search !== '') {
            $search = '%' . trim($this->search) . '%';

            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', $search)
                    ->orWhere('reference', 'like', $search)
                    ->orWhere('notes', 'like', $search)
                    ->orWhereHas('category', function ($categoryQuery) use ($search) {
                        $categoryQuery->where('name', 'like', $search);
                    });
            });
        }

        if ($this->dateFrom !== '') {
            $query->whereDate('transaction_date', '>=', $this->dateFrom);
        }

        if ($this->dateTo !== '') {
            $query->whereDate('transaction_date', '<=', $this->dateTo);
        }

        $totalExpenses = (clone $query)->sum('amount');

        return [
            'transactions' => $query
                ->latest('transaction_date')
                ->latest('id')
                ->paginate(15),

            'totalExpenses' => $totalExpenses,
        ];
    }
};
?>

<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">

        <div>
            <h1 class="text-2xl font-bold tracking-tight text-accent">
                Expenses
            </h1>

            <p class="mt-1 text-sm text-muted">
                Record and manage business expenses.
            </p>
        </div>

        @can('finance.create')
            <a
                href="{{ route('finance.expenses.create') }}"
                wire:navigate
                class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-dark"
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
                        d="M12 4v16m8-8H4"
                    />
                </svg>

                Add Expense
            </a>
        @endcan

    </div>

    {{-- Flash --}}
    @if (session()->has('success'))
        <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-medium text-green-700">
            {{ session('success') }}
        </div>
    @endif

    {{-- Summary + Date Filter --}}
    <div class="rounded-2xl border border-border bg-surface p-5 shadow-sm">

        <div class="flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">

            <div>
                <p class="text-sm font-medium text-muted">
                    Total Expenses
                </p>

                <p class="mt-1 text-2xl font-bold text-red-600">
                    ₦{{ number_format($totalExpenses, 2) }}
                </p>

                <p class="mt-1 text-xs text-muted">
                    Based on the selected date range
                </p>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">

                <div>
                    <label class="mb-1.5 block text-xs font-semibold text-muted">
                        From
                    </label>

                    <input
                        type="date"
                        wire:model.live="dateFrom"
                        class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/10"
                    >
                </div>

                <div>
                    <label class="mb-1.5 block text-xs font-semibold text-muted">
                        To
                    </label>

                    <input
                        type="date"
                        wire:model.live="dateTo"
                        class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/10"
                    >
                </div>

            </div>

        </div>

    </div>

    {{-- Search --}}
    <div class="rounded-2xl border border-border bg-surface p-4 shadow-sm">

        <div class="relative">

            <svg
                class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
            >
                <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="2"
                    d="m21 21-4.35-4.35m1.35-5.65a7 7 0 1 1-14 0 7 7 0 0 1 14 0Z"
                />
            </svg>

            <input
                type="text"
                wire:model.live.debounce.300ms="search"
                placeholder="Search description, category or reference..."
                class="w-full rounded-xl border border-border bg-white py-2.5 pl-10 pr-4 text-sm text-accent placeholder:text-muted-light outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/10"
            >

        </div>

    </div>

    {{-- Desktop Table --}}
    <div class="hidden overflow-hidden rounded-2xl border border-border bg-surface shadow-sm lg:block">

        <div class="overflow-x-auto">

            <table class="min-w-full divide-y divide-border">

                <thead class="bg-surface-muted">
                    <tr>

                        <th class="px-5 py-3 text-left text-xs font-bold uppercase tracking-wider text-muted">
                            Date
                        </th>

                        <th class="px-5 py-3 text-left text-xs font-bold uppercase tracking-wider text-muted">
                            Description
                        </th>

                        <th class="px-5 py-3 text-left text-xs font-bold uppercase tracking-wider text-muted">
                            Category
                        </th>

                        <th class="px-5 py-3 text-left text-xs font-bold uppercase tracking-wider text-muted">
                            Reference
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-bold uppercase tracking-wider text-muted">
                            Amount
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-bold uppercase tracking-wider text-muted">
                            Action
                        </th>

                    </tr>
                </thead>

                <tbody class="divide-y divide-border bg-white">

                    @forelse ($transactions as $transaction)

                        <tr class="transition hover:bg-surface-muted">

                            <td class="whitespace-nowrap px-5 py-4 text-sm text-muted">
                                {{ $transaction->transaction_date->format('d M Y') }}
                            </td>

                            <td class="px-5 py-4">

                                <div class="font-semibold text-accent">
                                    {{ $transaction->description }}
                                </div>

                                @if ($transaction->notes)
                                    <div class="mt-1 max-w-xs truncate text-xs text-muted">
                                        {{ $transaction->notes }}
                                    </div>
                                @endif

                            </td>

                            <td class="px-5 py-4">

                                <span class="inline-flex rounded-lg bg-red-50 px-2.5 py-1 text-xs font-semibold text-red-700">
                                    {{ $transaction->category?->name ?? 'Uncategorized' }}
                                </span>

                            </td>

                            <td class="px-5 py-4 text-sm text-muted">
                                {{ $transaction->reference ?: '—' }}
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-right text-sm font-bold text-red-600">
                                ₦{{ number_format((float) $transaction->amount, 2) }}
                            </td>

                            <td class="px-5 py-4">

                                <div class="flex justify-end gap-2">

                                    @can('finance.update')
                                        <a
                                            href="{{ route('finance.expenses.edit', $transaction) }}"
                                            wire:navigate
                                            class="rounded-lg border border-border px-3 py-1.5 text-xs font-semibold text-accent transition hover:bg-surface-muted"
                                        >
                                            Edit
                                        </a>
                                    @endcan

                                    @can('finance.delete')
                                        <button
                                            type="button"
                                            wire:click="delete({{ $transaction->id }})"
                                            wire:confirm="Are you sure you want to delete this expense record?"
                                            class="rounded-lg border border-red-200 px-3 py-1.5 text-xs font-semibold text-red-600 transition hover:bg-red-50"
                                        >
                                            Delete
                                        </button>
                                    @endcan

                                </div>

                            </td>

                        </tr>

                    @empty

                        <tr>
                            <td colspan="6" class="px-5 py-12 text-center">

                                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-surface-muted">
                                    <svg
                                        class="h-6 w-6 text-muted"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="2"
                                            d="M12 8v4l3 2m6-2a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"
                                        />
                                    </svg>
                                </div>

                                <p class="mt-3 text-sm font-semibold text-accent">
                                    No expense records found
                                </p>

                                <p class="mt-1 text-sm text-muted">
                                    Try changing your filters or add a new expense.
                                </p>

                            </td>
                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        @if ($transactions->hasPages())
            <div class="border-t border-border px-5 py-4">
                {{ $transactions->links() }}
            </div>
        @endif

    </div>

    {{-- Mobile --}}
    <div class="space-y-3 lg:hidden">

        @forelse ($transactions as $transaction)

            <div class="rounded-2xl border border-border bg-surface p-4 shadow-sm">

                <div class="flex items-start justify-between gap-4">

                    <div class="min-w-0">

                        <p class="font-semibold text-accent">
                            {{ $transaction->description }}
                        </p>

                        <p class="mt-1 text-xs text-muted">
                            {{ $transaction->transaction_date->format('d M Y') }}
                        </p>

                    </div>

                    <p class="whitespace-nowrap text-sm font-bold text-red-600">
                        ₦{{ number_format((float) $transaction->amount, 2) }}
                    </p>

                </div>

                <div class="mt-4 flex flex-wrap items-center gap-2">

                    <span class="inline-flex rounded-lg bg-red-50 px-2.5 py-1 text-xs font-semibold text-red-700">
                        {{ $transaction->category?->name ?? 'Uncategorized' }}
                    </span>

                    @if ($transaction->reference)
                        <span class="text-xs text-muted">
                            Ref: {{ $transaction->reference }}
                        </span>
                    @endif

                </div>

                <div class="mt-4 flex gap-2 border-t border-border pt-3">

                    @can('finance.update')
                        <a
                            href="{{ route('finance.expenses.edit', $transaction) }}"
                            wire:navigate
                            class="flex-1 rounded-lg border border-border px-3 py-2 text-center text-xs font-semibold text-accent hover:bg-surface-muted"
                        >
                            Edit
                        </a>
                    @endcan

                    @can('finance.delete')
                        <button
                            type="button"
                            wire:click="delete({{ $transaction->id }})"
                            wire:confirm="Are you sure you want to delete this expense record?"
                            class="flex-1 rounded-lg border border-red-200 px-3 py-2 text-xs font-semibold text-red-600 hover:bg-red-50"
                        >
                            Delete
                        </button>
                    @endcan

                </div>

            </div>

        @empty

            <div class="rounded-2xl border border-border bg-surface px-5 py-12 text-center shadow-sm">

                <p class="text-sm font-semibold text-accent">
                    No expense records found
                </p>

                <p class="mt-1 text-sm text-muted">
                    Try changing your filters or add a new expense.
                </p>

            </div>

        @endforelse

        @if ($transactions->hasPages())
            <div>
                {{ $transactions->links() }}
            </div>
        @endif

    </div>

</div>