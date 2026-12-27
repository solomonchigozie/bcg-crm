<?php

use App\\Models\\DeliveryAgent;
use App\\Models\\Order;
use Illuminate\\Database\\Eloquent\\Builder;
use Illuminate\\Support\\Facades\\DB;
use Livewire\\Attributes\\Layout;
use Livewire\\Component;

new
    #[Layout('components.layouts.app')]
    class extends Component
    {
        public string $search = '';

        public function updatedSearch(): void
        {
            // Reactive query; no pagination on this summary page.
        }

        public function render()
        {
            $pendingOrders = fn (Builder $query) => $query
                ->where('status', 'delivered')
                ->where('remittance_status', 'pending');

            $agents = DeliveryAgent::query()
                ->whereHas('orders', $pendingOrders)
                ->withCount([
                    'orders as pending_orders_count' => $pendingOrders,
                ])
                ->addSelect([
                    'pending_remittance_total' => Order::query()
                        ->selectRaw('COALESCE(SUM(total_amount - delivery_fee), 0)')
                        ->whereColumn('delivery_agent_id', 'delivery_agents.id')
                        ->where('status', 'delivered')
                        ->where('remittance_status', 'pending'),
                ])
                ->when(trim($this->search) !== '', function (Builder $query) {
                    $search = trim($this->search);

                    $query->where(function (Builder $query) use ($search) {
                        $query->where('name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    });
                })
                ->orderByDesc('pending_remittance_total')
                ->get();

            return $this->view([
                'agents' => $agents,
                'pendingTotal' => (float) Order::query()
                    ->where('status', 'delivered')
                    ->where('remittance_status', 'pending')
                    ->sum(DB::raw('total_amount - delivery_fee')),
                'pendingCount' => Order::query()
                    ->where('status', 'delivered')
                    ->where('remittance_status', 'pending')
                    ->count(),
            ]);
        }
    };
?>

<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-accent">Agent Remittances</h1>
        <p class="mt-1 text-sm text-muted">Track delivered orders awaiting cash remittance from delivery agents.</p>
    </div>

    @if (session('success'))
        <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-medium text-green-700">
            {{ session('success') }}
        </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2">
        <div class="rounded-2xl border border-border bg-white p-5">
            <p class="text-sm font-medium text-muted">Pending orders</p>
            <p class="mt-2 text-2xl font-bold text-accent">{{ number_format($pendingCount) }}</p>
        </div>
        <div class="rounded-2xl border border-border bg-white p-5">
            <p class="text-sm font-medium text-muted">Total pending remittance</p>
            <p class="mt-2 text-2xl font-bold text-accent">₦{{ number_format($pendingTotal, 2) }}</p>
        </div>
    </div>

    <div class="rounded-2xl border border-border bg-white shadow-sm">
        <div class="flex flex-col gap-4 border-b border-border p-5 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="font-bold text-accent">Delivery Agents</h2>
                <p class="mt-1 text-sm text-muted">Open an agent to review and confirm their pending orders.</p>
            </div>
            <input
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="Search agent or phone"
                class="w-full rounded-xl border border-border px-3 py-2.5 text-sm text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary-light sm:max-w-xs"
            />
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[650px] text-left text-sm">
                <thead class="bg-surface text-xs uppercase tracking-wide text-muted">
                    <tr>
                        <th class="px-5 py-3 font-semibold">Delivery Agent</th>
                        <th class="px-5 py-3 font-semibold">Phone</th>
                        <th class="px-5 py-3 text-center font-semibold">Pending Orders</th>
                        <th class="px-5 py-3 text-right font-semibold">Pending Remittance</th>
                        <th class="px-5 py-3 text-right font-semibold">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($agents as $agent)
                        <tr wire:key="remittance-agent-{{ $agent->id }}" class="hover:bg-surface/60">
                            <td class="px-5 py-4 font-semibold text-accent">{{ $agent->name }}</td>
                            <td class="px-5 py-4 text-muted">{{ $agent->phone ?: '—' }}</td>
                            <td class="px-5 py-4 text-center font-medium text-accent">{{ number_format($agent->pending_orders_count) }}</td>
                            <td class="px-5 py-4 text-right font-bold text-accent">₦{{ number_format((float) $agent->pending_remittance_total, 2) }}</td>
                            <td class="px-5 py-4 text-right">
                                <a
                                    href="{{ route('remittances.show', $agent) }}"
                                    wire:navigate
                                    class="inline-flex items-center rounded-lg bg-primary px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-primary-dark"
                                >View orders</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-12 text-center">
                                <p class="font-semibold text-accent">No pending remittances</p>
                                <p class="mt-1 text-sm text-muted">Delivered orders awaiting remittance will appear here.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
