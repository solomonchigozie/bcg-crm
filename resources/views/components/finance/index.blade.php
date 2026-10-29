<?php

use App\Models\FinanceTransaction;
use App\Models\Order;
use Carbon\Carbon;
use Livewire\Attributes\Layout;

new #[Layout('components.layouts.app')] class extends \Livewire\Component
{
    public string $dateFrom = '';

    public string $dateTo = '';

    public function mount(): void
    {
        $this->dateFrom = now()
            ->startOfMonth()
            ->format('Y-m-d');

        $this->dateTo = now()
            ->format('Y-m-d');
    }

    private function dateRange(): array
    {
        return [
            Carbon::parse($this->dateFrom)->startOfDay(),
            Carbon::parse($this->dateTo)->endOfDay(),
        ];
    }

    public function with(): array
    {
        [$from, $to] = $this->dateRange();

        /*
        |--------------------------------------------------------------------------
        | Manual Income
        |--------------------------------------------------------------------------
        */

        $otherIncome = FinanceTransaction::query()
            ->where('type', 'income')
            ->whereBetween('transaction_date', [
                $from->toDateString(),
                $to->toDateString(),
            ])
            ->sum('amount');

        /*
        |--------------------------------------------------------------------------
        | Expenses
        |--------------------------------------------------------------------------
        */

        $expenses = FinanceTransaction::query()
            ->where('type', 'expense')
            ->whereBetween('transaction_date', [
                $from->toDateString(),
                $to->toDateString(),
            ])
            ->sum('amount');

        /*
        |--------------------------------------------------------------------------
        | Order Revenue
        |--------------------------------------------------------------------------
        |
        | For now, revenue is based on delivered orders.
        |
        */

        $orderRevenue = Order::query()
            ->whereBetween('created_at', [$from, $to])
            ->where('status', 'DELIVERED')
            ->sum('total_amount');

        $totalIncome = $orderRevenue + $otherIncome;

        $netCashFlow = $totalIncome - $expenses;

        /*
        |--------------------------------------------------------------------------
        | Recent Finance Transactions
        |--------------------------------------------------------------------------
        */

        $transactions = FinanceTransaction::query()
            ->with([
                'category',
                'creator',
            ])
            ->whereBetween('transaction_date', [
                $from->toDateString(),
                $to->toDateString(),
            ])
            ->latest('transaction_date')
            ->latest('id')
            ->limit(10)
            ->get();

        return [
            'orderRevenue' => $orderRevenue,
            'otherIncome' => $otherIncome,
            'totalIncome' => $totalIncome,
            'expenses' => $expenses,
            'netCashFlow' => $netCashFlow,
            'transactions' => $transactions,
        ];
    }
};
?>

