
<?php

use App\Models\Webhook;
use App\Models\WebhookLog;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.app')] class extends Component {
    use WithPagination;

    public int $webhookId;

    public string $search = '';

    public string $status = 'all';

    public function mount(Webhook $webhook): void
    {
        $this->webhookId = $webhook->id;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function with(): array
    {
        $webhook = Webhook::findOrFail($this->webhookId);

        $logs = WebhookLog::query()
            ->where('webhook_id', $webhook->id)
            ->with('order:id,order_number,status,total_amount')
            ->when($this->status !== 'all', function ($query) {
                $query->where('status', $this->status);
            })
            ->when($this->search !== '', function ($query) {
                $search = $this->search;

                $query->where(function ($query) use ($search) {
                    $query
                        ->where('event', 'like', "%{$search}%")
                        ->orWhere('external_id', 'like', "%{$search}%")
                        ->orWhere('error_message', 'like', "%{$search}%")
                        ->orWhereHas('order', function ($orderQuery) use ($search) {
                            $orderQuery->where(
                                'order_number',
                                'like',
                                "%{$search}%"
                            );
                        });
                });
            })
            ->latest()
            ->paginate(15);

        return [
            'webhook' => $webhook,
            'logs' => $logs,
        ];
    }
};
?>

<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-start">
        <div>
            <div class="flex items-center gap-2 text-sm text-muted">
                <a href="{{ route('settings.webhooks') }}" class="hover:text-primary">
                    Settings
                </a>
                <span>/</span>
                <a href="{{ route('settings.webhooks') }}" class="hover:text-primary">
                    Webhooks
                </a>
                <span>/</span>
                <span class="font-medium text-accent">Request Logs</span>
            </div>

            <h1 class="mt-2 text-2xl font-extrabold tracking-tight text-accent sm:text-3xl">
                Request Logs
            </h1>

            <p class="mt-1 text-sm text-muted">
                {{ $webhook->name }} — incoming requests and processing results.
            </p>
        </div>

        <a
            href="{{ route('settings.webhooks') }}"
            class="inline-flex items-center justify-center rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-bold text-accent transition hover:bg-surface"
        >
            Back to Webhooks
        </a>
    </div>

    {{-- Summary --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">Total Requests</p>
            <p class="mt-2 text-2xl font-extrabold text-accent">
                {{ number_format($webhook->logs()->count()) }}
            </p>
        </div>

        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">Successful</p>
            <p class="mt-2 text-2xl font-extrabold text-secondary">
                {{ number_format($webhook->logs()->where('status', 'processed')->count()) }}
            </p>
        </div>

        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">Failed</p>
            <p class="mt-2 text-2xl font-extrabold text-danger">
                {{ number_format($webhook->logs()->where('status', 'failed')->count()) }}
            </p>
        </div>
    </div>

    {{-- Filters --}}
    <div class="rounded-2xl border border-border bg-white p-4 shadow-sm">
        <div class="flex flex-col gap-3 lg:flex-row">
            <input
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="Search event, order number, external ID or error..."
                class="min-w-0 flex-1 rounded-xl border-border bg-surface px-4 py-2.5 text-sm text-accent placeholder:text-muted-light focus:border-primary focus:ring-primary/20"
            >

            <select
                wire:model.live="status"
                class="rounded-xl border-border bg-surface px-4 py-2.5 text-sm font-medium text-accent focus:border-primary focus:ring-primary/20 lg:w-48"
            >
                <option value="all">All statuses</option>
                <option value="received">Received</option>
                <option value="processed">Processed</option>
                <option value="failed">Failed</option>
                <option value="duplicate">Duplicate</option>
            </select>
        </div>
    </div>

    {{-- Logs --}}
    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[950px] text-left">

                <thead class="border-b border-border bg-surface">
                    <tr>
                        <th class="px-5 py-4 text-xs font-bold uppercase tracking-wider text-muted">
                            Received
                        </th>
                        <th class="px-5 py-4 text-xs font-bold uppercase tracking-wider text-muted">
                            Event / External ID
                        </th>
                        <th class="px-5 py-4 text-xs font-bold uppercase tracking-wider text-muted">
                            Result
                        </th>
                        <th class="px-5 py-4 text-xs font-bold uppercase tracking-wider text-muted">
                            Order
                        </th>
                        <th class="px-5 py-4 text-xs font-bold uppercase tracking-wider text-muted">
                            Details
                        </th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-border">
                    @forelse ($logs as $log)
                        <tr wire:key="webhook-log-{{ $log->id }}" class="align-top hover:bg-surface/60">

                            <td class="whitespace-nowrap px-5 py-4">
                                <p class="text-sm font-bold text-accent">
                                    {{ $log->created_at->format('d M Y') }}
                                </p>
                                <p class="mt-1 text-xs text-muted">
                                    {{ $log->created_at->format('H:i:s') }}
                                </p>
                            </td>

                            <td class="px-5 py-4">
                                <p class="font-semibold text-accent">
                                    {{ $log->event }}
                                </p>

                                @if ($log->external_id)
                                    <p class="mt-1 break-all font-mono text-xs text-muted">
                                        ID: {{ $log->external_id }}
                                    </p>
                                @endif
                            </td>

                            <td class="px-5 py-4">
                                @php
                                    $statusClasses = match ($log->status) {
                                        'processed' => 'bg-secondary-light text-secondary',
                                        'failed' => 'bg-red-50 text-danger',
                                        'duplicate' => 'bg-amber-100 text-amber-800',
                                        default => 'bg-gray-100 text-gray-700',
                                    };
                                @endphp

                                <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-bold {{ $statusClasses }}">
                                    {{ ucfirst($log->status) }}
                                </span>

                                @if ($log->response_code)
                                    <p class="mt-1 text-xs text-muted">
                                        HTTP {{ $log->response_code }}
                                    </p>
                                @endif
                            </td>

                            <td class="px-5 py-4">
                                @if ($log->order)
                                    <a
                                        href="{{ route('orders.show', $log->order) }}"
                                        class="font-bold text-primary hover:underline"
                                    >
                                        {{ $log->order->order_number }}
                                    </a>

                                    <p class="mt-1 text-xs text-muted">
                                        {{ ucfirst(str_replace('_', ' ', $log->order->status instanceof \BackedEnum ? $log->order->status->value : $log->order->status)) }}
                                    </p>
                                @else
                                    <span class="text-sm text-muted">No order linked</span>
                                @endif
                            </td>

                            <td class="max-w-md px-5 py-4">
                                @if ($log->error_message)
                                    <div class="mb-3 rounded-lg border border-red-200 bg-red-50 p-3">
                                        <p class="text-xs font-bold text-danger">Error</p>
                                        <p class="mt-1 whitespace-normal break-words text-sm text-red-800">
                                            {{ $log->error_message }}
                                        </p>
                                    </div>
                                @endif

                                @if ($log->payload)
                                    <details class="group">
                                        <summary class="cursor-pointer text-sm font-bold text-primary hover:underline">
                                            View request payload
                                        </summary>

                                        <pre class="mt-3 max-h-80 overflow-auto rounded-xl border border-border bg-surface p-3 text-xs leading-relaxed text-accent">{{ json_encode($log->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
                                    </details>
                                @else
                                    <span class="text-sm text-muted">No payload saved</span>
                                @endif

                                @if ($log->processed_at)
                                    <p class="mt-2 text-xs text-muted">
                                        Processed {{ $log->processed_at->format('d M Y, H:i:s') }}
                                    </p>
                                @endif
                            </td>

                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-16 text-center">
                                <h3 class="font-bold text-accent">
                                    No request logs found
                                </h3>
                                <p class="mt-1 text-sm text-muted">
                                    Requests for this webhook will appear here when logged.
                                </p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>

            </table>
        </div>

        @if ($logs->hasPages())
            <div class="border-t border-border px-5 py-4">
                {{ $logs->links() }}
            </div>
        @endif
    </div>

    <div class="rounded-xl border border-amber-200 bg-amber-50 p-4">
        <p class="text-sm font-bold text-amber-900">
            Protect customer information
        </p>
        <p class="mt-1 text-sm text-amber-800">
            Request payloads may contain customer names, phone numbers and addresses. Only users who need this information should have access to webhook logs.
        </p>
    </div>

</div>
