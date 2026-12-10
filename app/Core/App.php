<?php
declare(strict_types=1);

namespace App\Core;

use Throwable;

/** HTTP kernel: session, security headers, routing, error handling. */
final class App
{
    public static function handle(Request $req): Response
    {
        try {
            Session::start();
            $tz = Settings::get('timezone');
            if (is_string($tz) && in_array($tz, \DateTimeZone::listIdentifiers(), true)) {
                date_default_timezone_set($tz);
            }
            $router = new Router();
            (require BASE_PATH . '/config/routes.php')($router);
            $res = $router->dispatch($req);
        } catch (ValidationException $e) {
            if ($req->isAjax()) {
                $res = Response::json(['ok' => false, 'message' => $e->getMessage(), 'errors' => $e->errors], 422);
            } else {
                Session::flashInput($e->input ?: $req->all(), $e->errors);
                Session::flash('danger', $e->getMessage());
                $res = self::backResponse($req);
            }
        } catch (BusinessException $e) {
            if ($req->isAjax()) {
                $res = Response::json(['ok' => false, 'message' => $e->getMessage()], 422);
            } else {
                Session::flashInput($req->all(), []);
                Session::flash('danger', $e->getMessage());
                $res = self::backResponse($req);
            }
        } catch (HttpException $e) {
            $res = $req->isAjax()
                ? Response::json(['ok' => false, 'message' => $e->getMessage()], $e->status)
                : Response::html(self::errorPage($e->status, $e->getMessage()), $e->status);
        } catch (Throwable $e) {
            Logger::error($e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine(), 'path' => $req->path]);
            $msg = Config::get('app.debug') ? $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine()
                : 'Something went wrong on our side. The error has been logged.';
            $res = $req->isAjax()
                ? Response::json(['ok' => false, 'message' => $msg], 500)
                : Response::html(self::errorPage(500, $msg), 500);
        }
        return self::secure($res);
    }

    private static function backResponse(Request $req): Response
    {
        $ref = $req->header('Referer');
        if ($ref) {
            $host = parse_url($ref, PHP_URL_HOST);
            if ($host === parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'), PHP_URL_HOST)) {
                $p = parse_url($ref, PHP_URL_PATH) ?: '/';
                $q = parse_url($ref, PHP_URL_QUERY);
                return Response::redirect($p . ($q ? "?$q" : ''));
            }
        }
        if ($req->method === 'GET') {
            return Response::redirect($req->path);
        }
        // No usable Referer on a POST: go to the section list page (e.g. /student/loans/4/renew → /student/loans).
        $parts = array_values(array_filter(explode('/', $req->path), 'strlen'));
        return Response::redirect('/' . implode('/', array_slice($parts, 0, 2)));
    }

    private static function errorPage(int $status, string $message): string
    {
        try {
            return View::render('errors/error', ['status' => $status, 'message' => $message]);
        } catch (Throwable) {
            return '<h1>' . $status . '</h1><p>' . htmlspecialchars($message) . '</p>';
        }
    }

    private static function secure(Response $res): Response
    {
        return $res
            ->header('X-Content-Type-Options', 'nosniff')
            ->header('X-Frame-Options', 'SAMEORIGIN')
            ->header('Referrer-Policy', 'same-origin')
            ->header('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()')
            ->header('Content-Security-Policy', "default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self'; font-src 'self'; connect-src 'self'; frame-ancestors 'self'; form-action 'self'; base-uri 'self'");
    }
}
