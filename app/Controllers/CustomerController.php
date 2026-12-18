<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Helpers\View;
use App\Models\CustomerRepository;

final class CustomerController extends BaseController
{
    public function index(): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        $search = (string) ($_GET['q'] ?? '');
        $customers = (new CustomerRepository($pdo))->listForBusiness($businessId, $search);

        return View::render('customers/index', [
            'title' => 'Customers — PayTrack',
            'customers' => $customers,
            'search' => $search,
            'flashes' => $this->pullFlashes(),
        ], 'layouts/app');
    }

    public function create(): string
    {
        return View::render('customers/form', [
            'title' => 'New Customer — PayTrack',
            'customer' => null,
            'action' => '/customers',
            'flashes' => $this->pullFlashes(),
        ], 'layouts/app');
    }

    public function store(): string
    {
        $name = trim((string) ($_POST['name'] ?? ''));
        if ($name === '') {
            $this->flash('danger', 'Customer name is required.');
            return $this->redirect('/customers/new');
        }

        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        (new CustomerRepository($pdo))->create($businessId, [
            'name' => $name,
            'legal_name' => trim((string) ($_POST['legal_name'] ?? '')) ?: null,
            'email' => trim((string) ($_POST['email'] ?? '')) ?: null,
            'phone' => trim((string) ($_POST['phone'] ?? '')) ?: null,
            'vat_number' => trim((string) ($_POST['vat_number'] ?? '')) ?: null,
            'address_line1' => trim((string) ($_POST['address_line1'] ?? '')) ?: null,
            'address_line2' => trim((string) ($_POST['address_line2'] ?? '')) ?: null,
            'postal_code' => trim((string) ($_POST['postal_code'] ?? '')) ?: null,
            'city' => trim((string) ($_POST['city'] ?? '')) ?: null,
            'country_code' => strtoupper(trim((string) ($_POST['country_code'] ?? 'NL'))) ?: 'NL',
            'notes' => trim((string) ($_POST['notes'] ?? '')) ?: null,
        ]);

        $this->flash('success', 'Customer created.');
        return $this->redirect('/customers');
    }

    /**
     * @param array<string, string> $params
     */
    public function edit(array $params): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        $customer = (new CustomerRepository($pdo))->findForBusiness($businessId, (int) ($params['id'] ?? 0));
        if (!$customer) {
            http_response_code(404);
            return 'Customer not found.';
        }

        return View::render('customers/form', [
            'title' => 'Edit Customer — PayTrack',
            'customer' => $customer,
            'action' => '/customers/' . (int) $customer['id'] . '/update',
            'flashes' => $this->pullFlashes(),
        ], 'layouts/app');
    }

    /**
     * @param array<string, string> $params
     */
    public function update(array $params): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        $customerId = (int) ($params['id'] ?? 0);
        $repo = new CustomerRepository($pdo);
        if (!$repo->findForBusiness($businessId, $customerId)) {
            http_response_code(404);
            return 'Customer not found.';
        }

        $name = trim((string) ($_POST['name'] ?? ''));
        if ($name === '') {
            $this->flash('danger', 'Customer name is required.');
            return $this->redirect('/customers/' . $customerId . '/edit');
        }

        $repo->update($businessId, $customerId, [
            'name' => $name,
            'legal_name' => trim((string) ($_POST['legal_name'] ?? '')) ?: null,
            'email' => trim((string) ($_POST['email'] ?? '')) ?: null,
            'phone' => trim((string) ($_POST['phone'] ?? '')) ?: null,
            'vat_number' => trim((string) ($_POST['vat_number'] ?? '')) ?: null,
            'address_line1' => trim((string) ($_POST['address_line1'] ?? '')) ?: null,
            'address_line2' => trim((string) ($_POST['address_line2'] ?? '')) ?: null,
            'postal_code' => trim((string) ($_POST['postal_code'] ?? '')) ?: null,
            'city' => trim((string) ($_POST['city'] ?? '')) ?: null,
            'country_code' => strtoupper(trim((string) ($_POST['country_code'] ?? 'NL'))) ?: 'NL',
            'notes' => trim((string) ($_POST['notes'] ?? '')) ?: null,
        ]);

        $this->flash('success', 'Customer updated.');
        return $this->redirect('/customers');
    }
}
