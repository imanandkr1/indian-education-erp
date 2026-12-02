<x-filament-panels::page>
    <div class="space-y-6">
        <div class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100">
            Session Rollover evaluates active Promotion Rules to create new-session enrollments without overwriting historical class/section records.
            Re-running rollover is strictly idempotent and skips students already enrolled in the target session.
        </div>

        <form wire:submit="previewRollover" class="space-y-4">
            {{ $this->form }}

            <div class="flex flex-wrap gap-3">
                <x-filament::button type="submit" color="info">
                    Preview Rollover Cohort
                </x-filament::button>

                <x-filament::button type="button" color="warning" wire:click="executeRollover">
                    Execute Idempotent Session Rollover
                </x-filament::button>
            </div>
        </form>

        @if($previewSummary)
            <div class="rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                <h3 class="text-sm font-semibold">Dry-Run Rollover Preview</h3>
                <dl class="mt-3 grid grid-cols-2 gap-4 text-sm md:grid-cols-4">
                    <div><dt class="text-gray-500">Eligible Active</dt><dd class="font-semibold">{{ $previewSummary['eligible_total'] }}</dd></div>
                    <div><dt class="text-gray-500">Would Promote</dt><dd class="font-semibold text-green-600">{{ $previewSummary['would_promote'] }}</dd></div>
                    <div><dt class="text-gray-500">Would Graduate (Alumni)</dt><dd class="font-semibold text-blue-600">{{ $previewSummary['would_graduate'] }}</dd></div>
                    <div><dt class="text-gray-500">Would Skip (Already Enrolled)</dt><dd class="font-semibold text-gray-500">{{ $previewSummary['would_skip'] }}</dd></div>
                </dl>
            </div>
        @endif

        @if($this->recentRollovers->isNotEmpty())
            <div class="rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                <h3 class="mb-3 text-sm font-semibold">Recent Session Rollover Executions</h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead>
                            <tr class="border-b border-gray-200 dark:border-gray-700">
                                <th class="py-2 pr-3">ID</th>
                                <th class="py-2 pr-3">Source -> Target</th>
                                <th class="py-2 pr-3">Campus</th>
                                <th class="py-2 pr-3">Promoted</th>
                                <th class="py-2 pr-3">Detained</th>
                                <th class="py-2 pr-3">Alumni</th>
                                <th class="py-2">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($this->recentRollovers as $rollover)
                                <tr class="border-b border-gray-100 dark:border-gray-800">
                                    <td class="py-1.5 pr-3">#{{ $rollover->id }}</td>
                                    <td class="py-1.5 pr-3">{{ $rollover->sourceSession?->session_code }} -> {{ $rollover->targetSession?->session_code }}</td>
                                    <td class="py-1.5 pr-3">{{ $rollover->campus?->code ?? 'ALL' }}</td>
                                    <td class="py-1.5 pr-3">{{ $rollover->promoted_count }}</td>
                                    <td class="py-1.5 pr-3">{{ $rollover->detained_count }}</td>
                                    <td class="py-1.5 pr-3">{{ $rollover->alumni_count }}</td>
                                    <td class="py-1.5 font-mono">{{ $rollover->status }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
</x-filament-panels::page>
