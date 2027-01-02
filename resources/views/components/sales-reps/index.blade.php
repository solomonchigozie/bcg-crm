<?php

use App\Models\Order;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

new
    #[Layout('components.layouts.app')]
    class extends Component
    {
        use WithPagination;

        public string $period = 'this_month';
        public string $startDate = '';
        public string $endDate = '';
        public string $search = '';
        public string $status = '';
        public int $perPage = 15;

        public function mount(): void
        {
            $this->startDate = now()->startOfMonth()->format('Y-m-d');
            $this->endDate = now()->format('Y-m-d');
        }

        public function updatedPeriod(): void
        {
            if ($this->period !== 'custom') {
                [$start, $end] = $this->periodRange($this->period);
                $this->startDate = $start->format('Y-m-d');
                $this->endDate = $end->format('Y-m-d');
            }

            $this->resetPage();
        }

        public function updatedStartDate(): void
        {
            $this->period = 'custom';
            $this->resetPage();
        }

        public function updatedEndDate(): void
        {
            $this->period = 'custom';
            $this->resetPage();
        }

        public function updatedSearch(): void
        {
            $this->resetPage();
        }

        public function updatedStatus(): void
        {
            $this->resetPage();
        }

        public function updatedPerPage(): void
        {
            $this->resetPage();
        }

        private function periodRange(string $period): array
        {
            $now = now();

            return match ($period) {
                'today' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
                'yesterday' => [$now->copy()->subDay()->startOfDay(), $now->copy()->subDay()->endOfDay()],
                'last_7_days' => [$now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay()],
                'last_30_days' => [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay()],
                'last_month' => [
                    $now->copy()->subMonthNoOverflow()->startOfMonth(),
                    $now->copy()->subMonthNoOverflow()->endOfMonth(),
                ],
                'this_year' => [$now->copy()->startOfYear(), $now->copy()->endOfDay()],
                default => [$now->copy()->startOfMonth(), $now->copy()->endOfDay()],
            };
        }

        private function dateRange(): array
        {
            if ($this->period !== 'custom') {
                return $this->periodRange($this->period);
            }

            try {
                $start = Carbon::createFromFormat('!Y-m-d', $this->startDate);
                $end = Carbon::createFromFormat('!Y-m-d', $this->endDate);

                if (! $start || ! $end || $end->lt($start)) {
                    throw new \InvalidArgumentException();
                }

                return [$start->startOfDay(), $end->endOfDay()];
            } catch (\Throwable) {
                return [now()->startOfMonth(), now()->endOfDay()];
            }
        }

        private function orderMetricsQuery(\Carbon\CarbonInterface $start, \Carbon\CarbonInterface $end): Builder
        {
            return DB::table('orders')
                ->select('assigned_user_id')
                ->selectRaw('COUNT(*) as assigned_orders')
                ->selectRaw("SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered_orders")
                ->selectRaw("SUM(CASE WHEN status = 'delivered' THEN total_amount ELSE 0 END) as delivered_revenue")
                ->whereNotNull('assigned_user_id')
                ->whereIn('assigned_user_id', User::permission('sales_rep.access')->select('users.id'))
                ->whereBetween('sales_assigned_at', [$start, $end])
                ->groupBy('assigned_user_id');
        }

        private function representativesQuery(\Carbon\CarbonInterface $start, \Carbon\CarbonInterface $end)
        {
            $metrics = $this->orderMetricsQuery($start, $end);

            return User::query()
                ->permission('sales_rep.access')
                ->leftJoinSub($metrics, 'sales_metrics', function ($join) {
                    $join->on('users.id', '=', 'sales_metrics.assigned_user_id');
                })
                ->select('users.*')
                ->selectRaw('COALESCE(sales_metrics.assigned_orders, 0) as assigned_orders')
                ->selectRaw('COALESCE(sales_metrics.delivered_orders, 0) as delivered_orders')
                ->selectRaw('COALESCE(sales_metrics.delivered_revenue, 0) as delivered_revenue')
                ->selectRaw('CASE WHEN COALESCE(sales_metrics.assigned_orders, 0) > 0 THEN (sales_metrics.delivered_orders / sales_metrics.assigned_orders) * 100 ELSE 0 END as conversion_rate');
        }

        public function render()
        {
            [$start, $end] = $this->dateRange();

            $representatives = User::query()->permission('sales_rep.access');
            $totalReps = (clone $representatives)->count();
            $activeReps = (clone $representatives)->where('is_active', true)->count();

            $orderMetrics = $this->orderMetricsQuery($start, $end);
            $totalAssignedOrders = (clone $orderMetrics)->get()->sum('assigned_orders');
            $totalDeliveredOrders = (clone $orderMetrics)->get()->sum('delivered_orders');
            $totalDeliveredRevenue = (float) (clone $orderMetrics)->get()->sum('delivered_revenue');
            $overallConversionRate = $totalAssignedOrders > 0
                ? ($totalDeliveredOrders / $totalAssignedOrders) * 100
                : 0;

            $performanceQuery = $this->representativesQuery($start, $end);

            $leaderboard = (clone $performanceQuery)
                ->where('users.is_active', true)
                ->orderByDesc('delivered_revenue')
                ->orderByDesc('delivered_orders')
                ->orderBy('users.name')
                ->limit(5)
                ->get();

            $rows = (clone $performanceQuery)
                ->with('roles')
                ->when($this->search !== '', function ($query) {
                    $query->where(function ($searchQuery) {
                        $searchQuery
                            ->where('users.name', 'like', '%' . $this->search . '%')
                            ->orWhere('users.email', 'like', '%' . $this->search . '%');
                    });
                })
                ->when($this->status === 'active', fn ($query) => $query->where('users.is_active', true))
                ->when($this->status === 'inactive', fn ($query) => $query->where('users.is_active', false))
                ->orderByDesc('delivered_revenue')
                ->orderByDesc('delivered_orders')
                ->orderBy('users.name')
                ->paginate($this->perPage);

            return $this->view([
                'totalReps' => $totalReps,
                'activeReps' => $activeReps,
                'totalAssignedOrders' => $totalAssignedOrders,
                'totalDeliveredOrders' => $totalDeliveredOrders,
                'totalDeliveredRevenue' => $totalDeliveredRevenue,
                'overallConversionRate' => $overallConversionRate,
                'start' => $start,
                'end' => $end,
                'leaderboard' => $leaderboard,
                'rows' => $rows,
            ]);
        }
    };
