<?php

declare(strict_types=1);

namespace InfraPilot\Core;

/**
 * Minimal router. Routes are declared with a minimum role:
 *   null       = public
 *   'viewer'   = any signed-in user
 *   'operator' = operator or admin
 *   'admin'    = admin only
 *   'api'      = API token (handled by the controller)
 */
final class Router
{
    /** @var list<array{0:string,1:string,2:array{0:class-string,1:string},3:?string}> */
    private array $routes = [];

    public function add(string $method, string $pattern, array $handler, ?string $role = 'viewer'): void
    {
        $this->routes[] = [$method, $pattern, $handler, $role];
    }

    public function get(string $p, array $h, ?string $role = 'viewer'): void
    {
        $this->add('GET', $p, $h, $role);
    }

    public function post(string $p, array $h, ?string $role = 'operator'): void
    {
        $this->add('POST', $p, $h, $role);
    }

    /** @return array{handler:array,role:?string,params:array}|null */
    public function match(string $method, string $path): ?array
    {
        $allowed = false;
        foreach ($this->routes as [$m, $pattern, $handler, $role]) {
            $regex = '#^' . preg_replace('#\{([a-z_]+)\}#', '(?P<$1>[0-9]+)', $pattern) . '$#';
            if (preg_match($regex, $path, $mm)) {
                if ($m !== $method && !($m === 'GET' && $method === 'HEAD')) {
                    $allowed = true;
                    continue;
                }
                $params = array_filter($mm, 'is_string', ARRAY_FILTER_USE_KEY);
                return ['handler' => $handler, 'role' => $role, 'params' => array_map('intval', $params)];
            }
        }
        if ($allowed) {
            throw new HttpException(405, 'Method not allowed');
        }
        return null;
    }
}
