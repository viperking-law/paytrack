<?php

declare(strict_types=1);

namespace App\Controllers\Settings;

use App\Controllers\BaseController;
use App\Core\Database;
use App\Helpers\View;
use App\Models\BusinessRepository;
use App\Models\UserRepository;
use App\Models\VatProfileRepository;
use App\Services\AuditService;
use App\Services\VatProfileService;
use Throwable;

final class SettingsController extends BaseController
{
    public function showProfile(): string
    {
        $pdo = Database::connection();
        $user = (new UserRepository($pdo))->findById((int) $_SESSION['user_id']);

        return View::render('settings/profile', [
            'title' => 'Profile Settings — PayTrack',
            'user' => $user,
            'flashes' => $this->pullFlashes(),
        ], 'layouts/app');
    }

    public function updateProfile(): string
    {
        $name = trim((string) ($_POST['name'] ?? ''));
        if ($name === '' || mb_strlen($name, 'UTF-8') > 120) {
            $this->flash('danger', 'Name is required and must be at most 120 characters.');
            return $this->redirect('/settings/profile');
        }

        $pdo = Database::connection();
        (new UserRepository($pdo))->updateProfile((int) $_SESSION['user_id'], $name);
        $_SESSION['user_name'] = $name;

        $this->flash('success', 'Profile updated.');
        return $this->redirect('/settings/profile');
    }

    public function showBusiness(): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        $repo = new BusinessRepository($pdo);

        return View::render('settings/business', [
            'title' => 'Business Settings — PayTrack',
            'business' => $repo->findById($businessId),
            'settings' => $repo->getSettings($businessId),
            'flashes' => $this->pullFlashes(),
        ], 'layouts/app');
    }

    public function updateBusiness(): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        $name = trim((string) ($_POST['name'] ?? ''));
        if ($name === '') {
            $this->flash('danger', 'Business name is required.');
            return $this->redirect('/settings/business');
        }

        $repo = new BusinessRepository($pdo);
        $repo->updateBusinessDetails($businessId, [
            'name' => $name,
            'legal_name' => trim((string) ($_POST['legal_name'] ?? '')) ?: null,
            'kvk_number' => trim((string) ($_POST['kvk_number'] ?? '')) ?: null,
            'vat_number' => trim((string) ($_POST['vat_number'] ?? '')) ?: null,
            'email' => trim((string) ($_POST['email'] ?? '')) ?: null,
            'phone' => trim((string) ($_POST['phone'] ?? '')) ?: null,
            'address_line1' => trim((string) ($_POST['address_line1'] ?? '')) ?: null,
            'address_line2' => trim((string) ($_POST['address_line2'] ?? '')) ?: null,
            'postal_code' => trim((string) ($_POST['postal_code'] ?? '')) ?: null,
            'city' => trim((string) ($_POST['city'] ?? '')) ?: null,
            'timezone' => trim((string) ($_POST['timezone'] ?? 'Europe/Amsterdam')) ?: 'Europe/Amsterdam',
            'iban' => trim((string) ($_POST['iban'] ?? '')) ?: null,
        ]);

        $prefix = trim((string) ($_POST['invoice_prefix'] ?? 'INV')) ?: 'INV';
        $terms = max(0, min(365, (int) ($_POST['default_payment_terms_days'] ?? 14)));
        $repo->updateSettings($businessId, [
            'invoice_prefix' => substr($prefix, 0, 16),
            'default_payment_terms_days' => $terms,
            'default_footer_note' => trim((string) ($_POST['default_footer_note'] ?? '')) ?: null,
        ]);

        $this->flash('success', 'Business settings saved.');
        return $this->redirect('/settings/business');
    }

    public function showVatProfiles(): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        $profiles = (new VatProfileRepository($pdo))->listForBusiness($businessId);

        return View::render('settings/vat', [
            'title' => 'VAT Profile — PayTrack',
            'profiles' => $profiles,
            'korStatement' => VatProfileService::KOR_CONFIRMATION_STATEMENT,
            'flashes' => $this->pullFlashes(),
        ], 'layouts/app');
    }

    public function createVatProfile(): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        $service = new VatProfileService(
            $pdo,
            new VatProfileRepository($pdo),
            new AuditService($pdo)
        );

        try {
            $service->createProfile(
                $businessId,
                (int) $_SESSION['user_id'],
                (string) ($_SESSION['user_role'] ?? 'user'),
                [
                    'profile_type' => (string) ($_POST['profile_type'] ?? ''),
                    'vat_number' => $_POST['vat_number'] ?? null,
                    'effective_from' => (string) ($_POST['effective_from'] ?? ''),
                    'effective_to' => $_POST['effective_to'] ?? null,
                    'kor_confirmed' => !empty($_POST['kor_confirmed']),
                    'exempt_statement' => $_POST['exempt_statement'] ?? null,
                ]
            );
            $this->flash('success', 'VAT profile added.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        return $this->redirect('/settings/vat');
    }
}
