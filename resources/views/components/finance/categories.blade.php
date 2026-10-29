<?php

use App\Models\FinanceCategory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;

new #[Layout('components.layouts.app')] class extends \Livewire\Component {
    public string $search = '';
    public string $type = 'income';

    public bool $showForm = false;
    public ?int $editingId = null;

    public string $name = '';
    public string $description = '';

    public function mount(): void
    {
        abort_unless(Auth::user()->can('finance.update'), 403);
    }

    public function updatedType(): void
    {
        $this->resetPageState();
    }

    public function updatedSearch(): void
    {
        // Search is intentionally handled directly by the computed query.
    }

    public function create(): void
    {
        abort_unless(Auth::user()->can('finance.update'), 403);

        $this->resetPageState();

        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        abort_unless(Auth::user()->can('finance.update'), 403);

        $category = FinanceCategory::query()
            ->where('id', $id)
            ->where('type', $this->type)
            ->firstOrFail();

        $this->editingId = $category->id;
        $this->name = $category->name;
        $this->description = $category->description ?? '';
        $this->showForm = true;
    }

    public function save(): void
    {
        abort_unless(Auth::user()->can('finance.update'), 403);

        $validated = $this->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('finance_categories', 'name')
                    ->where(fn ($query) => $query->where('type', $this->type))
                    ->ignore($this->editingId),
            ],

            'description' => [
                'nullable',
                'string',
                'max:5000',
            ],
        ]);

        if ($this->editingId) {
            $category = FinanceCategory::query()
                ->where('id', $this->editingId)
                ->where('type', $this->type)
                ->firstOrFail();

            $category->update([
                'name' => $validated['name'],
                'description' => $validated['description'] ?: null,
            ]);

            session()->flash('success', 'Category updated successfully.');
        } else {
            FinanceCategory::create([
                'name' => $validated['name'],
                'type' => $this->type,
                'description' => $validated['description'] ?: null,
                'is_active' => true,
            ]);

            session()->flash('success', 'Category created successfully.');
        }

        $this->resetPageState();
    }

    public function toggleStatus(int $id): void
    {
        abort_unless(Auth::user()->can('finance.update'), 403);

        $category = FinanceCategory::query()
            ->where('id', $id)
            ->where('type', $this->type)
            ->firstOrFail();

        $category->update([
            'is_active' => ! $category->is_active,
        ]);

        session()->flash(
            'success',
            $category->is_active
                ? 'Category activated successfully.'
                : 'Category deactivated successfully.'
        );
    }

    public function delete(int $id): void
    {
        abort_unless(Auth::user()->can('finance.delete'), 403);

        $category = FinanceCategory::query()
            ->where('id', $id)
            ->where('type', $this->type)
            ->firstOrFail();

        if ($category->transactions()->exists()) {
            session()->flash(
                'error',
                'This category cannot be deleted because it has existing transactions. Deactivate it instead.'
            );

            return;
        }

        $category->delete();

        session()->flash('success', 'Category deleted successfully.');
    }

    private function resetPageState(): void
    {
        $this->editingId = null;
        $this->name = '';
        $this->description = '';
        $this->showForm = false;
    }

    public function with(): array
    {
        $query = FinanceCategory::query()
            ->withCount('transactions')
            ->where('type', $this->type);

        if (trim($this->search) !== '') {
            $search = '%' . trim($this->search) . '%';

            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', $search)
                    ->orWhere('description', 'like', $search);
            });
        }

        return [
            'categories' => $query
                ->orderByDesc('is_active')
                ->orderBy('name')
                ->get(),
        ];
    }
};
?>

