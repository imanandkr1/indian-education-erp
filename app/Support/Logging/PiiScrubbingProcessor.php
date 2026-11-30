<?php

declare(strict_types=1);

namespace App\Support\Logging;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * PiiScrubbingProcessor
 *
 * Monolog processor that redacts Personally Identifiable Information (PII)
 * from log records before they are written to any log sink.
 *
 * Scrubs the following:
 *  - Log context/extra keys matching sensitive field names (password, token,
 *    phone, mobile, email, apaar_id, pan_number, bank_account, ifsc, salary,
 *    address, aadhaar, aadhar, secret, api_key, blind_index_key, etc.)
 *  - Indian mobile numbers in log messages (10-digit, +91 prefix variants)
 *  - Email addresses in log messages
 *  - PAN card numbers in log messages (ABCDE1234F pattern)
 *
 * AGENTS.md Rule 4: NEVER log phone numbers, emails, Aadhaar, PAN, APAAR,
 * bank details, tokens, or salary values in application logs.
 */
class PiiScrubbingProcessor implements ProcessorInterface
{
    private const REDACTED = '[REDACTED]';

    /**
     * Sensitive keys to redact from log context/extra arrays.
     * Keys are matched case-insensitively after normalizing to lowercase.
     *
     * @var list<string>
     */
    private const SENSITIVE_KEYS = [
        'password',
        'password_confirmation',
        'token',
        'secret',
        'api_key',
        'api_secret',
        'blind_index_key',
        'blind_index_key_v1',
        'phone',
        'mobile',
        'phone_number',
        'mobile_number',
        'email',
        'email_address',
        'apaar_id',
        'apaar_id_hash',
        'pan_number',
        'pan_number_hash',
        'bank_account',
        'bank_account_number',
        'ifsc',
        'ifsc_code',
        'salary',
        'salary_paisa',
        'address',
        'street_address',
        'aadhaar',
        'aadhar',
        'aadhaar_number',
        'aadhar_number',
        'remember_token',
        'access_token',
        'refresh_token',
        'authorization',
    ];

    /**
     * Regex patterns for PII detected inline in log message strings.
     *
     * @var array<string, string>
     */
    private const MESSAGE_PATTERNS = [
        // Indian mobile: +91-XXXXXXXXXX, 0XXXXXXXXXX, or 10-digit standalone
        'indian_mobile' => '/(?:\+91[\s\-]?|0)?[6-9]\d{9}/',
        // Email address
        'email' => '/[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}/',
        // PAN card: AAAAA9999A format (5 letters, 4 digits, 1 letter)
        'pan_card' => '/\b[A-Z]{5}[0-9]{4}[A-Z]\b/',
    ];

    /**
     * Process a log record and scrub PII from context, extra, and message.
     */
    public function __invoke(LogRecord $record): LogRecord
    {
        $context = $this->scrubArray($record->context);
        $extra = $this->scrubArray($record->extra);
        $message = $this->scrubMessage($record->message);

        return $record->with(
            message: $message,
            context: $context,
            extra: $extra,
        );
    }

    /**
     * Recursively scrub an associative array, redacting sensitive keys.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function scrubArray(array $data): array
    {
        $scrubbed = [];

        foreach ($data as $key => $value) {
            if ($this->isSensitiveKey((string) $key)) {
                $scrubbed[$key] = self::REDACTED;
            } elseif (is_array($value)) {
                $scrubbed[$key] = $this->scrubArray($value);
            } elseif (is_string($value)) {
                $scrubbed[$key] = $this->scrubMessage($value);
            } else {
                $scrubbed[$key] = $value;
            }
        }

        return $scrubbed;
    }

    /**
     * Scrub PII patterns from a free-text message string.
     */
    private function scrubMessage(string $message): string
    {
        foreach (self::MESSAGE_PATTERNS as $pattern) {
            $message = preg_replace($pattern, self::REDACTED, $message) ?? $message;
        }

        return $message;
    }

    /**
     * Check if a key name matches the sensitive keys list (case-insensitive).
     */
    private function isSensitiveKey(string $key): bool
    {
        $normalizedKey = strtolower($key);

        foreach (self::SENSITIVE_KEYS as $sensitiveKey) {
            if ($normalizedKey === $sensitiveKey) {
                return true;
            }
        }

        return false;
    }
}
