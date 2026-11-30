<?php

declare(strict_types=1);

namespace App\Support\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;

/**
 * EncryptedPaisaCast
 *
 * Stores encrypted salary / monetary PII fields in a TEXT column.
 * Values are stored in paisa (smallest currency unit) as integers,
 * encrypted via Laravel's Crypt facade (AES-256-CBC + HMAC).
 *
 * Usage on a TEXT column:
 *   protected function casts(): array {
 *       return ['salary_paisa' => EncryptedPaisaCast::class];
 *   }
 *
 * Rules (AGENTS.md Rule 3):
 *  - NEVER use BIGINT for encrypted salary columns — ciphertext is a string.
 *  - NEVER store a float; always pass integer paisa values.
 *  - Non-encrypted monetary columns use plain BIGINT *_paisa columns.
 */
/**
 * @implements CastsAttributes<int|null, int|string|null>
 */
class EncryptedPaisaCast implements CastsAttributes
{
    /**
     * Decrypt the stored ciphertext and return the integer paisa value.
     *
     * @param  mixed  $value  raw ciphertext from the TEXT column
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?int
    {
        if ($value === null) {
            return null;
        }

        $decrypted = Crypt::decryptString((string) $value);

        return (int) $decrypted;
    }

    /**
     * Validate the input, then encrypt and return the ciphertext string
     * for storage in the TEXT column.
     *
     * @param  mixed  $value  integer paisa value to encrypt
     * @param  array<string, mixed>  $attributes
     * @return string|null ciphertext or null
     *
     * @throws InvalidArgumentException if a non-integer (e.g. float, string) is passed
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        // Reject floats explicitly — monetary values must be whole paisa integers.
        if (is_float($value)) {
            throw new InvalidArgumentException(
                "EncryptedPaisaCast [{$key}]: float values are not allowed. "
                .'Convert to integer paisa (multiply by 100) before assigning.'
            );
        }

        // Reject non-integer scalars (strings that aren't digit-only, booleans, arrays, etc.)
        if (!is_int($value)) {
            if (is_string($value) && ctype_digit($value)) {
                // Tolerate purely numeric strings (e.g. from JSON payload) — cast to int.
                $value = (int) $value;
            } else {
                throw new InvalidArgumentException(
                    "EncryptedPaisaCast [{$key}]: expected integer paisa value, got "
                    .get_debug_type($value).'.'
                );
            }
        }

        return Crypt::encryptString((string) $value);
    }
}
