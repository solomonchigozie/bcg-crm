
<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

new
#[Layout('components.layouts.app')]
class extends Component
{
    use WithPagination;

    public string $dateFrom = '';
    public string $dateTo = '';

    public string $productId = '';
    public string $status = '';

    public int $perPage = 15;

    public function mount(): void
    {
        $this->dateFrom = now()->startOfMonth()->format('Y-m-d');
        $this->dateTo = now()->format('Y-m-d');
    }

    public function updatedDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatedDateTo(): void
    {
        $this->resetPage();
    }

    public function updatedProductId(): void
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

    private function dateRange(): array
    {
        return [
            Carbon::parse($this->dateFrom)->startOfDay(),
            Carbon::parse($this->dateTo)->endOfDay(),
        ];
    }

    private function deliveredStatuses(): array
    {
        return [
            OrderStatus::DELIVERED->value,
        ];
    }

    private function productItemsQuery(): Builder
    {
        [$from, $to] = $this->dateRange();

        return OrderItem::query()
            ->whereHas('order', function (Builder $query) use ($from, $to) {
                $query->whereBetween('created_at', [$from, $to]);

                if ($this->status !== '') {
                    $query->where('status', $this->status);
                }
            })
            ->when(
                $this->productId !== '',
                function (Builder $query) {
                    $query->where('product_id', $this->productId);
                }
            );
    }

    public function render()
    {
        [$from, $to] = $this->dateRange();

        /*
        |--------------------------------------------------------------------------
        | Products
        |--------------------------------------------------------------------------
        */

        $products = Product::query()
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'sku',
                'cost_price',
                'stock_quantity',
                'low_stock_threshold',
                'is_active',
            ]);

        /*
        |--------------------------------------------------------------------------
        | Product Item Query
        |--------------------------------------------------------------------------
        */

        $itemsQuery = $this->productItemsQuery();

        /*
        |--------------------------------------------------------------------------
        | Summary Metrics
        |--------------------------------------------------------------------------
        */

        $totalOrders = (clone $itemsQuery)
            ->distinct('order_id')
            ->count('order_id');

        $paidUnits = (clone $itemsQuery)
            ->where('item_type', 'paid')
            ->sum('quantity');

        $giftUnits = (clone $itemsQuery)
            ->where('item_type', 'gift')
            ->sum('quantity');

        $totalFulfillmentUnits = $paidUnits + $giftUnits;

        $salesRevenue = (clone $itemsQuery)
            ->where('item_type', 'paid')
            ->sum('total_price');

        $averageRevenuePerOrder = $totalOrders > 0
            ? $salesRevenue / $totalOrders
            : 0;

        /*
        |--------------------------------------------------------------------------
        | Delivered Metrics
        |--------------------------------------------------------------------------
        */

        $deliveredItemsQuery = OrderItem::query()
            ->whereHas('order', function (Builder $query) use ($from, $to) {
                $query
                    ->whereBetween('created_at', [$from, $to])
                    ->where(
                        'status',
                        OrderStatus::DELIVERED->value
                    );
            })
            ->when(
                $this->productId !== '',
                function (Builder $query) {
                    $query->where('product_id', $this->productId);
                }
            );

        $deliveredPaidUnits = (clone $deliveredItemsQuery)
            ->where('item_type', 'paid')
            ->sum('quantity');

        $deliveredGiftUnits = (clone $deliveredItemsQuery)
            ->where('item_type', 'gift')
            ->sum('quantity');

        $deliveredRevenue = (clone $deliveredItemsQuery)
            ->where('item_type', 'paid')
            ->sum('total_price');

        /*
        |--------------------------------------------------------------------------
        | Product Performance
        |--------------------------------------------------------------------------
        */

        $productPerformance = Product::query()
            ->when(
                $this->productId !== '',
                function (Builder $query) {
                    $query->where('id', $this->productId);
                }
            )
            ->withCount([
                'orderItems as order_count' => function ($query) use ($from, $to) {
                    $query->whereHas('order', function ($orderQuery) use ($from, $to) {
                        $orderQuery->whereBetween('created_at', [$from, $to]);

                        if ($this->status !== '') {
                            $orderQuery->where('status', $this->status);
                        }
                    });
                },
            ])
            ->withSum([
                'orderItems as paid_units' => function ($query) use ($from, $to) {
                    $query
                        ->where('item_type', 'paid')
                        ->whereHas('order', function ($orderQuery) use ($from, $to) {
                            $orderQuery->whereBetween('created_at', [$from, $to]);

                            if ($this->status !== '') {
                                $orderQuery->where('status', $this->status);
                            }
                        });
                },
            ], 'quantity')
            ->withSum([
                'orderItems as gift_units' => function ($query) use ($from, $to) {
                    $query
                        ->where('item_type', 'gift')
                        ->whereHas('order', function ($orderQuery) use ($from, $to) {
                            $orderQuery->whereBetween('created_at', [$from, $to]);

                            if ($this->status !== '') {
                                $orderQuery->where('status', $this->status);
                            }
                        });
                },
            ], 'quantity')
            ->withSum([
                'orderItems as revenue' => function ($query) use ($from, $to) {
                    $query
                        ->where('item_type', 'paid')
                        ->whereHas('order', function ($orderQuery) use ($from, $to) {
                            $orderQuery->whereBetween('created_at', [$from, $to]);

                            if ($this->status !== '') {
                                $orderQuery->where('status', $this->status);
                            }
                        });
                },
            ], 'total_price')
            ->orderByDesc('paid_units')
            ->get();

        /*
        |--------------------------------------------------------------------------
        | Product Orders
        |--------------------------------------------------------------------------
        */

        $orders = Order::query()
            ->whereBetween('created_at', [$from, $to])
            ->when(
                $this->status !== '',
                function (Builder $query) {
                    $query->where('status', $this->status);
                }
            )
            ->whereHas('items', function (Builder $query) {
                if ($this->productId !== '') {
                    $query->where('product_id', $this->productId);
                }
            })
            ->with([
                'customer:id,name,phone',
                'offer:id,name',
            ])
            ->latest()
            ->paginate($this->perPage);

        return $this->view([
            'products' => $products,
            'totalOrders' => $totalOrders,
            'paidUnits' => $paidUnits,
            'giftUnits' => $giftUnits,
            'totalFulfillmentUnits' => $totalFulfillmentUnits,
            'salesRevenue' => $salesRevenue,
            'averageRevenuePerOrder' => $averageRevenuePerOrder,
            'deliveredPaidUnits' => $deliveredPaidUnits,
            'deliveredGiftUnits' => $deliveredGiftUnits,
            'deliveredRevenue' => $deliveredRevenue,
            'productPerformance' => $productPerformance,
            'orders' => $orders,
        ]);
    }
};
?>

