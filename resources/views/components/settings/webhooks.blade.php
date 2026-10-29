
<?php

use App\Models\Offer;
use App\Models\Webhook;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.app')] class extends Component {
    use WithPagination;

    public string $name = '';

    public string $provider = 'elementor';

    public string $default_offer_id = '';

    public string $search = '';

    public string $status = 'all';

    public ?int $editingWebhookId = null;

    public array $fieldMappings = [];

    public array $offerMappings = [];

    public array $mappingTargets = [
        'offer_id' => 'Offer ID (numeric value)',
        'customer.name' => 'Customer name',
        'customer.phone' => 'Customer phone',
        'customer.email' => 'Customer email',
        'customer.address' => 'Delivery address',
        'customer.city' => 'Customer city',
        'customer.state' => 'Customer state',
        'customer.landmark' => 'Delivery landmark',
        'whatsapp_number' => 'WhatsApp number',
        'source' => 'Order source',
        'utm_source' => 'UTM source',
        'utm_medium' => 'UTM medium',
        'utm_campaign' => 'UTM campaign',
        'utm_content' => 'UTM content',
        'utm_term' => 'UTM term',
        'fbclid' => 'Facebook click ID',
        'landing_page_url' => 'Landing page URL',
        'notes' => 'Order notes',
        'other_notes' => 'Additional notes',
        'external_id' => 'External order ID',
    ];

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function createWebhook(): void
    {
        abort_unless(auth()->user()->can('settings.update'), 403);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'provider' => ['nullable', 'string', 'max:100'],
            'default_offer_id' => [
                'nullable',
                'integer',
                Rule::exists('offers', 'id')
                    ->where('is_active', true),
            ],
        ]);

        $webhook = Webhook::create([
            'name' => $validated['name'],
            'provider' => $validated['provider'] ?: null,
            'token' => Str::random(64),
            'secret' => Str::random(64),
            'is_active' => true,
            'field_mapping' => [],
            'settings' => filled($validated['default_offer_id'])
                ? ['default_offer_id' => (int) $validated['default_offer_id']]
                : [],
        ]);

        $this->reset(['name', 'default_offer_id']);
        $this->provider = 'elementor';

        session()->flash(
            'success',
            'Webhook created successfully. Copy its URL from the table below.'
        );
    }

    public function toggleStatus(int $webhookId): void
    {
        abort_unless(auth()->user()->can('settings.update'), 403);

        $webhook = Webhook::findOrFail($webhookId);

        $webhook->update([
            'is_active' => ! $webhook->is_active,
        ]);

        session()->flash(
            'success',
            $webhook->is_active
                ? 'Webhook enabled successfully.'
                : 'Webhook disabled successfully.'
        );
    }

    public function rotateToken(int $webhookId): void
    {
        abort_unless(auth()->user()->can('settings.update'), 403);

        $webhook = Webhook::findOrFail($webhookId);

        $webhook->update([
            'token' => Str::random(64),
        ]);

        session()->flash(
            'success',
            'Webhook URL rotated. Update the URL in Elementor.'
        );
    }

    public function editMappings(int $webhookId): void
    {
        abort_unless(auth()->user()->can('settings.update'), 403);

        $webhook = Webhook::findOrFail($webhookId);
        $this->editingWebhookId = $webhook->id;

        $this->fieldMappings = collect($webhook->field_mapping ?? [])
            ->map(fn ($source, $target) => [
                'target' => (string) $target,
                'source' => is_string($source) ? $source : '',
            ])
            ->values()
            ->all();

        if ($this->fieldMappings === []) {
            $this->fieldMappings = [['target' => 'customer.name', 'source' => 'name']];
        }

        $savedOfferMappings = $webhook->settings['offer_mapping'] ?? [];
        $this->offerMappings = collect($savedOfferMappings)
            ->map(function ($mapping, $key) {
                // Read the list format used by this editor, and tolerate an older key/value map.
                if (is_array($mapping)) {
                    return [
                        'incoming_value' => (string) ($mapping['incoming_value'] ?? ''),
                        'offer_id' => (string) ($mapping['offer_id'] ?? ''),
                    ];
                }

                return [
                    'incoming_value' => (string) $key,
                    'offer_id' => (string) $mapping,
                ];
            })
            ->values()
            ->all();

        if ($this->offerMappings === []) {
            $this->offerMappings = [['incoming_value' => '', 'offer_id' => '']];
        }
    }

    public function addFieldMapping(): void
    {
        $this->fieldMappings[] = ['target' => '', 'source' => ''];
    }

    public function removeFieldMapping(int $index): void
    {
        unset($this->fieldMappings[$index]);
        $this->fieldMappings = array_values($this->fieldMappings);
    }

    public function addOfferMapping(): void
    {
        $this->offerMappings[] = ['incoming_value' => '', 'offer_id' => ''];
    }

    public function removeOfferMapping(int $index): void
    {
        unset($this->offerMappings[$index]);
        $this->offerMappings = array_values($this->offerMappings);
    }

    public function cancelMappings(): void
    {
        $this->reset(['editingWebhookId', 'fieldMappings', 'offerMappings']);
    }

    public function saveMappings(): void
    {
        abort_unless(auth()->user()->can('settings.update'), 403);

        if (! $this->editingWebhookId) {
            return;
        }

        $fieldRows = collect($this->fieldMappings)
            ->filter(fn ($row) => filled($row['target'] ?? null) || filled($row['source'] ?? null))
            ->values()
            ->all();

        $offerRows = collect($this->offerMappings)
            ->filter(fn ($row) => filled($row['incoming_value'] ?? null) || filled($row['offer_id'] ?? null))
            ->values()
            ->all();

        $validated = validator([
            'fieldMappings' => $fieldRows,
            'offerMappings' => $offerRows,
        ], [
            'fieldMappings' => ['array'],
            'fieldMappings.*.target' => ['required', 'string', Rule::in(array_keys($this->mappingTargets))],
            'fieldMappings.*.source' => ['required', 'string', 'max:255'],
            'offerMappings' => ['array'],
            'offerMappings.*.incoming_value' => ['required', 'string', 'max:255'],
            'offerMappings.*.offer_id' => [
                'required',
                'integer',
                Rule::exists('offers', 'id')->where('is_active', true),
            ],
        ])->validate();

        $fieldMapping = [];
        foreach ($validated['fieldMappings'] as $row) {
            $fieldMapping[$row['target']] = trim($row['source']);
        }

        $offerMapping = [];
        foreach ($validated['offerMappings'] as $row) {
            $offerMapping[] = [
                'incoming_value' => trim($row['incoming_value']),
                'offer_id' => (int) $row['offer_id'],
            ];
        }

        $webhook = Webhook::findOrFail($this->editingWebhookId);
        $settings = $webhook->settings ?? [];

        if ($offerMapping !== []) {
            $settings['offer_mapping'] = $offerMapping;
        } else {
            unset($settings['offer_mapping']);
        }

        $webhook->update([
            'field_mapping' => $fieldMapping,
            'settings' => $settings,
        ]);

        $this->cancelMappings();
        session()->flash('success', 'Webhook field and offer mappings saved successfully.');
    }

    public function with(): array
    {
        $webhooks = Webhook::query()
            ->withCount('logs')
            ->when($this->search !== '', function ($query) {
                $query->where('name', 'like', '%' . $this->search . '%');
            })
            ->when(
                $this->status === 'active',
                fn ($query) => $query->where('is_active', true)
            )
            ->when(
                $this->status === 'inactive',
                fn ($query) => $query->where('is_active', false)
            )
            ->latest()
            ->paginate(10);

        return [
            'webhooks' => $webhooks,
            'offers' => Offer::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'selling_price']),
        ];
    }
};
?>