<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">

        <div>
            <h1 class="text-2xl font-bold tracking-tight text-accent">
                Finance Categories
            </h1>

            <p class="mt-1 text-sm text-muted">
                Manage the categories used to classify income and expenses.
            </p>
        </div>

        @can('finance.update')
            <button
                type="button"
                wire:click="create"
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

                Add Category
            </button>
        @endcan

    </div>

    {{-- Flash Messages --}}
    @if (session()->has('success'))
        <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-medium text-green-700">
            {{ session('success') }}
        </div>
    @endif

    @if (session()->has('error'))
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
            {{ session('error') }}
        </div>
    @endif

    {{-- Type Tabs --}}
    <div class="flex w-full overflow-x-auto rounded-xl border border-border bg-surface p-1 shadow-sm sm:w-fit">

        <button
            type="button"
            wire:click="$set('type', 'income')"
            class="{{ $type === 'income' ? 'bg-red-600 text-white shadow-sm' : 'text-muted hover:bg-surface-muted hover:text-accent' }} rounded-lg px-5 py-2 text-sm font-semibold transition"
        >
            Income Categories
        </button>

        <button
            type="button"
            wire:click="$set('type', 'expense')"
            class="{{ $type === 'expense' ? 'bg-red-600 text-white shadow-sm' : 'text-muted hover:bg-surface-muted hover:text-accent' }} rounded-lg px-5 py-2 text-sm font-semibold transition"
        >
            Expense Categories
        </button>

    </div>

    {{-- Form --}}
    @if ($showForm)

        <div class="max-w-2xl overflow-hidden rounded-2xl border border-border bg-surface shadow-sm">

            <div class="border-b border-border px-5 py-4 sm:px-6">

                <h2 class="font-semibold text-accent">
                    {{ $editingId ? 'Edit Category' : 'Add Category' }}
                </h2>

                <p class="mt-1 text-sm text-muted">
                    {{ $type === 'income' ? 'Create a category for income transactions.' : 'Create a category for expense transactions.' }}
                </p>

            </div>

            <div class="space-y-5 p-5 sm:p-6">

                {{-- Name --}}
                <div>

                    <label
                        for="name"
                        class="mb-1.5 block text-sm font-semibold text-accent"
                    >
                        Category Name
                        <span class="text-red-500">*</span>
                    </label>

                    <input
                        id="name"
                        type="text"
                        wire:model="name"
                        maxlength="255"
                        placeholder="{{ $type === 'income' ? 'e.g. Consulting' : 'e.g. Marketing' }}"
                        class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent placeholder:text-muted-light outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/10"
                    >

                    @error('name')
                        <p class="mt-1.5 text-xs font-medium text-red-600">
                            {{ $message }}
                        </p>
                    @enderror

                </div>

                {{-- Description --}}
                <div>

                    <label
                        for="description"
                        class="mb-1.5 block text-sm font-semibold text-accent"
                    >
                        Description
                        <span class="font-normal text-muted">(Optional)</span>
                    </label>

                    <textarea
                        id="description"
                        wire:model="description"
                        rows="3"
                        maxlength="5000"
                        placeholder="Describe what this category is used for..."
                        class="w-full resize-y rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent placeholder:text-muted-light outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/10"
                    ></textarea>

                    @error('description')
                        <p class="mt-1.5 text-xs font-medium text-red-600">
                            {{ $message }}
                        </p>
                    @enderror

                </div>

            </div>

            <div class="flex flex-col-reverse gap-3 border-t border-border bg-surface-muted px-5 py-4 sm:flex-row sm:justify-end sm:px-6">

                <button
                    type="button"
                    wire:click="$set('showForm', false)"
                    class="inline-flex items-center justify-center rounded-xl border border-border bg-white px-5 py-2.5 text-sm font-semibold text-accent transition hover:bg-surface-muted"
                >
                    Cancel
                </button>

                <button
                    type="button"
                    wire:click="save"
                    wire:loading.attr="disabled"
                    wire:target="save"
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-dark disabled:cursor-not-allowed disabled:opacity-60"
                >
                    <span wire:loading.remove wire:target="save">
                        {{ $editingId ? 'Save Changes' : 'Create Category' }}
                    </span>

                    <span wire:loading wire:target="save">
                        Saving...
                    </span>
                </button>

            </div>

        </div>

    @endif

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
                placeholder="Search categories..."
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
                            Category
                        </th>

                        <th class="px-5 py-3 text-left text-xs font-bold uppercase tracking-wider text-muted">
                            Description
                        </th>

                        <th class="px-5 py-3 text-center text-xs font-bold uppercase tracking-wider text-muted">
                            Transactions
                        </th>

                        <th class="px-5 py-3 text-center text-xs font-bold uppercase tracking-wider text-muted">
                            Status
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-bold uppercase tracking-wider text-muted">
                            Actions
                        </th>

                    </tr>
                </thead>

                <tbody class="divide-y divide-border bg-white">

                    @forelse ($categories as $category)

                        <tr class="transition hover:bg-surface-muted">

                            <td class="px-5 py-4">

                                <div class="font-semibold text-accent">
                                    {{ $category->name }}
                                </div>

                            </td>

                            <td class="max-w-md px-5 py-4 text-sm text-muted">
                                {{ $category->description ?: '—' }}
                            </td>

                            <td class="px-5 py-4 text-center text-sm font-semibold text-accent">
                                {{ number_format($category->transactions_count) }}
                            </td>

                            <td class="px-5 py-4 text-center">

                                @if ($category->is_active)

                                    <span class="inline-flex rounded-lg bg-green-50 px-2.5 py-1 text-xs font-semibold text-green-700">
                                        Active
                                    </span>

                                @else

                                    <span class="inline-flex rounded-lg bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-600">
                                        Inactive
                                    </span>

                                @endif

                            </td>

                            <td class="px-5 py-4">

                                <div class="flex justify-end gap-2">

                                    @can('finance.update')

                                        <button
                                            type="button"
                                            wire:click="edit({{ $category->id }})"
                                            class="rounded-lg border border-border px-3 py-1.5 text-xs font-semibold text-accent transition hover:bg-surface-muted"
                                        >
                                            Edit
                                        </button>

                                        <button
                                            type="button"
                                            wire:click="toggleStatus({{ $category->id }})"
                                            class="rounded-lg border border-border px-3 py-1.5 text-xs font-semibold text-accent transition hover:bg-surface-muted"
                                        >
                                            {{ $category->is_active ? 'Deactivate' : 'Activate' }}
                                        </button>

                                    @endcan

                                    @can('finance.delete')

                                        @if ($category->transactions_count === 0)

                                            <button
                                                type="button"
                                                wire:click="delete({{ $category->id }})"
                                                wire:confirm="Are you sure you want to delete this category?"
                                                class="rounded-lg border border-red-200 px-3 py-1.5 text-xs font-semibold text-red-600 transition hover:bg-red-50"
                                            >
                                                Delete
                                            </button>

                                        @endif

                                    @endcan

                                </div>

                            </td>

                        </tr>

                    @empty

                        <tr>
                            <td colspan="5" class="px-5 py-12 text-center">

                                <p class="text-sm font-semibold text-accent">
                                    No categories found
                                </p>

                                <p class="mt-1 text-sm text-muted">
                                    Create a category or change your search.
                                </p>

                            </td>
                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

    </div>

    {{-- Mobile --}}
    <div class="space-y-3 lg:hidden">

        @forelse ($categories as $category)

            <div class="rounded-2xl border border-border bg-surface p-4 shadow-sm">

                <div class="flex items-start justify-between gap-4">

                    <div class="min-w-0">

                        <p class="font-semibold text-accent">
                            {{ $category->name }}
                        </p>

                        @if ($category->description)
                            <p class="mt-1 text-sm text-muted">
                                {{ $category->description }}
                            </p>
                        @endif

                    </div>

                    @if ($category->is_active)
                        <span class="shrink-0 rounded-lg bg-green-50 px-2.5 py-1 text-xs font-semibold text-green-700">
                            Active
                        </span>
                    @else
                        <span class="shrink-0 rounded-lg bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-600">
                            Inactive
                        </span>
                    @endif

                </div>

                <div class="mt-3 text-xs text-muted">
                    {{ number_format($category->transactions_count) }} transaction(s)
                </div>

                <div class="mt-4 flex flex-wrap gap-2 border-t border-border pt-3">

                    @can('finance.update')

                        <button
                            type="button"
                            wire:click="edit({{ $category->id }})"
                            class="rounded-lg border border-border px-3 py-2 text-xs font-semibold text-accent"
                        >
                            Edit
                        </button>

                        <button
                            type="button"
                            wire:click="toggleStatus({{ $category->id }})"
                            class="rounded-lg border border-border px-3 py-2 text-xs font-semibold text-accent"
                        >
                            {{ $category->is_active ? 'Deactivate' : 'Activate' }}
                        </button>

                    @endcan

                    @can('finance.delete')

                        @if ($category->transactions_count === 0)

                            <button
                                type="button"
                                wire:click="delete({{ $category->id }})"
                                wire:confirm="Are you sure you want to delete this category?"
                                class="rounded-lg border border-red-200 px-3 py-2 text-xs font-semibold text-red-600"
                            >
                                Delete
                            </button>

                        @endif

                    @endcan

                </div>

            </div>

        @empty

            <div class="rounded-2xl border border-border bg-surface px-5 py-12 text-center shadow-sm">

                <p class="text-sm font-semibold text-accent">
                    No categories found
                </p>

                <p class="mt-1 text-sm text-muted">
                    Create a category or change your search.
                </p>

            </div>

        @endforelse

    </div>

</div>