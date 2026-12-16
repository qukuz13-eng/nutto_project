<?php
declare(strict_types=1);

// ตั้งค่า session cookie ให้เหมาะกับการใช้ยืนยันตัวตน
ini_set('session.use_strict_mode', '1');
session_name('smart_lab_repair_session');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

function auth_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function auth_csrf_token(): string
{
    if (!isset($_SESSION['auth_csrf_token'])) {
        $_SESSION['auth_csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['auth_csrf_token'];
}

function auth_csrf_is_valid(mixed $token): bool
{
    return is_string($token)
        && isset($_SESSION['auth_csrf_token'])
        && hash_equals($_SESSION['auth_csrf_token'], $token);
}

function require_login(PDO $pdo): void
{
    $superAdminCount = (int) $pdo->query(
        "SELECT COUNT(*) FROM users WHERE role = 'super_admin' AND status = 'active'"
    )->fetchColumn();
    if ($superAdminCount === 0) {
        header('Location: setup.php', true, 303);
        exit;
    }

    $userId = filter_var($_SESSION['auth_user_id'] ?? null, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);

    if ($userId === false) {
        header('Location: login.php', true, 303);
        exit;
    }

    $statement = $pdo->prepare(
        'SELECT username, role, status FROM users WHERE id = :id'
    );
    $statement->execute(['id' => $userId]);
    $user = $statement->fetch();

    if ($user === false || $user['status'] !== 'active') {
        unset($_SESSION['auth_user_id'], $_SESSION['auth_username'], $_SESSION['auth_role']);
        header('Location: login.php', true, 303);
        exit;
    }

    $_SESSION['auth_username'] = $user['username'];
    $_SESSION['auth_role'] = $user['role'];
}

function require_admin(PDO $pdo): void
{
    require_login($pdo);

    if (!in_array($_SESSION['auth_role'] ?? null, ['super_admin', 'admin'], true)) {
        http_response_code(403);
        exit('ไม่มีสิทธิ์เข้าถึงหน้านี้');
    }
}

function require_super_admin(PDO $pdo): void
{
    require_login($pdo);

    if (($_SESSION['auth_role'] ?? null) !== 'super_admin') {
        http_response_code(403);
        exit('เฉพาะ SUPER_ADMIN เท่านั้นที่เข้าถึงหน้านี้ได้');
    }
}
