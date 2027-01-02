<?php

use App\Models\Order;
use App\Models\PayRate;
use App\Models\PayrollRun;
use App\Models\PayrollItem;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;

new #[Layout('components.layouts.app')] class extends \Livewire\Component {
    public string $activeTab = 'rates';
    public bool $showRateModal = false;
    public ?int $editingUserId = null;
    public bool $editingUserIsSalesRep = false;
    public string $payment_type = 'commission';
    public string $monthly_salary = '';
    public string $commission_per_order = '';
    public string $payrollMonth = '';

    public function mount(): void
    {
        $this->payrollMonth = now()->format('Y-m');
    }

    public function openRateModal(int $userId): void
    {
        abort_unless(auth()->user()->can('payroll.rates.manage'), 403);
        $user = User::query()->findOrFail($userId);
        $rate = PayRate::query()->where('user_id', $user->id)->first();

        $this->editingUserId = $user->id;
        $this->editingUserIsSalesRep = $user->can('sales_rep.access');
        $this->payment_type = $rate?->payment_type ?? ($this->editingUserIsSalesRep ? 'commission' : 'fixed');
        $this->monthly_salary = $rate?->monthly_salary !== null ? (string) $rate->monthly_salary : '';
        $this->commission_per_order = $rate?->commission_per_order !== null ? (string) $rate->commission_per_order : '';
        $this->showRateModal = true;
        $this->resetValidation();
    }

    public function closeRateModal(): void
    {
        $this->showRateModal = false;
        $this->editingUserId = null;
        $this->editingUserIsSalesRep = false;
        $this->resetValidation();
    }

    public function saveRate(): void
    {
        abort_unless(auth()->user()->can('payroll.rates.manage'), 403);
        $this->validate([
            'editingUserId' => ['required', 'integer', 'exists:users,id'],
            'payment_type' => ['required', 'in:commission,fixed,fixed_commission'],
            'monthly_salary' => ['nullable', 'numeric', 'min:0', 'required_if:payment_type,fixed,fixed_commission'],
            'commission_per_order' => ['nullable', 'numeric', 'min:0', 'required_if:payment_type,commission,fixed_commission'],
        ], [
            'monthly_salary.required_if' => 'Enter the monthly salary for this payment structure.',
            'commission_per_order.required_if' => 'Enter the commission earned for each qualifying order.',
        ]);

        if (in_array($this->payment_type, ['commission', 'fixed_commission'], true)
            && ! User::query()->findOrFail($this->editingUserId)->can('sales_rep.access')) {
            throw ValidationException::withMessages([
                'payment_type' => 'Commission-based pay is only available to sales representatives.',
            ]);
        }

        PayRate::query()->updateOrCreate(
            ['user_id' => $this->editingUserId],
            [
                'payment_type' => $this->payment_type,
                'monthly_salary' => in_array($this->payment_type, ['fixed', 'fixed_commission'], true)
                    ? $this->monthly_salary : null,
                'commission_per_order' => in_array($this->payment_type, ['commission', 'fixed_commission'], true)
                    ? $this->commission_per_order : null,
                'updated_by' => auth()->id(),
            ]
        );

        $this->closeRateModal();
        session()->flash('success', 'Pay rate saved successfully.');
    }

    public function runPayroll(): void
    {
        abort_unless(auth()->user()->can('payroll.process'), 403);
        $this->validate([
            'payrollMonth' => ['required', 'date_format:Y-m'],
        ]);

        $periodStart = Carbon::createFromFormat('Y-m', $this->payrollMonth)->startOfMonth();
        $periodEnd = $periodStart->copy()->endOfMonth();

        DB::transaction(function () use ($periodStart, $periodEnd) {
            if (PayrollRun::query()
                ->whereDate('period_start', $periodStart->toDateString())
                ->whereDate('period_end', $periodEnd->toDateString())
                ->exists()) {
                throw ValidationException::withMessages([
                    'payrollMonth' => 'Payroll has already been processed for this month.',
                ]);
            }

            $rates = PayRate::query()->with('user')->get();
            if ($rates->isEmpty()) {
                throw ValidationException::withMessages([
                    'payrollMonth' => 'Set at least one staff pay rate before running payroll.',
                ]);
            }

            $run = PayrollRun::query()->create([
                'period_start' => $periodStart->toDateString(),
                'period_end' => $periodEnd->toDateString(),
                'status' => 'processed',
                'processed_by' => auth()->id(),
                'processed_at' => now(),
            ]);

            $staffCount = 0;
            $grandTotal = 0;

            foreach ($rates as $rate) {
                $monthlySalary = in_array($rate->payment_type, ['fixed', 'fixed_commission', 'performance'], true)
                    ? (float) ($rate->monthly_salary ?? 0) : 0;

                $commissionOrders = collect();
                if (in_array($rate->payment_type, ['commission', 'fixed_commission'], true)) {
                    $commissionOrders = Order::query()
                        ->where('assigned_user_id', $rate->user_id)
                        ->where('status', 'DELIVERED')
                        ->where('remittance_status', 'remitted')
                        ->whereNotNull('remitted_at')
                        ->whereBetween('remitted_at', [
                            $periodStart->toDateTimeString(),
                            $periodEnd->copy()->endOfDay()->toDateTimeString(),
                        ])
                        ->orderBy('id')
                        ->get(['id']);
                }

                $commissionCount = $commissionOrders->count();
                $commissionAmount = $commissionCount * (float) ($rate->commission_per_order ?? 0);
                $total = $monthlySalary + $commissionAmount;

                PayrollItem::query()->create([
                    'payroll_run_id' => $run->id,
                    'user_id' => $rate->user_id,
                    'payment_type' => $rate->payment_type,
                    'monthly_salary' => $monthlySalary,
                    'commission_per_order' => (float) ($rate->commission_per_order ?? 0),
                    'commission_orders_count' => $commissionCount,
                    'commission_amount' => $commissionAmount,
                    'total_amount' => $total,
                    'commission_order_ids' => $commissionOrders->pluck('id')->all(),
                ]);

                $staffCount++;
                $grandTotal += $total;
            }

            $run->update([
                'staff_count' => $staffCount,
                'total_amount' => $grandTotal,
            ]);
        });

        $this->activeTab = 'history';
        session()->flash('success', 'Payroll processed successfully. Only delivered and remitted orders were included in commission calculations.');
    }

    public function render()
    {
        $users = User::query()->with('roles')->orderBy('name')->get();
        $rates = PayRate::query()->with('updatedBy')->get()->keyBy('user_id');

        $periodStart = Carbon::createFromFormat('Y-m', $this->payrollMonth ?: now()->format('Y-m'))->startOfMonth();
        $periodEnd = $periodStart->copy()->endOfMonth();

        $commissionPreview = Order::query()
            ->selectRaw('assigned_user_id, COUNT(*) as orders_count')
            ->whereNotNull('assigned_user_id')
            ->where('status', 'DELIVERED')
            ->where('remittance_status', 'remitted')
            ->whereNotNull('remitted_at')
            ->whereBetween('remitted_at', [$periodStart->toDateTimeString(), $periodEnd->copy()->endOfDay()->toDateTimeString()])
            ->groupBy('assigned_user_id')
            ->pluck('orders_count', 'assigned_user_id');

        return $this->view([
            'users' => $users,
            'rates' => $rates,
            'payrollRuns' => PayrollRun::query()
                ->with(['processor', 'items.user'])
                ->latest('period_start')
                ->get(),
            'commissionPreview' => $commissionPreview,
            'configuredCount' => $rates->count(),
            'unconfiguredCount' => max(0, $users->count() - $rates->count()),
        ]);
    }
};
?>

