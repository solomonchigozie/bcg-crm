<?php

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Offer;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
class extends Component
{
    public string $datePreset = 'all_time';
    public string $dateFrom = '';
    public string $dateTo = '';
    public string $state = '';
    public string $city = '';
    public string $customerType = '';
    public string $orderActivity = '';
    public string $orderStatus = '';
    public string $lastOrderFrom = '';
    public string $lastOrderTo = '';
    public string $orderCount = '';
    public string $minimumSpend = '';
    public string $maximumSpend = '';
    public string $productId = '';
    public string $offerId = '';
    public string $phoneFilter = 'has_phone';

    private function isValidDate(?string $date): bool
    {
        if (!$date || !preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $date)) {
            return false;
        }

        [$year, $month, $day] = array_map('intval', explode('-', $date));

        return checkdate($month, $day, $year);
    }

    private function createdDateRange(): ?array
    {
        $today = Carbon::today();

        return match ($this->datePreset) {
            'today' => [$today->copy()->startOfDay(), $today->copy()->endOfDay()],
            'yesterday' => [Carbon::yesterday()->startOfDay(), Carbon::yesterday()->endOfDay()],
            'last_7_days' => [$today->copy()->subDays(6)->startOfDay(), $today->copy()->endOfDay()],
            'last_30_days' => [$today->copy()->subDays(29)->startOfDay(), $today->copy()->endOfDay()],
            'this_month' => [$today->copy()->startOfMonth(), $today->copy()->endOfDay()],
            'last_month' => [$today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()],
            'this_year' => [$today->copy()->startOfYear(), $today->copy()->endOfDay()],
            'custom' => $this->isValidDate($this->dateFrom) && $this->isValidDate($this->dateTo)
                ? [Carbon::parse($this->dateFrom)->startOfDay(), Carbon::parse($this->dateTo)->endOfDay()]
                : null,
            default => null,
        };
    }

    private function filteredCustomersQuery(): Builder
    {
        $createdRange = $this->createdDateRange();

        return Customer::query()
            ->withCount('orders')
            ->withSum([
                'orders as delivered_spend' => fn (Builder $orders) =>
                    $orders->where('status', OrderStatus::DELIVERED->value),
            ], 'total_amount')
            ->when($createdRange, fn (Builder $query) =>
                $query->whereBetween('customers.created_at', $createdRange))
            ->when($this->datePreset === 'custom' && (!$this->isValidDate($this->dateFrom) || !$this->isValidDate($this->dateTo)), fn (Builder $query) =>
                $query->whereRaw('1 = 0'))
            ->when($this->datePreset === 'custom' && $this->dateFrom && $this->dateTo && $this->dateFrom > $this->dateTo, fn (Builder $query) =>
                $query->whereRaw('1 = 0'))
            ->when($this->state !== '', fn (Builder $query) =>
                $query->where('customers.state', $this->state))
            ->when($this->city !== '', fn (Builder $query) =>
                $query->where('customers.city', $this->city))
            ->when($this->phoneFilter === 'has_phone', fn (Builder $query) =>
                $query->whereNotNull('customers.phone')->where('customers.phone', '!=', ''))
            ->when($this->phoneFilter === 'missing_phone', fn (Builder $query) =>
                $query->where(fn (Builder $phone) =>
                    $phone->whereNull('customers.phone')->orWhere('customers.phone', '')))
            ->when($this->orderActivity === 'has_orders', fn (Builder $query) =>
                $query->has('orders'))
            ->when($this->orderActivity === 'no_orders', fn (Builder $query) =>
                $query->doesntHave('orders'))
            ->when($this->customerType === 'new', fn (Builder $query) =>
                $query->has('orders', '=', 1))
            ->when($this->customerType === 'returning', fn (Builder $query) =>
                $query->has('orders', '>=', 2))
            ->when($this->orderStatus !== '', fn (Builder $query) =>
                $query->whereHas('orders', fn (Builder $orders) =>
                    $orders->where('status', $this->orderStatus)))
            ->when($this->orderCount === '1', fn (Builder $query) =>
                $query->has('orders', '=', 1))
            ->when($this->orderCount === '2_5', fn (Builder $query) =>
                $query->has('orders', '>=', 2)->has('orders', '<=', 5))
            ->when($this->orderCount === '6_plus', fn (Builder $query) =>
                $query->has('orders', '>=', 6))
            ->when($this->lastOrderFrom !== '', fn (Builder $query) =>
                $query->whereDate('customers.last_order_at', '>=', $this->lastOrderFrom))
            ->when($this->lastOrderTo !== '', fn (Builder $query) =>
                $query->whereDate('customers.last_order_at', '<=', $this->lastOrderTo))
            ->when($this->minimumSpend !== '', fn (Builder $query) =>
                $query->whereRaw(
                    '(SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE orders.customer_id = customers.id AND orders.status = ?) >= ?',
                    [OrderStatus::DELIVERED->value, (float) $this->minimumSpend]
                ))
            ->when($this->maximumSpend !== '', fn (Builder $query) =>
                $query->whereRaw(
                    '(SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE orders.customer_id = customers.id AND orders.status = ?) <= ?',
                    [OrderStatus::DELIVERED->value, (float) $this->maximumSpend]
                ))
            ->when($this->productId !== '', fn (Builder $query) =>
                $query->whereHas('orders.items', fn (Builder $items) =>
                    $items->where('product_id', $this->productId)))
            ->when($this->offerId !== '', fn (Builder $query) =>
                $query->whereHas('orders', fn (Builder $orders) =>
                    $orders->where('offer_id', $this->offerId)));
    }

    public function updatedState(): void
    {
        $this->city = '';
    }

    public function resetFilters(): void
    {
        $this->reset([
            'datePreset', 'dateFrom', 'dateTo', 'state', 'city', 'customerType',
            'orderActivity', 'orderStatus', 'lastOrderFrom', 'lastOrderTo',
            'orderCount', 'minimumSpend', 'maximumSpend', 'productId', 'offerId',
            'phoneFilter',
        ]);

        $this->datePreset = 'all_time';
        $this->phoneFilter = 'has_phone';
    }

    public function exportContacts()
    {
        $this->validate([
            'dateFrom' => 'nullable|date',
            'dateTo' => 'nullable|date',
            'lastOrderFrom' => 'nullable|date',
            'lastOrderTo' => 'nullable|date',
            'minimumSpend' => 'nullable|numeric|min:0',
            'maximumSpend' => 'nullable|numeric|min:0',
        ]);

        if (
            ($this->datePreset === 'custom' && (!$this->isValidDate($this->dateFrom) || !$this->isValidDate($this->dateTo) || $this->dateFrom > $this->dateTo)) ||
            ($this->lastOrderFrom && $this->lastOrderTo && $this->lastOrderFrom > $this->lastOrderTo) ||
            ($this->minimumSpend !== '' && $this->maximumSpend !== '' && (float) $this->maximumSpend < (float) $this->minimumSpend)
        ) {
            $this->addError('dateFrom', 'Please provide valid date ranges before exporting.');
            return;
        }

        $customers = $this->filteredCustomersQuery()
            ->select(['customers.id', 'customers.name', 'customers.phone', 'customers.email'])
            ->orderBy('customers.name')
            ->get();

        $rows = [];
        $seenPhones = [];

        foreach ($customers as $customer) {
            $normalized = preg_replace('/\\D+/', '', $customer->normalizePhone((string) $customer->phone));

            if (!$normalized || strlen($normalized) < 8 || strlen($normalized) > 15) {
                continue;
            }

            if (isset($seenPhones[$normalized])) {
                continue;
            }

            $seenPhones[$normalized] = true;
            $nameParts = preg_split('/\s+/', trim((string) $customer->name), 2);
            $rows[] = [
                $nameParts[0] ?? '',
                $nameParts[1] ?? '',
                'Mobile',
                '+' . $normalized,
                $customer->email ? 'Home' : '',
                $customer->email ?? '',
                'BCG CRM Customers',
                'Customer ID: ' . $customer->id,
            ];
        }

        if (count($rows) === 0) {
            $this->addError('export', 'No valid, unique phone numbers match the selected filters.');
            return;
        }

        $filename = 'bcg-crm-contacts-' . now()->format('Y-m-d-His') . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $output = fopen('php://output', 'w');
            fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($output, [
                'First Name',
                'Last Name',
                'Phone 1 - Label',
                'Phone 1 - Value',
                'E-mail 1 - Label',
                'E-mail 1 - Value',
                'Labels',
                'Notes',
            ]);

            foreach ($rows as $row) {
                fputcsv($output, $row);
            }

            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function render()
    {
        $query = $this->filteredCustomersQuery();

        $matchingCount = (clone $query)->count();
        $preview = (clone $query)
            ->select(['customers.id', 'customers.name', 'customers.phone', 'customers.email', 'customers.city', 'customers.state'])
            ->orderByDesc('customers.created_at')
            ->limit(8)
            ->get();

        $states = Customer::query()
            ->whereNotNull('state')
            ->where('state', '!=', '')
            ->distinct()
            ->orderBy('state')
            ->pluck('state');

        $cities = Customer::query()
            ->when($this->state !== '', fn (Builder $query) => $query->where('state', $this->state))
            ->whereNotNull('city')
            ->where('city', '!=', '')
            ->distinct()
            ->orderBy('city')
            ->pluck('city');

        return $this->view([
            'matchingCount' => $matchingCount,
            'preview' => $preview,
            'states' => $states,
            'cities' => $cities,
            'products' => Product::query()->orderBy('name')->get(['id', 'name']),
            'offers' => Offer::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
?>

<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-accent">Export Customer Contacts</h1>
            <p class="mt-1 text-sm text-muted">Filter your customers and download a Google Contacts-compatible CSV file.</p>
        </div>

        <a href="{{ route('customers.index') }}" wire:navigate class="inline-flex h-10 items-center justify-center rounded-xl border border-border bg-white px-4 text-sm font-semibold text-muted transition hover:bg-surface hover:text-accent">
            Back to Customers
        </a>
    </div>

    <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
        <div class="mb-4 flex items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-semibold text-accent">Customer filters</h2>
                <p class="mt-1 text-xs text-muted">Combine filters to narrow down the contacts you want.</p>
            </div>
            <button type="button" wire:click="resetFilters" class="text-sm font-semibold text-secondary hover:underline">Reset filters</button>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            <div>
                <label class="mb-1.5 block text-xs font-semibold text-muted">Customer created</label>
                <select wire:model.live="datePreset" class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-secondary focus:outline-none focus:ring-2 focus:ring-secondary/10">
                    <option value="all_time">All time</option>
                    <option value="today">Today</option>
                    <option value="yesterday">Yesterday</option>
                    <option value="last_7_days">Last 7 days</option>
                    <option value="last_30_days">Last 30 days</option>
                    <option value="this_month">This month</option>
                    <option value="last_month">Last month</option>
                    <option value="this_year">This year</option>
                    <option value="custom">Custom range</option>
                </select>
            </div>

            @if($datePreset === 'custom')
                <div>
                    <label class="mb-1.5 block text-xs font-semibold text-muted">Created from</label>
                    <input type="date" wire:model.live="dateFrom" class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-secondary focus:outline-none">
                </div>
                <div>
                    <label class="mb-1.5 block text-xs font-semibold text-muted">Created to</label>
                    <input type="date" wire:model.live="dateTo" class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-secondary focus:outline-none">
                </div>
            @endif

            <div>
                <label class="mb-1.5 block text-xs font-semibold text-muted">State</label>
                <select wire:model.live="state" class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-secondary focus:outline-none">
                    <option value="">All states</option>
                    @foreach($states as $stateOption)<option value="{{ $stateOption }}">{{ $stateOption }}</option>@endforeach
                </select>
            </div>

            <div>
                <label class="mb-1.5 block text-xs font-semibold text-muted">City</label>
                <select wire:model.live="city" class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-secondary focus:outline-none">
                    <option value="">All cities</option>
                    @foreach($cities as $cityOption)<option value="{{ $cityOption }}">{{ $cityOption }}</option>@endforeach
                </select>
            </div>

            <div>
                <label class="mb-1.5 block text-xs font-semibold text-muted">Customer type</label>
                <select wire:model.live="customerType" class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-secondary focus:outline-none">
                    <option value="">All customers</option>
                    <option value="new">New (1 order)</option>
                    <option value="returning">Returning (2+ orders)</option>
                </select>
            </div>

            <div>
                <label class="mb-1.5 block text-xs font-semibold text-muted">Order activity</label>
                <select wire:model.live="orderActivity" class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-secondary focus:outline-none">
                    <option value="">All activity</option>
                    <option value="has_orders">Has orders</option>
                    <option value="no_orders">No orders</option>
                </select>
            </div>

            <div>
                <label class="mb-1.5 block text-xs font-semibold text-muted">Order status</label>
                <select wire:model.live="orderStatus" class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-secondary focus:outline-none">
                    <option value="">Any order status</option>
                    @foreach(OrderStatus::cases() as $statusOption)
                        <option value="{{ $statusOption->value }}">{{ $statusOption->label() }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="mb-1.5 block text-xs font-semibold text-muted">Number of orders</label>
                <select wire:model.live="orderCount" class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-secondary focus:outline-none">
                    <option value="">Any number</option>
                    <option value="1">1 order</option>
                    <option value="2_5">2–5 orders</option>
                    <option value="6_plus">6+ orders</option>
                </select>
            </div>

            <div>
                <label class="mb-1.5 block text-xs font-semibold text-muted">Last order from</label>
                <input type="date" wire:model.live="lastOrderFrom" class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-secondary focus:outline-none">
            </div>

            <div>
                <label class="mb-1.5 block text-xs font-semibold text-muted">Last order to</label>
                <input type="date" wire:model.live="lastOrderTo" class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-secondary focus:outline-none">
            </div>

            <div>
                <label class="mb-1.5 block text-xs font-semibold text-muted">Minimum amount spent (₦)</label>
                <input type="number" min="0" step="0.01" wire:model.live.debounce.400ms="minimumSpend" placeholder="0.00" class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-secondary focus:outline-none">
            </div>

            <div>
                <label class="mb-1.5 block text-xs font-semibold text-muted">Maximum amount spent (₦)</label>
                <input type="number" min="0" step="0.01" wire:model.live.debounce.400ms="maximumSpend" placeholder="No limit" class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-secondary focus:outline-none">
            </div>

            <div>
                <label class="mb-1.5 block text-xs font-semibold text-muted">Product purchased</label>
                <select wire:model.live="productId" class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-secondary focus:outline-none">
                    <option value="">All products</option>
                    @foreach($products as $product)<option value="{{ $product->id }}">{{ $product->name }}</option>@endforeach
                </select>
            </div>

            <div>
                <label class="mb-1.5 block text-xs font-semibold text-muted">Offer purchased</label>
                <select wire:model.live="offerId" class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-secondary focus:outline-none">
                    <option value="">All offers</option>
                    @foreach($offers as $offer)<option value="{{ $offer->id }}">{{ $offer->name }}</option>@endforeach
                </select>
            </div>

            <div>
                <label class="mb-1.5 block text-xs font-semibold text-muted">Phone number</label>
                <select wire:model.live="phoneFilter" class="w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-secondary focus:outline-none">
                    <option value="has_phone">Has phone number</option>
                    <option value="missing_phone">Missing phone number</option>
                    <option value="all">All customers</option>
                </select>
            </div>
        </div>

        @error('dateFrom')<p class="mt-3 text-sm text-danger">{{ $message }}</p>@enderror
        @error('minimumSpend')<p class="mt-2 text-sm text-danger">{{ $message }}</p>@enderror
        @error('maximumSpend')<p class="mt-2 text-sm text-danger">{{ $message }}</p>@enderror
    </div>

    <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-sm font-medium text-muted">Customers matching these filters</p>
                <p class="mt-1 text-3xl font-bold tracking-tight text-accent">{{ number_format($matchingCount) }}</p>
                <p class="mt-1 text-xs text-muted">Contacts without valid Nigerian phone numbers and duplicate phone numbers are skipped during export.</p>
            </div>

            <button type="button" wire:click="exportContacts" wire:loading.attr="disabled" wire:target="exportContacts" class="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-primary px-5 text-sm font-bold text-white shadow-sm transition hover:bg-primary/90 disabled:cursor-not-allowed disabled:opacity-60">
                <svg wire:loading.remove wire:target="exportContacts" class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v12m0 0 4-4m-4 4-4-4M5 17v3h14v-3"/></svg>
                <svg wire:loading wire:target="exportContacts" class="h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" class="opacity-25"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" class="opacity-75"/></svg>
                Export CSV
            </button>
        </div>
        @error('export')<p class="mt-3 text-sm text-danger">{{ $message }}</p>@enderror
    </div>

    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">
        <div class="border-b border-border px-5 py-4">
            <h2 class="text-sm font-semibold text-accent">Matching customer preview</h2>
            <p class="mt-1 text-xs text-muted">Showing up to 8 matching customers. The export includes every customer matching your filters.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border">
                <thead class="bg-surface">
                    <tr>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-muted">Customer</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-muted">Phone</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-muted">Location</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse($preview as $customer)
                        <tr>
                            <td class="px-5 py-3 text-sm font-medium text-accent">{{ $customer->name }}</td>
                            <td class="px-5 py-3 text-sm text-muted">{{ $customer->phone ?: '—' }}</td>
                            <td class="px-5 py-3 text-sm text-muted">{{ collect([$customer->city, $customer->state])->filter()->join(', ') ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="px-5 py-10 text-center text-sm text-muted">No customers match the selected filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
