<?php

use App\Models\FinanceCategory;
use App\Models\FinanceTransaction;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;

new #[Layout('components.layouts.app')] class extends \Livewire\Component {
    public FinanceTransaction $transaction;

    public string $category_id = '';
    public string $amount = '';
    public string $transaction_date = '';
    public string $description = '';
    public string $reference = '';
    public string $notes = '';

    public function mount(FinanceTransaction $transaction): void
    {
        abort_unless(Auth::user()->can('finance.update'), 403);

        abort_unless($transaction->type === 'expense', 404);
        abort_unless($transaction->payroll_run_id === null, 403, 'Payroll-generated expenses must be managed from their payroll record.');

        $this->transaction = $transaction;

        $this->category_id = (string) $transaction->category_id;
        $this->amount = (string) $transaction->amount;
        $this->transaction_date = $transaction->transaction_date->format('Y-m-d');
        $this->description = $transaction->description;
        $this->reference = $transaction->reference ?? '';
        $this->notes = $transaction->notes ?? '';
    }

    public function update(): void
    {
        abort_unless($this->transaction->payroll_run_id === null, 403, 'Payroll-generated expenses cannot be edited here.');

        $validated = $this->validate([
            'category_id' => [
                'required',
                'integer',
                Rule::exists('finance_categories', 'id')
                    ->where(fn ($query) => $query
                        ->where('type', 'expense')
                        ->where('is_active', true)
                    ),
            ],

            'amount' => [
                'required',
                'numeric',
                'min:0.01',
            ],

            'transaction_date' => [
                'required',
                'date',
            ],

            'description' => [
                'required',
                'string',
                'max:255',
            ],

            'reference' => [
                'nullable',
                'string',
                'max:255',
            ],

            'notes' => [
                'nullable',
                'string',
                'max:5000',
            ],
        ]);

        $this->transaction->update([
            'category_id' => $validated['category_id'],
            'amount' => $validated['amount'],
            'transaction_date' => $validated['transaction_date'],
            'description' => $validated['description'],
            'reference' => $validated['reference'] ?: null,
            'notes' => $validated['notes'] ?: null,
        ]);

        session()->flash('success', 'Expense record updated successfully.');

        $this->redirectRoute('finance.expenses', navigate: true);
    }

    public function with(): array
    {
        return [
            'categories' => FinanceCategory::query()
                ->where('type', 'expense')
                ->where('is_active', true)
                ->orderBy('name')
                ->get(),
        ];
    }
};
?>

