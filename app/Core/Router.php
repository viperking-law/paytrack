<?php

declare(strict_types=1);

namespace App\Core;

final class Router
{
    /** @var list<array{method: string, pattern: string, regex: string, handler: callable|array{0: class-string, 1: string}, middleware: list<class-string>}> */
    private array $routes = [];

    /**
     * @param callable|array{0: class-string, 1: string} $handler
     * @param list<class-string> $middleware
     */
    public function add(string $method, string $pattern, callable|array $handler, array $middleware = []): void
    {
        $normalized = '/' . trim($pattern, '/');
        if ($normalized !== '/') {
            $normalized = rtrim($normalized, '/');
        }

        $regex = preg_replace('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', '(?P<$1>[^/]+)', $normalized);
        $regex = '#^' . $regex . '$#';

        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $normalized,
            'regex' => $regex,
            'handler' => $handler,
            'middleware' => $middleware,
        ];
    }

    /**
     * @param callable|array{0: class-string, 1: string} $handler
     * @param list<class-string> $middleware
     */
    public function get(string $pattern, callable|array $handler, array $middleware = []): void
    {
        $this->add('GET', $pattern, $handler, $middleware);
    }

    /**
     * @param callable|array{0: class-string, 1: string} $handler
     * @param list<class-string> $middleware
     */
    public function post(string $pattern, callable|array $handler, array $middleware = []): void
    {
        $this->add('POST', $pattern, $handler, $middleware);
    }

    public function dispatch(string $method, string $uriPath): void
    {
        $method = strtoupper($method);
        $path = '/' . trim($uriPath, '/');
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }

            if (preg_match($route['regex'], $path, $matches) !== 1) {
                continue;
            }

            $params = array_filter($matches, static fn (string|int $k): bool => is_string($k), ARRAY_FILTER_USE_KEY);

            $runner = function () use ($route, $params): void {
                $handler = $route['handler'];
                if (is_array($handler)) {
                    [$class, $action] = $handler;
                    $instance = new $class();
                    echo (string) $instance->$action($params);
                    return;
                }
                echo (string) $handler($params);
            };

            $pipeline = array_reduce(
                array_reverse($route['middleware']),
                static function (callable $next, string $middlewareClass): callable {
                    return static function () use ($middlewareClass, $next): void {
                        $mw = new $middlewareClass();
                        $mw->handle($next);
                    };
                },
                $runner
            );

            $pipeline();
            return;
        }

        http_response_code(404);
        echo '404 Not Found';
    }
}