<div class="space-y-6">
    <div>
        <div class="flex items-center gap-2 text-sm text-muted">
            <span>Finance</span><span>/</span><span class="font-semibold text-accent">Payroll</span>
        </div>
        <h1 class="mt-2 text-2xl font-extrabold tracking-tight text-accent">Payroll</h1>
        <p class="mt-1 text-sm text-muted">Manage staff pay rates, process monthly payroll and review previous payroll runs.</p>
    </div>

    @if (session()->has('success'))
        <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-medium text-green-800">{{ session('success') }}</div>
    @endif

    <div class="flex flex-wrap gap-2 border-b border-border">
        <button type="button" wire:click="$set('activeTab', 'rates')" class="rounded-t-lg px-4 py-3 text-sm font-bold transition {{ $activeTab === 'rates' ? 'border-b-2 border-primary bg-primary-light text-primary' : 'text-muted hover:bg-surface hover:text-accent' }}">Pay Rates</button>
        <button type="button" wire:click="$set('activeTab', 'run')" class="rounded-t-lg px-4 py-3 text-sm font-bold transition {{ $activeTab === 'run' ? 'border-b-2 border-primary bg-primary-light text-primary' : 'text-muted hover:bg-surface hover:text-accent' }}">Run Payroll</button>
        <button type="button" wire:click="$set('activeTab', 'history')" class="rounded-t-lg px-4 py-3 text-sm font-bold transition {{ $activeTab === 'history' ? 'border-b-2 border-primary bg-primary-light text-primary' : 'text-muted hover:bg-surface hover:text-accent' }}">Payroll History</button>
    </div>

    @if ($activeTab === 'rates')
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="rounded-2xl border border-border bg-white p-5 shadow-card">
                <p class="text-sm font-semibold text-muted">Staff members</p>
                <p class="mt-2 text-2xl font-extrabold text-accent">{{ $users->count() }}</p>
            </div>
            <div class="rounded-2xl border border-border bg-white p-5 shadow-card">
                <p class="text-sm font-semibold text-muted">Rates configured</p>
                <p class="mt-2 text-2xl font-extrabold text-accent">{{ $configuredCount }} <span class="text-sm font-semibold text-muted">/ {{ $users->count() }}</span></p>
            </div>
        </div>

        <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-card">
            <div class="flex flex-col gap-3 border-b border-border px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="font-bold text-accent">Staff Pay Rates</h2>
                    <p class="mt-1 text-xs text-muted">Set an individual payment structure for each staff member.</p>
                </div>
                <span class="text-xs font-semibold text-muted">{{ $unconfiguredCount }} without rates</span>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-border text-sm">
                    <thead class="bg-surface text-left text-xs font-bold uppercase tracking-wide text-muted">
                        <tr>
                            <th class="px-5 py-3">Staff member</th>
                            <th class="px-5 py-3">Role</th>
                            <th class="px-5 py-3">Payment structure</th>
                            <th class="px-5 py-3">Rate details</th>
                            <th class="px-5 py-3">Last updated</th>
                            <th class="px-5 py-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @forelse ($users as $user)
                            @php($rate = $rates->get($user->id))
                            <tr wire:key="pay-rate-user-{{ $user->id }}" class="hover:bg-surface/70">
                                <td class="whitespace-nowrap px-5 py-4">
                                    <div class="font-bold text-accent">{{ $user->name }}</div>
                                    <div class="mt-0.5 text-xs text-muted">{{ $user->email }}</div>
                                </td>
                                <td class="px-5 py-4">
                                    <div class="flex flex-wrap gap-1">
                                        @forelse ($user->getRoleNames() as $roleName)
                                            <span class="rounded-full bg-surface px-2.5 py-1 text-xs font-semibold text-muted">{{ $roleName }}</span>
                                        @empty
                                            <span class="text-xs text-muted">No role</span>
                                        @endforelse
                                    </div>
                                </td>
                                <td class="px-5 py-4">
                                    @if ($rate)
                                        <span class="font-semibold text-accent">{{ $rate->paymentLabel() }}</span>
                                    @else
                                        <span class="text-muted">Not set</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-5 py-4 text-muted">
                                    @if ($rate)
                                        @if ($rate->monthly_salary !== null)
                                            <div>Salary: <span class="font-semibold text-accent">₦{{ number_format((float) $rate->monthly_salary, 2) }}</span></div>
                                        @endif
                                        @if ($rate->commission_per_order !== null)
                                            <div>Per closed order: <span class="font-semibold text-accent">₦{{ number_format((float) $rate->commission_per_order, 2) }}</span></div>
                                        @endif
                                        @if ($rate->payment_type === 'performance')
                                            <span class="text-amber-700">In progress</span>
                                        @endif
                                    @else
                                        <span>—</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-5 py-4 text-xs text-muted">
                                    {{ $rate?->updated_at?->format('d M Y, h:i A') ?? '—' }}
                                </td>
                                <td class="whitespace-nowrap px-5 py-4 text-right">
                                    @can('payroll.rates.manage')
                                    <button type="button" wire:click="openRateModal({{ $user->id }})" class="rounded-lg border border-border bg-white px-3 py-2 text-xs font-bold text-primary transition hover:bg-primary-light">
                                        {{ $rate ? 'Edit rate' : 'Set rate' }}
                                    </button>
                                    @else
                                    <span class="text-xs text-muted">View only</span>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-5 py-12 text-center text-sm text-muted">No staff users found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @elseif ($activeTab === 'run')
        <div class="rounded-2xl border border-border bg-white p-5 shadow-card">
            <h2 class="font-bold text-accent">Prepare monthly payroll</h2>
            <p class="mt-1 text-sm text-muted">Payroll uses each staff member’s saved pay rate and qualifying orders closed within the selected month.</p>

            <div class="mt-5 grid gap-4 sm:grid-cols-[minmax(220px,320px)_1fr] sm:items-end">
                <div>
                    <label for="payrollMonth" class="mb-1.5 block text-xs font-bold uppercase tracking-wide text-muted">Payroll month</label>
                    <input id="payrollMonth" type="month" wire:model.live="payrollMonth" class="w-full rounded-xl border-border bg-white px-3 py-2.5 text-sm text-accent shadow-sm focus:border-primary focus:ring-primary">
                    @error('payrollMonth') <p class="mt-2 text-xs font-semibold text-red-600">{{ $message }}</p> @enderror
                </div>
                <div class="rounded-xl border border-primary/20 bg-primary-light px-4 py-3 text-sm text-accent">
                    <span class="font-bold">Commission eligibility:</span> only orders assigned to the sales representative that have both <strong>DELIVERED</strong> status and <strong>remitted</strong> status are counted. The remittance date determines the payroll month.
                </div>
            </div>

            <div class="mt-6 overflow-x-auto rounded-xl border border-border">
                <table class="min-w-full divide-y divide-border text-sm">
                    <thead class="bg-surface text-left text-xs font-bold uppercase tracking-wide text-muted">
                        <tr><th class="px-4 py-3">Staff member</th><th class="px-4 py-3">Payment structure</th><th class="px-4 py-3">Fixed salary</th><th class="px-4 py-3">Qualifying orders</th><th class="px-4 py-3">Commission rate</th></tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @forelse ($users as $user)
                            @php($rate = $rates->get($user->id))
                            @if ($rate)
                                <tr>
                                    <td class="px-4 py-3 font-semibold text-accent">{{ $user->name }}</td>
                                    <td class="px-4 py-3 text-muted">{{ $rate->paymentLabel() }}</td>
                                    <td class="px-4 py-3 text-accent">{{ $rate->monthly_salary !== null ? '₦'.number_format((float) $rate->monthly_salary, 2) : '—' }}</td>
                                    <td class="px-4 py-3 text-accent">{{ in_array($rate->payment_type, ['commission','fixed_commission'], true) ? (int) ($commissionPreview[$user->id] ?? 0) : '—' }}</td>
                                    <td class="px-4 py-3 text-accent">{{ $rate->commission_per_order !== null ? '₦'.number_format((float) $rate->commission_per_order, 2) : '—' }}</td>
                                </tr>
                            @endif
                        @empty
                            <tr><td colspan="5" class="px-4 py-8 text-center text-muted">No staff users found.</td></tr>
                        @endforelse
                        @if ($configuredCount === 0)
                            <tr><td colspan="5" class="px-4 py-8 text-center text-muted">Set staff pay rates before running payroll.</td></tr>
                        @endif
                    </tbody>
                </table>
            </div>

            <div class="mt-5 flex flex-col gap-3 border-t border-border pt-5 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-xs text-muted">Processing creates a permanent payroll snapshot for this month. A month can only be processed once.</p>
                @can('payroll.process')
                <button type="button" wire:click="runPayroll" wire:confirm="Process payroll for this month? This creates a permanent payroll record." wire:loading.attr="disabled" class="inline-flex items-center justify-center rounded-xl bg-primary px-5 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-primary-dark disabled:opacity-50">
                    <span wire:loading.remove wire:target="runPayroll">Process Payroll</span>
                    <span wire:loading wire:target="runPayroll">Processing...</span>
                </button>
                @else
                    <span class="text-xs font-semibold text-muted">You do not have permission to process payroll.</span>
                @endcan
            </div>
        </div>
    @else
        <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-card">
            <div class="border-b border-border px-5 py-4">
                <h2 class="font-bold text-accent">Payroll History</h2>
                <p class="mt-1 text-xs text-muted">Previously processed payroll periods and staff payment breakdowns.</p>
            </div>
            @forelse ($payrollRuns as $run)
                <div class="border-b border-border last:border-b-0">
                    <div class="grid gap-3 px-5 py-4 sm:grid-cols-4 sm:items-center">
                        <div>
                            <p class="font-bold text-accent">{{ $run->period_start->format('F Y') }}</p>
                            <p class="mt-0.5 text-xs text-muted">Processed {{ $run->processed_at?->format('d M Y, h:i A') ?? '—' }}</p>
                        </div>
                        <div><p class="text-xs text-muted">Staff paid</p><p class="mt-1 font-bold text-accent">{{ $run->staff_count }}</p></div>
                        <div><p class="text-xs text-muted">Payroll total</p><p class="mt-1 font-bold text-accent">₦{{ number_format((float) $run->total_amount, 2) }}</p></div>
                        <div class="sm:text-right"><span class="inline-flex rounded-full bg-green-50 px-2.5 py-1 text-xs font-bold text-green-700">{{ ucfirst($run->status) }}</span></div>
                    </div>
                    <div class="overflow-x-auto border-t border-border bg-surface/60 px-5 py-3">
                        <table class="min-w-full text-xs">
                            <thead class="text-left font-bold uppercase tracking-wide text-muted"><tr><th class="py-2 pr-4">Staff member</th><th class="py-2 pr-4">Structure</th><th class="py-2 pr-4">Fixed salary</th><th class="py-2 pr-4">Closed orders</th><th class="py-2 pr-4">Commission</th><th class="py-2 text-right">Total</th></tr></thead>
                            <tbody class="divide-y divide-border">
                                @foreach ($run->items as $item)
                                    <tr>
                                        <td class="py-2 pr-4 font-semibold text-accent">{{ $item->user?->name ?? 'Former staff member' }}</td>
                                        <td class="py-2 pr-4 text-muted">{{ match($item->payment_type) {'commission' => 'Commission only', 'fixed' => 'Fixed salary', 'fixed_commission' => 'Fixed + commission', 'performance' => 'Fixed + performance', default => $item->payment_type} }}</td>
                                        <td class="py-2 pr-4 text-muted">₦{{ number_format((float) $item->monthly_salary, 2) }}</td>
                                        <td class="py-2 pr-4 text-muted">{{ $item->commission_orders_count }}</td>
                                        <td class="py-2 pr-4 text-muted">₦{{ number_format((float) $item->commission_amount, 2) }}</td>
                                        <td class="py-2 text-right font-bold text-accent">₦{{ number_format((float) $item->total_amount, 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @empty
                <div class="px-5 py-12 text-center">
                    <h3 class="font-bold text-accent">No payroll history yet</h3>
                    <p class="mt-1 text-sm text-muted">Processed payrolls will appear here.</p>
                </div>
            @endforelse
        </div>
    @endif

    @if ($showRateModal)
        <div class="fixed inset-0 z-[70] flex items-center justify-center bg-accent/50 p-4" wire:click.self="closeRateModal">
            <div class="w-full max-w-xl rounded-2xl border border-border bg-white shadow-2xl">
                <div class="flex items-start justify-between border-b border-border px-5 py-4">
                    <div>
                        <h2 class="text-lg font-extrabold text-accent">{{ PayRate::where('user_id', $editingUserId)->exists() ? 'Edit pay rate' : 'Set pay rate' }}</h2>
                        <p class="mt-1 text-xs text-muted">Configure the payment structure for {{ User::find($editingUserId)?->name }}.</p>
                    </div>
                    <button type="button" wire:click="closeRateModal" class="rounded-lg px-2 py-1 text-xl text-muted hover:bg-surface" aria-label="Close">&times;</button>
                </div>
                <div class="space-y-4 p-5">
                    <div>
                        <label for="payment_type" class="mb-1.5 block text-xs font-bold uppercase tracking-wide text-muted">Payment structure</label>
                        <select id="payment_type" wire:model.live="payment_type" class="w-full rounded-xl border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-primary focus:ring-primary">
                            @if ($editingUserIsSalesRep)
                                <option value="commission">Commission only</option>
                                <option value="fixed">Fixed monthly salary</option>
                                <option value="fixed_commission">Fixed salary + commission</option>
                            @else
                                <option value="fixed">Fixed monthly salary</option>
                            @endif
                            <option value="performance" disabled>Fixed salary + performance bonus — In progress</option>
                        </select>
                        <p class="mt-1.5 text-xs text-muted">Performance bonuses, including upsell and delivery-target bonuses, will be added in a later phase.</p>
                    </div>

                    @if (in_array($payment_type, ['fixed', 'fixed_commission'], true))
                        <div>
                            <label for="monthly_salary" class="mb-1.5 block text-xs font-bold uppercase tracking-wide text-muted">Fixed monthly salary (₦)</label>
                            <input id="monthly_salary" type="number" min="0" step="0.01" wire:model="monthly_salary" placeholder="e.g. 150000" class="w-full rounded-xl border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-primary focus:ring-primary">
                            @error('monthly_salary') <p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p> @enderror
                        </div>
                    @endif

                    @if (in_array($payment_type, ['commission', 'fixed_commission'], true))
                        <div>
                            <label for="commission_per_order" class="mb-1.5 block text-xs font-bold uppercase tracking-wide text-muted">Commission per closed order (₦)</label>
                            <input id="commission_per_order" type="number" min="0" step="0.01" wire:model="commission_per_order" placeholder="e.g. 500" class="w-full rounded-xl border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-primary focus:ring-primary">
                            @error('commission_per_order') <p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p> @enderror
                            <p class="mt-1.5 text-xs text-muted">A closed order must be assigned to this sales representative, delivered and remitted.</p>
                        </div>
                    @endif

                    @error('payment_type') <p class="text-xs font-semibold text-red-600">{{ $message }}</p> @enderror
                    <div class="flex justify-end gap-2 border-t border-border pt-4">
                        <button type="button" wire:click="closeRateModal" class="rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-bold text-muted hover:bg-surface">Cancel</button>
                        <button type="button" wire:click="saveRate" wire:loading.attr="disabled" class="rounded-xl bg-primary px-5 py-2.5 text-sm font-bold text-white hover:bg-primary-dark disabled:opacity-50">
                            <span wire:loading.remove wire:target="saveRate">Save rate</span>
                            <span wire:loading wire:target="saveRate">Saving...</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
