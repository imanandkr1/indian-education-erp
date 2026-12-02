<?php

declare(strict_types=1);

namespace App\Modules\Student\Services;

use App\Modules\Student\Models\Tenant\Student;
use App\Modules\Student\Models\Tenant\StudentDocument;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Tenant-isolated Private S3 Document Vault (`tenant_s3` -> `tenants/{tenant_id}/...`).
 *
 * Enforces strict MIME allowlist (PDF, JPG, PNG, DOCX), blocks executables/HTML/SVG,
 * and ensures uploaded student documents never land on `public`.
 */
class DocumentVaultService
{
    private const MAX_BYTES = 10 * 1024 * 1024;

    /**
     * @var array<string, string>
     */
    private const ALLOWED_MIME_EXTENSIONS = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/jpg' => 'jpg',
        'image/png' => 'png',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
    ];

    public function storeStudentDocument(
        Student $student,
        string $documentType,
        string $originalFilename,
        string $mimeType,
        string $contents,
        ?int $verifiedByUserId = null,
    ): StudentDocument {
        $normalizedMime = strtolower(trim($mimeType));
        if (!isset(self::ALLOWED_MIME_EXTENSIONS[$normalizedMime])) {
            throw new InvalidArgumentException("File MIME type [{$mimeType}] is not allowed in the Student Document Vault.");
        }

        $sizeBytes = strlen($contents);
        if ($sizeBytes === 0 || $sizeBytes > self::MAX_BYTES) {
            throw new InvalidArgumentException('Document file size must be between 1 byte and 10 MB.');
        }

        $safeExt = self::ALLOWED_MIME_EXTENSIONS[$normalizedMime];
        $safeType = Str::slug($documentType, '_');
        $relativePath = sprintf('documents/students/%d/%s_%s.%s', $student->id, $safeType, Str::uuid()->toString(), $safeExt);

        Storage::disk('tenant_s3')->put($relativePath, $contents, ['visibility' => 'private']);

        /** @var StudentDocument */
        return StudentDocument::query()->create([
            'student_id' => $student->id,
            'document_type' => $safeType,
            'original_filename' => mb_substr(basename($originalFilename), 0, 180),
            's3_path' => $relativePath,
            'mime_type' => $normalizedMime,
            'file_size_bytes' => $sizeBytes,
            'verified_by_user_id' => $verifiedByUserId,
            'verified_at' => $verifiedByUserId !== null ? now() : null,
        ]);
    }

    public function storeStudentPhoto(Student $student, string $mimeType, string $contents): string
    {
        $normalizedMime = strtolower(trim($mimeType));
        $ext = match ($normalizedMime) {
            'image/jpeg', 'image/jpg' => 'jpg',
            'image/png' => 'png',
            default => throw new InvalidArgumentException("Unsupported student photo MIME type [{$mimeType}]. Only JPEG and PNG allowed."),
        };

        $relativePath = sprintf('documents/students/%d/photo_%s.%s', $student->id, Str::uuid()->toString(), $ext);
        Storage::disk('tenant_s3')->put($relativePath, $contents, ['visibility' => 'private']);

        $student->update(['photo_s3_path' => $relativePath]);

        return $relativePath;
    }

    public function temporaryDownloadUrl(string $s3Path, int $ttlMinutes = 10): string
    {
        $disk = Storage::disk('tenant_s3');

        try {
            return $disk->temporaryUrl($s3Path, now()->addMinutes($ttlMinutes));
        } catch (\RuntimeException) {
            return $disk->url($s3Path);
        }
    }
}
