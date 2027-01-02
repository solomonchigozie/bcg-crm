<?php

use App\Models\OrderAssignmentSetting;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;

new #[Layout('components.layouts.app')] class extends \Livewire\Component {
    public string $mode = 'manual';

    public ?int $assignment_role_id = null;

    public string $assignment_strategy = 'general';

    public array $selected_reps_by_product = [];

    public function mount(): void
    {
        $settings = OrderAssignmentSetting::current();

        $this->mode = $settings->mode;
        $this->assignment_role_id = $settings->assignment_role_id;
        $this->assignment_strategy = $settings->assignment_strategy ?? 'general';

        foreach (\\App\\Models\\Product::query()->orderBy('name')->get() as $product) {
            $this->selected_reps_by_product[$product->id] = $product->assignedSalesReps()
                ->pluck('users.id')->map(fn ($id) => (string) $id)->all();
        }
    }

    public function save(): void
    {
        $this->validate([
            'mode' => ['required', 'in:manual,automatic'],
            'assignment_strategy' => ['required', 'in:general,product'],
            'selected_reps_by_product' => ['array'],
            'selected_reps_by_product.*' => ['array'],
            'selected_reps_by_product.*.*' => ['integer', 'exists:users,id'],
            'assignment_role_id' => [
                'nullable',
                'integer',
                'exists:roles,id',
                'required_if:mode,automatic',
            ],
        ], [
            'assignment_role_id.required_if' => 'Please select the role that should receive new orders automatically.',
        ]);

        $eligibleUserIds = [];
        if ($this->mode === 'automatic' && $this->assignment_role_id) {
            $eligibleUserIds = \\App\\Models\\User::query()
                ->permission('sales_rep.access')
                ->permission('orders.process')
                ->where('is_active', true)
                ->whereHas('roles', fn ($query) => $query->where('roles.id', $this->assignment_role_id))
                ->pluck('users.id')
                ->map(fn ($id) => (string) $id)
                ->all();
        }

        DB::transaction(function () use ($eligibleUserIds) {
            $settings = OrderAssignmentSetting::current();
            $roleChanged = (int) $settings->assignment_role_id !== (int) $this->assignment_role_id;

            if ($this->mode === 'automatic' && $this->assignment_strategy === 'product') {
                foreach (\\App\\Models\\Product::query()->get() as $product) {
                    $selectedIds = array_values(array_unique(array_map(
                        'strval',
                        $this->selected_reps_by_product[$product->id] ?? []
                    )));
                    $selectedIds = array_values(array_intersect($selectedIds, $eligibleUserIds));

                    $product->assignedSalesReps()->sync(array_map('intval', $selectedIds));
                }
            }

            $settings->update([
                'mode' => $this->mode,
                'assignment_strategy' => $this->assignment_strategy,
                'assignment_role_id' => $this->mode === 'automatic'
                    ? $this->assignment_role_id
                    : null,
                'last_assigned_user_id' => (
                    $this->mode !== 'automatic' || $roleChanged
                )
                    ? null
                    : $settings->last_assigned_user_id,
            ]);
        });

        session()->flash(
            'success',
            'Order assignment settings updated successfully.'
        );
    }

    public function render()
    {
        return $this->view([
            'products' => \\App\\Models\\Product::query()->orderBy('name')->get(),
            'salesReps' => $this->assignment_role_id ? \\App\\Models\\User::query()
                ->permission('sales_rep.access')
                ->permission('orders.process')
                ->where('is_active', true)
                ->whereHas('roles', fn ($query) => $query->where('roles.id', $this->assignment_role_id))
                ->orderBy('name')->get() : collect(),
            'roles' => Role::query()
                ->where('guard_name', 'web')
                ->whereHas('permissions', function ($query) {
                    $query->where('name', 'sales_rep.access')
                        ->where('guard_name', 'web');
                })
                ->whereHas('permissions', function ($query) {
                    $query->where('name', 'orders.process')
                        ->where('guard_name', 'web');
                })
                ->orderBy('name')
                ->get(),
        ]);
    }
};
?>

