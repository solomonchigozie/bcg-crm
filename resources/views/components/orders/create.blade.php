<?php

use App\Models\Offer;
use App\Services\OrderService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public string $offer_id = '';

    public string $customer_name = '';
    public string $customer_phone = '';
    public string $customer_email = '';
    public string $customer_address = '';
    public string $customer_city = '';
    public string $customer_state = '';
    public string $customer_landmark = '';

    public string $source = '';
    public string $source_details = '';
    public string $notes = '';
    public $whatsapp_number = '';
    public $other_notes = '';

    public function mount(): void
    {
        $this->authorize('orders.create');
    }

    public function save(OrderService $orderService): void
    {
        $this->authorize('orders.create');

        $this->validate([
            'offer_id' => [
                'required',
                'integer',
                'exists:offers,id',
            ],
            'whatsapp_number' => ['nullable', 'string', 'max:50'],
            'other_notes' => ['nullable', 'string'],

            'customer_name' => [
                'required',
                'string',
                'max:255',
            ],

            'customer_phone' => [
                'required',
                'string',
                'min:10',
                'max:20',
            ],

            'customer_email' => [
                'nullable',
                'email',
                'max:255',
            ],

            'customer_address' => [
                'required',
                'string',
                'max:2000',
            ],

            'customer_city' => [
                'required',
                'string',
                'max:255',
            ],

            'customer_state' => [
                'required',
                'string',
                'max:255',
            ],

            'customer_landmark' => [
                'nullable',
                'string',
                'max:500',
            ],

            'source' => [
                'required',
                'string',
                'max:100',
            ],

            'source_details' => [
                'nullable',
                'string',
                'max:1000',
            ],

            'notes' => [
                'nullable',
                'string',
                'max:2000',
            ],
        ]);

        $currentUser = Auth::user();

        $finalNotes = trim($this->notes);

        if ($this->source_details !== '') {
            $sourceNote = 'Source details: ' . trim($this->source_details);

            $finalNotes = $finalNotes !== ''
                ? $sourceNote . "\n\n" . $finalNotes
                : $sourceNote;
        }

        try {
            $order = $orderService->create([
                'offer_id' => (int) $this->offer_id,

                'customer' => [
                    'name' => trim($this->customer_name),
                    'phone' => trim($this->customer_phone),
                    'email' => $this->customer_email !== ''
                        ? trim($this->customer_email)
                        : null,
                    'address' => trim($this->customer_address),
                    'city' => trim($this->customer_city),
                    'state' => trim($this->customer_state),
                    'landmark' => $this->customer_landmark !== ''
                        ? trim($this->customer_landmark)
                        : null,
                ],

                'source' => $this->source,

                'notes' => $finalNotes !== ''
                    ? $finalNotes
                    : null,

                'whatsapp_number' => $this->whatsapp_number !== ''
                    ? trim($this->whatsapp_number)
                    : null,

                'other_notes' => $this->other_notes !== ''
                    ? trim($this->other_notes)
                    : null,

                'idempotency_key' => 'manual-' . Str::uuid(),

                'manual_created_by' => $currentUser->id,
                'manual_created_by_name' => $currentUser->name,
            ]);

            session()->flash(
                'success',
                "Order {$order->order_number} created successfully."
            );

            $this->redirect(
                route('orders.show', $order),
                navigate: true
            );
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            session()->flash(
                'error',
                'Unable to create the order. Please try again.'
            );
        }
    }

    public function render()
    {
        $offers = Offer::query()
            ->where('is_active', true)
            ->with([
                'paidItems.product',
                'giftItems.product',
            ])
            ->orderBy('name')
            ->get();

        return $this->view([
            'offers' => $offers,
        ]);
    }
};
?>

