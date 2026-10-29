<?php

use App\Models\FinanceCategory;
use App\Models\FinanceTransaction;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;

new #[Layout('components.layouts.app')] class extends \Livewire\Component {
    public string $category_id = '';
    public string $amount = '';
    public string $transaction_date = '';
    public string $description = '';
    public string $reference = '';
    public string $notes = '';

    public function mount(): void
    {
        abort_unless(Auth::user()->can('finance.create'), 403);

        $this->transaction_date = now()->format('Y-m-d');
    }

    public function save()
    {
        $validated = $this->validate([
            'category_id' => [
                'required',
                'integer',
                Rule::exists('finance_categories', 'id')
                    ->where(fn ($query) => $query
                        ->where('type', 'income')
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

        FinanceTransaction::create([
            'category_id' => $validated['category_id'],
            'type' => 'income',
            'amount' => $validated['amount'],
            'transaction_date' => $validated['transaction_date'],
            'description' => $validated['description'],
            'reference' => $validated['reference'] ?: null,
            'notes' => $validated['notes'] ?: null,
            'created_by' => Auth::id(),
        ]);

        session()->flash('success', 'Income recorded successfully.');

        return $this->redirectRoute('finance.income', navigate: true);
    }

    public function with(): array
    {
        return [
            'categories' => FinanceCategory::query()
                ->where('type', 'income')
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
                href="{{ route('finance.income') }}"
                wire:navigate
                class="flex h-9 w-9 items-center justify-center rounded-xl border border-border bg-surface text-muted transition hover:bg-surface-muted hover:text-accent"
                title="Back to Income"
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
                    Record Income
                </h1>

                <p class="mt-1 text-sm text-muted">
                    Add income received from a source outside customer orders.
                </p>
            </div>
        </div>
    </div>

    {{-- Form --}}
    <form
        wire:submit="save"
        class="max-w-3xl"
    >

        <div class="overflow-hidden rounded-2xl border border-border bg-surface shadow-sm">

            {{-- Section Header --}}
            <div class="border-b border-border px-5 py-4 sm:px-6">
                <h2 class="font-semibold text-accent">
                    Income Details
                </h2>

                <p class="mt-1 text-sm text-muted">
                    Enter the details of the income transaction.
                </p>
            </div>

            <div class="space-y-6 p-5 sm:p-6">

                {{-- Category --}}
                <div>
                    <label
                        for="category_id"
                        class="mb-1.5 block text-sm font-semibold text-accent"
                    >
                        Income Category
                        <span class="text-red-500">*</span>
                    </label>

                    <select
                        id="category_id"
                        wire:model="category_id"
                        class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/10"
                    >
                        <option value="">
                            Select income category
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
                                placeholder="0.00"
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
                            Transaction Date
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
                        placeholder="e.g. Website development payment"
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
                        placeholder="e.g. INV-2026-001"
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
                        placeholder="Add any additional information about this income..."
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
                    href="{{ route('finance.income') }}"
                    wire:navigate
                    class="inline-flex items-center justify-center rounded-xl border border-border bg-white px-5 py-2.5 text-sm font-semibold text-accent transition hover:bg-surface-muted"
                >
                    Cancel
                </a>

                <button
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="save"
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-dark disabled:cursor-not-allowed disabled:opacity-60"
                >
                    <svg
                        wire:loading
                        wire:target="save"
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

                    <span wire:loading.remove wire:target="save">
                        Record Income
                    </span>

                    <span wire:loading wire:target="save">
                        Saving...
                    </span>
                </button>

            </div>

        </div>

    </form>

</div>