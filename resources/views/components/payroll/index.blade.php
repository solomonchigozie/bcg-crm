<?php

use App\Models\FinanceCategory;
use App\Models\Order;
use App\Models\PayRate;
use App\Models\PayrollRun;
use App\Models\PayrollItem;
use App\Models\FinanceTransaction;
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
    public string $upsell_commission_per_sale = '';
    public string $delivery_target_count = '';
    public string $delivery_target_bonus = '';
    public string $payrollMonth = '';
    public bool $showPayrollPreview = false;
    public ?int $reviewPayrollRunId = null;
    public string $payrollLabel = '';
    public string $payrollNotes = '';

    public function mount(): void
    {
        $this->payrollMonth = now()->format('Y-m');
    }

    private function period(): array
    {
        $start = Carbon::createFromFormat('Y-m', $this->payrollMonth)->startOfMonth();
        return [$start, $start->copy()->endOfMonth()];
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
        $this->upsell_commission_per_sale = $rate?->upsell_commission_per_sale !== null ? (string) $rate->upsell_commission_per_sale : '';
        $this->delivery_target_count = $rate?->delivery_target_count !== null ? (string) $rate->delivery_target_count : '';
        $this->delivery_target_bonus = $rate?->delivery_target_bonus !== null ? (string) $rate->delivery_target_bonus : '';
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
            'delivery_target_count' => ['nullable', 'integer', 'min:1', 'required_with:delivery_target_bonus'],
            'delivery_target_bonus' => ['nullable', 'numeric', 'min:0', 'required_with:delivery_target_count'],
        ], [
            'monthly_salary.required_if' => 'Enter the monthly salary for this payment structure.',
            'commission_per_order.required_if' => 'Enter the commission earned for each qualifying order.',
            'delivery_target_count.required_with' => 'Enter the delivery target or leave both delivery bonus fields empty.',
            'delivery_target_bonus.required_with' => 'Enter the bonus amount or leave both delivery bonus fields empty.',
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
                'monthly_salary' => in_array($this->payment_type, ['fixed', 'fixed_commission'], true) ? $this->monthly_salary : null,
                'commission_per_order' => in_array($this->payment_type, ['commission', 'fixed_commission'], true) ? $this->commission_per_order : null,
                // Upsell commission is intentionally disabled until upsell attribution is implemented.
                'upsell_commission_per_sale' => null,
                'delivery_target_count' => $this->delivery_target_count !== '' ? $this->delivery_target_count : null,
                'delivery_target_bonus' => $this->delivery_target_bonus !== '' ? $this->delivery_target_bonus : null,
                'updated_by' => auth()->id(),
            ]
        );

        $this->closeRateModal();
        session()->flash('success', 'Pay rate saved successfully.');
    }

    private function calculatePayrollRows(Carbon $periodStart, Carbon $periodEnd)
    {
        $rates = PayRate::query()->get()->keyBy('user_id');

        return User::query()->with('roles')->orderBy('name')->get()->map(function ($user) use ($rates, $periodStart, $periodEnd) {
            $rate = $rates->get($user->id);

            $assignedCount = Order::query()
                ->where('assigned_user_id', $user->id)
                ->whereBetween('sales_assigned_at', [$periodStart->toDateTimeString(), $periodEnd->copy()->endOfDay()->toDateTimeString()])
                ->count();

            $deliveredCount = Order::query()
                ->where('assigned_user_id', $user->id)
                ->where('status', 'DELIVERED')
                ->whereNotNull('delivered_at')
                ->whereBetween('delivered_at', [$periodStart->toDateTimeString(), $periodEnd->copy()->endOfDay()->toDateTimeString()])
                ->count();

            $commissionOrders = collect();
            if ($rate && in_array($rate->payment_type, ['commission', 'fixed_commission'], true)) {
                $commissionOrders = Order::query()
                    ->where('assigned_user_id', $user->id)
                    ->where('status', 'DELIVERED')
                    ->where('remittance_status', 'remitted')
                    ->whereNotNull('remitted_at')
                    ->whereBetween('remitted_at', [$periodStart->toDateTimeString(), $periodEnd->copy()->endOfDay()->toDateTimeString()])
                    ->orderBy('id')
                    ->get(['id']);
            }

            $salary = $rate && in_array($rate->payment_type, ['fixed', 'fixed_commission', 'performance'], true)
                ? (float) ($rate->monthly_salary ?? 0) : 0;
            $commissionRate = (float) ($rate?->commission_per_order ?? 0);
            $commissionCount = $commissionOrders->count();
            $commissionAmount = $commissionCount * $commissionRate;
            $target = $rate?->delivery_target_count !== null ? (int) $rate->delivery_target_count : null;
            $targetBonus = (float) ($rate?->delivery_target_bonus ?? 0);
            $targetEarned = $target !== null && $target > 0 && $deliveredCount >= $target ? $targetBonus : 0;
            $total = $salary + $commissionAmount + $targetEarned;

            return [
                'rate' => $rate,
                'user' => $user,
                'assigned_orders_count' => $assignedCount,
                'delivered_orders_count' => $deliveredCount,
                'commission_orders_count' => $commissionCount,
                'commission_per_order' => $commissionRate,
                'commission_amount' => $commissionAmount,
                'monthly_salary' => $salary,
                'delivery_target_count' => $target,
                'delivery_target_bonus' => $targetBonus,
                'delivery_target_bonus_earned' => $targetEarned,
                'total_amount' => $total,
                'commission_order_ids' => $commissionOrders->pluck('id')->all(),
            ];
        });
    }

    public function previewPayroll(): void
    {
        abort_unless(auth()->user()->can('payroll.process'), 403);
        $this->validate(['payrollMonth' => ['required', 'date_format:Y-m']]);
        [$start, $end] = $this->period();

        $existing = PayrollRun::query()
            ->whereDate('period_start', $start->toDateString())
            ->whereDate('period_end', $end->toDateString())
            ->first();

        if ($existing?->status === 'processed') {
            throw ValidationException::withMessages([
                'payrollMonth' => 'Payroll for this month has already been processed.',
            ]);
        }

        if ($existing?->status === 'draft') {
            $this->reviewPayrollRunId = $existing->id;
            $this->payrollLabel = $existing->payroll_label ?: 'Payroll for '.$start->format('F Y');
            $this->payrollNotes = (string) ($existing->notes ?? '');
            $this->showPayrollPreview = false;
            $this->activeTab = 'review';
            return;
        }

        if (PayRate::query()->doesntExist()) {
            throw ValidationException::withMessages([
                'payrollMonth' => 'Set at least one staff pay rate before previewing payroll.',
            ]);
        }

        $this->payrollLabel = 'Payroll for '.$start->format('F Y');
        $this->payrollNotes = '';
        $this->reviewPayrollRunId = null;
        $this->showPayrollPreview = true;
        $this->dispatch('payroll-preview-ready');
    }

    public function saveDraft(): void
    {
        abort_unless(auth()->user()->can('payroll.process'), 403);
        $this->validate([
            'payrollMonth' => ['required', 'date_format:Y-m'],
            'payrollLabel' => ['required', 'string', 'max:150'],
            'payrollNotes' => ['nullable', 'string', 'max:5000'],
        ]);

        [$start, $end] = $this->period();
        DB::transaction(function () use ($start, $end) {
            $existing = PayrollRun::query()
                ->whereDate('period_start', $start->toDateString())
                ->whereDate('period_end', $end->toDateString())
                ->lockForUpdate()
                ->first();

            if ($existing) {
                throw ValidationException::withMessages([
                    'payrollMonth' => 'A payroll record already exists for this month. Open the saved draft from Payroll History to review it.',
                ]);
            }

            $rows = $this->calculatePayrollRows($start, $end);
            if ($rows->isEmpty()) {
                throw ValidationException::withMessages([
                    'payrollMonth' => 'No configured staff pay rates were found.',
                ]);
            }

            $total = (float) $rows->sum('total_amount');
            $run = PayrollRun::query()->create([
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'payroll_label' => trim($this->payrollLabel),
                'notes' => $this->payrollNotes !== '' ? trim($this->payrollNotes) : null,
                'status' => 'draft',
                'staff_count' => $rows->count(),
                'total_amount' => $total,
            ]);

            foreach ($rows as $row) {
                PayrollItem::query()->create([
                    'payroll_run_id' => $run->id,
                    'user_id' => $row['user']->id,
                    'payment_type' => $row['rate']?->payment_type ?? 'unconfigured',
                    'monthly_salary' => $row['monthly_salary'],
                    'commission_per_order' => $row['commission_per_order'],
                    'commission_orders_count' => $row['commission_orders_count'],
                    'commission_amount' => $row['commission_amount'],
                    'assigned_orders_count' => $row['assigned_orders_count'],
                    'delivered_orders_count' => $row['delivered_orders_count'],
                    'delivery_target_count' => $row['delivery_target_count'],
                    'delivery_target_bonus' => $row['delivery_target_bonus'],
                    'delivery_target_bonus_earned' => $row['delivery_target_bonus_earned'],
                    'total_amount' => $row['total_amount'],
                    'commission_order_ids' => $row['commission_order_ids'],
                ]);
            }

            $this->reviewPayrollRunId = $run->id;
        });

        $this->showPayrollPreview = false;
        $this->activeTab = 'review';
        session()->flash('success', 'Payroll saved as a draft. Review the saved figures before processing.');
    }

    public function processDraft(int $runId): void
    {
        abort_unless(auth()->user()->can('payroll.process'), 403);

        DB::transaction(function () use ($runId) {
            $run = PayrollRun::query()->whereKey($runId)->lockForUpdate()->firstOrFail();
            if ($run->status !== 'draft') {
                throw ValidationException::withMessages([
                    'payrollMonth' => 'Only a saved draft can be processed.',
                ]);
            }

            $processedAt = now();
            $processorId = auth()->id();

            $run->update([
                'status' => 'processed',
                'processed_by' => $processorId,
                'processed_at' => $processedAt,
            ]);

            $payrollCategory = FinanceCategory::query()->firstOrCreate(
                ['name' => 'Payroll', 'type' => 'expense'],
                [
                    'description' => 'Payroll expenses generated from processed payroll runs.',
                    'is_active' => true,
                ]
            );

            $run->financeExpense()->firstOrCreate([], [
                'category_id' => $payrollCategory->id,
                'type' => 'expense',
                'amount' => $run->total_amount,
                'transaction_date' => $processedAt->toDateString(),
                'description' => $run->payroll_label ?: 'Payroll for '.$run->period_start->format('F Y'),
                'reference' => 'PAYROLL-'.$run->id,
                'notes' => 'Automatically recorded when payroll was processed. Period: '.$run->period_start->format('d M Y').' to '.$run->period_end->format('d M Y').'. Staff members: '.$run->staff_count.'.',
                'created_by' => $processorId,
            ]);
        });

        $this->reviewPayrollRunId = null;
        $this->activeTab = 'history';
        session()->flash('success', 'Payroll draft has been processed successfully.');
    }

    public function openDraft(int $runId): void
    {
        abort_unless(auth()->user()->can('payroll.view'), 403);
        $run = PayrollRun::query()->whereKey($runId)->firstOrFail();
        $this->reviewPayrollRunId = $run->id;
        $this->payrollMonth = $run->period_start->format('Y-m');
        $this->payrollLabel = $run->payroll_label ?: 'Payroll for '.$run->period_start->format('F Y');
        $this->payrollNotes = (string) ($run->notes ?? '');
        $this->activeTab = 'review';
        $this->showPayrollPreview = false;
    }

    public function updateDraftDetails(): void
    {
        abort_unless(auth()->user()->can('payroll.process'), 403);
        $this->validate([
            'payrollLabel' => ['required', 'string', 'max:150'],
            'payrollNotes' => ['nullable', 'string', 'max:5000'],
        ]);

        $run = PayrollRun::query()->findOrFail($this->reviewPayrollRunId);
        if ($run->status !== 'draft') {
            throw ValidationException::withMessages([
                'payrollLabel' => 'Only draft payroll details can be edited.',
            ]);
        }

        $run->update([
            'payroll_label' => trim($this->payrollLabel),
            'notes' => $this->payrollNotes !== '' ? trim($this->payrollNotes) : null,
        ]);

        session()->flash('success', 'Draft label and notes updated.');
    }

    public function refreshDraftCalculations(): void
    {
        abort_unless(auth()->user()->can('payroll.process'), 403);

        DB::transaction(function () {
            $run = PayrollRun::query()->whereKey($this->reviewPayrollRunId)->lockForUpdate()->firstOrFail();
            if ($run->status !== 'draft') {
                throw ValidationException::withMessages([
                    'payrollLabel' => 'Only a draft payroll can have its calculations refreshed.',
                ]);
            }

            $rows = $this->calculatePayrollRows(Carbon::parse($run->period_start)->startOfMonth(), Carbon::parse($run->period_end)->endOfDay());
            $run->items()->delete();

            foreach ($rows as $row) {
                PayrollItem::query()->create([
                    'payroll_run_id' => $run->id,
                    'user_id' => $row['user']->id,
                    'payment_type' => $row['rate']?->payment_type ?? 'unconfigured',
                    'monthly_salary' => $row['monthly_salary'],
                    'commission_per_order' => $row['commission_per_order'],
                    'commission_orders_count' => $row['commission_orders_count'],
                    'commission_amount' => $row['commission_amount'],
                    'assigned_orders_count' => $row['assigned_orders_count'],
                    'delivered_orders_count' => $row['delivered_orders_count'],
                    'delivery_target_count' => $row['delivery_target_count'],
                    'delivery_target_bonus' => $row['delivery_target_bonus'],
                    'delivery_target_bonus_earned' => $row['delivery_target_bonus_earned'],
                    'total_amount' => $row['total_amount'],
                    'commission_order_ids' => $row['commission_order_ids'],
                ]);
            }

            $run->update([
                'staff_count' => $rows->count(),
                'total_amount' => (float) $rows->sum('total_amount'),
            ]);
        });

        session()->flash('success', 'Draft calculations refreshed using the latest pay rates and order records.');
    }

    public function backToRunPayroll(): void
    {
        $this->activeTab = 'run';
        $this->reviewPayrollRunId = null;
        $this->showPayrollPreview = false;
    }

    public function render()
    {
        $users = User::query()->with('roles')->orderBy('name')->get();
        $rates = PayRate::query()->with('updatedBy')->get()->keyBy('user_id');
        $periodStart = Carbon::createFromFormat('Y-m', $this->payrollMonth ?: now()->format('Y-m'))->startOfMonth();
        $periodEnd = $periodStart->copy()->endOfMonth();

        $previewRows = $this->showPayrollPreview
            ? $this->calculatePayrollRows($periodStart, $periodEnd)
            : collect();

        $reviewRun = $this->reviewPayrollRunId
            ? PayrollRun::query()->with(['items.user', 'processor', 'financeExpense.category'])->find($this->reviewPayrollRunId)
            : null;

        return $this->view([
            'users' => $users,
            'rates' => $rates,
            'previewRows' => $previewRows,
            'previewTotal' => (float) $previewRows->sum('total_amount'),
            'reviewRun' => $reviewRun,
            'payrollRuns' => PayrollRun::query()->with(['processor', 'items.user'])->latest('period_start')->get(),
            'configuredCount' => $rates->count(),
            'unconfiguredCount' => max(0, $users->count() - $rates->count()),
        ]);
    }
};
?>