<div class="mx-auto max-w-4xl space-y-6">

    {{-- Header --}}
    <div>
        <a
            href="{{ route('orders.index') }}"
            wire:navigate
            class="inline-flex items-center gap-2 text-sm font-semibold text-muted hover:text-accent">
            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8"
                    d="m15 18-6-6 6-6" />
            </svg>

            Back to Orders
        </a>

        <h1 class="mt-4 text-2xl font-extrabold tracking-tight text-accent sm:text-3xl">
            Add Order
        </h1>

        <p class="mt-1 text-sm text-muted">
            Manually create an order from WhatsApp, referrals, phone calls and other sources.
        </p>
    </div>


    {{-- Flash Messages --}}
    @if (session('success'))
    <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-medium text-green-800">
        {{ session('success') }}
    </div>
    @endif

    @if (session('error'))
    <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800">
        {{ session('error') }}
    </div>
    @endif


    <form wire:submit="save" class="space-y-6">

        {{-- Customer Information --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm sm:p-6">

            <div class="mb-6">
                <h2 class="font-bold text-accent">
                    Customer Information
                </h2>

                <p class="mt-1 text-sm text-muted">
                    Enter the customer's delivery and contact details.
                </p>
            </div>


            <div class="grid gap-5 sm:grid-cols-2">

                {{-- Customer Name --}}
                <div>
                    <label class="mb-2 block text-sm font-semibold text-accent">
                        Customer Name
                        <span class="text-danger">*</span>
                    </label>

                    <input
                        wire:model="customer_name"
                        type="text"
                        placeholder="e.g. John Doe"
                        class="w-full rounded-xl border-border bg-white px-4 py-3 text-sm text-accent placeholder:text-muted-light focus:border-primary focus:ring-primary/20">

                    @error('customer_name')
                    <p class="mt-1.5 text-xs font-medium text-danger">
                        {{ $message }}
                    </p>
                    @enderror
                </div>


                {{-- Phone --}}
                <div>
                    <label class="mb-2 block text-sm font-semibold text-accent">
                        Phone Number
                        <span class="text-danger">*</span>
                    </label>

                    <input
                        wire:model="customer_phone"
                        type="text"
                        placeholder="e.g. 08012345678"
                        class="w-full rounded-xl border-border bg-white px-4 py-3 text-sm text-accent placeholder:text-muted-light focus:border-primary focus:ring-primary/20">

                    @error('customer_phone')
                    <p class="mt-1.5 text-xs font-medium text-danger">
                        {{ $message }}
                    </p>
                    @enderror
                </div>

                <div>
                    <label for="whatsapp_number" class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-200">
                        WhatsApp Number
                    </label>

                    <input
                        id="whatsapp_number"
                        type="text"
                        wire:model="whatsapp_number"
                        placeholder="e.g. 08012345678"
                        class="w-full rounded-xl border-border bg-white px-4 py-3 text-sm text-accent placeholder:text-muted-light focus:border-primary focus:ring-primary/20">

                    @error('whatsapp_number')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>


                {{-- Email --}}
                <div>
                    <label class="mb-2 block text-sm font-semibold text-accent">
                        Email
                    </label>

                    <input
                        wire:model="customer_email"
                        type="email"
                        placeholder="e.g. customer@example.com"
                        class="w-full rounded-xl border-border bg-white px-4 py-3 text-sm text-accent placeholder:text-muted-light focus:border-primary focus:ring-primary/20">

                    @error('customer_email')
                    <p class="mt-1.5 text-xs font-medium text-danger">
                        {{ $message }}
                    </p>
                    @enderror
                </div>


                {{-- City --}}
                <div>
                    <label class="mb-2 block text-sm font-semibold text-accent">
                        City
                        <span class="text-danger">*</span>
                    </label>

                    <input
                        wire:model="customer_city"
                        type="text"
                        placeholder="e.g. Port Harcourt"
                        class="w-full rounded-xl border-border bg-white px-4 py-3 text-sm text-accent placeholder:text-muted-light focus:border-primary focus:ring-primary/20">

                    @error('customer_city')
                    <p class="mt-1.5 text-xs font-medium text-danger">
                        {{ $message }}
                    </p>
                    @enderror
                </div>


                {{-- State --}}
                <div>
                    <label class="mb-2 block text-sm font-semibold text-accent">
                        State
                        <span class="text-danger">*</span>
                    </label>

                    <input
                        wire:model="customer_state"
                        type="text"
                        placeholder="e.g. Rivers"
                        class="w-full rounded-xl border-border bg-white px-4 py-3 text-sm text-accent placeholder:text-muted-light focus:border-primary focus:ring-primary/20">

                    @error('customer_state')
                    <p class="mt-1.5 text-xs font-medium text-danger">
                        {{ $message }}
                    </p>
                    @enderror
                </div>


                {{-- Landmark --}}
                <div>
                    <label class="mb-2 block text-sm font-semibold text-accent">
                        Landmark
                    </label>

                    <input
                        wire:model="customer_landmark"
                        type="text"
                        placeholder="e.g. Near GRA Junction"
                        class="w-full rounded-xl border-border bg-white px-4 py-3 text-sm text-accent placeholder:text-muted-light focus:border-primary focus:ring-primary/20">

                    @error('customer_landmark')
                    <p class="mt-1.5 text-xs font-medium text-danger">
                        {{ $message }}
                    </p>
                    @enderror
                </div>


                {{-- Address --}}
                <div class="sm:col-span-2">
                    <label class="mb-2 block text-sm font-semibold text-accent">
                        Delivery Address
                        <span class="text-danger">*</span>
                    </label>

                    <textarea
                        wire:model="customer_address"
                        rows="4"
                        placeholder="Enter the customer's complete delivery address..."
                        class="w-full resize-none rounded-xl border-border bg-white px-4 py-3 text-sm text-accent placeholder:text-muted-light focus:border-primary focus:ring-primary/20"></textarea>

                    @error('customer_address')
                    <p class="mt-1.5 text-xs font-medium text-danger">
                        {{ $message }}
                    </p>
                    @enderror
                </div>

                <div class="md:col-span-2">
                    <label for="other_notes" class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-200">
                        Other Notes
                    </label>

                    <textarea
                        id="other_notes"
                        wire:model="other_notes"
                        rows="4"
                        placeholder="Add any additional notes about this order..."
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 dark:border-gray-600 dark:bg-gray-800 dark:text-white"></textarea>

                    @error('other_notes')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

            </div>
        </div>


        {{-- Order Details --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm sm:p-6">

            <div class="mb-6">
                <h2 class="font-bold text-accent">
                    Order Details
                </h2>

                <p class="mt-1 text-sm text-muted">
                    Select the offer purchased by the customer.
                </p>
            </div>


            <div>
                <label class="mb-2 block text-sm font-semibold text-accent">
                    Offer
                    <span class="text-danger">*</span>
                </label>

                <select
                    wire:model="offer_id"
                    class="w-full rounded-xl border-border bg-white px-4 py-3 text-sm text-accent focus:border-primary focus:ring-primary/20">
                    <option value="">
                        Select an offer
                    </option>

                    @foreach ($offers as $offer)
                    <option value="{{ $offer->id }}">
                        {{ $offer->name }} — ₦{{ number_format((float) $offer->selling_price, 2) }}
                    </option>
                    @endforeach
                </select>

                @error('offer_id')
                <p class="mt-1.5 text-xs font-medium text-danger">
                    {{ $message }}
                </p>
                @enderror

                @if ($offers->isEmpty())
                <p class="mt-2 text-xs font-medium text-danger">
                    No active offers are currently available. Create or activate an offer first.
                </p>
                @endif
            </div>

        </div>


        {{-- Order Source --}}
        <div class="rounded-2xl border border-border bg-white p-5 shadow-sm sm:p-6">

            <div class="mb-6">
                <h2 class="font-bold text-accent">
                    Order Source
                </h2>

                <p class="mt-1 text-sm text-muted">
                    Record where this order came from.
                </p>
            </div>


            <div class="grid gap-5 sm:grid-cols-2">

                {{-- Source --}}
                <div>
                    <label class="mb-2 block text-sm font-semibold text-accent">
                        Source
                        <span class="text-danger">*</span>
                    </label>

                    <select
                        wire:model="source"
                        class="w-full rounded-xl border-border bg-white px-4 py-3 text-sm text-accent focus:border-primary focus:ring-primary/20">
                        <option value="">
                            Select source
                        </option>

                        <option value="whatsapp">
                            WhatsApp
                        </option>

                        <option value="referral">
                            Referral
                        </option>

                        <option value="phone">
                            Phone Call
                        </option>

                        <option value="instagram">
                            Instagram
                        </option>

                        <option value="facebook">
                            Facebook
                        </option>

                        <option value="walk_in">
                            Walk-in
                        </option>

                        <option value="other">
                            Other
                        </option>
                    </select>

                    @error('source')
                    <p class="mt-1.5 text-xs font-medium text-danger">
                        {{ $message }}
                    </p>
                    @enderror
                </div>


                {{-- Source Details --}}
                <div>
                    <label class="mb-2 block text-sm font-semibold text-accent">
                        Source Details
                    </label>

                    <input
                        wire:model="source_details"
                        type="text"
                        placeholder="e.g. Referred by Sarah"
                        class="w-full rounded-xl border-border bg-white px-4 py-3 text-sm text-accent placeholder:text-muted-light focus:border-primary focus:ring-primary/20">

                    <p class="mt-1.5 text-xs text-muted">
                        Optional additional information about the source.
                    </p>

                    @error('source_details')
                    <p class="mt-1.5 text-xs font-medium text-danger">
                        {{ $message }}
                    </p>
                    @enderror
                </div>


                {{-- Notes --}}
                <div class="sm:col-span-2">
                    <label class="mb-2 block text-sm font-semibold text-accent">
                        Order Notes
                    </label>

                    <textarea
                        wire:model="notes"
                        rows="4"
                        placeholder="Anything the sales or delivery team should know about this order..."
                        class="w-full resize-none rounded-xl border-border bg-white px-4 py-3 text-sm text-accent placeholder:text-muted-light focus:border-primary focus:ring-primary/20"></textarea>

                    @error('notes')
                    <p class="mt-1.5 text-xs font-medium text-danger">
                        {{ $message }}
                    </p>
                    @enderror
                </div>

            </div>

        </div>


        {{-- Actions --}}
        <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">

            <a
                href="{{ route('orders.index') }}"
                wire:navigate
                class="inline-flex justify-center rounded-xl border border-border bg-white px-5 py-3 text-sm font-bold text-accent hover:bg-surface">
                Cancel
            </a>

            <button
                type="submit"
                wire:loading.attr="disabled"
                wire:target="save"
                class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-5 py-3 text-sm font-bold text-white shadow-sm hover:bg-primary-dark disabled:cursor-not-allowed disabled:opacity-60">
                <span wire:loading.remove wire:target="save">
                    Create Order
                </span>

                <span wire:loading wire:target="save">
                    Creating...
                </span>
            </button>

        </div>

    </form>

</div>