<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">

        <div>
            <div class="flex items-center gap-2 text-sm text-muted">
                <span>Finance</span>
                <span>/</span>
                <span class="font-medium text-accent">Overview</span>
            </div>

            <h1 class="mt-2 text-2xl font-extrabold tracking-tight text-accent sm:text-3xl">
                Finance
            </h1>

            <p class="mt-1 text-sm text-muted">
                Track your income, expenses and overall cash flow.
            </p>
        </div>

        <div class="flex flex-wrap gap-2">

            @can('finance.create')
                <a
                    href="{{ route('finance.income') }}"
                    wire:navigate
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-primary-dark"
                >
                    <svg
                        class="h-5 w-5"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke="currentColor"
                        stroke-width="2"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M12 4v16m8-8H4"
                        />
                    </svg>

                    Record Income
                </a>

                <a
                    href="{{ route('finance.expenses') }}"
                    wire:navigate
                    class="inline-flex items-center justify-center gap-2 rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-bold text-accent shadow-sm transition hover:bg-surface"
                >
                    <svg
                        class="h-5 w-5"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke="currentColor"
                        stroke-width="2"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M12 4v16m8-8H4"
                        />
                    </svg>

                    Add Expense
                </a>
            @endcan

        </div>
    </div>


    {{-- Date Filters --}}
    <div class="rounded-2xl border border-border bg-white p-4 shadow-card">

        <div class="flex flex-col gap-4 sm:flex-row sm:items-end">

            <div>
                <label
                    for="dateFrom"
                    class="mb-1.5 block text-xs font-bold uppercase tracking-wide text-muted"
                >
                    From
                </label>

                <input
                    wire:model.live="dateFrom"
                    type="date"
                    id="dateFrom"
                    class="rounded-xl border-border bg-white px-3 py-2.5 text-sm text-accent shadow-sm focus:border-primary focus:ring-primary"
                >
            </div>

            <div>
                <label
                    for="dateTo"
                    class="mb-1.5 block text-xs font-bold uppercase tracking-wide text-muted"
                >
                    To
                </label>

                <input
                    wire:model.live="dateTo"
                    type="date"
                    id="dateTo"
                    class="rounded-xl border-border bg-white px-3 py-2.5 text-sm text-accent shadow-sm focus:border-primary focus:ring-primary"
                >
            </div>

        </div>
    </div>


    {{-- KPI Cards --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">

        {{-- Order Revenue --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-card">
            <div class="flex items-center justify-between">
                <p class="text-sm font-semibold text-muted">
                    Order Revenue
                </p>

                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-primary-light text-primary">
                    ₦
                </div>
            </div>

            <p class="mt-4 text-2xl font-extrabold text-accent">
                ₦{{ number_format($orderRevenue, 2) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                Delivered orders
            </p>
        </div>


        {{-- Other Income --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-card">
            <div class="flex items-center justify-between">
                <p class="text-sm font-semibold text-muted">
                    Other Income
                </p>

                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-green-50 text-green-600">
                    ↑
                </div>
            </div>

            <p class="mt-4 text-2xl font-extrabold text-accent">
                ₦{{ number_format($otherIncome, 2) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                Manually recorded income
            </p>
        </div>


        {{-- Expenses --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-card">
            <div class="flex items-center justify-between">
                <p class="text-sm font-semibold text-muted">
                    Expenses
                </p>

                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-red-50 text-red-600">
                    ↓
                </div>
            </div>

            <p class="mt-4 text-2xl font-extrabold text-accent">
                ₦{{ number_format($expenses, 2) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                Total recorded expenses
            </p>
        </div>


        {{-- Net Cash Flow --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-card">
            <div class="flex items-center justify-between">
                <p class="text-sm font-semibold text-muted">
                    Net Cash Flow
                </p>

                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-blue-50 text-blue-600">
                    =
                </div>
            </div>

            <p class="mt-4 text-2xl font-extrabold {{ $netCashFlow >= 0 ? 'text-green-600' : 'text-red-600' }}">
                ₦{{ number_format($netCashFlow, 2) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                Income minus expenses
            </p>
        </div>

    </div>


    {{-- Income Breakdown --}}
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">

        {{-- Income --}}
        <div class="rounded-2xl border border-border bg-white shadow-card">

            <div class="border-b border-border px-5 py-4">
                <h2 class="font-bold text-accent">
                    Income
                </h2>

                <p class="mt-1 text-xs text-muted">
                    Where money came from
                </p>
            </div>

            <div class="divide-y divide-border">

                <div class="flex items-center justify-between px-5 py-4">
                    <div>
                        <p class="text-sm font-semibold text-accent">
                            Order Revenue
                        </p>

                        <p class="text-xs text-muted">
                            Delivered orders
                        </p>
                    </div>

                    <p class="text-sm font-bold text-green-600">
                        ₦{{ number_format($orderRevenue, 2) }}
                    </p>
                </div>

                <div class="flex items-center justify-between px-5 py-4">
                    <div>
                        <p class="text-sm font-semibold text-accent">
                            Other Income
                        </p>

                        <p class="text-xs text-muted">
                            Manually recorded
                        </p>
                    </div>

                    <p class="text-sm font-bold text-green-600">
                        ₦{{ number_format($otherIncome, 2) }}
                    </p>
                </div>

                <div class="flex items-center justify-between bg-surface px-5 py-4">
                    <p class="text-sm font-extrabold text-accent">
                        Total Income
                    </p>

                    <p class="text-sm font-extrabold text-accent">
                        ₦{{ number_format($totalIncome, 2) }}
                    </p>
                </div>

            </div>
        </div>


        {{-- Expenses --}}
        <div class="rounded-2xl border border-border bg-white shadow-card">

            <div class="border-b border-border px-5 py-4">
                <h2 class="font-bold text-accent">
                    Expenses
                </h2>

                <p class="mt-1 text-xs text-muted">
                    Total business expenses
                </p>
            </div>

            <div class="px-5 py-6">

                <div class="flex items-center justify-between">
                    <span class="text-sm font-semibold text-muted">
                        Total Expenses
                    </span>

                    <span class="text-xl font-extrabold text-red-600">
                        ₦{{ number_format($expenses, 2) }}
                    </span>
                </div>

                <div class="mt-5 h-2 overflow-hidden rounded-full bg-gray-100">
                    <div
                        class="h-full rounded-full bg-red-500"
                        style="width: {{ $totalIncome > 0 ? min(100, ($expenses / $totalIncome) * 100) : 0 }}%"
                    ></div>
                </div>

                <p class="mt-2 text-xs text-muted">
                    Expenses compared with total income for this period.
                </p>

            </div>
        </div>

    </div>


    {{-- Recent Transactions --}}
    <div class="rounded-2xl border border-border bg-white shadow-card">

        <div class="flex items-center justify-between border-b border-border px-5 py-4">

            <div>
                <h2 class="font-bold text-accent">
                    Recent Transactions
                </h2>

                <p class="mt-1 text-xs text-muted">
                    Manually recorded income and expenses
                </p>
            </div>

            @can('finance.create')
                <a
                    href="{{ route('finance.income') }}"
                    wire:navigate
                    class="text-sm font-bold text-primary hover:text-primary-dark"
                >
                    View all
                </a>
            @endcan

        </div>

        @if ($transactions->isEmpty())

            <div class="px-5 py-12 text-center">
                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-surface text-muted">
                    ₦
                </div>

                <h3 class="mt-4 text-sm font-bold text-accent">
                    No transactions yet
                </h3>

                <p class="mt-1 text-sm text-muted">
                    Manually recorded income and expenses will appear here.
                </p>
            </div>

        @else

            <div class="divide-y divide-border">

                @foreach ($transactions as $transaction)

                    <div class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">

                        <div class="flex items-center gap-3">

                            <div
                                class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl
                                {{ $transaction->type === 'income'
                                    ? 'bg-green-50 text-green-600'
                                    : 'bg-red-50 text-red-600' }}"
                            >
                                {{ $transaction->type === 'income' ? '↑' : '↓' }}
                            </div>

                            <div>
                                <p class="text-sm font-bold text-accent">
                                    {{ $transaction->description }}
                                </p>

                                <p class="mt-0.5 text-xs text-muted">
                                    {{ $transaction->category?->name ?? 'Uncategorized' }}
                                    ·
                                    {{ $transaction->transaction_date->format('d M Y') }}
                                </p>
                            </div>

                        </div>

                        <p
                            class="text-sm font-extrabold
                            {{ $transaction->type === 'income'
                                ? 'text-green-600'
                                : 'text-red-600' }}"
                        >
                            {{ $transaction->type === 'income' ? '+' : '-' }}
                            ₦{{ number_format($transaction->amount, 2) }}
                        </p>

                    </div>

                @endforeach

            </div>

        @endif

    </div>

</div>