<?php

use App\Models\Business;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\WithFileUploads;

new #[Layout('components.layouts.app')] class extends \Livewire\Component {
    use WithFileUploads;

    public Business $business;

    public string $name = '';
    public string $email = '';
    public string $phone = '';
    public string $address = '';
    public string $city = '';
    public string $state = '';
    public string $country = 'Nigeria';

    public $logo = null;

    public function mount(): void
    {
        $this->business = Business::query()->firstOrFail();

        $this->name = $this->business->name ?? '';
        $this->email = $this->business->email ?? '';
        $this->phone = $this->business->phone ?? '';
        $this->address = $this->business->address ?? '';
        $this->city = $this->business->city ?? '';
        $this->state = $this->business->state ?? '';
        $this->country = $this->business->country ?? 'Nigeria';
    }

    public function save(): void
    {
        $this->authorize('settings.update');

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'country' => ['required', 'string', 'max:100'],
            'logo' => ['nullable', 'image', 'max:2048'],
        ]);

        if ($this->logo) {

            if ($this->business->logo) {
                Storage::disk('public')->delete($this->business->logo);
            }

            $validated['logo'] = $this->logo->store('business/logos', 'public');
        }

        $this->business->update($validated);

        $this->business->refresh();

        $this->logo = null;

        session()->flash(
            'success',
            'Business settings updated successfully.'
        );
    }
};
?>

