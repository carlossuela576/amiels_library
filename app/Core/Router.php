<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Small router. Routes carry an access rule:
 *   'guest'   — only unauthenticated
 *   'public'  — anyone
 *   'auth'    — any logged-in active user
 *   'student' — student role
 *   'staff'   — librarian or admin
 *   'admin'   — staff with is_admin flag
 */
final class Router
{
    private array $routes = [];
    private string $prefix = '';
    private string $access = 'public';

    public function group(string $prefix, string $access, callable $define): void
    {
        [$prevPrefix, $prevAccess] = [$this->prefix, $this->access];
        $this->prefix = $prevPrefix . $prefix;
        $this->access = $access;
        $define($this);
        [$this->prefix, $this->access] = [$prevPrefix, $prevAccess];
    }

    public function get(string $path, array $handler, ?string $access = null): void
    {
        $this->add('GET', $path, $handler, $access);
    }

    public function post(string $path, array $handler, ?string $access = null): void
    {
        $this->add('POST', $path, $handler, $access);
    }

    private function add(string $method, string $path, array $handler, ?string $access): void
    {
        $full = '/' . trim($this->prefix . $path, '/');
        $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $full) . '$#';
        $this->routes[] = [
            'method' => $method,
            'regex' => $regex,
            'handler' => $handler,
            'access' => $access ?? $this->access,
        ];
    }

    public function dispatch(Request $req): Response
    {
        $methodMismatch = false;
        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $req->path, $m)) {
                continue;
            }
            if ($route['method'] !== $req->method) {
                $methodMismatch = true;
                continue;
            }
            $req->params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);

            if ($req->method === 'POST') {
                $token = $req->input('_csrf') ?? $req->header('X-CSRF-Token');
                if (!Csrf::verify(is_string($token) ? $token : null)) {
                    throw new HttpException(419);
                }
            }

            $redirect = Gate::check($route['access'], $req);
            if ($redirect !== null) {
                return $redirect;
            }

            [$class, $action] = $route['handler'];
            $controller = new $class();
            $res = $controller->$action($req);
            return $res instanceof Response ? $res : Response::html((string) $res);
        }
        throw new HttpException($methodMismatch ? 405 : 404);
    }
}
