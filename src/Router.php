<?php
declare(strict_types=1);

namespace NSXCA;

/**
 * Minimal router: exact paths plus {param} segments.
 */
final class Router
{
    /** @var array<string, array<int, array{0:string,1:callable}>> */
    private array $routes = [];

    public function get(string $pattern, callable $handler): void
    {
        $this->routes['GET'][] = [$pattern, $handler];
    }

    public function post(string $pattern, callable $handler): void
    {
        $this->routes['POST'][] = [$pattern, $handler];
    }

    public function dispatch(string $method, string $path, callable $notFound): void
    {
        // Fixed paths win over {param} ones, so /events/new isn't read as the event "new".
        $routes = $this->routes[$method] ?? [];
        usort($routes, fn ($a, $b) => str_contains($a[0], '{') <=> str_contains($b[0], '{'));
        foreach ($routes as [$pattern, $handler]) {
            $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[a-z0-9\-]+)', $pattern) . '$#i';
            if (preg_match($regex, $path, $m)) {
                $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
                $handler(...$params);
                return;
            }
        }
        $notFound();
    }
}
