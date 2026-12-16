<?php
declare(strict_types=1);

require __DIR__ . '/db_connect.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/app_helpers.php';

$superAdminCount = (int) $pdo->query(
    "SELECT COUNT(*) FROM users WHERE role = 'super_admin' AND status = 'active'"
)->fetchColumn();
if ($superAdminCount === 0) {
    header('Location: setup.php', true, 303);
    exit;
}

if (isset($_SESSION['auth_user_id'])) {
    header('Location: dashboard.php', true, 303);
    exit;
}

$error = '';
$username = '';
$pendingNotice = ($_GET['pending'] ?? '') === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    if (!auth_csrf_is_valid($_POST['csrf_token'] ?? null)) {
        $error = 'เซสชันหมดอายุ กรุณาโหลดหน้าใหม่แล้วลองอีกครั้ง';
    } elseif ($username === '' || $password === '') {
        $error = 'กรุณากรอกชื่อผู้ใช้และรหัสผ่าน';
    } else {
        $statement = $pdo->prepare(
            'SELECT id, username, password_hash, role, status
             FROM users WHERE username = :username'
        );
        $statement->execute(['username' => $username]);
        $user = $statement->fetch();

        if ($user !== false && password_verify($password, $user['password_hash'])) {
            if ($user['status'] === 'pending') {
                $error = 'บัญชีนี้อยู่ระหว่างรอ SUPER_ADMIN อนุมัติ';
            } elseif ($user['status'] !== 'active') {
                $error = 'บัญชีนี้ไม่สามารถเข้าใช้งานได้ กรุณาติดต่อผู้ดูแลระบบ';
            } else {
                session_regenerate_id(true);
                $_SESSION['auth_user_id'] = (int) $user['id'];
                $_SESSION['auth_username'] = $user['username'];
                $_SESSION['auth_role'] = $user['role'];
                unset($_SESSION['auth_csrf_token']);
                auth_csrf_token();
                header('Location: dashboard.php', true, 303);
                exit;
            }
        }

        if ($error === '') {
            $error = 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง';
        }
    }
}
$siteName = app_setting($pdo, 'site_name', 'Smart Lab Repair');
$institutionName = app_setting($pdo, 'institution_name', 'ระบบแจ้งซ่อมคอมพิวเตอร์');
?>
<!doctype html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>เข้าสู่ระบบ | <?= auth_escape($siteName) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="app.css" rel="stylesheet">
</head>
<body>
<main class="app-auth-page">
    <a class="app-brand mb-4" href="login.php">
        <span class="brand-mark">S</span>
        <span><?= auth_escape($siteName) ?><span class="brand-caption"><?= auth_escape($institutionName) ?></span></span>
    </a>
    <div class="surface-card auth-card">
        <div class="auth-icon" aria-hidden="true">↪</div>
        <div class="page-eyebrow">สำหรับเจ้าหน้าที่</div>
        <h1 class="h3 fw-bold mb-2">ยินดีต้อนรับกลับ</h1>
        <p class="text-secondary mb-4">เข้าสู่ระบบเพื่อจัดการงานแจ้งซ่อมของห้องปฏิบัติการ</p>

            <?php if ($pendingNotice): ?>
                <div class="alert alert-info rounded-4" role="status">
                    ส่งคำขอสมัครแล้ว บัญชีจะใช้งานได้เมื่อ SUPER_ADMIN อนุมัติ
                </div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger" role="alert"><?= auth_escape($error) ?></div>
            <?php endif; ?>

            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= auth_escape(auth_csrf_token()) ?>">
                <div class="mb-3">
                    <label for="username" class="form-label">ชื่อผู้ใช้</label>
                    <input
                        class="form-control"
                        type="text"
                        id="username"
                        name="username"
                        value="<?= auth_escape($username) ?>"
                        autocomplete="username"
                        maxlength="50"
                        required
                        autofocus
                    >
                </div>
                <div class="mb-4">
                    <label for="password" class="form-label">รหัสผ่าน</label>
                    <input
                        class="form-control"
                        type="password"
                        id="password"
                        name="password"
                        autocomplete="current-password"
                        required
                    >
                </div>
                <button type="submit" class="btn btn-primary btn-lg w-100">เข้าสู่ระบบ</button>
            </form>
            <div class="text-center mt-4">
                <span class="small text-secondary">ยังไม่มีบัญชีเจ้าหน้าที่?</span>
                <a class="small fw-semibold ms-1" href="staff_signup.php">สมัครบัญชี</a>
            </div>
    </div>
    <p class="app-auth-footer mb-0"><?= auth_escape($siteName) ?></p>
</main>
</body>
</html>
