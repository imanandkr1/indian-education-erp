<?php

declare(strict_types=1);

use App\Support\Casts\EncryptedPaisaCast;
use Illuminate\Database\Eloquent\Model;

/**
 * EncryptedPaisaCast Unit Tests
 *
 * Verifies that the EncryptedPaisaCast correctly:
 *  - Encrypts integer paisa values to ciphertext strings (set)
 *  - Decrypts ciphertext back to integer paisa values (get)
 *  - Passes null values through cleanly
 *  - Rejects float values with InvalidArgumentException
 *  - Rejects non-numeric strings with InvalidArgumentException
 *
 * AGENTS.md Rule 3: Encrypted salary / monetary PII is stored as TEXT.
 * FLOAT values must NEVER be passed to monetary cast fields.
 *
 * Run: php artisan test --filter=EncryptedPaisaCastTest
 */
function makeCastContext(): array
{
    // Minimal mock model and attribute context for CastsAttributes contract.
    $model = new class extends Model {};

    return [$model, 'salary_paisa', []];
}

describe('EncryptedPaisaCast — set() (encrypt)', function () {

    it('encrypts a positive integer paisa value and returns a non-empty string', function () {
        $cast = new EncryptedPaisaCast;
        [$model, $key, $attrs] = makeCastContext();

        $result = $cast->set($model, $key, 50000, $attrs);

        expect($result)->toBeString()->not->toBeEmpty();
        // Ciphertext should not equal the original value
        expect($result)->not->toBe('50000');
    });

    it('returns null when given null', function () {
        $cast = new EncryptedPaisaCast;
        [$model, $key, $attrs] = makeCastContext();

        $result = $cast->set($model, $key, null, $attrs);

        expect($result)->toBeNull();
    });

    it('accepts numeric string and coerces to integer', function () {
        $cast = new EncryptedPaisaCast;
        [$model, $key, $attrs] = makeCastContext();

        // Purely numeric strings (e.g. from JSON) are allowed
        $result = $cast->set($model, $key, '75000', $attrs);

        expect($result)->toBeString()->not->toBeEmpty();
    });

    it('throws InvalidArgumentException for a float value', function () {
        $cast = new EncryptedPaisaCast;
        [$model, $key, $attrs] = makeCastContext();

        expect(fn () => $cast->set($model, $key, 500.50, $attrs))
            ->toThrow(InvalidArgumentException::class, 'float values are not allowed');
    });

    it('throws InvalidArgumentException for a non-numeric string', function () {
        $cast = new EncryptedPaisaCast;
        [$model, $key, $attrs] = makeCastContext();

        expect(fn () => $cast->set($model, $key, 'abc', $attrs))
            ->toThrow(InvalidArgumentException::class);
    });

    it('throws InvalidArgumentException for an array', function () {
        $cast = new EncryptedPaisaCast;
        [$model, $key, $attrs] = makeCastContext();

        expect(fn () => $cast->set($model, $key, [1000], $attrs))
            ->toThrow(InvalidArgumentException::class);
    });

});

describe('EncryptedPaisaCast — get() (decrypt)', function () {

    it('decrypts ciphertext and returns the original integer paisa value', function () {
        $cast = new EncryptedPaisaCast;
        [$model, $key, $attrs] = makeCastContext();

        $originalPaisa = 125000;
        $ciphertext = $cast->set($model, $key, $originalPaisa, $attrs);

        $decrypted = $cast->get($model, $key, $ciphertext, $attrs);

        expect($decrypted)->toBe($originalPaisa);
    });

    it('returns null when given null', function () {
        $cast = new EncryptedPaisaCast;
        [$model, $key, $attrs] = makeCastContext();

        $result = $cast->get($model, $key, null, $attrs);

        expect($result)->toBeNull();
    });

    it('round-trips zero paisa correctly', function () {
        $cast = new EncryptedPaisaCast;
        [$model, $key, $attrs] = makeCastContext();

        $ciphertext = $cast->set($model, $key, 0, $attrs);
        $decrypted = $cast->get($model, $key, $ciphertext, $attrs);

        expect($decrypted)->toBe(0);
    });

    it('round-trips large paisa values (crore-level salary)', function () {
        $cast = new EncryptedPaisaCast;
        [$model, $key, $attrs] = makeCastContext();

        // 10 lakh salary = 10,00,000 rupees = 1,00,000,000 paisa
        $paisa = 100_000_000;
        $ciphertext = $cast->set($model, $key, $paisa, $attrs);
        $decrypted = $cast->get($model, $key, $ciphertext, $attrs);

        expect($decrypted)->toBe($paisa);
    });

});
