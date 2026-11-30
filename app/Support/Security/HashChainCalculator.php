<?php

declare(strict_types=1);

namespace App\Support\Security;

use Carbon\CarbonInterface;

/**
 * Deterministic SHA-256 hash chain calculator for tamper-evident audit logs
 * (`audit_logs` and `platform_audit_logs`).
 */
class HashChainCalculator
{
    public const GENESIS_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    /**
     * Compute the SHA-256 chain hash matching docs/09-security-architecture.md §3.1.
     *
     * Format: sha256(previous_hash | canonical_json | actor_id_or_system | occurred_at_utc_iso)
     *
     * @param  array<string, mixed>  $payload
     */
    public static function compute(
        string $previousHash,
        array $payload,
        int|string|null $actorId,
        CarbonInterface $occurredAt,
    ): string {
        $canonicalJson = self::canonicalJson($payload);
        $actorSegment = $actorId !== null ? (string) $actorId : 'system';
        $timestampSegment = $occurredAt->copy()->utc()->format('Y-m-d\TH:i:s\Z');

        $material = implode('|', [
            $previousHash,
            $canonicalJson,
            $actorSegment,
            $timestampSegment,
        ]);

        return hash('sha256', $material);
    }

    /**
     * Encode an array into canonical JSON with recursively sorted associative keys
     * so key ordering never alters SHA-256 verification across DB round-trips.
     *
     * @param  array<mixed>  $data
     */
    public static function canonicalJson(array $data): string
    {
        $normalized = self::sortRecursive($data);

        return json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private static function sortRecursive(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = self::sortRecursive($value);
            }
        }

        if (!array_is_list($data)) {
            ksort($data);
        }

        return $data;
    }
}
