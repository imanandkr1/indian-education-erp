<?php

declare(strict_types=1);

use App\Support\Logging\PiiScrubbingProcessor;
use Monolog\Level;
use Monolog\LogRecord;

/**
 * PiiScrubbingProcessor Unit Tests
 *
 * Verifies that the PII Scrubbing Monolog processor correctly redacts
 * sensitive data from log context, extra, and message fields.
 *
 * AGENTS.md Rule 4: Phone numbers, emails, Aadhaar, PAN, APAAR IDs,
 * bank details, tokens, and salary values must NEVER appear in logs.
 *
 * Run: php artisan test --filter=PiiScrubbingProcessorTest
 */
function makeLogRecord(
    string $message = 'Test log message',
    array $context = [],
    array $extra = [],
): LogRecord {
    return new LogRecord(
        datetime: new DateTimeImmutable,
        channel: 'testing',
        level: Level::Info,
        message: $message,
        context: $context,
        extra: $extra,
    );
}

describe('PiiScrubbingProcessor — context key scrubbing', function () {

    it('redacts the password key in context', function () {
        $processor = new PiiScrubbingProcessor;
        $record = makeLogRecord(context: ['password' => 'secret123', 'name' => 'Alice']);

        $result = $processor($record);

        expect($result->context['password'])->toBe('[REDACTED]');
        expect($result->context['name'])->toBe('Alice');
    });

    it('redacts token from context', function () {
        $processor = new PiiScrubbingProcessor;
        $record = makeLogRecord(context: ['token' => 'abc.def.ghi']);

        $result = $processor($record);

        expect($result->context['token'])->toBe('[REDACTED]');
    });

    it('redacts phone / mobile keys', function () {
        $processor = new PiiScrubbingProcessor;
        $record = makeLogRecord(context: [
            'phone' => '9876543210',
            'mobile' => '+919876543210',
        ]);

        $result = $processor($record);

        expect($result->context['phone'])->toBe('[REDACTED]');
        expect($result->context['mobile'])->toBe('[REDACTED]');
    });

    it('redacts email key from context', function () {
        $processor = new PiiScrubbingProcessor;
        $record = makeLogRecord(context: ['email' => 'student@school.in']);

        $result = $processor($record);

        expect($result->context['email'])->toBe('[REDACTED]');
    });

    it('redacts apaar_id and pan_number', function () {
        $processor = new PiiScrubbingProcessor;
        $record = makeLogRecord(context: [
            'apaar_id' => 'APAAR123456',
            'pan_number' => 'ABCDE1234F',
        ]);

        $result = $processor($record);

        expect($result->context['apaar_id'])->toBe('[REDACTED]');
        expect($result->context['pan_number'])->toBe('[REDACTED]');
    });

    it('redacts salary fields', function () {
        $processor = new PiiScrubbingProcessor;
        $record = makeLogRecord(context: ['salary_paisa' => 5000000]);

        $result = $processor($record);

        expect($result->context['salary_paisa'])->toBe('[REDACTED]');
    });

    it('passes through non-sensitive keys unchanged', function () {
        $processor = new PiiScrubbingProcessor;
        $record = makeLogRecord(context: [
            'user_id' => 42,
            'action' => 'login',
            'ip' => '192.168.1.1',
        ]);

        $result = $processor($record);

        expect($result->context['user_id'])->toBe(42);
        expect($result->context['action'])->toBe('login');
    });

    it('recursively scrubs nested arrays', function () {
        $processor = new PiiScrubbingProcessor;
        $record = makeLogRecord(context: [
            'user' => ['email' => 'test@example.com', 'name' => 'Bob'],
        ]);

        $result = $processor($record);

        expect($result->context['user']['email'])->toBe('[REDACTED]');
        expect($result->context['user']['name'])->toBe('Bob');
    });

});

describe('PiiScrubbingProcessor — message string scrubbing', function () {

    it('scrubs Indian mobile numbers from message (10-digit)', function () {
        $processor = new PiiScrubbingProcessor;
        $record = makeLogRecord(message: 'SMS sent to 9876543210 successfully.');

        $result = $processor($record);

        expect($result->message)->not->toContain('9876543210');
        expect($result->message)->toContain('[REDACTED]');
    });

    it('scrubs +91 prefixed mobile numbers from message', function () {
        $processor = new PiiScrubbingProcessor;
        $record = makeLogRecord(message: 'WhatsApp sent to +91 9876543210.');

        $result = $processor($record);

        expect($result->message)->not->toContain('9876543210');
    });

    it('scrubs email addresses from message', function () {
        $processor = new PiiScrubbingProcessor;
        $record = makeLogRecord(message: 'Email dispatched to parent@school.in for fee reminder.');

        $result = $processor($record);

        expect($result->message)->not->toContain('parent@school.in');
        expect($result->message)->toContain('[REDACTED]');
    });

    it('scrubs PAN card numbers from message', function () {
        $processor = new PiiScrubbingProcessor;
        $record = makeLogRecord(message: 'Staff PAN ABCDE1234F verified.');

        $result = $processor($record);

        expect($result->message)->not->toContain('ABCDE1234F');
    });

    it('leaves non-PII messages untouched', function () {
        $processor = new PiiScrubbingProcessor;
        $message = 'Fee receipt generated for student ID 12345 in class X-A.';
        $record = makeLogRecord(message: $message);

        $result = $processor($record);

        expect($result->message)->toBe($message);
    });

});
