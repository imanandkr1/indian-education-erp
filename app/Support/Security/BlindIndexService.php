<?php

declare(strict_types=1);

namespace App\Support\Security;

use InvalidArgumentException;
use RuntimeException;

/**
 * Deterministic versioned HMAC-SHA256 blind index generator for searchable/unique
 * encrypted PII fields (`apaar_id`, `pan_number`).
 *
 * Exposes both:
 *  - generate()    => 'v1:<64-char hex>' (tagged versioned string)
 *  - generateHex() => '<64-char hex>'    (raw 64-char hex for CHAR(64) *_hash columns)
 */
class BlindIndexService
{
    /**
     * Generate a version-tagged HMAC-SHA256 blind index (`v1:<64-char hex>`).
     */
    public function generate(string $value, string $version = 'v1'): string
    {
        return $version.':'.$this->generateHex($value, $version);
    }

    /**
     * Generate a deterministic raw 64-character lowercase hexadecimal HMAC-SHA256 digest
     * suitable for `CHAR(64)` blind-index database columns (`*_hash`).
     */
    public function generateHex(string $value, string $version = 'v1'): string
    {
        $canonical = mb_strtolower(trim($value), 'UTF-8');

        if ($canonical === '') {
            throw new InvalidArgumentException('BlindIndexService cannot hash an empty value.');
        }

        $pepper = $this->resolvePepper($version);

        return hash_hmac('sha256', $canonical, $pepper);
    }

    /**
     * Compare a plaintext candidate value against a stored blind index digest
     * (accepts either tagged `v1:<hex>` or raw 64-char hex).
     */
    public function matches(string $candidateValue, string $storedIndex): bool
    {
        if (str_contains($storedIndex, ':')) {
            [$version] = explode(':', $storedIndex, 2);

            return hash_equals($storedIndex, $this->generate($candidateValue, $version));
        }

        return hash_equals($storedIndex, $this->generateHex($candidateValue, 'v1'));
    }

    private function resolvePepper(string $version): string
    {
        $pepper = match ($version) {
            'v1' => config('erp.blind_index_key_v1'),
            'v2' => config('erp.blind_index_key_v2'),
            default => throw new InvalidArgumentException("Unsupported blind index key version [{$version}]."),
        };

        if (!is_string($pepper) || trim($pepper) === '') {
            throw new RuntimeException("Blind index key for version [{$version}] is not configured.");
        }

        return $pepper;
    }
}
