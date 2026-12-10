<?php
declare(strict_types=1);

use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Money;
use App\Core\Settings;

/** HTML-escape for output. */
function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = '/', array $query = []): string
{
    $base = PHP_SAPI === 'cli' || empty($_SERVER['HTTP_HOST'])
        ? Config::get('app.url')
        : ((($_SERVER['HTTPS'] ?? '') === 'on' ? 'https://' : 'http://') . $_SERVER['HTTP_HOST']);
    $q = $query ? '?' . http_build_query(array_filter($query, fn ($v) => $v !== null && $v !== '')) : '';
    return rtrim((string) $base, '/') . '/' . ltrim($path, '/') . ($q === '?' ? '' : $q);
}

/** Root-relative link (preferred in templates). */
function path(string $path = '/', array $query = []): string
{
    $q = array_filter($query, fn ($v) => $v !== null && $v !== '');
    return '/' . ltrim($path, '/') . ($q ? '?' . http_build_query($q) : '');
}

function asset(string $path): string
{
    $file = PUBLIC_PATH . '/assets/' . ltrim($path, '/');
    $v = is_file($file) ? substr((string) filemtime($file), -6) : '1';
    return '/assets/' . ltrim($path, '/') . '?v=' . $v;
}

function csrf_token(): string
{
    return Csrf::token();
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">';
}

/** Old input / errors flashed after a failed submit — loaded once per request. */
function form_state(): array
{
    static $state = null;
    if ($state === null) {
        $state = \App\Core\Session::pullOld();
    }
    return $state;
}

function old(string $key, mixed $default = ''): string
{
    $o = form_state()['old'];
    return e(array_key_exists($key, $o) ? (is_scalar($o[$key]) ? $o[$key] : '') : $default);
}

function old_raw(string $key, mixed $default = null): mixed
{
    $o = form_state()['old'];
    return array_key_exists($key, $o) ? $o[$key] : $default;
}

function field_error(string $key): string
{
    $err = form_state()['errors'][$key] ?? null;
    return $err ? '<div class="invalid-feedback d-block">' . e($err) . '</div>' : '';
}

function is_invalid(string $key): string
{
    return isset(form_state()['errors'][$key]) ? ' is-invalid' : '';
}

function setting(string $key, mixed $default = null): mixed
{
    return Settings::get($key, $default);
}

function money(string|int|float|null $amount): string
{
    return Money::format($amount);
}

function fmt_date(?string $value, ?string $format = null): string
{
    if (!$value) {
        return '—';
    }
    $ts = strtotime($value);
    return $ts ? date($format ?? (string) Settings::get('date_format', 'M j, Y'), $ts) : '—';
}

function fmt_datetime(?string $value): string
{
    if (!$value) {
        return '—';
    }
    $ts = strtotime($value);
    return $ts ? date(Settings::get('date_format', 'M j, Y') . ' g:i A', $ts) : '—';
}

function time_ago(?string $value): string
{
    if (!$value) {
        return '';
    }
    $diff = \App\Core\Clock::now()->getTimestamp() - strtotime($value);
    if ($diff < 60) {
        return 'just now';
    }
    foreach ([86400 * 30 => 'month', 86400 * 7 => 'week', 86400 => 'day', 3600 => 'hour', 60 => 'minute'] as $sec => $unit) {
        if ($diff >= $sec) {
            $n = intdiv($diff, $sec);
            return $n . ' ' . $unit . ($n > 1 ? 's' : '') . ' ago';
        }
    }
    return '';
}

function auth_user(): ?array
{
    return Auth::user();
}

function full_name(array $u): string
{
    return trim(($u['first_name'] ?? '') . ' ' . (!empty($u['middle_name']) ? mb_substr($u['middle_name'], 0, 1) . '. ' : '') . ($u['last_name'] ?? ''));
}

function label(string $status): string
{
    return ucwords(str_replace('_', ' ', $status));
}

/** Bootstrap badge for any status value used in the system. */
function status_badge(?string $status): string
{
    $s = (string) $status;
    $map = [
        'success'   => ['available', 'active', 'approved', 'returned', 'paid', 'completed', 'confirmed', 'fulfilled', 'posted', 'verified', 'accepted', 'normal', 'ok', 'published'],
        'primary'   => ['borrowed', 'checked_out', 'ready_for_pickup', 'on_hold', 'open', 'new'],
        'info'      => ['requested', 'reserved', 'waiting', 'in_transit', 'under_repair', 'partially_paid', 'accruing'],
        'warning'   => ['pending', 'overdue', 'disputed', 'suspended', 'fair', 'poor', 'unexpected_status', 'wrong_location', 'running'],
        'danger'    => ['lost', 'damaged', 'missing', 'rejected', 'unpaid', 'no_show', 'failed', 'not_found_in_system', 'reversed'],
        'secondary' => ['archived', 'discarded', 'cancelled', 'expired', 'waived', 'withdrawn', 'closed', 'good', 'draft'],
    ];
    $cls = 'secondary';
    foreach ($map as $c => $list) {
        if (in_array($s, $list, true)) {
            $cls = $c;
            break;
        }
    }
    $text = in_array($cls, ['warning', 'info'], true) ? ' text-dark' : '';
    return '<span class="badge rounded-pill text-bg-' . $cls . $text . ' badge-status">' . e(label($s)) . '</span>';
}

function nav_active(string $prefix, bool $exact = false): string
{
    $path = '/' . trim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/');
    $match = $exact ? $path === $prefix : ($path === $prefix || str_starts_with($path, rtrim($prefix, '/') . '/'));
    return $match ? ' active' : '';
}

/** Merge new params into the current query string (for filters / pagination links). */
function qs(array $merge): string
{
    $q = array_merge($_GET, $merge);
    $q = array_filter($q, fn ($v) => $v !== null && $v !== '');
    return $q ? '?' . http_build_query($q) : '?';
}

function cover_url(?string $path): string
{
    return $path ? '/' . ltrim($path, '/') : '/assets/img/cover-placeholder.svg';
}

function mask_email(string $email): string
{
    [$u, $d] = array_pad(explode('@', $email, 2), 2, '');
    return mb_substr($u, 0, 2) . str_repeat('*', max(1, mb_strlen($u) - 2)) . '@' . $d;
}

function mask_phone(?string $p): string
{
    if (!$p) {
        return '';
    }
    return str_repeat('*', max(0, strlen($p) - 4)) . substr($p, -4);
}

function has_errors(): bool
{
    return !empty(form_state()['errors']);
}
