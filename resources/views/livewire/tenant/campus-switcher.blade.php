<div class="flex items-center gap-2">
    @if($campuses->isNotEmpty())
        <label for="campus-switcher-select" class="sr-only">Active Campus</label>
        <select
            id="campus-switcher-select"
            wire:change="switchCampus($event.target.value)"
            class="rounded-lg border border-gray-300 bg-white px-2.5 py-1 text-xs font-medium text-gray-800 shadow-sm dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200"
        >
            @foreach($campuses as $campus)
                <option value="{{ $campus->id }}" @selected($campus->id === $activeCampusId)>
                    {{ $campus->name }} ({{ $campus->code }})
                </option>
            @endforeach
        </select>
    @endif
</div>