?>

<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <div class="flex items-center gap-2 text-sm text-muted">
                <a href="{{ route('dashboard') }}" class="hover:text-primary">Dashboard</a>
                <span>/</span>
                <span class="font-medium text-accent">Sales Representatives</span>
            </div>
            <h1 class="mt-2 text-2xl font-extrabold tracking-tight text-accent sm:text-3xl">Sales Representatives</h1>
            <p class="mt-1 text-sm text-muted">Monitor your sales team, order conversion and delivered revenue.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <select wire:model.live="period" class="rounded-xl border border-border bg-white px-3 py-2.5 text-sm font-medium text-accent focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary-light">
                <option value="today">Today</option>
                <option value="yesterday">Yesterday</option>
                <option value="last_7_days">Last 7 days</option>
                <option value="last_30_days">Last 30 days</option>
                <option value="this_month">This month</option>
                <option value="last_month">Last month</option>
                <option value="this_year">This year</option>
                <option value="custom">Custom range</option>
            </select>
            @if ($period === 'custom')
                <input type="date" wire:model.live="startDate" aria-label="Start date" class="rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary-light">
                <input type="date" wire:model.live="endDate" aria-label="End date" min="{{ $startDate }}" class="rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary-light">
            @endif
        </div>
    </div>

    <div class="rounded-xl border border-secondary/20 bg-secondary-light px-4 py-3 text-sm text-secondary">
        Performance metrics use orders assigned during {{ $start->format('d M Y') }} – {{ $end->format('d M Y') }}. Delivered results are attributed to the order's current sales representative.
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">Total sales reps</p>
            <p class="mt-2 text-3xl font-extrabold text-accent">{{ number_format($totalReps) }}</p>
            <p class="mt-1 text-xs text-muted">Users marked as sales representatives</p>
        </div>
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">Active sales reps</p>
            <p class="mt-2 text-3xl font-extrabold text-secondary">{{ number_format($activeReps) }}</p>
            <p class="mt-1 text-xs text-muted">Currently active user accounts</p>
        </div>
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">Assigned orders</p>
            <p class="mt-2 text-3xl font-extrabold text-accent">{{ number_format($totalAssignedOrders) }}</p>
            <p class="mt-1 text-xs text-muted">Orders assigned in selected period</p>
        </div>
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">Delivered orders</p>
            <p class="mt-2 text-3xl font-extrabold text-secondary">{{ number_format($totalDeliveredOrders) }}</p>
            <p class="mt-1 text-xs text-muted">Assigned orders currently delivered</p>
        </div>
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">Team conversion rate</p>
            <p class="mt-2 text-3xl font-extrabold text-accent">{{ number_format($overallConversionRate, 1) }}%</p>
            <p class="mt-1 text-xs text-muted">Delivered orders ÷ assigned orders</p>
        </div>
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">Delivered revenue</p>
            <p class="mt-2 text-3xl font-extrabold text-accent">₦{{ number_format($totalDeliveredRevenue, 2) }}</p>
            <p class="mt-1 text-xs text-muted">Revenue from delivered assigned orders</p>
        </div>
    </div>

    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">
        <div class="flex flex-col gap-2 border-b border-border px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="font-bold text-accent">Performance leaderboard</h2>
                <p class="mt-1 text-xs text-muted">Top five active representatives ranked by delivered revenue.</p>
            </div>
            <span class="rounded-full bg-primary-light px-3 py-1 text-xs font-bold text-primary">Top 5</span>
        </div>

        @if ($leaderboard->isEmpty())
            <div class="px-6 py-10 text-center">
                <p class="font-semibold text-accent">No sales performance to rank yet</p>
                <p class="mt-1 text-sm text-muted">Assign orders to sales representatives to start building the leaderboard.</p>
            </div>
        @else
            <div class="divide-y divide-border">
                @foreach ($leaderboard as $index => $rep)
                    <div class="flex items-center gap-3 px-5 py-4">
                        <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl {{ $index === 0 ? 'bg-primary-light text-primary' : 'bg-surface text-muted' }} text-sm font-extrabold">
                            {{ $index + 1 }}
                        </div>
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('sales-reps.show', $rep->id) }}" class="truncate text-sm font-bold text-primary hover:underline">{{ $rep->name }}</a>
                            <p class="mt-0.5 text-xs text-muted">{{ number_format((int) $rep->delivered_orders) }} delivered · {{ number_format((float) $rep->conversion_rate, 1) }}% conversion</p>
                        </div>
                        <div class="text-right">
                            <p class="text-sm font-extrabold text-accent">₦{{ number_format((float) $rep->delivered_revenue, 2) }}</p>
                            <p class="mt-0.5 text-xs text-muted">Delivered revenue</p>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">
        <div class="flex flex-col gap-4 border-b border-border px-5 py-5 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <h2 class="font-bold text-accent">All sales representatives</h2>
                <p class="mt-1 text-sm text-muted">Team membership is controlled by the sales_rep.access permission.</p>
            </div>
            <div class="flex flex-col gap-2 sm:flex-row">
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search name or email..." class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent placeholder:text-muted-light focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary-light sm:w-64">
                <select wire:model.live="status" class="rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary-light">
                    <option value="">All account statuses</option>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </select>
            </div>
        </div>

        @if ($rows->isEmpty())
            <div class="px-6 py-12 text-center">
                <p class="font-semibold text-accent">No sales representatives found</p>
                <p class="mt-1 text-sm text-muted">Assign the sales_rep.access permission to a user's role to include them here.</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-border">
                    <thead class="bg-surface">
                        <tr>
                            <th class="px-5 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">Representative</th>
                            <th class="px-5 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">Status</th>
                            <th class="px-5 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">Assigned</th>
                            <th class="px-5 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">Delivered</th>
                            <th class="px-5 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">Conversion</th>
                            <th class="px-5 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">Revenue</th>
                            <th class="px-5 py-3 text-center text-xs font-bold uppercase tracking-wide text-muted">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @foreach ($rows as $rep)
                            <tr class="transition hover:bg-surface/60">
                                <td class="px-5 py-4">
                                    <a href="{{ route('sales-reps.show', $rep->id) }}" class="text-sm font-bold text-primary hover:underline">{{ $rep->name }}</a>
                                    <p class="mt-0.5 text-xs text-muted">{{ $rep->email }}</p>
                                </td>
                                <td class="px-5 py-4">
                                    @if ($rep->is_active)
                                        <span class="inline-flex rounded-full bg-green-50 px-2.5 py-1 text-xs font-bold text-green-700">Active</span>
                                    @else
                                        <span class="inline-flex rounded-full bg-gray-100 px-2.5 py-1 text-xs font-bold text-gray-600">Inactive</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-5 py-4 text-right text-sm font-semibold text-accent">{{ number_format((int) $rep->assigned_orders) }}</td>
                                <td class="whitespace-nowrap px-5 py-4 text-right text-sm font-semibold text-accent">{{ number_format((int) $rep->delivered_orders) }}</td>
                                <td class="whitespace-nowrap px-5 py-4 text-right text-sm font-semibold text-accent">{{ number_format((float) $rep->conversion_rate, 1) }}%</td>
                                <td class="whitespace-nowrap px-5 py-4 text-right text-sm font-extrabold text-accent">₦{{ number_format((float) $rep->delivered_revenue, 2) }}</td>
                                <td class="whitespace-nowrap px-5 py-4">
                                    <div class="flex items-center justify-center gap-1.5">
                                        <a href="{{ route('sales-reps.show', $rep->id) }}" title="View {{ $rep->name }} performance" aria-label="View {{ $rep->name }} performance" class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-primary transition hover:bg-primary-light focus:outline-none focus:ring-2 focus:ring-primary/30">
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" class="h-5 w-5" aria-hidden="true">
                                                <path d="M2.5 12s3.5-7 9.5-7 9.5 7 9.5 7-3.5 7-9.5 7-9.5-7-9.5-7Z" />
                                                <circle cx="12" cy="12" r="3" />
                                            </svg>
                                        </a>
                                        @can('users.update')
                                            <a href="{{ route('users.edit', $rep->id) }}" wire:navigate title="Edit {{ $rep->name }}" aria-label="Edit {{ $rep->name }}" class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-primary transition hover:bg-primary-light focus:outline-none focus:ring-2 focus:ring-primary/30">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" class="h-5 w-5" aria-hidden="true">
                                                    <path d="M12 20h9" />
                                                    <path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L8 18l-4 1 1-4Z" />
                                                </svg>
                                            </a>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="flex flex-col gap-3 border-t border-border px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm text-muted">Showing {{ $rows->firstItem() }}–{{ $rows->lastItem() }} of {{ $rows->total() }} representatives</p>
                {{ $rows->links() }}
            </div>
        @endif
    </div>
</div>