<div class="space-y-6">

    {{-- Header --}}
    <div>
        <div class="flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400">
            <a
                href="{{ route('settings.business') }}"
                class="hover:text-gray-900 dark:hover:text-white">
                Settings
            </a>

            <span>/</span>

            <span class="text-gray-900 dark:text-white">
                Order Assignment
            </span>
        </div>

        <div class="mt-2">
            <h1 class="text-2xl font-semibold text-gray-900 dark:text-white">
                Order Assignment
            </h1>

            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                Control how new orders are assigned to users for processing.
            </p>
        </div>
    </div>

    {{-- Flash message --}}
    @if (session()->has('success'))
    <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800 dark:border-green-800 dark:bg-green-900/20 dark:text-green-300">
        {{ session('success') }}
    </div>
    @endif

    {{-- Settings Card --}}
    <div class="rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">

        <div class="border-b border-gray-200 px-6 py-5 dark:border-gray-700">
            <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
                Assignment Mode
            </h2>

            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                Choose whether new orders should remain unassigned or be assigned automatically.
            </p>
        </div>

        <div class="space-y-6 p-6">

            {{-- Manual --}}
            <label
                class="flex cursor-pointer items-start gap-4 rounded-xl border p-4 transition
                    {{ $mode === 'manual'
                        ? 'border-blue-500 bg-blue-50 dark:border-blue-500 dark:bg-blue-900/20'
                        : 'border-gray-200 hover:border-gray-300 dark:border-gray-700 dark:hover:border-gray-600' }}">
                <input
                    type="radio"
                    wire:model.live="mode"
                    value="manual"
                    class="mt-1 h-4 w-4 border-gray-300 text-blue-600 focus:ring-blue-500">

                <div>
                    <div class="font-medium text-gray-900 dark:text-white">
                        Manual Assignment
                    </div>

                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        New orders remain unassigned until an authorized user manually assigns them.
                    </p>
                </div>
            </label>

            {{-- Automatic --}}
            <label
                class="flex cursor-pointer items-start gap-4 rounded-xl border p-4 transition
                    {{ $mode === 'automatic'
                        ? 'border-blue-500 bg-blue-50 dark:border-blue-500 dark:bg-blue-900/20'
                        : 'border-gray-200 hover:border-gray-300 dark:border-gray-700 dark:hover:border-gray-600' }}">
                <input
                    type="radio"
                    wire:model.live="mode"
                    value="automatic"
                    class="mt-1 h-4 w-4 border-gray-300 text-blue-600 focus:ring-blue-500">

                <div>
                    <div class="font-medium text-gray-900 dark:text-white">
                        Automatic Assignment
                    </div>

                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        New orders will automatically be assigned to eligible users belonging to the selected role.
                    </p>
                </div>
            </label>

            {{-- Automatic Role --}}
            @if ($mode === 'automatic')
            <div class="rounded-xl border border-gray-200 bg-gray-50 p-5 dark:border-gray-700 dark:bg-gray-900/40">

                <label
                    for="assignment_role_id"
                    class="block text-sm font-medium text-gray-900 dark:text-white">
                    Automatically Assign Orders To
                </label>

                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    Select a role whose active users have sales_rep.access and orders.process permissions.
                </p>

                <select
                    id="assignment_role_id"
                    wire:model="assignment_role_id"
                    class="mt-3 block w-full rounded-lg border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                    <option value="">Select a role</option>

                    @foreach ($roles as $role)
                    <option value="{{ $role->id }}">
                        {{ $role->name }}
                    </option>
                    @endforeach
                </select>

                @error('assignment_role_id')
                <p class="mt-2 text-sm text-red-600 dark:text-red-400">
                    {{ $message }}
                </p>
                @enderror
            </div>
            @endif

            @if ($mode === 'automatic')
                <div class="rounded-xl border border-gray-200 p-5 dark:border-gray-700">
                    <div class="font-medium text-gray-900 dark:text-white">Assignment Strategy</div>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Choose whether every eligible closer can receive every product, or configure a separate closer pool for each product.</p>

                    <div class="mt-4 grid gap-3 md:grid-cols-2">
                        <label class="flex cursor-pointer items-start gap-3 rounded-lg border p-4 {{ $assignment_strategy === 'general' ? 'border-blue-500 bg-blue-50 dark:bg-blue-900/20' : 'border-gray-200 dark:border-gray-700' }}">
                            <input type="radio" wire:model.live="assignment_strategy" value="general" class="mt-1">
                            <span>
                                <span class="block text-sm font-medium text-gray-900 dark:text-white">General Round Robin</span>
                                <span class="mt-1 block text-xs text-gray-500 dark:text-gray-400">All eligible sales representatives share one rotation.</span>
                            </span>
                        </label>
                        <label class="flex cursor-pointer items-start gap-3 rounded-lg border p-4 {{ $assignment_strategy === 'product' ? 'border-blue-500 bg-blue-50 dark:bg-blue-900/20' : 'border-gray-200 dark:border-gray-700' }}">
                            <input type="radio" wire:model.live="assignment_strategy" value="product" class="mt-1">
                            <span>
                                <span class="block text-sm font-medium text-gray-900 dark:text-white">Product-Based Round Robin</span>
                                <span class="mt-1 block text-xs text-gray-500 dark:text-gray-400">Each product rotates independently among its selected closers.</span>
                            </span>
                        </label>
                    </div>

                    @if ($assignment_strategy === 'product')
                        <div class="mt-5 rounded-lg border border-blue-100 bg-blue-50/60 p-4 text-sm text-blue-900 dark:border-blue-900 dark:bg-blue-900/10 dark:text-blue-200">
                            The first paid product in an order determines its sales representative pool. Gift products are ignored. If no eligible closer is configured for that product, the order uses the general round-robin team.
                        </div>

                        <div class="mt-5 space-y-4">
                            <div>
                                <h3 class="text-sm font-semibold text-gray-900 dark:text-white">Assign products to sales representatives</h3>
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">A closer can be assigned to multiple products. Only active users in the selected assignment role are listed.</p>
                            </div>

                            @forelse ($products as $product)
                                <div wire:key="product-routing-{{ $product->id }}" class="rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                                    <div class="mb-3 flex items-center justify-between gap-3">
                                        <div class="font-medium text-gray-900 dark:text-white">{{ $product->name }}</div>
                                        <span class="text-xs text-gray-500 dark:text-gray-400">{{ count($selected_reps_by_product[$product->id] ?? []) }} selected</span>
                                    </div>
                                    @if ($salesReps->isEmpty())
                                        <p class="text-sm text-amber-700 dark:text-amber-300">Select an assignment role with eligible sales representatives above to configure this product.</p>
                                    @else
                                        <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                            @foreach ($salesReps as $salesRep)
                                                <label class="flex cursor-pointer items-center gap-2 rounded-md border border-gray-100 px-3 py-2 text-sm text-gray-700 dark:border-gray-700 dark:text-gray-200">
                                                    <input type="checkbox" wire:model="selected_reps_by_product.{{ $product->id }}" value="{{ $salesRep->id }}" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                                                    <span>{{ $salesRep->name }}</span>
                                                </label>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            @empty
                                <p class="rounded-lg border border-dashed border-gray-300 p-4 text-sm text-gray-500 dark:border-gray-700 dark:text-gray-400">No products have been created yet.</p>
                            @endforelse
                        </div>
                        @error('selected_reps_by_product')
                            <p class="mt-2 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    @endif
                </div>
            @endif

            @error('mode')
            <p class="text-sm text-red-600 dark:text-red-400">
                {{ $message }}
            </p>
            @enderror

            {{-- Save --}}
            <div class="flex justify-end border-t border-gray-200 pt-6 dark:border-gray-700">
                <button
                    type="button"
                    wire:click="save"
                    wire:loading.attr="disabled"
                    class="inline-flex items-center rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-medium text-white shadow-sm hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">
                    <span wire:loading.remove wire:target="save">
                        Save Settings
                    </span>

                    <span wire:loading wire:target="save">
                        Saving...
                    </span>
                </button>
            </div>

        </div>
    </div>

</div>