<?php

use App\\Models\\DeliveryAgent;
use App\\Models\\Order;
use Carbon\\CarbonImmutable;
use Illuminate\\Database\\Eloquent\\Builder;
use Illuminate\\Support\\Facades\\DB;
use Livewire\\Attributes\\Layout;
use Livewire\\Component;

new
    #[Layout('components.layouts.app')]
    class extends Component
    {
        public string $agentFilter = '';

        public string $stateFilter = '';

        public string $datePreset = 'all';

        public string $customStartDate = '';

        public string $customEndDate = '';

        private function dateRange(): ?array
        {
            $today = CarbonImmutable::today();

            return match ($this->datePreset) {
                'yesterday' => [$today->subDay()->startOfDay(), $today->subDay()->endOfDay()],
                'last_7_days' => [$today->subDays(6)->startOfDay(), $today->endOfDay()],
                'last_30_days' => [$today->subDays(29)->startOfDay(), $today->endOfDay()],
                'this_month' => [$today->startOfMonth(), $today->endOfDay()],
                'last_month' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()],
                'this_year' => [$today->startOfYear(), $today->endOfDay()],
                'custom' => $this->customStartDate !== '' && $this->customEndDate !== ''
                    ? [CarbonImmutable::parse($this->customStartDate)->startOfDay(), CarbonImmutable::parse($this->customEndDate)->endOfDay()]
                    : null,
                default => null,
            };
        }

        private function applyOrderFilters(Builder $query): Builder
        {
            $query->where('status', 'delivered')
                ->where('remittance_status', 'pending');

            if ($this->agentFilter !== '') {
                $query->where('delivery_agent_id', (int) $this->agentFilter);
            }

            $range = $this->dateRange();

            if ($range) {
                if ($range[0]->gt($range[1])) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->whereBetween('delivered_at', $range);
                }
            }

            return $query;
        }

        public function updatedDatePreset(): void
        {
            if ($this->datePreset !== 'custom') {
                $this->customStartDate = '';
                $this->customEndDate = '';
            }
        }

        public function clearFilters(): void
        {
            $this->agentFilter = '';
            $this->stateFilter = '';
            $this->datePreset = 'all';
            $this->customStartDate = '';
            $this->customEndDate = '';
        }

        public function render()
        {
            $pendingOrders = fn (Builder $query) => $this->applyOrderFilters($query);

            $agents = DeliveryAgent::query()
                ->whereHas('orders', $pendingOrders)
                ->when($this->stateFilter !== '', fn (Builder $query) => $query->where('state', $this->stateFilter))
                ->withCount([
                    'orders as pending_orders_count' => $pendingOrders,
                ])
                ->addSelect([
                    'pending_remittance_total' => Order::query()
                        ->selectRaw('COALESCE(SUM(total_amount - delivery_fee), 0)')
                        ->whereColumn('delivery_agent_id', 'delivery_agents.id')
                        ->where('status', 'delivered')
                        ->where('remittance_status', 'pending')
                        ->when($this->agentFilter !== '', fn (Builder $query) => $query->where('delivery_agent_id', (int) $this->agentFilter))
                        ->when($this->dateRange() !== null, function (Builder $query) {
                            $range = $this->dateRange();

                            if ($range[0]->gt($range[1])) {
                                $query->whereRaw('1 = 0');
                            } else {
                                $query->whereBetween('delivered_at', $range);
                            }
                        }),
                ])
                ->orderByRaw("CASE WHEN state IS NULL OR state = '' THEN 1 ELSE 0 END")
                ->orderBy('state')
                ->orderByDesc('pending_remittance_total')
                ->get();

            $agentOptions = DeliveryAgent::query()
                ->whereHas('orders', fn (Builder $query) => $query
                    ->where('status', 'delivered')
                    ->where('remittance_status', 'pending'))
                ->orderBy('name')
                ->get(['id', 'name', 'state']);

            $stateOptions = DeliveryAgent::query()
                ->whereHas('orders', fn (Builder $query) => $query
                    ->where('status', 'delivered')
                    ->where('remittance_status', 'pending'))
                ->whereNotNull('state')
                ->where('state', '<>', '')
                ->select('state')
                ->distinct()
                ->orderBy('state')
                ->pluck('state');

            $totalsQuery = $this->applyOrderFilters(Order::query());

            if ($this->stateFilter !== '') {
                $totalsQuery->whereHas('deliveryAgent', fn (Builder $query) => $query->where('state', $this->stateFilter));
            }

            return $this->view([
                'agents' => $agents,
                'agentOptions' => $agentOptions,
                'stateOptions' => $stateOptions,
                'pendingTotal' => (float) (clone $totalsQuery)->sum(DB::raw('total_amount - delivery_fee')),
                'pendingCount' => (clone $totalsQuery)->count(),
            ]);
        }
    };
