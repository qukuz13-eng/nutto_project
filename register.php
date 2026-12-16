<?php
declare(strict_types=1);

require __DIR__ . '/db_connect.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/app_helpers.php';
require_super_admin($pdo);

$errors = [];
$username = '';
$role = 'technician';
$passwordLength = static fn (string $value): int => preg_match_all('/./us', $value) ?: 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirmPassword = is_string($_POST['confirm_password'] ?? null)
        ? $_POST['confirm_password']
        : '';
    $role = is_string($_POST['role'] ?? null) ? $_POST['role'] : '';

    if (!auth_csrf_is_valid($_POST['csrf_token'] ?? null)) {
        $errors[] = 'เซสชันหมดอายุ กรุณาโหลดหน้าใหม่แล้วลองอีกครั้ง';
    }
    if (!preg_match('/\A[a-zA-Z0-9_.-]{3,50}\z/', $username)) {
        $errors[] = 'ชื่อผู้ใช้ต้องยาว 3-50 ตัว และใช้ได้เฉพาะ a-z, 0-9, จุด, ขีดกลาง หรือขีดล่าง';
    }
    if ($passwordLength($password) < 8) {
        $errors[] = 'รหัสผ่านต้องมีอย่างน้อย 8 ตัวอักษร';
    }
    if ($password !== $confirmPassword) {
        $errors[] = 'ยืนยันรหัสผ่านไม่ตรงกัน';
    }
    if (!in_array($role, ['admin', 'technician'], true)) {
        $errors[] = 'กรุณาเลือกประเภทบัญชีให้ถูกต้อง';
    }

    if ($errors === []) {
        $statement = $pdo->prepare('SELECT 1 FROM users WHERE username = :username');
        $statement->execute(['username' => $username]);
        if ($statement->fetchColumn() !== false) {
            $errors[] = 'ชื่อผู้ใช้นี้มีในระบบแล้ว';
        } else {
            try {
                $statement = $pdo->prepare(
                    'INSERT INTO users (username, password_hash, role)
                     VALUES (:username, :password_hash, :role)'
                );
                $statement->execute([
                    'username' => $username,
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'role' => $role,
                ]);

                header('Location: dashboard.php?account=created', true, 303);
                exit;
            } catch (PDOException $exception) {
                if (($exception->errorInfo[1] ?? null) !== 1062) {
                    throw $exception;
                }

                $errors[] = 'ชื่อผู้ใช้นี้มีในระบบแล้ว';
            }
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
    <title>สมัครบัญชีเจ้าหน้าที่ | <?= auth_escape($siteName) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="app.css" rel="stylesheet">
</head>
<body>
<main class="app-auth-page">
    <a class="app-brand mb-4" href="dashboard.php">
        <span class="brand-mark">S</span>
        <span><?= auth_escape($siteName) ?><span class="brand-caption"><?= auth_escape($institutionName) ?></span></span>
    </a>
    <div class="surface-card auth-card">
        <div class="auth-icon" aria-hidden="true">＋</div>
        <div class="page-eyebrow">จัดการผู้ใช้งาน</div>
        <h1 class="h3 fw-bold mb-2">เพิ่มบัญชีเจ้าหน้าที่</h1>
        <p class="text-secondary mb-4">สร้างบัญชีสำหรับช่างหรือผู้ดูแลระบบ หน้านี้ใช้ได้เฉพาะผู้ดูแล</p>

            <?php foreach ($errors as $error): ?>
                <div class="alert alert-danger" role="alert">
                    <?= auth_escape($error) ?>
                </div>
            <?php endforeach; ?>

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
                        minlength="3"
                        maxlength="50"
                        pattern="[\x2da-zA-Z0-9_.]{3,50}"
                        required
                    >
                </div>
                <div class="mb-3">
                    <label for="role" class="form-label">ประเภทบัญชี</label>
                    <select class="form-select" id="role" name="role" required>
                        <option value="technician" <?= $role === 'technician' ? 'selected' : '' ?>>
                            ช่าง/เจ้าหน้าที่
                        </option>
                        <option value="admin" <?= $role === 'admin' ? 'selected' : '' ?>>
                            ผู้ดูแลระบบ
                        </option>
                    </select>
                </div>
                <div class="mb-3">
                    <label for="password" class="form-label">รหัสผ่าน</label>
                    <input
                        class="form-control"
                        type="password"
                        id="password"
                        name="password"
                        autocomplete="new-password"
                        minlength="8"
                        required
                    >
                    <div class="form-text">อย่างน้อย 8 ตัวอักษร</div>
                </div>
                <div class="mb-4">
                    <label for="confirm-password" class="form-label">ยืนยันรหัสผ่าน</label>
                    <input
                        class="form-control"
                        type="password"
                        id="confirm-password"
                        name="confirm_password"
                        autocomplete="new-password"
                        minlength="8"
                        required
                    >
                </div>
                <div class="d-grid gap-2">
                    <button type="submit" class="btn btn-primary btn-lg">สร้างบัญชี</button>
                    <a class="btn btn-outline-secondary" href="dashboard.php">กลับ Dashboard</a>
                </div>
            </form>
    </div>
    <p class="app-auth-footer mb-0"><?= auth_escape($siteName) ?></p>
</main>
</body>
</html>
