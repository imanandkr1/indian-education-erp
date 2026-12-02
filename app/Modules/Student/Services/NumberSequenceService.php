<?php

declare(strict_types=1);

namespace App\Modules\Student\Services;

use App\Modules\Student\Models\Tenant\AdmissionApplication;
use App\Modules\Student\Models\Tenant\CertificateIssue;
use App\Modules\Student\Models\Tenant\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Concurrency-safe sequential code generator scoped to active Tenant DB
 * (`APP-*`, `ADM-*`, `SR-*`, `CERT-*`).
 *
 * Safeguard #3: Acquires a tenant-scoped MySQL advisory lock inside transaction boundaries
 * so parallel admissions, queued bulk import chunks, or concurrent TC requests never collide.
 */
class NumberSequenceService
{
    public function nextApplicationNumber(?int $year = null): string
    {
        $yr = $year ?? (int) now()->format('Y');

        return $this->nextForModel(
            sequenceKey: "app_{$yr}",
            prefix: "APP-{$yr}-",
            modelClass: AdmissionApplication::class,
            column: 'application_number',
        );
    }

    public function nextAdmissionNumber(?int $year = null): string
    {
        $yr = $year ?? (int) now()->format('Y');

        return $this->nextForModel(
            sequenceKey: "adm_{$yr}",
            prefix: "ADM-{$yr}-",
            modelClass: Student::class,
            column: 'admission_number',
        );
    }

    public function nextSrNumber(?int $year = null): string
    {
        $yr = $year ?? (int) now()->format('Y');

        return $this->nextForModel(
            sequenceKey: "sr_{$yr}",
            prefix: "SR-{$yr}-",
            modelClass: Student::class,
            column: 'sr_number',
        );
    }

    public function nextCertificateSerial(string $certificateType, ?int $year = null): string
    {
        $yr = $year ?? (int) now()->format('Y');
        $tag = match ($certificateType) {
            'tc' => 'TC',
            'bonafide' => 'BON',
            'character' => 'CHR',
            'id_card' => 'IDC',
            default => strtoupper(substr($certificateType, 0, 3)),
        };

        return $this->nextForModel(
            sequenceKey: "cert_{$tag}_{$yr}",
            prefix: "CERT-{$tag}-{$yr}-",
            modelClass: CertificateIssue::class,
            column: 'serial_number',
        );
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private function nextForModel(string $sequenceKey, string $prefix, string $modelClass, string $column): string
    {
        $tenantPart = tenancy()->initialized ? (string) tenant('id') : 'default';
        $lockName = substr('ierp_seq_'.hash('sha256', $tenantPart.'|'.$sequenceKey), 0, 60);

        $connection = DB::connection('tenant');
        $lockRow = $connection->selectOne('SELECT GET_LOCK(?, 10) AS acquired', [$lockName]);
        if ((int) ($lockRow->acquired ?? 0) !== 1) {
            throw new RuntimeException("Could not acquire sequence lock [{$sequenceKey}].");
        }

        try {
            return $connection->transaction(function () use ($prefix, $modelClass, $column): string {
                $usesSoftDeletes = in_array(SoftDeletes::class, class_uses_recursive($modelClass), true);
                $query = $usesSoftDeletes
                    ? $modelClass::query()->withoutGlobalScope(SoftDeletingScope::class)
                    : $modelClass::query();

                $existingValues = $query
                    ->where($column, 'like', $prefix.'%')
                    ->lockForUpdate()
                    ->pluck($column);

                $max = 0;
                $prefixLen = strlen($prefix);
                foreach ($existingValues as $val) {
                    $suffix = substr((string) $val, $prefixLen);
                    if (ctype_digit($suffix)) {
                        $num = (int) $suffix;
                        if ($num > $max) {
                            $max = $num;
                        }
                    }
                }

                $next = $max + 1;
                do {
                    $candidate = sprintf('%s%05d', $prefix, $next);
                    $existsQuery = $usesSoftDeletes
                        ? $modelClass::query()->withoutGlobalScope(SoftDeletingScope::class)
                        : $modelClass::query();
                    $exists = $existsQuery->where($column, $candidate)->exists();
                    if ($exists) {
                        $next++;
                    }
                } while ($exists);

                return $candidate;
            });
        } finally {
            $connection->selectOne('SELECT RELEASE_LOCK(?)', [$lockName]);
        }
    }
}
