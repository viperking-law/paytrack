<?php

declare(strict_types=1);

namespace App\Controllers;

abstract class BaseController
{
    protected function redirect(string $path): string
    {
        header('Location: ' . $path);
        return '';
    }

    protected function flash(string $type, string $message): void
    {
        $_SESSION['_flash'][] = [
            'type' => $type,
            'message' => $message,
        ];
    }

    /**
     * @return list<array{type: string, message: string}>
     */
    protected function pullFlashes(): array
    {
        $flashes = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);
        return is_array($flashes) ? $flashes : [];
    }
}
