<?php
declare(strict_types=1);

namespace App\Core;

abstract class Controller
{
    protected function view(string $view, array $data = []): Response
    {
        return Response::html(View::render($view, $data));
    }

    protected function redirect(string $to): Response
    {
        return Response::redirect($to);
    }

    protected function back(Request $req, string $fallback = '/'): Response
    {
        $ref = $req->header('Referer');
        $base = Config::get('app.url');
        if ($ref && (str_starts_with($ref, $base) || parse_url($ref, PHP_URL_HOST) === ($_SERVER['HTTP_HOST'] ?? ''))) {
            $path = parse_url($ref, PHP_URL_PATH) ?: $fallback;
            $q = parse_url($ref, PHP_URL_QUERY);
            return Response::redirect($path . ($q ? '?' . $q : ''));
        }
        return Response::redirect($fallback);
    }

    protected function success(string $msg, string $to): Response
    {
        Session::flash('success', $msg);
        return Response::redirect($to);
    }

    protected function error(string $msg, string $to): Response
    {
        Session::flash('danger', $msg);
        return Response::redirect($to);
    }

    protected function user(): array
    {
        $u = Auth::user();
        if ($u === null) {
            throw new HttpException(403);
        }
        return $u;
    }

    protected function json(mixed $data, int $status = 200): Response
    {
        return Response::json($data, $status);
    }

    protected function notFoundUnless(mixed $row): array
    {
        if (!$row) {
            throw new HttpException(404);
        }
        return $row;
    }
}