<div class="space-y-8">

    {{-- Header --}}
    <div>

        <div class="flex items-center gap-2 text-sm text-muted">
            <span>Settings</span>
            <span>/</span>
            <span class="font-medium text-accent">
                Business
            </span>
        </div>

        <h1 class="mt-2 text-2xl font-extrabold tracking-tight text-accent sm:text-3xl">
            Business Settings
        </h1>

        <p class="mt-1 text-sm text-muted">
            Manage the business information used throughout your CRM.
        </p>

    </div>


    {{-- Success --}}
    @if (session('success'))

        <div class="rounded-xl border border-secondary/20 bg-secondary-light px-4 py-3 text-sm font-medium text-secondary">
            {{ session('success') }}
        </div>

    @endif


    {{-- Validation --}}
    @if ($errors->any())

        <div class="rounded-xl border border-danger/20 bg-red-50 px-4 py-3 text-sm text-danger">

            <p class="font-bold">
                Please correct the following:
            </p>

            <ul class="mt-2 list-disc space-y-1 pl-5">

                @foreach ($errors->all() as $error)

                    <li>
                        {{ $error }}
                    </li>

                @endforeach

            </ul>

        </div>

    @endif


    {{-- Business Form --}}
    <form
        wire:submit="save"
        class="space-y-6"
    >

        {{-- Business Identity --}}
        <div class="rounded-2xl border border-border bg-white p-6 shadow-sm">

            <div class="border-b border-border pb-5">

                <h2 class="font-bold text-accent">
                    Business Information
                </h2>

                <p class="mt-1 text-sm text-muted">
                    Basic information about your business.
                </p>

            </div>


            <div class="mt-6 grid gap-5 md:grid-cols-2">

                {{-- Business Name --}}
                <div class="md:col-span-2">

                    <label
                        for="name"
                        class="text-sm font-bold text-accent"
                    >
                        Business Name
                    </label>

                    <input
                        id="name"
                        type="text"
                        wire:model="name"
                        placeholder="Enter business name"
                        class="mt-2 w-full rounded-xl border-border bg-surface px-4 py-3 text-sm text-accent placeholder:text-muted-light focus:border-primary focus:ring-primary/20"
                    >

                    @error('name')
                        <p class="mt-1.5 text-xs font-medium text-danger">
                            {{ $message }}
                        </p>
                    @enderror

                </div>


                {{-- Email --}}
                <div>

                    <label
                        for="email"
                        class="text-sm font-bold text-accent"
                    >
                        Business Email
                    </label>

                    <input
                        id="email"
                        type="email"
                        wire:model="email"
                        placeholder="business@example.com"
                        class="mt-2 w-full rounded-xl border-border bg-surface px-4 py-3 text-sm text-accent placeholder:text-muted-light focus:border-primary focus:ring-primary/20"
                    >

                    @error('email')
                        <p class="mt-1.5 text-xs font-medium text-danger">
                            {{ $message }}
                        </p>
                    @enderror

                </div>


                {{-- Phone --}}
                <div>

                    <label
                        for="phone"
                        class="text-sm font-bold text-accent"
                    >
                        Business Phone
                    </label>

                    <input
                        id="phone"
                        type="text"
                        wire:model="phone"
                        placeholder="080..."
                        class="mt-2 w-full rounded-xl border-border bg-surface px-4 py-3 text-sm text-accent placeholder:text-muted-light focus:border-primary focus:ring-primary/20"
                    >

                    @error('phone')
                        <p class="mt-1.5 text-xs font-medium text-danger">
                            {{ $message }}
                        </p>
                    @enderror

                </div>


                {{-- Address --}}
                <div class="md:col-span-2">

                    <label
                        for="address"
                        class="text-sm font-bold text-accent"
                    >
                        Business Address
                    </label>

                    <textarea
                        id="address"
                        wire:model="address"
                        rows="3"
                        placeholder="Enter your business address"
                        class="mt-2 w-full rounded-xl border-border bg-surface px-4 py-3 text-sm text-accent placeholder:text-muted-light focus:border-primary focus:ring-primary/20"
                    ></textarea>

                    @error('address')
                        <p class="mt-1.5 text-xs font-medium text-danger">
                            {{ $message }}
                        </p>
                    @enderror

                </div>


                {{-- City --}}
                <div>

                    <label
                        for="city"
                        class="text-sm font-bold text-accent"
                    >
                        City
                    </label>

                    <input
                        id="city"
                        type="text"
                        wire:model="city"
                        placeholder="Port Harcourt"
                        class="mt-2 w-full rounded-xl border-border bg-surface px-4 py-3 text-sm text-accent placeholder:text-muted-light focus:border-primary focus:ring-primary/20"
                    >

                    @error('city')
                        <p class="mt-1.5 text-xs font-medium text-danger">
                            {{ $message }}
                        </p>
                    @enderror

                </div>


                {{-- State --}}
                <div>

                    <label
                        for="state"
                        class="text-sm font-bold text-accent"
                    >
                        State
                    </label>

                    <input
                        id="state"
                        type="text"
                        wire:model="state"
                        placeholder="Rivers"
                        class="mt-2 w-full rounded-xl border-border bg-surface px-4 py-3 text-sm text-accent placeholder:text-muted-light focus:border-primary focus:ring-primary/20"
                    >

                    @error('state')
                        <p class="mt-1.5 text-xs font-medium text-danger">
                            {{ $message }}
                        </p>
                    @enderror

                </div>


                {{-- Country --}}
                <div>

                    <label
                        for="country"
                        class="text-sm font-bold text-accent"
                    >
                        Country
                    </label>

                    <input
                        id="country"
                        type="text"
                        wire:model="country"
                        class="mt-2 w-full rounded-xl border-border bg-surface px-4 py-3 text-sm text-accent placeholder:text-muted-light focus:border-primary focus:ring-primary/20"
                    >

                    @error('country')
                        <p class="mt-1.5 text-xs font-medium text-danger">
                            {{ $message }}
                        </p>
                    @enderror

                </div>

            </div>

        </div>


        {{-- Business Logo --}}
        <div class="rounded-2xl border border-border bg-white p-6 shadow-sm">

            <div class="border-b border-border pb-5">

                <h2 class="font-bold text-accent">
                    Business Logo
                </h2>

                <p class="mt-1 text-sm text-muted">
                    Upload the logo you want to use for your business.
                </p>

            </div>


            <div class="mt-6 flex flex-col gap-6 sm:flex-row sm:items-center">


                {{-- Current / Preview --}}
                <div class="flex h-28 w-28 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-border bg-primary-light">

                    @if ($logo)

                        <img
                            src="{{ $logo->temporaryUrl() }}"
                            alt="Logo preview"
                            class="h-full w-full object-contain"
                        >

                    @elseif ($business->logo)

                        <img
                            src="{{ Storage::url($business->logo) }}"
                            alt="{{ $business->name }}"
                            class="h-full w-full object-contain"
                        >

                    @else

                        <span class="text-4xl font-black text-primary/40">
                            {{ strtoupper(substr($business->name, 0, 1)) }}
                        </span>

                    @endif

                </div>


                {{-- Upload --}}
                <div class="flex-1">

                    <label
                        for="logo"
                        class="inline-flex cursor-pointer items-center justify-center rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-bold text-accent transition hover:bg-surface"
                    >
                        Choose Logo
                    </label>

                    <input
                        id="logo"
                        type="file"
                        wire:model="logo"
                        accept="image/png,image/jpeg,image/webp"
                        class="hidden"
                    >


                    <p class="mt-2 text-xs text-muted">
                        PNG, JPG or WebP. Maximum size: 2MB.
                    </p>

                    @error('logo')
                        <p class="mt-1.5 text-xs font-medium text-danger">
                            {{ $message }}
                        </p>
                    @enderror


                    <div
                        wire:loading
                        wire:target="logo"
                        class="mt-2 text-xs font-semibold text-primary"
                    >
                        Uploading...
                    </div>

                </div>

            </div>

        </div>


        {{-- Save --}}
        <div class="flex justify-end">

            <button
                type="submit"
                wire:loading.attr="disabled"
                wire:target="save"
                class="inline-flex items-center justify-center rounded-xl bg-primary px-6 py-3 text-sm font-bold text-white shadow-sm transition hover:bg-primary-dark focus:outline-none focus:ring-2 focus:ring-primary/30 disabled:cursor-not-allowed disabled:opacity-60"
            >

                <span wire:loading.remove wire:target="save">
                    Save Changes
                </span>

                <span wire:loading wire:target="save">
                    Saving...
                </span>

            </button>

        </div>

    </form>

</div>