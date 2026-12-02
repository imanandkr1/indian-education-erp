<x-filament-panels::page>
    <div class="space-y-6">
        <div class="rounded-lg border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900 dark:border-blue-800 dark:bg-blue-950 dark:text-blue-100">
            Bulk Student Importer accepts <code>.xlsx</code> and <code>.csv</code> rosters up to 15 MB.
            Required columns: <code>admission_number, sr_number, full_name, date_of_birth, gender, academic_unit_code, section_name, guardian_name, guardian_phone</code>.
            Raw Aadhaar columns and spreadsheet formulas (<code>=</code>, <code>+</code>, <code>-</code>, <code>@</code>) are strictly blocked.
        </div>

        <form wire:submit="runDryRun" class="space-y-4">
            {{ $this->form }}

            <div class="flex flex-wrap gap-3">
                <x-filament::button type="submit" color="primary">
                    Upload & Run Dry-Run Validation
                </x-filament::button>

                @if($this->activeBatch && $this->activeBatch->status === 'dry_run_passed' && $this->activeBatch->error_rows === 0)
                    <x-filament::button type="button" color="success" wire:click="dispatchBatch">
                        Commit Validated Cohort via Queue Batch ({{ $this->activeBatch->valid_rows }} rows)
                    </x-filament::button>
                @endif
            </div>
        </form>

        @if($this->activeBatch)
            <div class="rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-semibold">
                        Batch #{{ $this->activeBatch->id }} ({{ $this->activeBatch->original_filename }}) — Status:
                        <span class="uppercase">{{ $this->activeBatch->status }}</span>
                    </h3>
                    @if($this->activeBatch->error_report_s3_path)
                        <x-filament::button size="sm" color="warning" wire:click="downloadErrorCsv({{ $this->activeBatch->id }})">
                            Download Sanitized Error CSV
                        </x-filament::button>
                    @endif
                </div>

                <dl class="mt-3 grid grid-cols-2 gap-4 text-sm md:grid-cols-4">
                    <div><dt class="text-gray-500">Total Rows</dt><dd class="font-semibold">{{ $this->activeBatch->total_rows }}</dd></div>
                    <div><dt class="text-gray-500">Valid Rows</dt><dd class="font-semibold text-green-600">{{ $this->activeBatch->valid_rows }}</dd></div>
                    <div><dt class="text-gray-500">Error Rows</dt><dd class="font-semibold text-red-600">{{ $this->activeBatch->error_rows }}</dd></div>
                    <div><dt class="text-gray-500">Imported Rows</dt><dd class="font-semibold">{{ $this->activeBatch->imported_rows }}</dd></div>
                </dl>

                @if($this->activeErrors->isNotEmpty())
                    <div class="mt-4 overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead>
                                <tr class="border-b border-gray-200 dark:border-gray-700">
                                    <th class="py-2 pr-3">Row</th>
                                    <th class="py-2 pr-3">Column</th>
                                    <th class="py-2 pr-3">Code</th>
                                    <th class="py-2">Message</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($this->activeErrors as $err)
                                    <tr class="border-b border-gray-100 dark:border-gray-800">
                                        <td class="py-1.5 pr-3">{{ $err->row_number }}</td>
                                        <td class="py-1.5 pr-3 font-mono">{{ $err->column_name ?? '—' }}</td>
                                        <td class="py-1.5 pr-3 font-mono">{{ $err->error_code }}</td>
                                        <td class="py-1.5">{{ $err->error_message }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endif

        @if($this->recentBatches->isNotEmpty())
            <div class="rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                <h3 class="mb-3 text-sm font-semibold">Recent Import Batches</h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead>
                            <tr class="border-b border-gray-200 dark:border-gray-700">
                                <th class="py-2 pr-3">ID</th>
                                <th class="py-2 pr-3">Campus</th>
                                <th class="py-2 pr-3">File</th>
                                <th class="py-2 pr-3">Status</th>
                                <th class="py-2 pr-3">Valid / Total</th>
                                <th class="py-2">Error Report</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($this->recentBatches as $batch)
                                <tr class="border-b border-gray-100 dark:border-gray-800">
                                    <td class="py-1.5 pr-3">#{{ $batch->id }}</td>
                                    <td class="py-1.5 pr-3">{{ $batch->campus?->code }}</td>
                                    <td class="py-1.5 pr-3">{{ $batch->original_filename }}</td>
                                    <td class="py-1.5 pr-3 font-mono">{{ $batch->status }}</td>
                                    <td class="py-1.5 pr-3">{{ $batch->valid_rows }} / {{ $batch->total_rows }}</td>
                                    <td class="py-1.5">
                                        @if($batch->error_report_s3_path)
                                            <button type="button" class="text-amber-600 underline" wire:click="downloadErrorCsv({{ $batch->id }})">Download CSV</button>
                                        @else
                                            —
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
</x-filament-panels::page>
