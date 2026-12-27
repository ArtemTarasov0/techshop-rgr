<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

function ensure_default_users(): void
{
    $pdo = db();
    $count = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($count > 0) {
        return;
    }

    $defaults = [
        [
            'login' => getenv('ADMIN_LOGIN') ?: '',
            'full_name' => 'Адміністратор TechShop',
            'email' => 'admin@techshop.local',
            'pass' => getenv('ADMIN_PASS') ?: '',
            'role' => 'admin',
        ],
        [
            'login' => getenv('VIEWER_LOGIN') ?: '',
            'full_name' => 'Тестовий покупець',
            'email' => 'viewer@techshop.local',
            'pass' => getenv('VIEWER_PASS') ?: '',
            'role' => 'viewer',
        ],
    ];

    $stmt = $pdo->prepare(
        'INSERT IGNORE INTO users (login, full_name, email, password_hash, role)
         VALUES (:login, :full_name, :email, :password_hash, :role)'
    );

    foreach ($defaults as $u) {
        if ($u['login'] === '' || $u['pass'] === '') {
            continue;
        }
        $stmt->execute([
            ':login' => $u['login'],
            ':full_name' => $u['full_name'],
            ':email' => $u['email'],
            ':password_hash' => password_hash($u['pass'], PASSWORD_DEFAULT),
            ':role' => $u['role'],
        ]);
    }
}

function current_user(): ?array
{
    $user = $_SESSION['user'] ?? null;
    return is_array($user) ? $user : null;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function is_admin(): bool
{
    $user = current_user();
    return $user !== null && ($user['role'] ?? '') === 'admin';
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'user_id' => (int) $user['user_id'],
        'login' => (string) $user['login'],
        'full_name' => (string) $user['full_name'],
        'role' => (string) $user['role'],
    ];
    unset($_SESSION['csrf_token']);
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool) $params['secure'],
            (bool) $params['httponly']
        );
    }
    session_destroy();
}

function require_login(): array
{
    $user = current_user();
    if ($user !== null) {
        return $user;
    }
    $next = safe_next_url($_SERVER['REQUEST_URI'] ?? '/');
    redirect('/login.php?next=' . urlencode($next));
}

function require_admin(): array
{
    $user = require_login();
    if (($user['role'] ?? '') === 'admin') {
        return $user;
    }
    http_response_code(403);
    $pageTitle = 'Доступ заборонено';
    require __DIR__ . '/header.php';
    echo '<div class="alert alert-danger">Недостатньо прав. Ця дія доступна лише адміністратору.</div>';
    echo '<a class="btn btn-secondary" href="/">На головну</a>';
    require __DIR__ . '/footer.php';
    exit;
}