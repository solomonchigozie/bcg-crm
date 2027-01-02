<?php

use App\Models\OrderAssignmentSetting;
use Spatie\Permission\Models\Role;
use Livewire\Attributes\Layout;

new #[Layout('components.layouts.app')] class extends \Livewire\Component {
    public string $mode = 'manual';

    public ?int $assignment_role_id = null;

    public function mount(): void
    {
        $settings = OrderAssignmentSetting::current();

        $this->mode = $settings->mode;
        $this->assignment_role_id = $settings->assignment_role_id;
    }

    public function save(): void
    {
        $this->validate([
            'mode' => ['required', 'in:manual,automatic'],
            'assignment_role_id' => [
                'nullable',
                'integer',
                'exists:roles,id',
                'required_if:mode,automatic',
            ],
        ], [
            'assignment_role_id.required_if' => 'Please select the role that should receive new orders automatically.',
        ]);

        $settings = OrderAssignmentSetting::current();

        $roleChanged = $settings->assignment_role_id !== $this->assignment_role_id;

        $settings->update([
            'mode' => $this->mode,
            'assignment_role_id' => $this->mode === 'automatic'
                ? $this->assignment_role_id
                : null,
            'last_assigned_user_id' => (
                $this->mode !== 'automatic' || $roleChanged
            )
                ? null
                : $settings->last_assigned_user_id,
        ]);

        session()->flash(
            'success',
            'Order assignment settings updated successfully.'
        );
    }
    public function render()
    {
        return $this->view([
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