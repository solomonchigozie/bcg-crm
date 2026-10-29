<?php

use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;
use Maatwebsite\Excel\Facades\Excel;
use App\Imports\OrderImportPreview;
use App\Services\OrderImportService;

new
    #[Layout('components.layouts.app')]
    class extends Component
    {
        use WithFileUploads;

        public $file;

        public array $headers = [];

        public array $previewRows = [];

        public bool $uploaded = false;

        public array $missingRequiredColumns = [];

        public bool $importing = false;

        public bool $importCompleted = false;

        public int $successful = 0;

        public int $skipped = 0;

        public int $failed = 0;

        public array $importErrors = [];

        /**
         * Runs automatically after Livewire
         * finishes uploading the selected file.
         */
        public function updatedFile(): void
        {
            $this->authorize('orders.create');

            $this->resetValidation();

            $this->missingRequiredColumns = [];
            $this->uploaded = false;
            $this->importCompleted = false;

            $this->validate([
                'file' => [
                    'required',
                    'file',
                    'mimes:xlsx,xls,csv',
                    'max:10240',
                ],
            ]);

            try {
                $import = new OrderImportPreview();

                $sheets = Excel::toArray(
                    $import,
                    $this->file
                );

                $rows = $sheets[0] ?? [];

                if (empty($rows)) {
                    $this->addError(
                        'file',
                        'The uploaded file is empty.'
                    );

                    return;
                }

                /*
                |--------------------------------------------------------------------------
                | Read Headers
                |--------------------------------------------------------------------------
                */

                $this->headers = array_map(
                    fn($header) => trim((string) $header),
                    $rows[0] ?? []
                );

                /*
                |--------------------------------------------------------------------------
                | Validate Required Columns
                |--------------------------------------------------------------------------
                |
                | These columns are required for every historical order import.
                |
                */

                $requiredColumns = [
                    'Order #',
                    'Package',
                    'Name',
                    'Phone',
                ];

                $normalizedHeaders = array_map(
                    fn($header) => strtolower(trim((string) $header)),
                    $this->headers
                );

                foreach ($requiredColumns as $requiredColumn) {
                    if (! in_array(
                        strtolower($requiredColumn),
                        $normalizedHeaders,
                        true
                    )) {
                        $this->missingRequiredColumns[] = $requiredColumn;
                    }
                }

                /*
                |--------------------------------------------------------------------------
                | Stop Upload If Required Columns Are Missing
                |--------------------------------------------------------------------------
                */

                if (! empty($this->missingRequiredColumns)) {
                    $this->addError(
                        'file',
                        'The uploaded file is missing required columns: '
                        . implode(', ', $this->missingRequiredColumns)
                    );

                    $this->previewRows = [];

                    return;
                }

                /*
                |--------------------------------------------------------------------------
                | Preview
                |--------------------------------------------------------------------------
                */

                $this->previewRows = array_slice($rows, 1, 10);

                $this->uploaded = true;
            } catch (\Throwable $e) {
                report($e);

                $this->addError(
                    'file',
                    'Excel import error: ' . $e->getMessage()
                );
            }
        }

        public function importOrders(): void
        {
            $this->authorize('orders.create');

            if (! $this->uploaded || empty($this->previewRows)) {
                $this->addError(
                    'file',
                    'Please upload and preview an Excel file first.'
                );

                return;
            }

            $this->importing = true;

            $this->resetValidation();

            try {
                /*
                |--------------------------------------------------------------------------
                | Read the complete spreadsheet again
                |--------------------------------------------------------------------------
                */

                $import = new OrderImportPreview();

                $sheets = Excel::toArray(
                    $import,
                    $this->file
                );

                $rows = $sheets[0] ?? [];

                if (count($rows) < 2) {
                    throw new \RuntimeException(
                        'The Excel file does not contain any order rows.'
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | Convert rows into associative arrays
                |--------------------------------------------------------------------------
                */

                $headers = array_map(
                    fn($header) => trim((string) $header),
                    $rows[0] ?? []
                );

                /*
                |--------------------------------------------------------------------------
                | Safety Check
                |--------------------------------------------------------------------------
                |
                | Validate required columns again before the actual import.
                | This protects the import process even if the component state
                | changes between upload and import.
                |
                */

                $requiredColumns = [
                    'Order #',
                    'Package',
                    'Name',
                    'Phone',
                ];

                $normalizedHeaders = array_map(
                    fn($header) => strtolower(trim((string) $header)),
                    $headers
                );

                $missingColumns = [];

                foreach ($requiredColumns as $requiredColumn) {
                    if (! in_array(
                        strtolower($requiredColumn),
                        $normalizedHeaders,
                        true
                    )) {
                        $missingColumns[] = $requiredColumn;
                    }
                }

                if (! empty($missingColumns)) {
                    throw new \RuntimeException(
                        'The Excel file is missing required columns: '
                        . implode(', ', $missingColumns)
                    );
                }

                $dataRows = array_slice($rows, 1);

                $mappedRows = [];

                foreach ($dataRows as $row) {
                    $mappedRow = [];

                    foreach ($headers as $index => $header) {
                        if ($header === '') {
                            continue;
                        }

                        $mappedRow[$header] = $row[$index] ?? null;
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | Ignore completely empty rows
                    |--------------------------------------------------------------------------
                    */

                    $hasData = collect($mappedRow)
                        ->filter(
                            fn($value) => trim((string) $value) !== ''
                        )
                        ->isNotEmpty();

                    if (! $hasData) {
                        continue;
                    }

                    $mappedRows[] = $mappedRow;
                }

                if (empty($mappedRows)) {
                    throw new \RuntimeException(
                        'No usable order rows were found in the Excel file.'
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | Import
                |--------------------------------------------------------------------------
                */

                $result = app(OrderImportService::class)
                    ->import($mappedRows);

                $this->successful = $result['successful'];

                $this->skipped = $result['skipped'];

                $this->failed = $result['failed'];

                $this->importErrors = $result['errors'];

                $this->importCompleted = true;

                session()->flash(
                    'success',
                    "Import completed. {$this->successful} order(s) imported successfully."
                );
            } catch (\Throwable $e) {
                report($e);

                $this->addError(
                    'file',
                    'Import failed: ' . $e->getMessage()
                );
            } finally {
                $this->importing = false;
            }
        }

        public function removeFile(): void
        {
            $this->reset([
                'file',
                'headers',
                'previewRows',
                'uploaded',
                'missingRequiredColumns',
                'importing',
                'importCompleted',
                'successful',
                'skipped',
                'failed',
                'importErrors',
            ]);

            $this->resetValidation();
        }

        public function render()
        {
            return $this->view();
        }
    };
?>

<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">

        <div>

            <div class="flex items-center gap-2 text-sm text-muted">

                <a
                    href="{{ route('orders.index') }}"
                    class="transition hover:text-accent">
                    Orders
                </a>

                <span>/</span>

                <span class="text-accent">
                    Import Orders
                </span>

            </div>

            <h1 class="mt-2 text-2xl font-bold tracking-tight text-accent">
                Import Orders
            </h1>

            <p class="mt-1 text-sm text-muted">
                Upload an Excel file containing your previous orders.
            </p>

        </div>

        <a
            href="{{ route('orders.index') }}"
            class="inline-flex items-center justify-center rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-semibold text-accent transition hover:bg-surface">
            Back to Orders
        </a>

    </div>


    {{-- Upload Card --}}
    <div class="rounded-2xl border border-border bg-white p-5 shadow-sm sm:p-6">

        <div class="mb-6">

            <h2 class="font-bold text-accent">
                Upload Excel File
            </h2>

            <p class="mt-1 text-sm text-muted">
                Upload an .xlsx, .xls or .csv file to preview the orders before importing them.
            </p>

        </div>


        {{-- ========================================================= --}}
        {{-- UPLOAD STATE --}}
        {{-- ========================================================= --}}

        @if (!$uploaded)

        <div
            class="rounded-2xl border-2 border-dashed border-border bg-surface p-8 text-center">

            <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-primary-light text-primary">

                <svg
                    class="h-7 w-7"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24">
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="1.7"
                        d="M12 16V4m0 0-4 4m4-4 4 4M5 14v4a2 2 0 0 0 2 2v-4" />
                </svg>

            </div>


            <h3 class="mt-4 font-bold text-accent">
                Choose your Excel file
            </h3>

            <p class="mt-1 text-sm text-muted">
                Excel or CSV files up to 10MB.
            </p>


            <div class="mt-5">

                <label
                    for="order-import-file"
                    class="inline-flex cursor-pointer items-center justify-center rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-dark">

                    Choose File

                    <input
                        id="order-import-file"
                        type="file"
                        wire:model="file"
                        accept=".xlsx,.xls,.csv"
                        class="hidden">

                </label>

            </div>


            {{-- Uploading --}}
            <div
                wire:loading
                wire:target="file"
                class="mt-4 text-sm font-medium text-muted">
                Uploading and reading file...
            </div>

        </div>


        {{-- Validation error --}}
        @error('file')

        <p class="mt-2 text-sm font-medium text-danger">
            {{ $message }}
        </p>

        @enderror


        {{-- Missing Required Columns --}}
        @if (!empty($missingRequiredColumns))

        <div class="mt-4 rounded-xl border border-red-200 bg-red-50 p-4">

            <h3 class="font-bold text-red-800">
                Missing Required Columns
            </h3>

            <p class="mt-1 text-sm text-red-700">
                Your Excel file must contain the following columns:
            </p>

            <ul class="mt-2 list-disc pl-5 text-sm text-red-700">
                @foreach ($missingRequiredColumns as $column)
                    <li>{{ $column }}</li>
                @endforeach
            </ul>

        </div>

        @endif


        {{-- Selected file --}}
        @if ($file)

        <div class="mt-4 flex items-center justify-between rounded-xl border border-border bg-surface px-4 py-3">

            <div>

                <p class="text-sm font-semibold text-accent">
                    {{ $file->getClientOriginalName() }}
                </p>

                <p class="mt-1 text-xs text-muted">
                    {{ number_format($file->getSize() / 1024, 1) }} KB
                </p>

            </div>


            <span
                wire:loading
                wire:target="file"
                class="text-sm font-semibold text-muted">
                Reading file...
            </span>

        </div>

        @endif


        {{-- ========================================================= --}}
        {{-- PREVIEW STATE --}}
        {{-- ========================================================= --}}

        @else

        {{-- File loaded successfully --}}
        <div class="mb-6 flex flex-col gap-3 rounded-xl border border-green-200 bg-green-50 px-4 py-4 sm:flex-row sm:items-center sm:justify-between">

            <div>

                <p class="text-sm font-bold text-green-800">
                    File loaded successfully
                </p>

                <p class="mt-1 text-xs text-green-700">
                    {{ $file->getClientOriginalName() }}
                </p>

            </div>


            <button
                type="button"
                wire:click="removeFile"
                class="text-sm font-semibold text-green-800 hover:underline">
                Choose Another File
            </button>

        </div>


        {{-- ===================================================== --}}
        {{-- DETECTED COLUMNS --}}
        {{-- ===================================================== --}}

        <div class="mb-6">

            <h3 class="text-sm font-bold text-accent">
                Detected Columns
            </h3>

            <p class="mt-1 text-xs text-muted">
                {{ count($headers) }} columns detected.
            </p>


            <div class="mt-3 flex flex-wrap gap-2">

                @foreach ($headers as $header)

                @if ($header !== '')

                <span class="inline-flex rounded-full bg-primary-light px-3 py-1.5 text-xs font-semibold text-primary-dark">
                    {{ $header }}
                </span>

                @endif

                @endforeach

            </div>

        </div>


        {{-- ===================================================== --}}
        {{-- PREVIEW --}}
        {{-- ===================================================== --}}

        <div>

            <div class="mb-3">

                <h3 class="text-sm font-bold text-accent">
                    Preview
                </h3>

                <p class="mt-1 text-xs text-muted">
                    Showing the first {{ count($previewRows) }} rows from the spreadsheet.
                </p>

            </div>


            <div class="overflow-x-auto rounded-xl border border-border">

                <table class="min-w-full divide-y divide-border">

                    <thead class="bg-surface">

                        <tr>

                            @foreach ($headers as $header)

                            <th class="whitespace-nowrap px-4 py-3 text-left text-xs font-bold uppercase tracking-wide text-muted">

                                {{ $header ?: 'Column' }}

                            </th>

                            @endforeach

                        </tr>

                    </thead>


                    <tbody class="divide-y divide-border bg-white">

                        @forelse ($previewRows as $row)

                        <tr class="transition hover:bg-surface">

                            @foreach ($headers as $index => $header)

                            <td class="whitespace-nowrap px-4 py-3 text-sm text-accent">

                                {{ $row[$index] ?? '—' }}

                            </td>

                            @endforeach

                        </tr>

                        @empty

                        <tr>

                            <td
                                colspan="{{ max(count($headers), 1) }}"
                                class="px-4 py-8 text-center text-sm text-muted">
                                No data rows found.
                            </td>

                        </tr>

                        @endforelse

                    </tbody>

                </table>

            </div>


            @if ($uploaded && ! $importCompleted)

            <div class="flex items-center justify-end gap-3 border-t border-border pt-5">

                <button
                    type="button"
                    wire:click="removeFile"
                    wire:loading.attr="disabled"
                    wire:target="importOrders"
                    class="inline-flex items-center justify-center rounded-xl border border-border bg-white px-5 py-2.5 text-sm font-semibold text-accent transition hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-60">
                    Choose Different File
                </button>


                <button
                    type="button"
                    wire:click="importOrders"
                    wire:loading.attr="disabled"
                    wire:target="importOrders"
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-dark disabled:cursor-not-allowed disabled:opacity-60">

                    <svg
                        wire:loading.remove
                        wire:target="importOrders"
                        class="h-5 w-5"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24">

                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M4 16v1a3 3 0 0 0 3 3h10a3 3 0 0 0 3-3v-1M12 3v12m0 0-4-4m4 4 4-4" />

                    </svg>


                    <svg
                        wire:loading
                        wire:target="importOrders"
                        class="h-5 w-5 animate-spin"
                        fill="none"
                        viewBox="0 0 24 24">

                        <circle
                            class="opacity-25"
                            cx="12"
                            cy="12"
                            r="10"
                            stroke="currentColor"
                            stroke-width="4" />

                        <path
                            class="opacity-75"
                            fill="currentColor"
                            d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />

                    </svg>


                    <span wire:loading.remove wire:target="importOrders">
                        Import Orders
                    </span>

                    <span wire:loading wire:target="importOrders">
                        Importing Orders...
                    </span>

                </button>

            </div>

            @endif


            @if ($importCompleted)

            <div class="rounded-2xl border border-border bg-white shadow-sm">

                <div class="border-b border-border px-5 py-4">

                    <h2 class="font-bold text-accent">
                        Import Results
                    </h2>

                    <p class="mt-1 text-sm text-muted">
                        The spreadsheet has been processed.
                    </p>

                </div>


                <div class="grid gap-4 p-5 sm:grid-cols-3">

                    {{-- Successful --}}
                    <div class="rounded-xl border border-green-200 bg-green-50 p-4">

                        <p class="text-xs font-semibold uppercase tracking-wide text-green-700">
                            Imported
                        </p>

                        <p class="mt-1 text-2xl font-bold text-green-800">
                            {{ number_format($successful) }}
                        </p>

                        <p class="mt-1 text-sm text-green-700">
                            Orders created successfully
                        </p>

                    </div>


                    {{-- Skipped --}}
                    <div class="rounded-xl border border-amber-200 bg-amber-50 p-4">

                        <p class="text-xs font-semibold uppercase tracking-wide text-amber-700">
                            Skipped
                        </p>

                        <p class="mt-1 text-2xl font-bold text-amber-800">
                            {{ number_format($skipped) }}
                        </p>

                        <p class="mt-1 text-sm text-amber-700">
                            Rows skipped
                        </p>

                    </div>


                    {{-- Failed --}}
                    <div class="rounded-xl border border-red-200 bg-red-50 p-4">

                        <p class="text-xs font-semibold uppercase tracking-wide text-red-700">
                            Failed
                        </p>

                        <p class="mt-1 text-2xl font-bold text-red-800">
                            {{ number_format($failed) }}
                        </p>

                        <p class="mt-1 text-sm text-red-700">
                            Rows that could not be imported
                        </p>

                    </div>

                </div>


                @if (! empty($importErrors))

                <div class="border-t border-border px-5 py-5">

                    <h3 class="font-bold text-accent">
                        Import Errors
                    </h3>


                    <div class="mt-4 space-y-2">

                        @foreach ($importErrors as $error)

                        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3">

                            <p class="text-sm font-semibold text-red-800">
                                Excel Row {{ $error['row'] }}
                            </p>

                            <p class="mt-1 text-sm text-red-700">
                                {{ $error['message'] }}
                            </p>

                        </div>

                        @endforeach

                    </div>

                </div>

                @endif


                <div class="border-t border-border px-5 py-4">

                    <a
                        href="{{ route('orders.index') }}"
                        class="inline-flex items-center justify-center rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-primary-dark">
                        View Orders
                    </a>

                </div>

            </div>

            @endif

        </div>

        @endif

    </div>

</div>