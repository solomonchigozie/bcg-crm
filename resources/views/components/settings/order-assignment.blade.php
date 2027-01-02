<?php

use App\Models\OrderAssignmentSetting;
use App\Models\Product;
use App\Models\User;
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

        foreach (Product::query()->orderBy('name')->get() as $product) {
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
            $eligibleUserIds = User::query()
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
                foreach (Product::query()->get() as $product) {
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
            'products' => Product::query()->orderBy('name')->get(),
            'salesReps' => $this->assignment_role_id ? User::query()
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
        <div class="flex items-center gap-2 text-sm text-gray-500 ">
            <a
                href="{{ route('settings.business') }}"
                class="hover:text-gray-900 ">
                Settings
            </a>

            <span>/</span>

            <span class="text-gray-900 ">
                Order Assignment
            </span>
        </div>

        <div class="mt-2">
            <h1 class="text-2xl font-semibold text-gray-900 ">
                Order Assignment
            </h1>

            <p class="mt-1 text-sm text-gray-500 ">
                Control how new orders are assigned to users for processing.
            </p>
        </div>
    </div>

    {{-- Flash message --}}
    @if (session()->has('success'))
    <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800   ">
        {{ session('success') }}
    </div>
    @endif

    {{-- Settings Card --}}
    <div class="rounded-xl border border-gray-200 bg-white shadow-sm  ">

        <div class="border-b border-gray-200 px-6 py-5 ">
            <h2 class="text-lg font-semibold text-gray-900 ">
                Assignment Mode
            </h2>

            <p class="mt-1 text-sm text-gray-500 ">
                Choose whether new orders should remain unassigned or be assigned automatically.
            </p>
        </div>

        <div class="space-y-6 p-6">

            {{-- Manual --}}
            <label
                class="flex cursor-pointer items-start gap-4 rounded-xl border p-4 transition
                    {{ $mode === 'manual'
                        ? 'border-[#FF7A3D] bg-[#FFF3ED]  '
                        : 'border-gray-200 hover:border-gray-300  ' }}">
                <input
                    type="radio"
                    wire:model.live="mode"
                    value="manual"
                    class="mt-1 h-4 w-4 border-gray-300 text-[#FF7A3D] focus:ring-[#FF7A3D]">

                <div>
                    <div class="font-medium text-gray-900 ">
                        Manual Assignment
                    </div>

                    <p class="mt-1 text-sm text-gray-500 ">
                        New orders remain unassigned until an authorized user manually assigns them.
                    </p>
                </div>
            </label>

            {{-- Automatic --}}
            <label
                class="flex cursor-pointer items-start gap-4 rounded-xl border p-4 transition
                    {{ $mode === 'automatic'
                        ? 'border-[#FF7A3D] bg-[#FFF3ED]  '
                        : 'border-gray-200 hover:border-gray-300  ' }}">
                <input
                    type="radio"
                    wire:model.live="mode"
                    value="automatic"
                    class="mt-1 h-4 w-4 border-gray-300 text-[#FF7A3D] focus:ring-[#FF7A3D]">

                <div>
                    <div class="font-medium text-gray-900 ">
                        Automatic Assignment
                    </div>

                    <p class="mt-1 text-sm text-gray-500 ">
                        New orders will automatically be assigned to eligible users belonging to the selected role.
                    </p>
                </div>
            </label>

            {{-- Automatic Role --}}
            @if ($mode === 'automatic')
            <div class="rounded-xl border border-gray-200 bg-gray-50 p-5  ">

                <label
                    for="assignment_role_id"
                    class="block text-sm font-medium text-gray-900 ">
                    Automatically Assign Orders To
                </label>

                <p class="mt-1 text-sm text-gray-500 ">
                    Select a role whose active users have sales_rep.access and orders.process permissions.
                </p>

                <select
                    id="assignment_role_id"
                    wire:model="assignment_role_id"
                    class="mt-3 block w-full rounded-lg border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 shadow-sm focus:border-[#FF7A3D] focus:ring-[#FF7A3D]   ">
                    <option value="">Select a role</option>

                    @foreach ($roles as $role)
                    <option value="{{ $role->id }}">
                        {{ $role->name }}
                    </option>
                    @endforeach
                </select>

                @error('assignment_role_id')
                <p class="mt-2 text-sm text-red-600 ">
                    {{ $message }}
                </p>
                @enderror
            </div>
            @endif

            @if ($mode === 'automatic')
                <div class="rounded-xl border border-gray-200 p-5 ">
                    <div class="font-medium text-gray-900 ">Assignment Strategy</div>
                    <p class="mt-1 text-sm text-gray-500 ">Choose whether every eligible closer can receive every product, or configure a separate closer pool for each product.</p>

                    <div class="mt-4 grid gap-3 md:grid-cols-2">
                        <label class="flex cursor-pointer items-start gap-3 rounded-lg border p-4 {{ $assignment_strategy === 'general' ? 'border-[#FF7A3D] bg-[#FFF3ED] ' : 'border-gray-200 ' }}">
                            <input type="radio" wire:model.live="assignment_strategy" value="general" class="mt-1">
                            <span>
                                <span class="block text-sm font-medium text-gray-900 ">General Round Robin</span>
                                <span class="mt-1 block text-xs text-gray-500 ">All eligible sales representatives share one rotation.</span>
                            </span>
                        </label>
                        <label class="flex cursor-pointer items-start gap-3 rounded-lg border p-4 {{ $assignment_strategy === 'product' ? 'border-[#FF7A3D] bg-[#FFF3ED] ' : 'border-gray-200 ' }}">
                            <input type="radio" wire:model.live="assignment_strategy" value="product" class="mt-1">
                            <span>
                                <span class="block text-sm font-medium text-gray-900 ">Product-Based Round Robin</span>
                                <span class="mt-1 block text-xs text-gray-500 ">Each product rotates independently among its selected closers.</span>
                            </span>
                        </label>
                    </div>

                    @if ($assignment_strategy === 'product')
                        <div class="mt-5 rounded-lg border border-[#FFD5C2] bg-[#FFF3ED] p-4 text-sm text-[#8C3518]   ">
                            The first paid product in an order determines its sales representative pool. Gift products are ignored. If no eligible closer is configured for that product, the order uses the general round-robin team.
                        </div>

                        <div class="mt-5 space-y-4">
                            <div>
                                <h3 class="text-sm font-semibold text-gray-900 ">Assign products to sales representatives</h3>
                                <p class="mt-1 text-xs text-gray-500 ">A closer can be assigned to multiple products. Only active users in the selected assignment role are listed.</p>
                            </div>

                            @forelse ($products as $product)
                                <div wire:key="product-routing-{{ $product->id }}" class="rounded-lg border border-gray-200 p-4 ">
                                    <div class="mb-3 flex items-center justify-between gap-3">
                                        <div class="font-medium text-gray-900 ">{{ $product->name }}</div>
                                        <span class="text-xs text-gray-500 ">{{ count($selected_reps_by_product[$product->id] ?? []) }} selected</span>
                                    </div>
                                    @if ($salesReps->isEmpty())
                                        <p class="text-sm text-amber-700 ">Select an assignment role with eligible sales representatives above to configure this product.</p>
                                    @else
                                        <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                            @foreach ($salesReps as $salesRep)
                                                <label class="flex cursor-pointer items-center gap-2 rounded-md border border-gray-100 px-3 py-2 text-sm text-gray-700  ">
                                                    <input type="checkbox" wire:model="selected_reps_by_product.{{ $product->id }}" value="{{ $salesRep->id }}" class="rounded border-gray-300 text-[#FF7A3D] focus:ring-[#FF7A3D]">
                                                    <span>{{ $salesRep->name }}</span>
                                                </label>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            @empty
                                <p class="rounded-lg border border-dashed border-gray-300 p-4 text-sm text-gray-500  ">No products have been created yet.</p>
                            @endforelse
                        </div>
                        @error('selected_reps_by_product')
                            <p class="mt-2 text-sm text-red-600 ">{{ $message }}</p>
                        @enderror
                    @endif
                </div>
            @endif

            @error('mode')
            <p class="text-sm text-red-600 ">
                {{ $message }}
            </p>
            @enderror

            {{-- Save --}}
            <div class="flex justify-end border-t border-gray-200 pt-6 ">
                <button
                    type="button"
                    wire:click="save"
                    wire:loading.attr="disabled"
                    class="inline-flex items-center rounded-lg bg-[#FF7A3D] px-5 py-2.5 text-sm font-medium text-white shadow-sm hover:bg-[#E9672E] focus:outline-none focus:ring-2 focus:ring-[#FF7A3D] focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">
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