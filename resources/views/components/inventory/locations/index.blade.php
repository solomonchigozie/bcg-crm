<?php

use App\Models\Location;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

new
#[Layout('components.layouts.app')]
class extends Component
{
    use WithPagination;

    public string $search = '';

    public string $type = '';

    public string $country = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $code = '';

    public string $locationType = 'warehouse';

    public string $locationCountry = 'Nigeria';

    public string $state = '';

    public string $city = '';

    public string $address = '';

    public bool $isActive = true;

    protected function rules(): array
{
    $codeUniqueRule = 'unique:locations,code';

    if ($this->editingId) {
        $codeUniqueRule .= ',' . $this->editingId;
    }

    return [
        'name' => [
            'required',
            'string',
            'max:255',
        ],

        'code' => [
            'required',
            'string',
            'max:50',
            $codeUniqueRule,
        ],

        'locationType' => [
            'required',
            'in:office,warehouse,depot,other',
        ],

        'locationCountry' => [
            'required',
            'string',
            'max:100',
        ],

        'state' => [
            'nullable',
            'string',
            'max:100',
        ],

        'city' => [
            'nullable',
            'string',
            'max:100',
        ],

        'address' => [
            'nullable',
            'string',
            'max:1000',
        ],

        'isActive' => [
            'boolean',
        ],
    ];
}

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedType(): void
    {
        $this->resetPage();
    }

    public function openCreate(): void
    {
        $this->resetForm();

        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $location = Location::findOrFail($id);

        $this->editingId = $location->id;
        $this->name = $location->name;
        $this->code = $location->code;
        $this->locationType = $location->type;
        $this->locationCountry = $location->country;
        $this->state = $location->state ?? '';
        $this->city = $location->city ?? '';
        $this->address = $location->address ?? '';
        $this->isActive = $location->is_active;

        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorize('inventory.adjust');

        $this->validate();

        $data = [
            'name' => trim($this->name),
            'code' => strtoupper(trim($this->code)),
            'type' => $this->locationType,
            'country' => trim($this->locationCountry),
            'state' => trim($this->state) ?: null,
            'city' => trim($this->city) ?: null,
            'address' => trim($this->address) ?: null,
            'is_active' => $this->isActive,
        ];

        if ($this->editingId) {
            Location::findOrFail($this->editingId)->update($data);

            session()->flash(
                'success',
                'Location updated successfully.'
            );
        } else {
            Location::create($data);

            session()->flash(
                'success',
                'Location created successfully.'
            );
        }

        $this->resetForm();
    }

    public function toggleStatus(int $id): void
    {
        $this->authorize('inventory.adjust');

        $location = Location::findOrFail($id);

        $location->update([
            'is_active' => ! $location->is_active,
        ]);
    }

    public function resetForm(): void
    {
        $this->reset([
            'editingId',
            'name',
            'code',
            'state',
            'city',
            'address',
        ]);

        $this->locationType = 'warehouse';
        $this->locationCountry = 'Nigeria';
        $this->isActive = true;
        $this->showForm = false;
    }

    public function render()
    {
        $locations = Location::query()
            ->with('deliveryAgent')
            ->withCount('stocks')
            ->when($this->search, function ($query) {
                $query->where(function ($query) {
                    $query
                        ->where('name', 'like', "%{$this->search}%")
                        ->orWhere('code', 'like', "%{$this->search}%")
                        ->orWhere('city', 'like', "%{$this->search}%")
                        ->orWhere('state', 'like', "%{$this->search}%");
                });
            })
            ->when($this->type, function ($query) {
                $query->where('type', $this->type);
            })
            ->latest()
            ->paginate(15);

        return $this->view([
            'locations' => $locations,
        ]);
    }
}
?>

