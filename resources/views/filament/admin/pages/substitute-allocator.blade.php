<x-filament-panels::page>
    <div class="space-y-6">
        <div class="rounded-lg border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900 dark:border-blue-800 dark:bg-blue-950 dark:text-blue-100">
            The Configurable Substitute Allocator ranks eligible free teachers by same-subject competency, same-unit familiarity, and low daily/weekly load while enforcing leave exclusions, time-overlap protection, and workload caps.
        </div>

        <form wire:submit="loadCandidates" class="space-y-4">
            {{ $this->form }}

            <div class="flex flex-wrap gap-3">
                <x-filament::button type="submit" color="primary">
                    Rank Eligible Substitutes
                </x-filament::button>

                <x-filament::button type="button" color="gray" wire:click="saveAllocatorRules">
                    Save Campus Rules &amp; Weights
                </x-filament::button>
            </div>
        </form>

        @if($rankingError)
            <div class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-900 dark:border-red-800 dark:bg-red-950 dark:text-red-100">
                {{ $rankingError }}
            </div>
        @endif

        @if($rankedCandidates !== [])
            <div class="rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                <h3 class="mb-3 text-sm font-semibold">Ranked Eligible Teachers</h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead>
                            <tr class="border-b border-gray-200 dark:border-gray-700">
                                <th class="py-2 pr-3">Score</th>
                                <th class="py-2 pr-3">Staff</th>
                                <th class="py-2 pr-3">Same Subject</th>
                                <th class="py-2 pr-3">Same Class/Unit</th>
                                <th class="py-2 pr-3">Daily Load (Sub)</th>
                                <th class="py-2 pr-3">Weekly Load (Sub)</th>
                                <th class="py-2">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rankedCandidates as $candidate)
                                <tr class="border-b border-gray-100 dark:border-gray-800">
                                    <td class="py-2 pr-3 font-bold text-primary-600">{{ $candidate['score'] }}</td>
                                    <td class="py-2 pr-3">
                                        <span class="font-medium">{{ $candidate['full_name'] }}</span>
                                        <span class="text-gray-500">({{ $candidate['staff_code'] }})</span>
                                    </td>
                                    <td class="py-2 pr-3">{{ $candidate['same_subject'] ? 'Yes' : 'No' }}</td>
                                    <td class="py-2 pr-3">{{ $candidate['same_unit'] ? 'Yes' : 'No' }}</td>
                                    <td class="py-2 pr-3">{{ $candidate['daily_load'] }} ({{ $candidate['daily_substitutions'] }})</td>
                                    <td class="py-2 pr-3">{{ $candidate['weekly_load'] }} ({{ $candidate['weekly_substitutions'] }})</td>
                                    <td class="py-2">
                                        <x-filament::button
                                            type="button"
                                            size="xs"
                                            color="success"
                                            wire:click="assignSubstitute({{ $candidate['staff_member_id'] }})"
                                        >
                                            1-Click Assign
                                        </x-filament::button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <div class="rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
            <h3 class="mb-3 text-sm font-semibold">Substitutions for {{ $substitution_date ?? 'Selected Date' }}</h3>
            @if($this->dateSubstitutions->isEmpty())
                <p class="text-xs text-gray-500">No substitutions recorded for this campus and date.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead>
                            <tr class="border-b border-gray-200 dark:border-gray-700">
                                <th class="py-2 pr-3">Slot</th>
                                <th class="py-2 pr-3">Original Teacher</th>
                                <th class="py-2 pr-3">Substitute Teacher</th>
                                <th class="py-2 pr-3">Status</th>
                                <th class="py-2">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($this->dateSubstitutions as $assignment)
                                <tr class="border-b border-gray-100 dark:border-gray-800">
                                    <td class="py-2 pr-3">
                                        P{{ $assignment->timetableSlot?->period_number }} —
                                        {{ $assignment->timetableSlot?->section?->academicUnit?->name }}
                                        {{ $assignment->timetableSlot?->section?->name }}
                                        ({{ $assignment->timetableSlot?->subject?->name }})
                                    </td>
                                    <td class="py-2 pr-3">{{ $assignment->originalStaff?->full_name }}</td>
                                    <td class="py-2 pr-3 font-medium">{{ $assignment->substituteStaff?->full_name }}</td>
                                    <td class="py-2 pr-3 font-mono">{{ $assignment->status }}</td>
                                    <td class="py-2">
                                        @if($assignment->status === 'assigned')
                                            <x-filament::button
                                                type="button"
                                                size="xs"
                                                color="danger"
                                                wire:click="cancelAssignment({{ $assignment->id }})"
                                            >
                                                Cancel Assignment
                                            </x-filament::button>
                                        @else
                                            <span class="text-gray-400">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</x-filament-panels::page>