<div class="space-y-6">

    {{-- Header --}}
    <div>
        <div class="flex items-center gap-3">

            <a
                href="{{ route('finance.expenses') }}"
                wire:navigate
                class="flex h-9 w-9 items-center justify-center rounded-xl border border-border bg-surface text-muted transition hover:bg-surface-muted hover:text-accent"
                title="Back to Expenses"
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
                        d="M15 19l-7-7 7-7"
                    />
                </svg>
            </a>

            <div>
                <h1 class="text-2xl font-bold tracking-tight text-accent">
                    Edit Expense
                </h1>

                <p class="mt-1 text-sm text-muted">
                    Update the details of this expense transaction.
                </p>
            </div>

        </div>
    </div>

    {{-- Form --}}
    <form
        wire:submit="update"
        class="max-w-3xl"
    >

        <div class="overflow-hidden rounded-2xl border border-border bg-surface shadow-sm">

            {{-- Section Header --}}
            <div class="border-b border-border px-5 py-4 sm:px-6">
                <h2 class="font-semibold text-accent">
                    Expense Details
                </h2>

                <p class="mt-1 text-sm text-muted">
                    Make the required changes and save the transaction.
                </p>
            </div>

            <div class="space-y-6 p-5 sm:p-6">

                {{-- Category --}}
                <div>
                    <label
                        for="category_id"
                        class="mb-1.5 block text-sm font-semibold text-accent"
                    >
                        Expense Category
                        <span class="text-red-500">*</span>
                    </label>

                    <select
                        id="category_id"
                        wire:model="category_id"
                        class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/10"
                    >
                        <option value="">
                            Select expense category
                        </option>

                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}">
                                {{ $category->name }}
                            </option>
                        @endforeach
                    </select>

                    @error('category_id')
                        <p class="mt-1.5 text-xs font-medium text-red-600">
                            {{ $message }}
                        </p>
                    @enderror
                </div>

                {{-- Amount + Date --}}
                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">

                    <div>
                        <label
                            for="amount"
                            class="mb-1.5 block text-sm font-semibold text-accent"
                        >
                            Amount
                            <span class="text-red-500">*</span>
                        </label>

                        <div class="relative">
                            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-sm font-semibold text-muted">
                                ₦
                            </span>

                            <input
                                id="amount"
                                type="number"
                                step="0.01"
                                min="0.01"
                                wire:model="amount"
                                class="w-full rounded-xl border border-border bg-white py-2.5 pl-8 pr-3 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/10"
                            >
                        </div>

                        @error('amount')
                            <p class="mt-1.5 text-xs font-medium text-red-600">
                                {{ $message }}
                            </p>
                        @enderror
                    </div>

                    <div>
                        <label
                            for="transaction_date"
                            class="mb-1.5 block text-sm font-semibold text-accent"
                        >
                            Expense Date
                            <span class="text-red-500">*</span>
                        </label>

                        <input
                            id="transaction_date"
                            type="date"
                            wire:model="transaction_date"
                            class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/10"
                        >

                        @error('transaction_date')
                            <p class="mt-1.5 text-xs font-medium text-red-600">
                                {{ $message }}
                            </p>
                        @enderror
                    </div>

                </div>

                {{-- Description --}}
                <div>
                    <label
                        for="description"
                        class="mb-1.5 block text-sm font-semibold text-accent"
                    >
                        Description
                        <span class="text-red-500">*</span>
                    </label>

                    <input
                        id="description"
                        type="text"
                        wire:model="description"
                        maxlength="255"
                        class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent placeholder:text-muted-light outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/10"
                    >

                    @error('description')
                        <p class="mt-1.5 text-xs font-medium text-red-600">
                            {{ $message }}
                        </p>
                    @enderror
                </div>

                {{-- Reference --}}
                <div>
                    <label
                        for="reference"
                        class="mb-1.5 block text-sm font-semibold text-accent"
                    >
                        Reference
                        <span class="font-normal text-muted">(Optional)</span>
                    </label>

                    <input
                        id="reference"
                        type="text"
                        wire:model="reference"
                        maxlength="255"
                        class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent placeholder:text-muted-light outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/10"
                    >

                    @error('reference')
                        <p class="mt-1.5 text-xs font-medium text-red-600">
                            {{ $message }}
                        </p>
                    @enderror
                </div>

                {{-- Notes --}}
                <div>
                    <label
                        for="notes"
                        class="mb-1.5 block text-sm font-semibold text-accent"
                    >
                        Notes
                        <span class="font-normal text-muted">(Optional)</span>
                    </label>

                    <textarea
                        id="notes"
                        wire:model="notes"
                        rows="4"
                        maxlength="5000"
                        class="w-full resize-y rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent placeholder:text-muted-light outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/10"
                    ></textarea>

                    @error('notes')
                        <p class="mt-1.5 text-xs font-medium text-red-600">
                            {{ $message }}
                        </p>
                    @enderror
                </div>

            </div>

            {{-- Actions --}}
            <div class="flex flex-col-reverse gap-3 border-t border-border bg-surface-muted px-5 py-4 sm:flex-row sm:justify-end sm:px-6">

                <a
                    href="{{ route('finance.expenses') }}"
                    wire:navigate
                    class="inline-flex items-center justify-center rounded-xl border border-border bg-white px-5 py-2.5 text-sm font-semibold text-accent transition hover:bg-surface-muted"
                >
                    Cancel
                </a>

                <button
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="update"
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-dark disabled:cursor-not-allowed disabled:opacity-60"
                >
                    <svg
                        wire:loading
                        wire:target="update"
                        class="h-4 w-4 animate-spin"
                        fill="none"
                        viewBox="0 0 24 24"
                    >
                        <circle
                            class="opacity-25"
                            cx="12"
                            cy="12"
                            r="10"
                            stroke="currentColor"
                            stroke-width="4"
                        ></circle>

                        <path
                            class="opacity-75"
                            fill="currentColor"
                            d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"
                        ></path>
                    </svg>

                    <span wire:loading.remove wire:target="update">
                        Save Changes
                    </span>

                    <span wire:loading wire:target="update">
                        Saving...
                    </span>
                </button>

            </div>

        </div>

    </form>

</div>