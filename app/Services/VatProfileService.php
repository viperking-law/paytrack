<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\VatProfileRepository;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;

final class VatProfileService
{
    public const KOR_CONFIRMATION_VERSION = '2026-01-pending-verification';

    /**
     * Placeholder wording until docs/dutch_tax_compliance.md is verified.
     */
    public const KOR_CONFIRMATION_STATEMENT =
        'PENDING VERIFICATION: I confirm that this business participates in the Dutch Small Business Scheme (KOR), '
        . 'the effective start date is accurate, and the business will not charge VAT on qualifying supplies under this scheme.';

    public const DEFAULT_EXEMPT_STATEMENT =
        'PENDING VERIFICATION: Supply exempt from VAT under applicable Dutch VAT exemption rules.';

    public function __construct(
        private readonly PDO $pdo,
        private readonly VatProfileRepository $profiles,
        private readonly AuditService $audit
    ) {
    }

    /**
     * Create a new non-overlapping VAT profile for a business.
     *
     * @param array{
     *   profile_type: string,
     *   vat_number?: string|null,
     *   effective_from: string,
     *   effective_to?: string|null,
     *   kor_confirmed?: bool,
     *   exempt_statement?: string|null
     * } $data
     */
    public function createProfile(int $businessId, int $actorUserId, string $actorRole, array $data): int
    {
        $profileType = (string) ($data['profile_type'] ?? '');
        if (!in_array($profileType, ['standard', 'kor', 'exempt'], true)) {
            throw new InvalidArgumentException('Invalid VAT profile type.');
        }

        $effectiveFrom = trim((string) ($data['effective_from'] ?? ''));
        $effectiveTo = isset($data['effective_to']) && trim((string) $data['effective_to']) !== ''
            ? trim((string) $data['effective_to'])
            : null;

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $effectiveFrom) !== 1) {
            throw new InvalidArgumentException('Effective from date must be YYYY-MM-DD.');
        }
        if ($effectiveTo !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $effectiveTo) !== 1) {
            throw new InvalidArgumentException('Effective to date must be YYYY-MM-DD.');
        }
        if ($effectiveTo !== null && $effectiveTo < $effectiveFrom) {
            throw new InvalidArgumentException('Effective to date cannot precede effective from date.');
        }

        $vatNumber = isset($data['vat_number']) ? trim((string) $data['vat_number']) : null;
        if ($vatNumber === '') {
            $vatNumber = null;
        }

        if ($profileType === 'standard' && $vatNumber === null) {
            throw new InvalidArgumentException('Standard VAT profile requires a VAT number.');
        }

        $korConfirmed = false;
        $korConfirmedAt = null;
        $korVersion = null;
        if ($profileType === 'kor') {
            if (empty($data['kor_confirmed'])) {
                throw new InvalidArgumentException('Explicit KOR confirmation is required.');
            }
            $korConfirmed = true;
            $korConfirmedAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
            $korVersion = self::KOR_CONFIRMATION_VERSION;
        }

        $exemptStatement = null;
        if ($profileType === 'exempt') {
            $exemptStatement = trim((string) ($data['exempt_statement'] ?? ''));
            if ($exemptStatement === '') {
                $exemptStatement = self::DEFAULT_EXEMPT_STATEMENT;
            }
        }

        if ($this->profiles->hasOverlappingPeriod($businessId, $effectiveFrom, $effectiveTo)) {
            throw new InvalidArgumentException('VAT profile dates overlap an existing VAT profile for this business.');
        }

        $id = $this->profiles->create($businessId, [
            'profile_type' => $profileType,
            'vat_number' => $vatNumber,
            'effective_from' => $effectiveFrom,
            'effective_to' => $effectiveTo,
            'kor_confirmed' => $korConfirmed ? 1 : 0,
            'kor_confirmed_at' => $korConfirmedAt,
            'kor_confirmation_version' => $korVersion,
            'exempt_statement' => $exemptStatement,
        ]);

        $this->audit->record(
            $businessId,
            $actorUserId,
            $actorRole,
            'vat_profile.created',
            'business_vat_profile',
            $id,
            null,
            [
                'profile_type' => $profileType,
                'effective_from' => $effectiveFrom,
                'effective_to' => $effectiveTo,
                'kor_confirmed' => $korConfirmed,
                'kor_confirmation_version' => $korVersion,
            ]
        );

        return $id;
    }
}
