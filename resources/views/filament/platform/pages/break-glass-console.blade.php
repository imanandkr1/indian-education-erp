<x-filament-panels::page>
    <div class="space-y-6">
        <div class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100">
            Every Break-Glass diagnostic token requires a ticket reference and justification, expires within 60 minutes,
            is stored strictly as a SHA-256 hash, and writes immutable audit rows to both Central and Tenant audit logs.
        </div>

        <form wire:submit="issueToken" class="space-y-4">
            {{ $this->form }}

            <div>
                <x-filament::button type="submit" color="danger">
                    Issue Audited Break-Glass Token
                </x-filament::button>
            </div>
        </form>

        @if($issuedPlainToken)
            <div class="rounded-lg border border-gray-300 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-900">
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">One-Time Diagnostic Token (Not Stored in Plaintext)</p>
                <code class="mt-2 block break-all text-sm font-mono">{{ $issuedPlainToken }}</code>
            </div>
        @endif
    </div>
</x-filament-panels::page>
