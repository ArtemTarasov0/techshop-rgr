<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

if (!headers_sent()) {
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; style-src 'self' https://cdn.jsdelivr.net; script-src 'self' https://cdn.jsdelivr.net; img-src 'self' data:; font-src 'self' https://cdn.jsdelivr.net; connect-src 'self' https://cdn.jsdelivr.net; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
}

function h(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
}

function post_str(string $key): string
{
    return is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
}

function get_str(string $key): string
{
    return is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
}

function get_int(string $key, int $default = 0): int
{
    $raw = $_GET[$key] ?? null;
    if (!is_string($raw) && !is_int($raw)) {
        return $default;
    }
    $val = filter_var($raw, FILTER_VALIDATE_INT);
    return $val === false ? $default : (int) $val;
}

function post_int(string $key): ?int
{
    $raw = $_POST[$key] ?? null;
    if (!is_string($raw) && !is_int($raw)) {
        return null;
    }
    $val = filter_var(trim((string) $raw), FILTER_VALIDATE_INT);
    return $val === false ? null : (int) $val;
}

function v_login(string $login): bool
{
    return preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $login) === 1;
}

function v_email(string $email): bool
{
    return $email !== ''
        && mb_strlen($email) <= 254
        && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function v_amount(string $raw): ?string
{
    if (preg_match('/^\d{1,8}(\.\d{1,2})?$/', $raw) !== 1) {
        return null;
    }
    if ((float) $raw <= 0) {
        return null;
    }
    return number_format((float) $raw, 2, '.', '');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

function csrf_check(): void
{
    $token = $_POST['csrf_token'] ?? null;
    if (!is_string($token) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(419);
        exit('Невірний або відсутній CSRF-токен.');
    }
}

function flash(string $type, string $message): void
{
    $_SESSION['flashes'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array
{
    $flashes = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);
    return is_array($flashes) ? $flashes : [];
}

function redirect(string $path): never
{
    header('Location: ' . $path);
    exit;
}

function safe_next_url(string $url): string
{
    if ($url === '' || str_contains($url, "\r") || str_contains($url, "\n")) {
        return '/';
    }
    if (!str_starts_with($url, '/') || str_starts_with($url, '//') || str_starts_with($url, '/\\')) {
        return '/';
    }
    return $url;
}

function error_cls(array $errors, string $field): string
{
    return isset($errors[$field]) ? ' is-invalid' : '';
}

function error_msg(array $errors, string $field): string
{
    if (!isset($errors[$field])) {
        return '';
    }
    return '<div class="invalid-feedback">' . h($errors[$field]) . '</div>';
}

function db_error_code(PDOException $e): int
{
    return (int) ($e->errorInfo[1] ?? 0);
}