?>

<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-accent">Remittance</h1>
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
        <div class="border-b border-border p-5">
            <div>
                <h2 class="font-bold text-accent">Delivery Agents</h2>
                <p class="mt-1 text-sm text-muted">Filter pending remittances by agent, agent state and delivery date.</p>
            </div>

            <div class="mt-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div>
                    <label for="remittanceAgentFilter" class="mb-1.5 block text-xs font-semibold text-muted">Delivery agent</label>
                    <select id="remittanceAgentFilter" wire:model.live="agentFilter" class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary-light">
                        <option value="">All agents</option>
                        @foreach ($agentOptions as $agentOption)
                            <option value="{{ $agentOption->id }}">{{ $agentOption->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="remittanceStateFilter" class="mb-1.5 block text-xs font-semibold text-muted">Agent state</label>
                    <select id="remittanceStateFilter" wire:model.live="stateFilter" class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary-light">
                        <option value="">All states</option>
                        @foreach ($stateOptions as $state)
                            <option value="{{ $state }}">{{ $state }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="remittanceDatePreset" class="mb-1.5 block text-xs font-semibold text-muted">Delivery date</label>
                    <select id="remittanceDatePreset" wire:model.live="datePreset" class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary-light">
                        <option value="all">All dates</option>
                        <option value="yesterday">Yesterday</option>
                        <option value="last_7_days">Last 7 days</option>
                        <option value="last_30_days">Last 30 days</option>
                        <option value="this_month">This month</option>
                        <option value="last_month">Last month</option>
                        <option value="this_year">This year</option>
                        <option value="custom">Custom range</option>
                    </select>
                </div>

                <div class="flex items-end">
                    <button type="button" wire:click="clearFilters" class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm font-semibold text-accent transition hover:bg-surface">
                        Reset filters
                    </button>
                </div>
            </div>

            @if ($datePreset === 'custom')
                <div class="mt-4 grid gap-4 sm:max-w-xl sm:grid-cols-2">
                    <div>
                        <label for="remittanceStartDate" class="mb-1.5 block text-xs font-semibold text-muted">From</label>
                        <input id="remittanceStartDate" type="date" wire:model.live="customStartDate" class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary-light">
                    </div>
                    <div>
                        <label for="remittanceEndDate" class="mb-1.5 block text-xs font-semibold text-muted">To</label>
                        <input id="remittanceEndDate" type="date" min="{{ $customStartDate ?: null }}" wire:model.live="customEndDate" class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent outline-none focus:border-primary focus:ring-2 focus:ring-primary-light">
                    </div>
                </div>
                @if ($customStartDate !== '' && $customEndDate !== '' && $customStartDate > $customEndDate)
                    <p class="mt-2 text-sm font-medium text-danger">The start date must be on or before the end date.</p>
                @elseif ($customStartDate === '' || $customEndDate === '')
                    <p class="mt-2 text-xs text-muted">Select both dates to apply the custom range.</p>
                @endif
            @endif
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[760px] text-left text-sm">
                <thead class="bg-surface text-xs uppercase tracking-wide text-muted">
                    <tr>
                        <th class="px-5 py-3 font-semibold">Delivery Agent</th>
                        <th class="px-5 py-3 font-semibold">State</th>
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
                            <td class="px-5 py-4 text-muted">{{ $agent->state ?: '—' }}</td>
                            <td class="px-5 py-4 text-muted">{{ $agent->phone ?: '—' }}</td>
                            <td class="px-5 py-4 text-center font-medium text-accent">{{ number_format($agent->pending_orders_count) }}</td>
                            <td class="px-5 py-4 text-right font-bold text-accent">₦{{ number_format((float) $agent->pending_remittance_total, 2) }}</td>
                            <td class="px-5 py-4 text-right">
                                <a href="{{ route('remittances.show', $agent) }}" wire:navigate class="inline-flex items-center rounded-lg bg-primary px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-primary-dark">View orders</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-12 text-center">
                                <p class="font-semibold text-accent">No pending remittances</p>
                                <p class="mt-1 text-sm text-muted">No delivery agents match the selected filters.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