<div class="space-y-6">

    {{-- Header --}}
    <div>
        <div class="flex items-center gap-2 text-sm text-muted">
            <span>Settings</span>
            <span>/</span>
            <span class="font-medium text-accent">Webhooks</span>
        </div>

        <h1 class="mt-2 text-2xl font-extrabold tracking-tight text-accent sm:text-3xl">
            Webhook Integrations
        </h1>

        <p class="mt-1 text-sm text-muted">
            Connect Elementor forms and other services to receive orders automatically.
        </p>
    </div>

    {{-- Flash messages --}}
    @if (session('success'))
        <div class="rounded-xl border border-secondary/20 bg-secondary-light px-4 py-3 text-sm font-medium text-secondary">
            {{ session('success') }}
        </div>
    @endif

    @if (session('error'))
        <div class="rounded-xl border border-danger/20 bg-red-50 px-4 py-3 text-sm font-medium text-danger">
            {{ session('error') }}
        </div>
    @endif

    {{-- Create webhook --}}
    <div class="rounded-2xl border border-border bg-white p-5 shadow-sm sm:p-6">
        <h2 class="text-lg font-extrabold text-accent">
            Create Webhook
        </h2>

        <p class="mt-1 text-sm text-muted">
            Generate a private URL for an external form or integration.
        </p>

        <form wire:submit="createWebhook" class="mt-5 space-y-5">

            <div class="grid grid-cols-1 gap-5 md:grid-cols-2">

                <div>
                    <label for="webhook-name" class="mb-1.5 block text-sm font-bold text-accent">
                        Webhook Name
                    </label>

                    <input
                        id="webhook-name"
                        type="text"
                        wire:model="name"
                        placeholder="e.g. Elementor Order Form"
                        class="w-full rounded-xl border-border bg-surface px-4 py-3 text-sm text-accent placeholder:text-muted-light focus:border-primary focus:ring-primary/20"
                    >

                    @error('name')
                        <p class="mt-1 text-sm text-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="webhook-provider" class="mb-1.5 block text-sm font-bold text-accent">
                        Integration Provider
                    </label>

                    <select
                        id="webhook-provider"
                        wire:model="provider"
                        class="w-full rounded-xl border-border bg-surface px-4 py-3 text-sm text-accent focus:border-primary focus:ring-primary/20"
                    >
                        <option value="elementor">Elementor</option>
                        <option value="wordpress">WordPress</option>
                        <option value="make">Make.com</option>
                        <option value="other">Other</option>
                    </select>

                    @error('provider')
                        <p class="mt-1 text-sm text-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div class="md:col-span-2">
                    <label for="default-offer" class="mb-1.5 block text-sm font-bold text-accent">
                        Default Offer <span class="font-normal text-muted">(Optional)</span>
                    </label>

                    <select
                        id="default-offer"
                        wire:model="default_offer_id"
                        class="w-full rounded-xl border-border bg-surface px-4 py-3 text-sm text-accent focus:border-primary focus:ring-primary/20"
                    >
                        <option value="">No default offer — send offer_id in the payload</option>

                        @foreach ($offers as $offer)
                            <option value="{{ $offer->id }}">
                                {{ $offer->name }} — ₦{{ number_format((float) $offer->selling_price, 2) }}
                            </option>
                        @endforeach
                    </select>

                    <p class="mt-1.5 text-xs text-muted">
                        Select an offer if your form will not send an offer ID.
                    </p>

                    @error('default_offer_id')
                        <p class="mt-1 text-sm text-danger">{{ $message }}</p>
                    @enderror
                </div>

            </div>

            <div class="flex justify-end border-t border-border pt-4">
                <button
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="createWebhook"
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-5 py-3 text-sm font-bold text-white transition hover:bg-primary-dark disabled:opacity-60"
                >
                    <span wire:loading.remove wire:target="createWebhook">
                        Create Webhook
                    </span>

                    <span wire:loading wire:target="createWebhook">
                        Creating...
                    </span>
                </button>
            </div>

        </form>
    </div>

    {{-- Webhook list --}}
    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

        <div class="border-b border-border p-4 sm:p-5">
            <div class="flex flex-col gap-3 lg:flex-row">
                <input
                    type="search"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Search webhooks..."
                    class="min-w-0 flex-1 rounded-xl border-border bg-surface px-4 py-2.5 text-sm text-accent placeholder:text-muted-light focus:border-primary focus:ring-primary/20"
                >

                <select
                    wire:model.live="status"
                    class="rounded-xl border-border bg-surface px-4 py-2.5 text-sm font-medium text-accent focus:border-primary focus:ring-primary/20 lg:w-44"
                >
                    <option value="all">All Webhooks</option>
                    <option value="active">Active</option>
                    <option value="inactive">Disabled</option>
                </select>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[850px] text-left">

                <thead class="border-b border-border bg-surface">
                    <tr>
                        <th class="px-5 py-4 text-xs font-bold uppercase tracking-wider text-muted">
                            Webhook
                        </th>
                        <th class="px-5 py-4 text-xs font-bold uppercase tracking-wider text-muted">
                            Endpoint URL
                        </th>
                        <th class="px-5 py-4 text-xs font-bold uppercase tracking-wider text-muted">
                            Requests
                        </th>
                        <th class="px-5 py-4 text-xs font-bold uppercase tracking-wider text-muted">
                            Status
                        </th>
                        <th class="px-5 py-4 text-right text-xs font-bold uppercase tracking-wider text-muted">
                            Actions
                        </th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-border">
                    @forelse ($webhooks as $webhook)
                        <tr wire:key="webhook-{{ $webhook->id }}" class="align-top transition hover:bg-surface/70">

                            <td class="px-5 py-4">
                                <p class="font-bold text-accent">
                                    {{ $webhook->name }}
                                </p>

                                <p class="mt-1 text-xs capitalize text-muted">
                                    {{ $webhook->provider ?: 'Custom integration' }}
                                </p>

                                <p class="mt-1 text-xs text-muted">
                                    Created {{ $webhook->created_at->format('d M Y') }}
                                </p>
                            </td>

                            <td class="max-w-sm px-5 py-4">
                                <input
                                    type="text"
                                    readonly
                                    value="{{ route('api.webhooks.receive', ['token' => $webhook->token]) }}"
                                    onclick="this.select()"
                                    class="w-full min-w-[260px] rounded-lg border-border bg-surface px-3 py-2 font-mono text-xs text-accent focus:border-primary focus:ring-primary/20"
                                    aria-label="Webhook URL for {{ $webhook->name }}"
                                >

                                <p class="mt-1 text-xs text-muted">
                                    Click the URL to select it, then copy.
                                </p>
                            </td>

                            <td class="px-5 py-4">
                                <span class="font-bold text-accent">
                                    {{ number_format($webhook->logs_count) }}
                                </span>

                                <p class="mt-1 text-xs text-muted">
                                    Logged requests
                                </p>

                                @if ($webhook->last_received_at)
                                    <p class="mt-1 text-xs text-muted">
                                        Last received {{ $webhook->last_received_at->diffForHumans() }}
                                    </p>
                                @endif
                            </td>

                            <td class="px-5 py-4">
                                @if ($webhook->is_active)
                                    <span class="inline-flex rounded-full bg-secondary-light px-2.5 py-1 text-xs font-bold text-secondary">
                                        Active
                                    </span>
                                @else
                                    <span class="inline-flex rounded-full bg-gray-100 px-2.5 py-1 text-xs font-bold text-muted">
                                        Disabled
                                    </span>
                                @endif
                            </td>

                            <td class="px-5 py-4">
                                <div class="flex flex-col items-end gap-2">
                                    <a
    href="{{ route('settings.webhooks.logs', $webhook) }}"
    class="rounded-lg border border-border px-3 py-2 text-xs font-bold text-accent hover:bg-surface"
