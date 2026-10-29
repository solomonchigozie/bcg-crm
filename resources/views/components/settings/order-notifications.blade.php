<?php

use App\Models\OrderNotificationSetting;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('components.layouts.app')] class extends Component
{
    public bool $enabled = true;

    public string $recipientEmails = '';

    public bool $notifyAssignedUser = true;

    public function mount(): void
    {
        $this->authorize('settings.update');

        $settings = OrderNotificationSetting::current();

        $this->enabled = $settings->enabled;

        $this->recipientEmails = implode(
            "\n",
            $settings->recipient_emails ?? []
        );

        $this->notifyAssignedUser = $settings->notify_assigned_user;
    }

    public function save(): void
    {
        $this->authorize('settings.update');

        $emails = collect(
            preg_split('/[\s,;]+/', trim($this->recipientEmails))
        )
            ->filter()
            ->unique()
            ->values()
            ->all();

        Validator::make(
            ['emails' => $emails],
            [
                'emails' => ['array'],
                'emails.*' => ['email'],
            ]
        )->validate();

        $settings = OrderNotificationSetting::current();

        $settings->update([
            'enabled' => $this->enabled,
            'recipient_emails' => $emails,
            'notify_assigned_user' => $this->notifyAssignedUser,
        ]);

        session()->flash(
            'success',
            'Order notification settings saved successfully.'
        );
    }

    public function render()
    {
        return $this->view([]);
    }
};
?>

<div class="space-y-6">

    {{-- Header --}}
    <div>
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <div class="flex items-center gap-2 text-sm text-muted">
                    <a
                        href="{{ route('settings.business') }}"
                        class="transition hover:text-primary"
                    >
                        Settings
                    </a>

                    <span>/</span>

                    <span>Order Notifications</span>
                </div>

                <h1 class="mt-2 text-2xl font-black tracking-tight text-accent">
                    Order Notifications
                </h1>

                <p class="mt-1 text-sm text-muted">
                    Configure who receives email notifications when orders are received and assigned.
                </p>
            </div>
        </div>
    </div>

    {{-- Success --}}
    @if (session('success'))
        <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-medium text-green-700">
            {{ session('success') }}
        </div>
    @endif

    {{-- Settings --}}
    <div class="rounded-2xl border border-border bg-white p-5 shadow-sm sm:p-6">

        <div class="space-y-6">

            {{-- New order notifications --}}
            <div class="flex items-start justify-between gap-6">
                <div>
                    <h2 class="text-sm font-bold text-accent">
                        New Order Notifications
                    </h2>

                    <p class="mt-1 max-w-2xl text-sm leading-6 text-muted">
                        Send an email to the configured recipients whenever a new order is received.
                    </p>
                </div>

                <label class="relative inline-flex cursor-pointer items-center">
                    <input
                        type="checkbox"
                        wire:model="enabled"
                        class="peer sr-only"
                    >

                    <div class="h-6 w-11 rounded-full bg-gray-300 transition peer-checked:bg-primary peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-primary/20"></div>

                    <div class="absolute left-1 top-1 h-4 w-4 rounded-full bg-white transition peer-checked:translate-x-5"></div>
                </label>
            </div>

            <div class="border-t border-border"></div>

            {{-- Recipients --}}
            <div>
                <label class="mb-2 block text-sm font-semibold text-accent">
                    Notification Email Addresses
                </label>

                <p class="mb-3 text-xs leading-5 text-muted">
                    Enter one or more email addresses. You can put each address on a new line or separate them with commas.
                </p>

                <textarea
                    wire:model="recipientEmails"
                    rows="5"
                    placeholder="owner@company.com&#10;manager@company.com&#10;sales@company.com"
                    class="w-full resize-none rounded-xl border-border bg-white px-4 py-3 text-sm text-accent placeholder:text-muted-light focus:border-primary focus:ring-primary/20"
                ></textarea>

                @error('emails')
                    <p class="mt-1.5 text-xs font-medium text-danger">
                        {{ $message }}
                    </p>
                @enderror

                @error('emails.*')
                    <p class="mt-1.5 text-xs font-medium text-danger">
                        Please enter valid email addresses.
                    </p>
                @enderror
            </div>

            <div class="border-t border-border"></div>

            {{-- Assigned user --}}
            <div class="flex items-start justify-between gap-6">
                <div>
                    <h2 class="text-sm font-bold text-accent">
                        Notify Assigned Sales User
                    </h2>

                    <p class="mt-1 max-w-2xl text-sm leading-6 text-muted">
                        When an order is assigned to a sales user, send that user an email containing the order details.
                        This applies to both automatic and manual assignment.
                    </p>
                </div>

                <label class="relative inline-flex cursor-pointer items-center">
                    <input
                        type="checkbox"
                        wire:model="notifyAssignedUser"
                        class="peer sr-only"
                    >

                    <div class="h-6 w-11 rounded-full bg-gray-300 transition peer-checked:bg-primary peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-primary/20"></div>

                    <div class="absolute left-1 top-1 h-4 w-4 rounded-full bg-white transition peer-checked:translate-x-5"></div>
                </label>
            </div>

            {{-- Save --}}
            <div class="flex justify-end border-t border-border pt-5">
                <button
                    type="button"
                    wire:click="save"
                    wire:loading.attr="disabled"
                    class="inline-flex items-center justify-center rounded-xl bg-primary px-5 py-3 text-sm font-semibold text-white shadow-sm transition hover:opacity-90 focus:outline-none focus:ring-2 focus:ring-primary/20 disabled:cursor-not-allowed disabled:opacity-60"
                >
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