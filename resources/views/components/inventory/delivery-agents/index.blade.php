<?php

use App\Models\DeliveryAgent;
use App\Models\Location;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

new
    #[Layout('components.layouts.app')]
    class extends Component
    {
        use WithPagination;

        public string $search = '';

        public bool $showForm = false;

        public ?int $editingId = null;

        public string $name = '';

        public string $phone = '';

        public string $email = '';

        public string $country = 'Nigeria';

        public string $state = '';

        public string $city = '';

        public string $address = '';

        public string $notes = '';

        public bool $isActive = true;

        protected function rules(): array
        {
            return [
                'name' => ['required', 'string', 'max:255'],
                'phone' => ['required', 'string', 'max:30'],
                'email' => ['nullable', 'email', 'max:255'],
                'country' => ['required', 'string', 'max:100'],
                'state' => ['nullable', 'string', 'max:100'],
                'city' => ['nullable', 'string', 'max:100'],
                'address' => ['nullable', 'string', 'max:1000'],
                'notes' => ['nullable', 'string', 'max:2000'],
                'isActive' => ['boolean'],
            ];
        }

        public function updatedSearch(): void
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
            $agent = DeliveryAgent::findOrFail($id);

            $this->editingId = $agent->id;
            $this->name = $agent->name;
            $this->phone = $agent->phone;
            $this->email = $agent->email ?? '';
            $this->country = $agent->country ?? 'Nigeria';
            $this->state = $agent->state ?? '';
            $this->city = $agent->city ?? '';
            $this->address = $agent->address ?? '';
            $this->notes = $agent->notes ?? '';
            $this->isActive = $agent->is_active;

            $this->showForm = true;
        }

        public function save(): void
        {
            $this->authorize('delivery.manage');

            $this->validate();

            DB::transaction(function () {

                $data = [
                    'name' => trim($this->name),
                    'phone' => trim($this->phone),
                    'email' => trim($this->email) ?: null,
                    'country' => trim($this->country),
                    'state' => trim($this->state) ?: null,
                    'city' => trim($this->city) ?: null,
                    'address' => trim($this->address) ?: null,
                    'notes' => trim($this->notes) ?: null,
                    'is_active' => $this->isActive,
                ];

                if ($this->editingId) {

                    $agent = DeliveryAgent::findOrFail(
                        $this->editingId
                    );

                    $agent->update($data);

                    $location = $agent->location;

                    if ($location) {
                        $location->update([
                            'name' => $agent->name,
                            'country' => $agent->country,
                            'state' => $agent->state,
                            'city' => $agent->city,
                            'address' => $agent->address,
                            'is_active' => $agent->is_active,
                        ]);
                    }
                } else {

                    $agent = DeliveryAgent::create($data);

                    Location::create([
                        'name' => $agent->name,
                        'code' => 'AGENT-' . $agent->id,
                        'type' => 'delivery_agent',
                        'country' => $agent->country,
                        'state' => $agent->state,
                        'city' => $agent->city,
                        'address' => $agent->address,
                        'delivery_agent_id' => $agent->id,
                        'is_active' => $agent->is_active,
                    ]);
                }
            });

            session()->flash(
                'success',
                $this->editingId
                    ? 'Delivery agent updated successfully.'
                    : 'Delivery agent created successfully.'
            );

            $this->resetForm();
        }

        public function toggleStatus(int $id): void
        {
            $this->authorize('delivery.manage');

            DB::transaction(function () use ($id) {

                $agent = DeliveryAgent::findOrFail($id);

                $newStatus = ! $agent->is_active;

                $agent->update([
                    'is_active' => $newStatus,
                ]);

                if ($agent->location) {
                    $agent->location->update([
                        'is_active' => $newStatus,
                    ]);
                }
            });
        }

        public function resetForm(): void
        {
            $this->reset([
                'editingId',
                'name',
                'phone',
                'email',
                'state',
                'city',
                'address',
                'notes',
            ]);

            $this->country = 'Nigeria';
            $this->isActive = true;
            $this->showForm = false;
        }

        public function render()
        {
            $agents = DeliveryAgent::query()
                ->with('location')
                ->when($this->search, function ($query) {
                    $query->where(function ($query) {
                        $query
                            ->where('name', 'like', "%{$this->search}%")
                            ->orWhere('phone', 'like', "%{$this->search}%")
                            ->orWhere('city', 'like', "%{$this->search}%")
                            ->orWhere('state', 'like', "%{$this->search}%");
                    });
                })
                ->latest()
                ->paginate(15);

            return $this->view([
                'agents' => $agents,
            ]);
        }
    }