>
    View Logs ({{ number_format($webhook->logs_count) }})
</a>

                                    <button
                                        type="button"
                                        wire:click="editMappings({{ $webhook->id }})"
                                        class="rounded-lg border border-primary/30 bg-primary-light px-3 py-2 text-xs font-bold text-primary hover:opacity-80"
                                    >
                                        Configure Mappings
                                    </button>

                                    <button
                                        type="button"
                                        wire:click="toggleStatus({{ $webhook->id }})"
                                        wire:confirm="Are you sure you want to {{ $webhook->is_active ? 'disable' : 'enable' }} this webhook?"
                                        class="rounded-lg px-3 py-2 text-xs font-bold {{ $webhook->is_active ? 'bg-red-50 text-danger hover:bg-red-100' : 'bg-secondary-light text-secondary hover:opacity-80' }}"
                                    >
                                        {{ $webhook->is_active ? 'Disable' : 'Enable' }}
                                    </button>

                                    <button
                                        type="button"
                                        wire:click="rotateToken({{ $webhook->id }})"
                                        wire:confirm="Rotate this webhook URL? The existing URL will stop working. You must update it in Elementor."
                                        class="rounded-lg border border-border px-3 py-2 text-xs font-bold text-accent hover:bg-surface"
                                    >
                                        Rotate URL
                                    </button>

                                </div>
                            </td>

                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-16 text-center">
                                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-primary-light text-primary">
                                    <svg class="h-7 w-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M8 7h8m-8 5h8m-8 5h5M5 3h10l4 4v14H5V3Z"/>
                                    </svg>
                                </div>

                                <h3 class="mt-4 font-bold text-accent">
                                    No webhooks found
                                </h3>

                                <p class="mt-1 text-sm text-muted">
                                    Create a webhook above to connect an external form.
                                </p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>

            </table>
        </div>

        @if ($webhooks->hasPages())
            <div class="border-t border-border px-5 py-4">
                {{ $webhooks->links() }}
            </div>
        @endif

    </div>

    @if ($editingWebhookId)
        <div class="rounded-2xl border border-primary/20 bg-white p-5 shadow-sm sm:p-6">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h2 class="text-lg font-extrabold text-accent">Configure Webhook Mappings</h2>
                    <p class="mt-1 text-sm text-muted">
                        Map incoming field IDs or names to BORDERSALES fields. The source must match the key Elementor sends.
                    </p>
                </div>
                <button type="button" wire:click="cancelMappings" class="self-start rounded-lg border border-border px-3 py-2 text-xs font-bold text-accent hover:bg-surface">
                    Close
                </button>
            </div>

            <form wire:submit="saveMappings" class="mt-6 space-y-7">
                <section class="space-y-3">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h3 class="font-bold text-accent">Field mappings</h3>
                            <p class="text-xs text-muted">Example: incoming field <code>field_04b67b3</code> maps to Customer name.</p>
                        </div>
                        <button type="button" wire:click="addFieldMapping" class="rounded-lg border border-border px-3 py-2 text-xs font-bold text-accent hover:bg-surface">+ Add field mapping</button>
                    </div>

                    <div class="space-y-3">
                        @foreach ($fieldMappings as $index => $mapping)
                            <div wire:key="field-mapping-{{ $index }}" class="grid grid-cols-1 gap-3 rounded-xl border border-border p-3 md:grid-cols-[1fr_1fr_auto]">
                                <div>
                                    <label class="mb-1 block text-xs font-bold text-accent">Incoming Elementor field ID/name</label>
                                    <input type="text" wire:model="fieldMappings.{{ $index }}.source" placeholder="e.g. field_04b67b3 or customer_name" class="w-full rounded-lg border-border bg-surface px-3 py-2.5 text-sm text-accent placeholder:text-muted-light focus:border-primary focus:ring-primary/20">
                                    @error("fieldMappings.$index.source") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-bold text-accent">BORDERSALES field</label>
                                    <select wire:model="fieldMappings.{{ $index }}.target" class="w-full rounded-lg border-border bg-surface px-3 py-2.5 text-sm text-accent focus:border-primary focus:ring-primary/20">
                                        <option value="">Select CRM field</option>
                                        @foreach ($this->mappingTargets as $target => $label)
                                            <option value="{{ $target }}">{{ $label }} ({{ $target }})</option>
                                        @endforeach
                                    </select>
                                    @error("fieldMappings.$index.target") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                </div>
                                <div class="flex items-end">
                                    <button type="button" wire:click="removeFieldMapping({{ $index }})" class="w-full rounded-lg border border-red-200 px-3 py-2.5 text-xs font-bold text-danger hover:bg-red-50 md:w-auto">Remove</button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>

                <section class="space-y-3 border-t border-border pt-6">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h3 class="font-bold text-accent">Offer value mappings</h3>
                            <p class="text-xs text-muted">Use this when Elementor sends a package label instead of a numeric offer ID.</p>
                        </div>
                        <button type="button" wire:click="addOfferMapping" class="rounded-lg border border-border px-3 py-2 text-xs font-bold text-accent hover:bg-surface">+ Add offer mapping</button>
                    </div>

                    <div class="space-y-3">
                        @foreach ($offerMappings as $index => $mapping)
                            <div wire:key="offer-mapping-{{ $index }}" class="grid grid-cols-1 gap-3 rounded-xl border border-border p-3 md:grid-cols-[1fr_1fr_auto]">
                                <div>
                                    <label class="mb-1 block text-xs font-bold text-accent">Value Elementor sends</label>
                                    <input type="text" wire:model="offerMappings.{{ $index }}.incoming_value" placeholder="e.g. Buy 2 Get 1 Free — ₦29,500" class="w-full rounded-lg border-border bg-surface px-3 py-2.5 text-sm text-accent placeholder:text-muted-light focus:border-primary focus:ring-primary/20">
                                    @error("offerMappings.$index.incoming_value") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-bold text-accent">Actual CRM offer</label>
                                    <select wire:model="offerMappings.{{ $index }}.offer_id" class="w-full rounded-lg border-border bg-surface px-3 py-2.5 text-sm text-accent focus:border-primary focus:ring-primary/20">
                                        <option value="">Select offer</option>
                                        @foreach ($offers as $offer)
                                            <option value="{{ $offer->id }}">{{ $offer->name }} — ₦{{ number_format((float) $offer->selling_price, 2) }} (ID {{ $offer->id }})</option>
                                        @endforeach
                                    </select>
                                    @error("offerMappings.$index.offer_id") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                </div>
                                <div class="flex items-end">
                                    <button type="button" wire:click="removeOfferMapping({{ $index }})" class="w-full rounded-lg border border-red-200 px-3 py-2.5 text-xs font-bold text-danger hover:bg-red-50 md:w-auto">Remove</button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <p class="rounded-lg bg-amber-50 p-3 text-xs text-amber-800">Offer matching will use the exact incoming value. The webhook controller must apply these saved mappings before validating and creating an order.</p>
                </section>

                <div class="flex flex-col-reverse gap-3 border-t border-border pt-5 sm:flex-row sm:justify-end">
                    <button type="button" wire:click="cancelMappings" class="rounded-xl border border-border px-5 py-3 text-sm font-bold text-accent hover:bg-surface">Cancel</button>
                    <button type="submit" wire:loading.attr="disabled" wire:target="saveMappings" class="rounded-xl bg-primary px-5 py-3 text-sm font-bold text-white hover:bg-primary-dark disabled:opacity-60">
                        <span wire:loading.remove wire:target="saveMappings">Save Mappings</span>
                        <span wire:loading wire:target="saveMappings">Saving...</span>
                    </button>
                </div>
            </form>
        </div>
    @endif

    <div class="rounded-xl border border-amber-200 bg-amber-50 p-4">
        <p class="text-sm font-bold text-amber-900">
            Keep your webhook URLs private
        </p>

        <p class="mt-1 text-sm text-amber-800">
            Anyone with an active webhook URL may be able to submit orders. If a URL is exposed, rotate it immediately. Disabling a webhook stops its endpoint from accepting requests.
        </p>
    </div>

</div>
