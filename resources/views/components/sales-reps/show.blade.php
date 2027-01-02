<?php

use App\Models\Order;
use App\Models\User;
use Carbon\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

new
    #[Layout('components.layouts.app')]
    class extends Component
    {
        use WithPagination;

        public int $salesRepId;
        public string $period = 'this_month';
        public string $startDate = '';
        public string $endDate = '';
        public string $status = '';
        public string $search = '';
        public int $perPage = 15;

        public function mount(User $salesRep): void
        {
            abort_unless($salesRep->can('sales_rep.access'), 404);

            $this->salesRepId = $salesRep->id;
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

        public function updatedStatus(): void
        {
            $this->resetPage();
        }

        public function updatedSearch(): void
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

        private function assignedOrdersQuery($start, $end)
        {
            return Order::query()
                ->where('assigned_user_id', $this->salesRepId)
                ->whereBetween('sales_assigned_at', [$start, $end]);
        }

        public function render()
        {
            $salesRep = User::query()->findOrFail($this->salesRepId);
            abort_unless($salesRep->can('sales_rep.access'), 404);

            [$start, $end] = $this->dateRange();

            $baseOrders = $this->assignedOrdersQuery($start, $end);
            $assignedOrders = (clone $baseOrders)->count();
            $deliveredOrders = (clone $baseOrders)->where('status', 'delivered')->count();
            $deliveredRevenue = (float) (clone $baseOrders)
                ->where('status', 'delivered')
                ->sum('total_amount');
            $conversionRate = $assignedOrders > 0
                ? ($deliveredOrders / $assignedOrders) * 100
                : 0;

            $statusBreakdown = (clone $baseOrders)
                ->selectRaw('status, COUNT(*) as total')
                ->groupBy('status')
                ->orderByDesc('total')
                ->get();

            $orders = (clone $baseOrders)
                ->with('customer')
                ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
                ->when(trim($this->search) !== '', function ($query) {
                    $search = trim($this->search);

                    $query->where(function ($subQuery) use ($search) {
                        $subQuery
                            ->where('order_number', 'like', '%' . $search . '%')
                            ->orWhere('offer_name', 'like', '%' . $search . '%')
                            ->orWhereHas('customer', function ($customerQuery) use ($search) {
                                $customerQuery
                                    ->where('name', 'like', '%' . $search . '%')
                                    ->orWhere('phone', 'like', '%' . $search . '%');
                            });
                    });
                })
                ->latest('sales_assigned_at')
                ->paginate($this->perPage);

            return $this->view([
                'salesRep' => $salesRep,
                'start' => $start,
                'end' => $end,
                'assignedOrders' => $assignedOrders,
                'deliveredOrders' => $deliveredOrders,
                'deliveredRevenue' => $deliveredRevenue,
                'conversionRate' => $conversionRate,
                'statusBreakdown' => $statusBreakdown,
                'orders' => $orders,
            ]);
        }
    };
?>

<div class="space-y-6">
    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <div class="flex items-center gap-2 text-sm text-muted">
                <a href="{{ route('dashboard') }}" class="hover:text-primary">Dashboard</a>
                <span>/</span>
                <a href="{{ route('sales-reps.index') }}" class="hover:text-primary">Sales Representatives</a>
                <span>/</span>
                <span class="font-medium text-accent">{{ $salesRep->name }}</span>
            </div>

            <div class="mt-3 flex items-center gap-3">
                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-primary-light text-lg font-extrabold text-primary">
                    {{ \Illuminate\Support\Str::initials($salesRep->name) }}
                </div>
                <div class="min-w-0">
                    <h1 class="truncate text-2xl font-extrabold tracking-tight text-accent sm:text-3xl">{{ $salesRep->name }}</h1>
                    <p class="mt-0.5 text-sm text-muted">{{ $salesRep->email }}</p>
                </div>
                @if ($salesRep->is_active)
                    <span class="ml-1 inline-flex rounded-full bg-green-50 px-2.5 py-1 text-xs font-bold text-green-700">Active</span>
                @else
                    <span class="ml-1 inline-flex rounded-full bg-gray-100 px-2.5 py-1 text-xs font-bold text-gray-600">Inactive</span>
                @endif
            </div>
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
        Metrics cover orders assigned between {{ $start->format('d M Y') }} and {{ $end->format('d M Y') }}. Results follow each order's current sales representative; previous assignments are not included in this report.
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">Assigned orders</p>
            <p class="mt-2 text-3xl font-extrabold text-accent">{{ number_format($assignedOrders) }}</p>
            <p class="mt-1 text-xs text-muted">Orders assigned in this period</p>
        </div>
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">Delivered orders</p>
            <p class="mt-2 text-3xl font-extrabold text-secondary">{{ number_format($deliveredOrders) }}</p>
            <p class="mt-1 text-xs text-muted">Currently marked as delivered</p>
        </div>
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">Conversion rate</p>
            <p class="mt-2 text-3xl font-extrabold text-accent">{{ number_format($conversionRate, 1) }}%</p>
            <p class="mt-1 text-xs text-muted">Delivered ÷ assigned orders</p>
        </div>
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-muted">Delivered revenue</p>
            <p class="mt-2 text-3xl font-extrabold text-accent">₦{{ number_format($deliveredRevenue, 2) }}</p>
            <p class="mt-1 text-xs text-muted">Value of delivered assigned orders</p>
        </div>
    </div>

    <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
        <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="font-bold text-accent">Order status breakdown</h2>
                <p class="mt-1 text-xs text-muted">Current status of orders assigned during the selected period.</p>
            </div>
            <span class="text-sm font-semibold text-muted">{{ number_format($assignedOrders) }} total orders</span>
        </div>

        @if ($statusBreakdown->isEmpty())
            <p class="py-8 text-center text-sm text-muted">No assigned orders in this period.</p>
        @else
            <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($statusBreakdown as $item)
                    <div class="rounded-xl border border-border bg-surface px-4 py-3">
                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">{{ \Illuminate\Support\Str::headline($item->status) }}</p>
                        <p class="mt-1 text-2xl font-extrabold text-accent">{{ number_format((int) $item->total) }}</p>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">
        <div class="flex flex-col gap-4 border-b border-border px-5 py-5 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <h2 class="font-bold text-accent">Assigned orders</h2>
                <p class="mt-1 text-sm text-muted">Orders currently attributed to {{ $salesRep->name }} in the selected period.</p>
            </div>
            <div class="flex flex-col gap-2 sm:flex-row">
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search order or customer..." class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent placeholder:text-muted-light focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary-light sm:w-64">
                <select wire:model.live="status" class="rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary-light">
                    <option value="">All statuses</option>
                    @foreach ($statusBreakdown as $item)
                        <option value="{{ $item->status }}">{{ \Illuminate\Support\Str::headline($item->status) }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        @if ($orders->isEmpty())
            <div class="px-6 py-12 text-center">
                <p class="font-semibold text-accent">No matching orders</p>
                <p class="mt-1 text-sm text-muted">Try another date range or clear the search and status filters.</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-border">
                    <thead class="bg-surface">
                        <tr>
                            <th class="px-5 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">Order</th>
                            <th class="px-5 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">Customer</th>
                            <th class="px-5 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">Assigned</th>
                            <th class="px-5 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">Status</th>
                            <th class="px-5 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">Order value</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @foreach ($orders as $order)
                            <tr class="transition hover:bg-surface/60">
                                <td class="whitespace-nowrap px-5 py-4">
                                    @can('orders.view')
                                        <a href="{{ route('orders.show', $order) }}" class="text-sm font-bold text-primary hover:underline">{{ $order->order_number }}</a>
                                    @else
                                        <span class="text-sm font-bold text-accent">{{ $order->order_number }}</span>
                                    @endcan
                                    <p class="mt-0.5 text-xs text-muted">{{ $order->offer_name ?: '—' }}</p>
                                </td>
                                <td class="px-5 py-4">
                                    <p class="text-sm font-semibold text-accent">{{ $order->customer?->name ?: 'Unknown customer' }}</p>
                                    <p class="mt-0.5 text-xs text-muted">{{ $order->customer?->phone ?: '—' }}</p>
                                </td>
                                <td class="whitespace-nowrap px-5 py-4 text-sm text-muted">{{ $order->sales_assigned_at?->format('d M Y, h:i A') ?: '—' }}</td>
                                <td class="whitespace-nowrap px-5 py-4">
                                    <span class="inline-flex rounded-full bg-surface px-2.5 py-1 text-xs font-bold text-accent">{{ \Illuminate\Support\Str::headline($order->status) }}</span>
                                </td>
                                <td class="whitespace-nowrap px-5 py-4 text-right text-sm font-bold text-accent">₦{{ number_format((float) $order->total_amount, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="flex flex-col gap-3 border-t border-border px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm text-muted">Showing {{ $orders->firstItem() }}–{{ $orders->lastItem() }} of {{ $orders->total() }} orders</p>
                {{ $orders->links() }}
            </div>
        @endif
    </div>
</div>