<div class="space-y-6">

    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">

        <div>
            <h1 class="text-2xl font-bold tracking-tight text-accent">
                Locations
            </h1>

            <p class="mt-1 text-sm text-muted">
                Manage offices, warehouses, depots and delivery locations.
            </p>
        </div>

        <button
            type="button"
            wire:click="openCreate"
            class="rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-white hover:bg-primary-dark"
        >
            + Add Location
        </button>

    </div>

    @if (session('success'))
        <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-medium text-green-700">
            {{ session('success') }}
        </div>
    @endif

    @if ($showForm)

        <div class="rounded-2xl border border-border bg-white p-6">

            <div class="mb-6">
                <h2 class="font-semibold text-accent">
                    {{ $editingId ? 'Edit Location' : 'Create Location' }}
                </h2>

                <p class="mt-1 text-sm text-muted">
                    Define where inventory is physically held.
                </p>
            </div>

            <form wire:submit="save" class="space-y-5">

                <div class="grid gap-5 md:grid-cols-2">

                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-accent">
                            Location Name
                        </label>

                        <input
                            type="text"
                            wire:model="name"
                            placeholder="Port Harcourt Warehouse"
                            class="w-full rounded-xl border border-border px-3 py-2.5 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary-light"
                        />

                        @error('name')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-accent">
                            Location Code
                        </label>

                        <input
                            type="text"
                            wire:model="code"
                            placeholder="PH-WH-01"
                            class="w-full rounded-xl border border-border px-3 py-2.5 text-sm uppercase outline-none focus:border-primary focus:ring-2 focus:ring-primary-light"
                        />

                        @error('code')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-accent">
                            Type
                        </label>

                        <select
                            wire:model="locationType"
                            class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary-light"
                        >
                            <option value="office">Office</option>
                            <option value="warehouse">Warehouse</option>
                            <!-- <option value="delivery_agent">Delivery Agent</option> -->
                            <option value="depot">Depot</option>
                            <option value="other">Other</option>
                        </select>
                    </div>

                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-accent">
                            Country
                        </label>

                        <input
                            type="text"
                            wire:model="locationCountry"
                            class="w-full rounded-xl border border-border px-3 py-2.5 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary-light"
                        />
                    </div>

                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-accent">
                            State
                        </label>

                        <input
                            type="text"
                            wire:model="state"
                            placeholder="Rivers"
                            class="w-full rounded-xl border border-border px-3 py-2.5 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary-light"
                        />
                    </div>

                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-accent">
                            City
                        </label>

                        <input
                            type="text"
                            wire:model="city"
                            placeholder="Port Harcourt"
                            class="w-full rounded-xl border border-border px-3 py-2.5 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary-light"
                        />
                    </div>

                </div>

                <div>
                    <label class="mb-1.5 block text-sm font-medium text-accent">
                        Address
                    </label>

                    <textarea
                        wire:model="address"
                        rows="3"
                        class="w-full rounded-xl border border-border px-3 py-2.5 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary-light"
                    ></textarea>
                </div>

                <label class="flex items-center gap-3">
                    <input
                        type="checkbox"
                        wire:model="isActive"
                        class="rounded border-gray-300 text-primary focus:ring-primary"
                    />

                    <span class="text-sm font-medium text-accent">
                        Location is active
                    </span>
                </label>

                <div class="flex justify-end gap-3 border-t border-border pt-5">

                    <button
                        type="button"
                        wire:click="resetForm"
                        class="rounded-xl border border-border px-4 py-2.5 text-sm font-semibold text-accent hover:bg-surface"
                    >
                        Cancel
                    </button>

                    <button
                        type="submit"
                        class="rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white hover:bg-primary-dark"
                    >
                        {{ $editingId ? 'Save Changes' : 'Create Location' }}
                    </button>

                </div>

            </form>

        </div>

    @endif

    <div class="flex flex-col gap-3 sm:flex-row">

        <input
            type="text"
            wire:model.live.debounce.300ms="search"
            placeholder="Search locations..."
            class="flex-1 rounded-xl border border-border bg-white px-4 py-2.5 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary-light"
        />

        <select
            wire:model.live="type"
            class="rounded-xl border border-border bg-white px-4 py-2.5 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary-light"
        >
            <option value="">All Types</option>
            <option value="office">Office</option>
            <option value="warehouse">Warehouse</option>
            <option value="delivery_agent">Delivery Agent</option>
            <option value="depot">Depot</option>
            <option value="other">Other</option>
        </select>

    </div>

    <div class="overflow-hidden rounded-2xl border border-border bg-white">

        <div class="overflow-x-auto">

            <table class="min-w-full">

                <thead class="bg-surface text-left">
                    <tr>
                        <th class="px-5 py-3 text-xs font-semibold uppercase tracking-wider text-muted">
                            Location
                        </th>

                        <th class="px-5 py-3 text-xs font-semibold uppercase tracking-wider text-muted">
                            Type
                        </th>

                        <th class="px-5 py-3 text-xs font-semibold uppercase tracking-wider text-muted">
                            Location
                        </th>

                        <th class="px-5 py-3 text-xs font-semibold uppercase tracking-wider text-muted">
                            Inventory
                        </th>

                        <th class="px-5 py-3 text-xs font-semibold uppercase tracking-wider text-muted">
                            Status
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-muted">
                            Action
                        </th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-100">

                    @forelse ($locations as $location)

                        <tr class="hover:bg-surface">

                            <td class="px-5 py-4">
                                <div class="font-semibold text-accent">
                                    {{ $location->name }}
                                </div>

                                <div class="mt-1 text-xs text-muted">
                                    {{ $location->code }}
                                </div>
                            </td>

                            <td class="px-5 py-4">
                                <span class="rounded-full bg-secondary-light px-2.5 py-1 text-xs font-semibold text-secondary">
                                    {{ ucwords(str_replace('_', ' ', $location->type)) }}
                                </span>
                            </td>

                            <td class="px-5 py-4 text-sm text-accent">
                                {{ $location->city ?: '—' }}
                                @if ($location->state)
                                    <span class="text-muted">
                                        · {{ $location->state }}
                                    </span>
                                @endif
                            </td>

                            <td class="px-5 py-4 text-sm font-medium text-accent">
                                {{ number_format($location->stocks_count) }} products
                            </td>

                            <td class="px-5 py-4">

                                @if ($location->is_active)
                                    <span class="rounded-full bg-green-50 px-2.5 py-1 text-xs font-semibold text-green-700">
                                        Active
                                    </span>
                                @else
                                    <span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-600">
                                        Inactive
                                    </span>
                                @endif

                            </td>

                            <td class="px-5 py-4 text-right">

                                <div class="flex justify-end gap-2">

                                    <a
                                        href="{{ route('inventory.locations.show', $location) }}"
                                        class="rounded-lg px-3 py-1.5 text-sm font-semibold text-primary hover:bg-primary/10"
                                    >
                                        View Inventory
                                    </a>

                                    <button
                                        type="button"
                                        wire:click="edit({{ $location->id }})"
                                        class="rounded-lg px-3 py-1.5 text-sm font-semibold text-secondary hover:bg-secondary-light"
                                    >
                                        Edit
                                    </button>

                                    <button
                                        type="button"
                                        wire:click="toggleStatus({{ $location->id }})"
                                        class="rounded-lg px-3 py-1.5 text-sm font-semibold text-gray-600 hover:bg-gray-100"
                                    >
                                        {{ $location->is_active ? 'Disable' : 'Enable' }}
                                    </button>

                                </div>

                            </td>

                        </tr>

                    @empty

                        <tr>
                            <td colspan="6" class="px-5 py-12 text-center text-sm text-muted">
                                No locations found.
                            </td>
                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        <div class="border-t border-border px-5 py-4">
            {{ $locations->links() }}
        </div>

    </div>


</div>