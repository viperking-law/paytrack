<?php

declare(strict_types=1);

namespace App\Core;

use App\Helpers\Config;
use App\Helpers\Env;
use App\Helpers\View;
use Throwable;

final class Application
{
    private Router $router;
    private Logger $logger;

    public function __construct(private readonly string $basePath)
    {
        Env::load($this->basePath);
        Config::init($this->basePath . '/config');
        View::init($this->basePath . '/resources/views');

        date_default_timezone_set((string) Config::get('app.timezone', 'UTC'));

        $this->logger = new Logger($this->basePath . '/storage/logs');
        $this->router = new Router();
    }

    public function router(): Router
    {
        return $this->router;
    }

    public function logger(): Logger
    {
        return $this->logger;
    }

    public function loadRoutes(): void
    {
        $router = $this->router;
        $webRoutes = $this->basePath . '/routes/web.php';
        if (is_file($webRoutes)) {
            require $webRoutes;
        }

        $adminRoutes = $this->basePath . '/routes/admin.php';
        if (is_file($adminRoutes)) {
            require $adminRoutes;
        }
    }

    public function run(): void
    {
        try {
            BootstrapChecks::verifyRuntime();
            $this->loadRoutes();

            $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
            $uri = $_SERVER['REQUEST_URI'] ?? '/';
            $path = (string) (parse_url($uri, PHP_URL_PATH) ?: '/');

            $this->router->dispatch($method, $path);
        } catch (Throwable $e) {
            $this->logger->error('Unhandled application exception', [
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            http_response_code(500);
            if (Config::get('app.debug', false) === true) {
                echo 'Application Error: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
            } else {
                echo 'An unexpected error occurred. Please try again later.';
            }
        }
    }
}
