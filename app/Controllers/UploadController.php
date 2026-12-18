<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Helpers\View;
use App\Services\AuditService;
use App\Services\EntitlementService;
use App\Services\UploadService;
use Throwable;

final class UploadController extends BaseController
{
    private function makeService(\PDO $pdo): UploadService
    {
        return new UploadService(
            $pdo,
            new EntitlementService($pdo),
            new AuditService($pdo),
            dirname(__DIR__, 2) . '/storage/uploads'
        );
    }

    public function index(): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];

        return View::render('uploads/index', [
            'title' => 'Documents — PayTrack',
            'documents' => $this->makeService($pdo)->listForBusiness($businessId),
            'flashes' => $this->pullFlashes(),
        ], 'layouts/app');
    }

    public function store(): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];

        try {
            $file = $_FILES['document'] ?? [];
            $this->makeService($pdo)->storePdf(
                $businessId,
                (int) $_SESSION['user_id'],
                (string) ($_SESSION['user_role'] ?? 'user'),
                $file
            );
            $this->flash('success', 'Document uploaded securely.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        return $this->redirect('/uploads');
    }

    /**
     * @param array<string, string> $params
     */
    public function download(array $params): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        $docId = (int) ($params['id'] ?? 0);

        try {
            $res = $this->makeService($pdo)->getDocumentForDownload($businessId, $docId);
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . basename((string) $res['record']['original_name']) . '"');
            header('Content-Length: ' . strlen($res['bytes']));
            return $res['bytes'];
        } catch (Throwable $e) {
            http_response_code(403);
            return htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
        }
    }
}
