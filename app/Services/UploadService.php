<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\Token;
use InvalidArgumentException;
use PDO;
use RuntimeException;

final class UploadService
{
    public const MAX_BYTES = 10485760; // 10 MB

    public function __construct(
        private readonly PDO $pdo,
        private readonly EntitlementService $entitlement,
        private readonly AuditService $audit,
        private readonly string $storageUploadsDir
    ) {
    }

    /**
     * @param array{name: string, tmp_name: string, size: int, error: int} $file
     */
    public function storePdf(int $businessId, int $userId, string $actorRole, array $file, ?int $invoiceId = null): int
    {
        $this->assertUserVerified($userId);
        $this->entitlement->require($businessId, 'uploads.manage');

        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('File upload failed.');
        }

        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > self::MAX_BYTES) {
            throw new InvalidArgumentException('Uploaded PDF must be between 1 byte and 10 MB.');
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_file($tmpPath)) {
            throw new InvalidArgumentException('Uploaded temporary file not found.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmpPath);
        if ($mime !== 'application/pdf') {
            throw new InvalidArgumentException('Only PDF files are permitted (MIME verified).');
        }

        $fh = fopen($tmpPath, 'rb');
        $header = $fh !== false ? fread($fh, 5) : '';
        if ($fh !== false) {
            fclose($fh);
        }
        if ($header !== '%PDF-') {
            throw new InvalidArgumentException('Invalid PDF file signature.');
        }

        $storedName = Token::generate(16) . '.pdf';
        $relativePath = 'business_' . $businessId . '/' . $storedName;
        $fullPath = rtrim($this->storageUploadsDir, '/') . '/' . $relativePath;
        $dir = dirname($fullPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }

        if (!copy($tmpPath, $fullPath)) {
            throw new RuntimeException('Failed to persist uploaded document.');
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO uploaded_documents (
                business_id, invoice_id, original_name, stored_name, mime_type, file_size, uploaded_by_user_id
            ) VALUES (
                :business_id, :invoice_id, :original_name, :stored_name, :mime_type, :file_size, :user_id
            )'
        );
        $stmt->execute([
            'business_id' => $businessId,
            'invoice_id' => $invoiceId,
            'original_name' => substr(basename((string) ($file['name'] ?? 'document.pdf')), 0, 255),
            'stored_name' => $relativePath,
            'mime_type' => $mime,
            'file_size' => $size,
            'user_id' => $userId,
        ]);
        $docId = (int) $this->pdo->lastInsertId();

        $this->audit->record(
            $businessId,
            $userId,
            $actorRole,
            'document.uploaded',
            'uploaded_document',
            $docId,
            null,
            ['file_size' => $size]
        );

        return $docId;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listForBusiness(int $businessId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM uploaded_documents WHERE business_id = :business_id ORDER BY id DESC'
        );
        $stmt->execute(['business_id' => $businessId]);
        return $stmt->fetchAll();
    }

    /**
     * @return array{record: array<string, mixed>, bytes: string}
     */
    public function getDocumentForDownload(int $businessId, int $documentId): array
    {
        $this->entitlement->require($businessId, 'uploads.manage');

        $stmt = $this->pdo->prepare(
            'SELECT * FROM uploaded_documents WHERE id = :id AND business_id = :business_id LIMIT 1'
        );
        $stmt->execute(['id' => $documentId, 'business_id' => $businessId]);
        $doc = $stmt->fetch();
        if (!$doc) {
            throw new RuntimeException('Document not found.');
        }

        $fullPath = rtrim($this->storageUploadsDir, '/') . '/' . ltrim((string) $doc['stored_name'], '/');
        if (!is_file($fullPath)) {
            throw new RuntimeException('Stored document file is missing.');
        }

        $bytes = file_get_contents($fullPath);
        if ($bytes === false) {
            throw new RuntimeException('Failed to read document.');
        }

        return ['record' => $doc, 'bytes' => $bytes];
    }

    private function assertUserVerified(int $userId): void
    {
        $stmt = $this->pdo->prepare('SELECT email_verified_at FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch();
        if (!$row || empty($row['email_verified_at'])) {
            throw new RuntimeException('Email verification is required for document uploads.');
        }
    }
}