<div class="space-y-6" x-data x-on:payroll-preview-ready.window="$nextTick(() => $refs.payrollPreview?.scrollIntoView({ behavior: 'smooth', block: 'start' }))">
    <div>
        <div class="flex items-center gap-2 text-sm text-muted">
            <span>Finance</span><span>/</span><span class="font-semibold text-accent">Payroll</span>
        </div>
        <h1 class="mt-2 text-2xl font-extrabold tracking-tight text-accent">Payroll</h1>
        <p class="mt-1 text-sm text-muted">Configure pay rates, review payroll drafts and process approved payroll.</p>
    </div>

    @if (session()->has('success'))
        <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-medium text-green-800">{{ session('success') }}</div>
    @endif

    <div class="flex flex-wrap gap-2 border-b border-border">
        <button type="button" wire:click="$set('activeTab', 'rates')" class="rounded-t-lg px-4 py-3 text-sm font-bold {{ $activeTab === 'rates' ? 'border-b-2 border-primary bg-primary-light text-primary' : 'text-muted hover:bg-surface hover:text-accent' }}">Pay Rates</button>
        <button type="button" wire:click="$set('activeTab', 'run')" class="rounded-t-lg px-4 py-3 text-sm font-bold {{ $activeTab === 'run' ? 'border-b-2 border-primary bg-primary-light text-primary' : 'text-muted hover:bg-surface hover:text-accent' }}">Run Payroll</button>
        <button type="button" wire:click="$set('activeTab', 'history')" class="rounded-t-lg px-4 py-3 text-sm font-bold {{ $activeTab === 'history' ? 'border-b-2 border-primary bg-primary-light text-primary' : 'text-muted hover:bg-surface hover:text-accent' }}">Payroll History</button>
        <button type="button" wire:click="$set('activeTab', 'deductions')" class="rounded-t-lg px-4 py-3 text-sm font-bold {{ $activeTab === 'deductions' ? 'border-b-2 border-primary bg-primary-light text-primary' : 'text-muted hover:bg-surface hover:text-accent' }}">Staff Deductions</button>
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
                <div><h2 class="font-bold text-accent">Staff Pay Rates</h2><p class="mt-1 text-xs text-muted">Set each staff member’s payment structure and optional incentives.</p></div>
                <span class="text-xs font-semibold text-muted">{{ $unconfiguredCount }} without rates</span>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-border text-sm">
                    <thead class="bg-surface text-left text-xs font-bold uppercase tracking-wide text-muted">
                        <tr><th class="px-5 py-3">Staff member</th><th class="px-5 py-3">Role</th><th class="px-5 py-3">Payment structure</th><th class="px-5 py-3">Rate details</th><th class="px-5 py-3">Last updated</th><th class="px-5 py-3 text-right">Action</th></tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @forelse ($users as $user)
                            @php($rate = $rates->get($user->id))
                            <tr wire:key="pay-rate-user-{{ $user->id }}" class="hover:bg-surface/70">
                                <td class="whitespace-nowrap px-5 py-4"><div class="font-bold text-accent">{{ $user->name }}</div><div class="mt-0.5 text-xs text-muted">{{ $user->email }}</div></td>
                                <td class="px-5 py-4"><div class="flex flex-wrap gap-1">@forelse ($user->getRoleNames() as $roleName)<span class="rounded-full bg-surface px-2.5 py-1 text-xs font-semibold text-muted">{{ $roleName }}</span>@empty<span class="text-xs text-muted">No role</span>@endforelse</div></td>
                                <td class="px-5 py-4">@if ($rate)<span class="font-semibold text-accent">{{ $rate->paymentLabel() }}</span>@else<span class="text-muted">Not set</span>@endif</td>
                                <td class="whitespace-nowrap px-5 py-4 text-muted">
                                    @if ($rate)
                                        @if ($rate->monthly_salary !== null)<div>Salary: <span class="font-semibold text-accent">₦{{ number_format((float) $rate->monthly_salary, 2) }}</span></div>@endif
                                        @if ($rate->commission_per_order !== null)<div>Per closed order: <span class="font-semibold text-accent">₦{{ number_format((float) $rate->commission_per_order, 2) }}</span></div>@endif
                                        @if ($rate->delivery_target_count !== null)<div>Delivery target: <span class="font-semibold text-accent">{{ $rate->delivery_target_count }}</span> / bonus ₦{{ number_format((float) $rate->delivery_target_bonus, 2) }}</div>@endif
                                        @if ($rate->upsell_commission_per_sale !== null)<div>Upsell commission: ₦{{ number_format((float) $rate->upsell_commission_per_sale, 2) }}</div>@endif
                                    @else<span>—</span>@endif
                                </td>
                                <td class="whitespace-nowrap px-5 py-4 text-xs text-muted">{{ $rate?->updated_at?->format('d M Y, h:i A') ?? '—' }}</td>
                                <td class="whitespace-nowrap px-5 py-4 text-right">
                                    @can('payroll.rates.manage')
                                        <button type="button" wire:click="openRateModal({{ $user->id }})" class="rounded-lg border border-border bg-white px-3 py-2 text-xs font-bold text-primary transition hover:bg-primary-light">{{ $rate ? 'Edit rate' : 'Set rate' }}</button>
                                    @else<span class="text-xs text-muted">View only</span>@endcan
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
        @if ($showPayrollPreview)
            <div x-ref="payrollPreview" id="payroll-preview" class="scroll-mt-24 space-y-5 rounded-2xl border border-border bg-white p-4 shadow-card sm:p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div><span class="text-xs font-bold uppercase tracking-wide text-primary">Payroll preview</span><h2 class="mt-1 text-xl font-extrabold text-accent">{{ $payrollLabel }}</h2><p class="mt-1 text-sm text-muted">Review the calculations below. No payroll has been saved or processed yet.</p></div>
                    <span class="rounded-full bg-amber-50 px-3 py-1 text-xs font-bold text-amber-700">Preview only</span>
                </div>
                <div class="overflow-x-auto rounded-xl border border-border">
                    <table class="min-w-full divide-y divide-border text-sm">
                        <thead class="bg-surface text-left text-xs font-bold uppercase tracking-wide text-muted"><tr><th class="px-4 py-3">Staff member</th><th class="px-4 py-3">Structure</th><th class="px-4 py-3">Assigned orders</th><th class="px-4 py-3">Delivered</th><th class="px-4 py-3">Fixed salary</th><th class="px-4 py-3">Closed orders</th><th class="px-4 py-3">Commission rate</th><th class="px-4 py-3">Commission total</th><th class="px-4 py-3">Target bonus</th><th class="px-4 py-3">Total pay</th></tr></thead>
                        <tbody class="divide-y divide-border">
                            @forelse ($previewRows as $row)
                                <tr>
                                    <td class="whitespace-nowrap px-4 py-3"><div class="font-bold text-accent">{{ $row['user']?->name ?? 'Former staff member' }}</div><div class="text-xs text-muted">{{ $row['user']?->email }}</div></td>
                                    <td class="whitespace-nowrap px-4 py-3 text-muted">{{ $row['rate']?->paymentLabel() ?? 'No pay rate configured' }}</td>
                                    <td class="px-4 py-3 text-accent">{{ $row['assigned_orders_count'] }}</td>
                                    <td class="px-4 py-3 text-accent">{{ $row['delivered_orders_count'] }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-accent">₦{{ number_format($row['monthly_salary'], 2) }}</td>
                                    <td class="px-4 py-3 text-accent">{{ $row['commission_orders_count'] }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-accent">₦{{ number_format($row['commission_per_order'], 2) }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 font-semibold text-accent">₦{{ number_format($row['commission_amount'], 2) }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-accent">{{ $row['delivery_target_count'] ? $row['delivered_orders_count'].' / '.$row['delivery_target_count'].' · ₦'.number_format($row['delivery_target_bonus_earned'], 2) : '—' }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 font-extrabold text-accent">₦{{ number_format($row['total_amount'], 2) }}</td>
                                </tr>
                            @empty<tr><td colspan="10" class="px-4 py-8 text-center text-muted">No pay rates are configured.</td></tr>@endforelse
                        </tbody>
                        <tfoot class="bg-surface"><tr><td colspan="9" class="px-4 py-4 text-right font-extrabold text-accent">Estimated payroll total</td><td class="whitespace-nowrap px-4 py-4 font-extrabold text-primary">₦{{ number_format($previewTotal, 2) }}</td></tr></tfoot>
                    </table>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div><label for="payrollLabel" class="mb-1.5 block text-xs font-bold uppercase tracking-wide text-muted">Payroll label</label><input id="payrollLabel" type="text" wire:model="payrollLabel" maxlength="150" class="w-full rounded-xl border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-primary focus:ring-primary">@error('payrollLabel')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
                    <div><label for="payrollNotes" class="mb-1.5 block text-xs font-bold uppercase tracking-wide text-muted">Notes (optional)</label><textarea id="payrollNotes" rows="2" wire:model="payrollNotes" maxlength="5000" placeholder="Add review notes or payroll observations..." class="w-full rounded-xl border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-primary focus:ring-primary"></textarea>@error('payrollNotes')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4"><p class="text-xs text-muted">Saving as draft stores a snapshot of these calculations. It does not mark the payroll as processed.</p><div class="flex gap-2"><button type="button" wire:click="backToRunPayroll" class="rounded-xl border border-border px-4 py-2.5 text-sm font-bold text-muted hover:bg-surface">Back</button><button type="button" wire:click="saveDraft" wire:loading.attr="disabled" class="rounded-xl bg-primary px-5 py-2.5 text-sm font-bold text-white hover:bg-primary-dark disabled:opacity-50"><span wire:loading.remove wire:target="saveDraft">Save as Draft</span><span wire:loading wire:target="saveDraft">Saving draft...</span></button></div></div>
            </div>
        @endif
        <div class="rounded-2xl border border-border bg-white p-5 shadow-card">
            <h2 class="font-bold text-accent">Prepare monthly payroll</h2>
            <p class="mt-1 text-sm text-muted">Select a month, preview every staff member’s calculations, then save the payroll as a draft for review.</p>
            <div class="mt-5 grid gap-4 sm:grid-cols-[minmax(220px,320px)_1fr] sm:items-end">
                <div>
                    <label for="payrollMonth" class="mb-1.5 block text-xs font-bold uppercase tracking-wide text-muted">Payroll month</label>
                    <input id="payrollMonth" type="month" wire:model="payrollMonth" class="w-full rounded-xl border-border bg-white px-3 py-2.5 text-sm text-accent shadow-sm focus:border-primary focus:ring-primary">
                    @error('payrollMonth')<p class="mt-2 text-xs font-semibold text-red-600">{{ $message }}</p>@enderror
                </div>
                <div class="rounded-xl border border-primary/20 bg-primary-light px-4 py-3 text-sm text-accent"><span class="font-bold">Commission eligibility:</span> only orders assigned to the sales representative that are delivered and remitted count towards order commission. Remittance date determines the commission month. Delivery target bonus uses delivered orders in the selected month.</div>
            </div>
            @can('payroll.process')
                <div class="mt-5 flex justify-end"><button type="button" wire:click="previewPayroll" wire:loading.attr="disabled" class="rounded-xl bg-primary px-5 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-primary-dark disabled:opacity-50"><span wire:loading.remove wire:target="previewPayroll">Preview Payroll</span><span wire:loading wire:target="previewPayroll">Preparing preview...</span></button></div>
            @else<p class="mt-4 text-xs font-semibold text-muted">You do not have permission to prepare payroll.</p>@endcan
        </div>

    @elseif ($activeTab === 'review')
        @if ($reviewRun)
            <div class="space-y-5 rounded-2xl border border-border bg-white p-5 shadow-card">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div><span class="text-xs font-bold uppercase tracking-wide text-primary">Saved payroll review</span><h2 class="mt-1 text-xl font-extrabold text-accent">{{ $reviewRun->payroll_label ?: 'Payroll for '.$reviewRun->period_start->format('F Y') }}</h2><p class="mt-1 text-sm text-muted">{{ $reviewRun->period_start->format('F Y') }} · {{ $reviewRun->staff_count }} staff members</p></div>
                    <span class="rounded-full px-3 py-1 text-xs font-bold {{ $reviewRun->status === 'draft' ? 'bg-amber-50 text-amber-700' : 'bg-green-50 text-green-700' }}">{{ ucfirst($reviewRun->status) }}</span>
                </div>
                @if ($reviewRun->status === 'processed')
                    <div class="grid gap-3 rounded-xl border border-green-200 bg-green-50 p-4 sm:grid-cols-2">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-wide text-green-800">Processed by</p>
                            <p class="mt-1 text-sm font-bold text-green-900">{{ $reviewRun->processor?->name ?? 'Former or deleted user' }}</p>
                        </div>
                        <div>
                            <p class="text-xs font-bold uppercase tracking-wide text-green-800">Processed on</p>
                            <p class="mt-1 text-sm font-bold text-green-900">{{ $reviewRun->processed_at?->format('d M Y, h:i A') ?? 'Timestamp unavailable' }}</p>
                        </div>
                        <div class="sm:col-span-2 border-t border-green-200 pt-3">
                            <p class="text-xs font-bold uppercase tracking-wide text-green-800">Finance expense</p>
                            @if ($reviewRun->financeExpense)
                                <p class="mt-1 text-sm font-semibold text-green-900">{{ $reviewRun->financeExpense->description }} · ₦{{ number_format((float) $reviewRun->financeExpense->amount, 2) }}</p>
                                <p class="mt-0.5 text-xs text-green-800">Reference: {{ $reviewRun->financeExpense->reference }}</p>
                            @else
                                <p class="mt-1 text-sm font-semibold text-red-700">No linked payroll expense found. Please contact an administrator.</p>
                            @endif
                        </div>
                    </div>
                @endif
                @if ($reviewRun->status === 'draft')
                    <div class="grid gap-4 rounded-xl border border-border bg-surface/50 p-4 sm:grid-cols-2">
                        <div><label for="reviewPayrollLabel" class="mb-1.5 block text-xs font-bold uppercase tracking-wide text-muted">Payroll label</label><input id="reviewPayrollLabel" type="text" wire:model="payrollLabel" maxlength="150" class="w-full rounded-xl border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-primary focus:ring-primary">@error('payrollLabel')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
                        <div><label for="reviewPayrollNotes" class="mb-1.5 block text-xs font-bold uppercase tracking-wide text-muted">Notes (optional)</label><textarea id="reviewPayrollNotes" rows="2" wire:model="payrollNotes" maxlength="5000" class="w-full rounded-xl border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-primary focus:ring-primary"></textarea>@error('payrollNotes')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
                        <div class="sm:col-span-2"><button type="button" wire:click="updateDraftDetails" class="rounded-lg border border-border bg-white px-4 py-2 text-xs font-bold text-primary hover:bg-primary-light">Save label and notes</button></div>
                    </div>
                @elseif ($reviewRun->notes)
                    <div class="rounded-xl border border-border bg-surface px-4 py-3"><p class="text-xs font-bold uppercase tracking-wide text-muted">Payroll notes</p><p class="mt-1 whitespace-pre-line text-sm text-accent">{{ $reviewRun->notes }}</p></div>
                @endif
                <div class="overflow-x-auto rounded-xl border border-border">
                    <table class="min-w-full divide-y divide-border text-sm">
                        <thead class="bg-surface text-left text-xs font-bold uppercase tracking-wide text-muted"><tr><th class="px-4 py-3">Staff member</th><th class="px-4 py-3">Structure</th><th class="px-4 py-3">Assigned</th><th class="px-4 py-3">Delivered</th><th class="px-4 py-3">Fixed salary</th><th class="px-4 py-3">Closed orders</th><th class="px-4 py-3">Commission rate</th><th class="px-4 py-3">Commission total</th><th class="px-4 py-3">Target bonus</th><th class="px-4 py-3">Total pay</th></tr></thead>
                        <tbody class="divide-y divide-border">
                            @foreach ($reviewRun->items as $item)
                                <tr><td class="whitespace-nowrap px-4 py-3 font-bold text-accent">{{ $item->user?->name ?? 'Former staff member' }}</td><td class="whitespace-nowrap px-4 py-3 text-muted">{{ match($item->payment_type) {'commission' => 'Commission only', 'fixed' => 'Fixed salary', 'fixed_commission' => 'Fixed + commission', 'performance' => 'Fixed + performance', default => $item->payment_type} }}</td><td class="px-4 py-3 text-accent">{{ $item->assigned_orders_count }}</td><td class="px-4 py-3 text-accent">{{ $item->delivered_orders_count }}</td><td class="whitespace-nowrap px-4 py-3 text-accent">₦{{ number_format((float) $item->monthly_salary, 2) }}</td><td class="px-4 py-3 text-accent">{{ $item->commission_orders_count }}</td><td class="whitespace-nowrap px-4 py-3 text-accent">₦{{ number_format((float) $item->commission_per_order, 2) }}</td><td class="whitespace-nowrap px-4 py-3 font-semibold text-accent">₦{{ number_format((float) $item->commission_amount, 2) }}</td><td class="whitespace-nowrap px-4 py-3 text-accent">{{ $item->delivery_target_count ? $item->delivered_orders_count.' / '.$item->delivery_target_count.' · ₦'.number_format((float) $item->delivery_target_bonus_earned, 2) : '—' }}</td><td class="whitespace-nowrap px-4 py-3 font-extrabold text-accent">₦{{ number_format((float) $item->total_amount, 2) }}</td></tr>
                            @endforeach
                        </tbody>
                        <tfoot class="bg-surface"><tr><td colspan="9" class="px-4 py-4 text-right font-extrabold text-accent">Payroll total</td><td class="whitespace-nowrap px-4 py-4 font-extrabold text-primary">₦{{ number_format((float) $reviewRun->total_amount, 2) }}</td></tr></tfoot>
                    </table>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4"><p class="text-xs text-muted">This saved snapshot will not change when pay rates are edited later.</p><div class="flex gap-2"><button type="button" wire:click="backToRunPayroll" class="rounded-xl border border-border px-4 py-2.5 text-sm font-bold text-muted hover:bg-surface">Back</button>@if ($reviewRun->status === 'draft' && auth()->user()->can('payroll.process'))<button type="button" wire:click="refreshDraftCalculations" wire:confirm="Refresh this draft using the latest pay rates and order records? Current draft calculations will be replaced." wire:loading.attr="disabled" class="rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-bold text-primary hover:bg-primary-light disabled:opacity-50"><span wire:loading.remove wire:target="refreshDraftCalculations">Refresh calculations</span><span wire:loading wire:target="refreshDraftCalculations">Refreshing...</span></button><button type="button" wire:click="processDraft({{ $reviewRun->id }})" wire:confirm="Process this saved payroll draft? This will finalise the payroll record." wire:loading.attr="disabled" class="rounded-xl bg-primary px-5 py-2.5 text-sm font-bold text-white hover:bg-primary-dark disabled:opacity-50"><span wire:loading.remove wire:target="processDraft">Process Payroll</span><span wire:loading wire:target="processDraft">Processing...</span></button>@endif</div></div>
            </div>
        @else
            <div class="rounded-2xl border border-border bg-white p-8 text-center"><p class="font-bold text-accent">Payroll draft not found</p><button type="button" wire:click="backToRunPayroll" class="mt-3 text-sm font-bold text-primary">Return to Run Payroll</button></div>
        @endif
    @elseif ($activeTab === 'history')
        <div class="overflow-hidden rounded-2xl border border-border bg-white shadow-card">
            <div class="border-b border-border px-5 py-4"><h2 class="font-bold text-accent">Payroll History</h2><p class="mt-1 text-xs text-muted">Saved drafts and processed payroll records.</p></div>
            @forelse ($payrollRuns as $run)
                <div class="border-b border-border last:border-b-0">
                    <div class="grid gap-3 px-5 py-4 sm:grid-cols-5 sm:items-center">
                        <div><p class="font-bold text-accent">{{ $run->payroll_label ?: 'Payroll for '.$run->period_start->format('F Y') }}</p><p class="mt-0.5 text-xs text-muted">{{ $run->period_start->format('F Y') }}</p></div>
                        <div><p class="text-xs text-muted">Staff members</p><p class="mt-1 font-bold text-accent">{{ $run->staff_count }}</p></div>
                        <div><p class="text-xs text-muted">Payroll total</p><p class="mt-1 font-bold text-accent">₦{{ number_format((float) $run->total_amount, 2) }}</p></div>
                        <div><span class="inline-flex rounded-full px-2.5 py-1 text-xs font-bold {{ $run->status === 'draft' ? 'bg-amber-50 text-amber-700' : 'bg-green-50 text-green-700' }}">{{ ucfirst($run->status) }}</span><p class="mt-1 text-xs text-muted">{{ $run->processed_at?->format('d M Y, h:i A') ?? 'Not processed' }}</p></div>
                        <div class="sm:text-right"><button type="button" wire:click="openDraft({{ $run->id }})" class="rounded-lg border border-border px-3 py-2 text-xs font-bold text-primary hover:bg-primary-light">{{ $run->status === 'draft' ? 'Review draft' : 'View details' }}</button></div>
                    </div>
                </div>
            @empty
                <div class="px-5 py-12 text-center"><h3 class="font-bold text-accent">No payroll history yet</h3><p class="mt-1 text-sm text-muted">Saved drafts and processed payrolls will appear here.</p></div>
            @endforelse
        </div>
    @elseif ($activeTab === 'deductions')
        <div class="rounded-2xl border border-border bg-white p-8 text-center shadow-card">
            <span class="inline-flex rounded-full bg-amber-50 px-3 py-1 text-xs font-bold uppercase tracking-wide text-amber-700">In progress</span>
            <h2 class="mt-3 text-lg font-extrabold text-accent">Staff Deductions</h2>
            <p class="mx-auto mt-2 max-w-xl text-sm leading-6 text-muted">Payroll deductions are not available yet. We are still defining the deduction categories, approval process and how deductions should be applied to staff payroll.</p>
        </div>
    @endif

    @if ($showRateModal)
        <div class="fixed inset-0 z-[70] flex items-start justify-center overflow-y-auto overscroll-contain bg-accent/50 p-4" wire:click.self="closeRateModal">
            <div class="my-4 max-h-[calc(100dvh-2rem)] w-full max-w-xl shrink-0 overflow-y-auto overscroll-contain rounded-2xl border border-border bg-white shadow-2xl">
                <div class="flex items-start justify-between border-b border-border px-5 py-4"><div><h2 class="text-lg font-extrabold text-accent">{{ PayRate::where('user_id', $editingUserId)->exists() ? 'Edit pay rate' : 'Set pay rate' }}</h2><p class="mt-1 text-xs text-muted">Configure the payment structure for {{ User::find($editingUserId)?->name }}.</p></div><button type="button" wire:click="closeRateModal" class="rounded-lg px-2 py-1 text-xl text-muted hover:bg-surface" aria-label="Close">&times;</button></div>
                <div class="space-y-4 p-5">
                    <div><label for="payment_type" class="mb-1.5 block text-xs font-bold uppercase tracking-wide text-muted">Payment structure</label><select id="payment_type" wire:model.live="payment_type" class="w-full rounded-xl border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-primary focus:ring-primary">@if ($editingUserIsSalesRep)<option value="commission">Commission only</option><option value="fixed">Fixed monthly salary</option><option value="fixed_commission">Fixed salary + commission</option>@else<option value="fixed">Fixed monthly salary</option>@endif<option value="performance" disabled>Fixed salary + performance bonus — In progress</option></select><p class="mt-1.5 text-xs text-muted">The payment structure controls fixed salary and closed-order commission. Optional incentives can be configured below.</p></div>
                    @if (in_array($payment_type, ['fixed', 'fixed_commission'], true))
                        <div><label for="monthly_salary" class="mb-1.5 block text-xs font-bold uppercase tracking-wide text-muted">Fixed monthly salary (₦)</label><input id="monthly_salary" type="number" min="0" step="0.01" wire:model="monthly_salary" placeholder="e.g. 150000" class="w-full rounded-xl border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-primary focus:ring-primary">@error('monthly_salary')<p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p>@enderror</div>
                    @endif
                    @if (in_array($payment_type, ['commission', 'fixed_commission'], true))
                        <div><label for="commission_per_order" class="mb-1.5 block text-xs font-bold uppercase tracking-wide text-muted">Commission per closed order (₦)</label><input id="commission_per_order" type="number" min="0" step="0.01" wire:model="commission_per_order" placeholder="e.g. 500" class="w-full rounded-xl border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-primary focus:ring-primary">@error('commission_per_order')<p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p>@enderror<p class="mt-1.5 text-xs text-muted">A closed order must be assigned to this sales representative, delivered and remitted.</p></div>
                    @endif
                    <div class="rounded-xl border border-border p-4">
                        <h3 class="text-sm font-bold text-accent">Optional incentives</h3>
                        <div class="mt-3 space-y-4">
                            <div><label for="upsell_commission_per_sale" class="mb-1.5 block text-xs font-bold uppercase tracking-wide text-muted">Commission per upsell sale (₦)</label><input id="upsell_commission_per_sale" type="number" disabled value="{{ $upsell_commission_per_sale }}" placeholder="Pending implementation" class="w-full cursor-not-allowed rounded-xl border-border bg-surface px-3 py-2.5 text-sm text-muted opacity-70"><p class="mt-1.5 text-xs text-muted">Additional commission earned when a staff member successfully makes an upsell. This field is pending until upsell sales can be reliably identified and attributed.</p><span class="mt-2 inline-flex rounded-full bg-amber-50 px-2.5 py-1 text-xs font-bold text-amber-700">In progress</span></div>
                            <div class="border-t border-border pt-4"><h4 class="text-sm font-bold text-accent">Delivery target bonus</h4><p class="mt-1 text-xs text-muted">Set a monthly delivered-order target and a one-off bonus. Both fields are optional; leave both empty if no target bonus applies.</p><div class="mt-3 grid gap-3 sm:grid-cols-2"><div><label for="delivery_target_count" class="mb-1.5 block text-xs font-bold uppercase tracking-wide text-muted">Target deliveries</label><input id="delivery_target_count" type="number" min="1" step="1" wire:model="delivery_target_count" placeholder="e.g. 50" class="w-full rounded-xl border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-primary focus:ring-primary">@error('delivery_target_count')<p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p>@enderror</div><div><label for="delivery_target_bonus" class="mb-1.5 block text-xs font-bold uppercase tracking-wide text-muted">Bonus amount (₦)</label><input id="delivery_target_bonus" type="number" min="0" step="0.01" wire:model="delivery_target_bonus" placeholder="e.g. 25000" class="w-full rounded-xl border-border bg-white px-3 py-2.5 text-sm text-accent focus:border-primary focus:ring-primary">@error('delivery_target_bonus')<p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p>@enderror</div></div></div>
                        </div>
                    </div>
                    @error('payment_type')<p class="text-xs font-semibold text-red-600">{{ $message }}</p>@enderror
                    <div class="flex justify-end gap-2 border-t border-border pt-4"><button type="button" wire:click="closeRateModal" class="rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-bold text-muted hover:bg-surface">Cancel</button><button type="button" wire:click="saveRate" wire:loading.attr="disabled" class="rounded-xl bg-primary px-5 py-2.5 text-sm font-bold text-white hover:bg-primary-dark disabled:opacity-50"><span wire:loading.remove wire:target="saveRate">Save rate</span><span wire:loading wire:target="saveRate">Saving...</span></button></div>
                </div>
            </div>
        </div>
    @endif
</div>