<div class="space-y-8">

    {{-- Header --}}
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">

        <div>
            <p class="text-sm font-medium text-secondary">
                Product sales and fulfillment performance
            </p>

            <h1 class="mt-1 text-2xl font-extrabold tracking-tight text-accent sm:text-3xl">
                Product Report
            </h1>

            <p class="mt-2 text-sm text-muted">
                Track product sales, paid units, free gifts and fulfillment quantities.
            </p>
        </div>

        <a
            href="{{ route('reports.index') }}"
            class="inline-flex items-center justify-center rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-semibold text-accent shadow-sm transition hover:bg-surface"
        >
            ← Back to Reports
        </a>

    </div>


    {{-- Filters --}}
    <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">

            {{-- From --}}
            <div>
                <label class="mb-1.5 block text-sm font-semibold text-accent">
                    From
                </label>

                <input
                    type="date"
                    wire:model.live="dateFrom"
                    class="h-11 w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20"
                >
            </div>


            {{-- To --}}
            <div>
                <label class="mb-1.5 block text-sm font-semibold text-accent">
                    To
                </label>

                <input
                    type="date"
                    wire:model.live="dateTo"
                    class="h-11 w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20"
                >
            </div>


            {{-- Product --}}
            <div>
                <label class="mb-1.5 block text-sm font-semibold text-accent">
                    Product
                </label>

                <select
                    wire:model.live="productId"
                    class="h-11 w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20"
                >
                    <option value="">
                        All products
                    </option>

                    @foreach ($products as $product)
                        <option value="{{ $product->id }}">
                            {{ $product->name }}
                        </option>
                    @endforeach
                </select>
            </div>


            {{-- Status --}}
            <div>
                <label class="mb-1.5 block text-sm font-semibold text-accent">
                    Order Status
                </label>

                <select
                    wire:model.live="status"
                    class="h-11 w-full rounded-xl border border-border bg-white px-3 text-sm text-accent outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20"
                >
                    <option value="">
                        All statuses
                    </option>

                    @foreach (OrderStatus::cases() as $orderStatus)
                        <option value="{{ $orderStatus->value }}">
                            {{ ucwords(str_replace('_', ' ', $orderStatus->value)) }}
                        </option>
                    @endforeach
                </select>
            </div>

        </div>

    </div>


    {{-- KPI Cards --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">

        {{-- Orders --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-sm font-medium text-muted">
                Orders
            </p>

            <p class="mt-2 text-3xl font-extrabold text-accent">
                {{ number_format($totalOrders) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                Orders containing selected product(s)
            </p>

        </div>


        {{-- Paid Units --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-sm font-medium text-muted">
                Paid Units
            </p>

            <p class="mt-2 text-3xl font-extrabold text-secondary">
                {{ number_format($paidUnits) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                Units customers paid for
            </p>

        </div>


        {{-- Gift Units --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-sm font-medium text-muted">
                Gift Units
            </p>

            <p class="mt-2 text-3xl font-extrabold text-primary">
                {{ number_format($giftUnits) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                Free promotional units
            </p>

        </div>


        {{-- Fulfillment --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-sm font-medium text-muted">
                Fulfillment Units
            </p>

            <p class="mt-2 text-3xl font-extrabold text-accent">
                {{ number_format($totalFulfillmentUnits) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                Paid + gift units
            </p>

        </div>


        {{-- Revenue --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">

            <p class="text-sm font-medium text-muted">
                Sales Revenue
            </p>

            <p class="mt-2 text-2xl font-extrabold text-accent">
                ₦{{ number_format($salesRevenue, 2) }}
            </p>

            <p class="mt-1 text-xs text-muted">
                From paid product items
            </p>

        </div>

    </div>


    {{-- Delivered Summary --}}
    <div class="rounded-2xl border border-border bg-white p-6 shadow-sm">

        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">

            <div>
                <h3 class="font-bold text-accent">
                    Delivered Product Summary
                </h3>

                <p class="mt-1 text-sm text-muted">
                    Product quantities and revenue from delivered orders.
                </p>
            </div>

            <div class="grid grid-cols-3 gap-6">

                <div class="text-right">
                    <p class="text-xs font-medium text-muted">
                        Paid
                    </p>

                    <p class="mt-1 text-lg font-extrabold text-secondary">
                        {{ number_format($deliveredPaidUnits) }}
                    </p>
                </div>

                <div class="text-right">
                    <p class="text-xs font-medium text-muted">
                        Gifts
                    </p>

                    <p class="mt-1 text-lg font-extrabold text-primary">
                        {{ number_format($deliveredGiftUnits) }}
                    </p>
                </div>

                <div class="text-right">
                    <p class="text-xs font-medium text-muted">
                        Revenue
                    </p>

                    <p class="mt-1 text-lg font-extrabold text-accent">
                        ₦{{ number_format($deliveredRevenue, 2) }}
                    </p>
                </div>

            </div>

        </div>

    </div>


    {{-- Product Performance --}}
    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

        <div class="border-b border-border px-6 py-5">

            <h3 class="font-bold text-accent">
                Product Performance
            </h3>

            <p class="mt-1 text-sm text-muted">
                Product-level sales and fulfillment performance for the selected period.
            </p>

        </div>


        @if ($productPerformance->isEmpty())

            <div class="px-6 py-12 text-center">

                <p class="text-sm font-medium text-accent">
                    No product data found.
                </p>

                <p class="mt-1 text-sm text-muted">
                    Try adjusting your date or product filters.
                </p>

            </div>

        @else

            <div class="overflow-x-auto">

                <table class="min-w-full divide-y divide-border">

                    <thead class="bg-surface">

                        <tr>

                            <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                                Product
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Orders
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Paid Units
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Gift Units
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Fulfillment
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Revenue
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Stock
                            </th>

                        </tr>

                    </thead>


                    <tbody class="divide-y divide-border">

                        @foreach ($productPerformance as $product)

                            @php
                                $paid = (int) ($product->paid_units ?? 0);
                                $gift = (int) ($product->gift_units ?? 0);
                                $fulfillment = $paid + $gift;
                                $stock = (int) ($product->stock_quantity ?? 0);
                                $threshold = (int) ($product->low_stock_threshold ?? 0);

                                $stockClasses = $stock <= $threshold
                                    ? 'bg-red-50 text-red-700'
                                    : 'bg-green-50 text-green-700';
                            @endphp

                            <tr class="transition hover:bg-surface">

                                <td class="px-6 py-4">

                                    <a
                                        href="{{ route('products.show', $product) }}"
                                        class="text-sm font-bold text-primary hover:underline"
                                    >
                                        {{ $product->name }}
                                    </a>

                                    <p class="mt-1 text-xs text-muted">
                                        SKU: {{ $product->sku ?: '—' }}
                                    </p>

                                </td>


                                <td class="px-6 py-4 text-right text-sm font-bold text-accent">
                                    {{ number_format($product->order_count ?? 0) }}
                                </td>


                                <td class="px-6 py-4 text-right text-sm font-bold text-secondary">
                                    {{ number_format($paid) }}
                                </td>


                                <td class="px-6 py-4 text-right text-sm font-bold text-primary">
                                    {{ number_format($gift) }}
                                </td>


                                <td class="px-6 py-4 text-right text-sm font-bold text-accent">
                                    {{ number_format($fulfillment) }}
                                </td>


                                <td class="px-6 py-4 text-right text-sm font-bold text-accent">
                                    ₦{{ number_format($product->revenue ?? 0, 2) }}
                                </td>


                                <td class="px-6 py-4 text-right">

                                    <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-bold {{ $stockClasses }}">
                                        {{ number_format($stock) }}
                                    </span>

                                </td>

                            </tr>

                        @endforeach

                    </tbody>

                </table>

            </div>

        @endif

    </div>


    {{-- Orders --}}
    <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">

        <div class="border-b border-border px-6 py-5">

            <h3 class="font-bold text-accent">
                Product Orders
            </h3>

            <p class="mt-1 text-sm text-muted">
                Orders containing the selected product during the selected period.
            </p>

        </div>


        @if ($orders->isEmpty())

            <div class="px-6 py-12 text-center">

                <p class="text-sm font-medium text-accent">
                    No product orders found.
                </p>

                <p class="mt-1 text-sm text-muted">
                    Try adjusting your filters.
                </p>

            </div>

        @else

            <div class="overflow-x-auto">

                <table class="min-w-full divide-y divide-border">

                    <thead class="bg-surface">

                        <tr>

                            <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                                Order
                            </th>

                            <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                                Customer
                            </th>

                            <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                                Offer
                            </th>

                            <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">
                                Status
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Amount
                            </th>

                            <th class="px-6 py-3 text-right text-xs font-bold uppercase tracking-wide text-muted">
                                Date
                            </th>

                        </tr>

                    </thead>


                    <tbody class="divide-y divide-border">

                        @foreach ($orders as $order)

                            @php
                                $statusClasses = match ($order->status) {
                                    'delivered' => 'bg-green-50 text-green-700',
                                    'failed_delivery' => 'bg-red-50 text-red-700',
                                    'returned' => 'bg-orange-50 text-orange-700',
                                    'cancelled' => 'bg-gray-100 text-gray-700',
                                    'out_for_delivery' => 'bg-blue-50 text-blue-700',
                                    'confirmed' => 'bg-primary-light text-primary',
                                    'processing' => 'bg-primary-light text-primary',
                                    'assigned' => 'bg-primary-light text-primary',
                                    'pending_confirmation' => 'bg-yellow-50 text-yellow-700',
                                    default => 'bg-primary-light text-primary',
                                };
                            @endphp

                            <tr class="transition hover:bg-surface">

                                <td class="whitespace-nowrap px-6 py-4">

                                    <a
                                        href="{{ route('orders.show', $order) }}"
                                        class="text-sm font-bold text-primary hover:underline"
                                    >
                                        {{ $order->order_number }}
                                    </a>

                                </td>


                                <td class="px-6 py-4">

                                    <p class="text-sm font-semibold text-accent">
                                        {{ $order->customer?->name ?? '—' }}
                                    </p>

                                    <p class="text-xs text-muted">
                                        {{ $order->customer?->phone ?? '—' }}
                                    </p>

                                </td>


                                <td class="px-6 py-4">

                                    <p class="text-sm font-semibold text-accent">
                                        {{ $order->offer?->name ?? '—' }}
                                    </p>

                                </td>


                                <td class="whitespace-nowrap px-6 py-4">

                                    <span
                                        class="inline-flex rounded-full px-2.5 py-1 text-xs font-bold capitalize {{ $statusClasses }}"
                                    >
                                        {{ str_replace('_', ' ', $order->status) }}
                                    </span>

                                </td>


                                <td class="whitespace-nowrap px-6 py-4 text-right text-sm font-bold text-accent">
                                    ₦{{ number_format($order->total_amount, 2) }}
                                </td>


                                <td class="whitespace-nowrap px-6 py-4 text-right text-sm text-muted">
                                    {{ $order->created_at->format('M j, Y H:i') }}
                                </td>

                            </tr>

                        @endforeach

                    </tbody>

                </table>

            </div>


            <div class="border-t border-border px-6 py-4">
                {{ $orders->links() }}
            </div>

        @endif

    </div>

</div>