?>

<div class="space-y-6">

    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">

        <div>
            <h1 class="text-2xl font-bold tracking-tight text-accent">
                Delivery Agents
            </h1>

            <p class="mt-1 text-sm text-muted">
                Manage delivery personnel and their inventory locations.
            </p>
        </div>

        <button
            type="button"
            wire:click="openCreate"
            class="rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-white hover:bg-primary-dark">
            + Add Delivery Agent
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
                {{ $editingId ? 'Edit Delivery Agent' : 'Add Delivery Agent' }}
            </h2>

            <p class="mt-1 text-sm text-muted">
                A dedicated inventory location will be created automatically for each agent.
            </p>
        </div>

        <form wire:submit="save" class="space-y-5">

            <div class="grid gap-5 md:grid-cols-2">

                <div>
                    <label class="mb-1.5 block text-sm font-medium text-accent">
                        Name
                    </label>

                    <input
                        type="text"
                        wire:model="name"
                        class="w-full rounded-xl border border-border px-3 py-2.5 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary-light" />

                    @error('name')
                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="mb-1.5 block text-sm font-medium text-accent">
                        Phone
                    </label>

                    <input
                        type="text"
                        wire:model="phone"
                        class="w-full rounded-xl border border-border px-3 py-2.5 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary-light" />

                    @error('phone')
                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="mb-1.5 block text-sm font-medium text-accent">
                        Email
                    </label>

                    <input
                        type="email"
                        wire:model="email"
                        class="w-full rounded-xl border border-border px-3 py-2.5 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary-light" />
                </div>

                <div>
                    <label class="mb-1.5 block text-sm font-medium text-accent">
                        Country
                    </label>

                    <input
                        type="text"
                        wire:model="country"
                        class="w-full rounded-xl border border-border px-3 py-2.5 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary-light" />
                </div>

                <div>
                    <label class="mb-1.5 block text-sm font-medium text-accent">
                        State
                    </label>

                    <input
                        type="text"
                        wire:model="state"
                        placeholder="Rivers"
                        class="w-full rounded-xl border border-border px-3 py-2.5 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary-light" />
                </div>

                <div>
                    <label class="mb-1.5 block text-sm font-medium text-accent">
                        City
                    </label>

                    <input
                        type="text"
                        wire:model="city"
                        placeholder="Port Harcourt"
                        class="w-full rounded-xl border border-border px-3 py-2.5 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary-light" />
                </div>

            </div>

            <div>
                <label class="mb-1.5 block text-sm font-medium text-accent">
                    Address
                </label>

                <textarea
                    wire:model="address"
                    rows="2"
                    class="w-full rounded-xl border border-border px-3 py-2.5 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary-light"></textarea>
            </div>

            <div>
                <label class="mb-1.5 block text-sm font-medium text-accent">
                    Notes
                </label>

                <textarea
                    wire:model="notes"
                    rows="2"
                    class="w-full rounded-xl border border-border px-3 py-2.5 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary-light"></textarea>
            </div>

            <label class="flex items-center gap-3">
                <input
                    type="checkbox"
                    wire:model="isActive"
                    class="rounded border-gray-300 text-primary focus:ring-primary" />

                <span class="text-sm font-medium text-accent">
                    Agent is active
                </span>
            </label>

            <div class="flex justify-end gap-3 border-t border-border pt-5">

                <button
                    type="button"
                    wire:click="resetForm"
                    class="rounded-xl border border-border px-4 py-2.5 text-sm font-semibold text-accent">
                    Cancel
                </button>

                <button
                    type="submit"
                    class="rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white hover:bg-primary-dark">
                    {{ $editingId ? 'Save Changes' : 'Create Agent' }}
                </button>

            </div>

        </form>

    </div>

    @endif

    <div>
        <input
            type="text"
            wire:model.live.debounce.300ms="search"
            placeholder="Search agents by name, phone, city or state..."
            class="w-full rounded-xl border border-border bg-white px-4 py-2.5 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary-light" />
    </div>

    <div class="overflow-hidden rounded-2xl border border-border bg-white">

        <div class="overflow-x-auto">

            <table class="min-w-full">

                <thead class="bg-surface text-left">
                    <tr>
                        <th class="px-5 py-3 text-xs font-semibold uppercase tracking-wider text-muted">
                            Agent
                        </th>

                        <th class="px-5 py-3 text-xs font-semibold uppercase tracking-wider text-muted">
                            Phone
                        </th>

                        <th class="px-5 py-3 text-xs font-semibold uppercase tracking-wider text-muted">
                            Location
                        </th>

                        <th class="px-5 py-3 text-xs font-semibold uppercase tracking-wider text-muted">
                            Inventory Location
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

                    @forelse ($agents as $agent)

                    <tr class="hover:bg-surface">

                        <td class="px-5 py-4">
                            <a
                                href="{{ route('delivery-agents.show', $agent) }}"
                                class="group inline-flex items-center gap-2">
                                <div>
                                    <div class="font-semibold text-accent transition group-hover:text-primary">
                                        {{ $agent->name }}
                                    </div>

                                    @if ($agent->email)
                                    <div class="mt-1 text-xs text-muted">
                                        {{ $agent->email }}
                                    </div>
                                    @endif
                                </div>

                                <svg
                                    class="h-4 w-4 text-gray-300 transition group-hover:text-primary"
                                    fill="none"
                                    stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="2"
                                        d="M9 5l7 7-7 7" />
                                </svg>
                            </a>
                        </td>

                        <td class="px-5 py-4 text-sm text-accent">
                            {{ $agent->phone }}
                        </td>

                        <td class="px-5 py-4 text-sm text-accent">
                            {{ $agent->city ?: '—' }}
                            @if ($agent->state)
                            <span class="text-muted">
                                · {{ $agent->state }}
                            </span>
                            @endif
                        </td>

                        <td class="px-5 py-4">
                            @if ($agent->location)
                            <span class="text-sm font-medium text-secondary">
                                {{ $agent->location->name }}
                            </span>
                            @else
                            <span class="text-sm text-red-600">
                                Not linked
                            </span>
                            @endif
                        </td>

                        <td class="px-5 py-4">

                            @if ($agent->is_active)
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
                                    href="{{ route('delivery-agents.show', $agent) }}"
                                    class="rounded-lg px-3 py-1.5 text-sm font-semibold text-primary hover:bg-primary-light">
                                    View
                                </a>

                                <button
                                    type="button"
                                    wire:click="edit({{ $agent->id }})"
                                    class="rounded-lg px-3 py-1.5 text-sm font-semibold text-secondary hover:bg-secondary-light">
                                    Edit
                                </button>

                                <button
                                    type="button"
                                    wire:click="toggleStatus({{ $agent->id }})"
                                    class="rounded-lg px-3 py-1.5 text-sm font-semibold text-gray-600 hover:bg-gray-100">
                                    {{ $agent->is_active ? 'Disable' : 'Enable' }}
                                </button>

                            </div>

                        </td>

                    </tr>

                    @empty

                    <tr>
                        <td colspan="6" class="px-5 py-12 text-center text-sm text-muted">
                            No delivery agents found.
                        </td>
                    </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        <div class="border-t border-border px-5 py-4">
            {{ $agents->links() }}
        </div>

    </div>

</div>