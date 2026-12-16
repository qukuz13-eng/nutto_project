<?php
declare(strict_types=1);

require __DIR__ . '/db_connect.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/app_helpers.php';
require_super_admin($pdo);

$escape = static fn (string $value): string => htmlspecialchars(
    $value,
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);
$errors = [];
$activeSection = is_string($_GET['section'] ?? null) ? $_GET['section'] : 'computers';
$allowedSections = ['computers', 'staff', 'profile', 'security'];
if (!in_array($activeSection, $allowedSections, true)) {
    $activeSection = 'computers';
}

$computerForm = ['id' => '', 'computer_code' => '', 'room_number' => ''];
$staffForm = ['id' => '', 'role' => '', 'status' => ''];
$flashMessages = [
    'computer_saved' => 'บันทึกข้อมูลคอมพิวเตอร์แล้ว',
    'computer_toggled' => 'อัปเดตสถานะคอมพิวเตอร์แล้ว',
    'staff_updated' => 'อัปเดตบัญชีเจ้าหน้าที่แล้ว',
    'profile_saved' => 'บันทึกข้อมูลระบบและ URL QR แล้ว',
    'password_saved' => 'เปลี่ยนรหัสผ่านแล้ว',
];
$flashMessage = is_string($_GET['saved'] ?? null)
    ? ($flashMessages[$_GET['saved']] ?? null)
    : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $section = is_string($_POST['section'] ?? null) ? $_POST['section'] : '';
    $activeSection = in_array($section, $allowedSections, true) ? $section : 'computers';

    if (!auth_csrf_is_valid($_POST['csrf_token'] ?? null)) {
        $errors[] = 'เซสชันหมดอายุ กรุณาโหลดหน้าใหม่แล้วลองอีกครั้ง';
    } else {
        $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';

        if ($section === 'computers' && $action === 'save') {
            $computerForm['id'] = is_string($_POST['computer_id'] ?? null)
                ? trim($_POST['computer_id'])
                : '';
            $computerForm['computer_code'] = is_string($_POST['computer_code'] ?? null)
                ? trim($_POST['computer_code'])
                : '';
            $computerForm['room_number'] = is_string($_POST['room_number'] ?? null)
                ? trim($_POST['room_number'])
                : '';

            if (!preg_match('/\A[a-zA-Z0-9._-]{1,50}\z/', $computerForm['computer_code'])) {
                $errors[] = 'รหัสเครื่องใช้ได้เฉพาะ a-z, 0-9, จุด, ขีดกลาง และขีดล่าง (ไม่เกิน 50 ตัว)';
            }
            if ($computerForm['room_number'] === '' || mb_strlen($computerForm['room_number'], 'UTF-8') > 100) {
                $errors[] = 'กรุณาระบุห้อง ความยาวไม่เกิน 100 ตัวอักษร';
            }

            $computerId = $computerForm['id'] === ''
                ? null
                : filter_var($computerForm['id'], FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1],
                ]);
            if ($computerForm['id'] !== '' && $computerId === false) {
                $errors[] = 'รหัสคอมพิวเตอร์ไม่ถูกต้อง';
            }

            if ($errors === []) {
                try {
                    if ($computerId === null) {
                        $statement = $pdo->prepare(
                            'INSERT INTO computers (
                                computer_code, room_number, asset_name, department, location, is_active
                             ) VALUES (
                                :computer_code, :room_number, :asset_name, :department, :location, 1
                             )'
                        );
                        $statement->execute([
                            'computer_code' => $computerForm['computer_code'],
                            'room_number' => $computerForm['room_number'],
                            'asset_name' => $computerForm['computer_code'],
                            'department' => $computerForm['room_number'],
                            'location' => $computerForm['room_number'],
                        ]);
                    } else {
                        $statement = $pdo->prepare('SELECT 1 FROM computers WHERE id = :id');
                        $statement->execute(['id' => $computerId]);
                        if ($statement->fetchColumn() === false) {
                            $errors[] = 'ไม่พบคอมพิวเตอร์ที่ต้องการแก้ไข';
                        } else {
                            $statement = $pdo->prepare(
                                'UPDATE computers
                                 SET computer_code = :computer_code, room_number = :room_number
                                 WHERE id = :id'
                            );
                            $statement->execute([
                                'computer_code' => $computerForm['computer_code'],
                                'room_number' => $computerForm['room_number'],
                                'id' => $computerId,
                            ]);
                        }
                    }

                    if ($errors === []) {
                        header('Location: settings.php?saved=computer_saved&section=computers', true, 303);
                        exit;
                    }
                } catch (PDOException $exception) {
                    if (($exception->errorInfo[1] ?? null) !== 1062) {
                        throw $exception;
                    }

                    $errors[] = 'รหัสเครื่องนี้มีในระบบแล้ว';
                }
            }
        } elseif ($section === 'computers' && $action === 'toggle') {
            $computerId = filter_var($_POST['computer_id'] ?? null, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]);
            $requestedStatus = $_POST['new_status'] ?? null;
            if ($computerId === false) {
                $errors[] = 'รหัสคอมพิวเตอร์ไม่ถูกต้อง';
            } elseif (!in_array($requestedStatus, ['0', '1'], true)) {
                $errors[] = 'สถานะคอมพิวเตอร์ไม่ถูกต้อง';
            } else {
                $newStatus = (int) $requestedStatus;
                $statement = $pdo->prepare('SELECT 1 FROM computers WHERE id = :id');
                $statement->execute(['id' => $computerId]);
                if ($statement->fetchColumn() === false) {
                    $errors[] = 'ไม่พบคอมพิวเตอร์ที่ต้องการเปลี่ยนสถานะ';
                } else {
                    $statement = $pdo->prepare(
                        'UPDATE computers SET is_active = :is_active WHERE id = :id'
                    );
                    $statement->execute(['is_active' => $newStatus, 'id' => $computerId]);
                    header('Location: settings.php?saved=computer_toggled&section=computers', true, 303);
                    exit;
                }
            }
        } elseif ($section === 'staff' && $action === 'update') {
            $staffId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]);
            $staffForm['id'] = is_string($_POST['user_id'] ?? null) ? $_POST['user_id'] : '';
            $staffForm['role'] = is_string($_POST['role'] ?? null) ? $_POST['role'] : '';
            $staffForm['status'] = is_string($_POST['status'] ?? null) ? $_POST['status'] : '';

            if ($staffId === false) {
                $errors[] = 'รหัสบัญชีไม่ถูกต้อง';
            } elseif (!in_array($staffForm['role'], ['admin', 'technician'], true)) {
                $errors[] = 'ประเภทบัญชีไม่ถูกต้อง';
            } elseif (!in_array($staffForm['status'], ['pending', 'active', 'rejected'], true)) {
                $errors[] = 'สถานะบัญชีไม่ถูกต้อง';
            } elseif ($staffId === (int) $_SESSION['auth_user_id']) {
                $errors[] = 'ไม่สามารถแก้ไขสถานะหรือสิทธิ์บัญชีที่กำลังใช้งานได้จากหน้านี้';
            } else {
                $statement = $pdo->prepare('SELECT role FROM users WHERE id = :id');
                $statement->execute(['id' => $staffId]);
                $existingRole = $statement->fetchColumn();
                if (!is_string($existingRole) || $existingRole === 'super_admin') {
                    $errors[] = 'ไม่พบเจ้าหน้าที่ หรือบัญชีนี้ไม่สามารถแก้ไขได้';
                } else {
                    $statement = $pdo->prepare(
                        'UPDATE users SET role = :role, status = :status WHERE id = :id'
                    );
                    $statement->execute([
                        'role' => $staffForm['role'],
                        'status' => $staffForm['status'],
                        'id' => $staffId,
                    ]);
                    header('Location: settings.php?saved=staff_updated&section=staff', true, 303);
                    exit;
                }
            }
        } elseif ($section === 'profile' && $action === 'save') {
            $siteName = is_string($_POST['site_name'] ?? null) ? trim($_POST['site_name']) : '';
            $institutionName = is_string($_POST['institution_name'] ?? null)
                ? trim($_POST['institution_name'])
                : '';
            $qrReportUrl = is_string($_POST['qr_report_url'] ?? null)
                ? trim($_POST['qr_report_url'])
                : '';
            $urlParts = parse_url($qrReportUrl);
            $validReportUrl = filter_var($qrReportUrl, FILTER_VALIDATE_URL) !== false
                && is_array($urlParts)
                && in_array(strtolower($urlParts['scheme'] ?? ''), ['http', 'https'], true)
                && isset($urlParts['host'])
                && !isset($urlParts['user'])
                && !isset($urlParts['pass'])
                && !isset($urlParts['query'])
                && !isset($urlParts['fragment'])
                && str_ends_with(strtolower($urlParts['path'] ?? ''), '.php');

            if ($siteName === '' || mb_strlen($siteName, 'UTF-8') > 100) {
                $errors[] = 'ชื่อระบบต้องมีความยาว 1-100 ตัวอักษร';
            }
            if ($institutionName === '' || mb_strlen($institutionName, 'UTF-8') > 150) {
                $errors[] = 'ชื่อวิทยาลัยต้องมีความยาว 1-150 ตัวอักษร';
            }
            if (!$validReportUrl) {
                $errors[] = 'URL QR ต้องเป็น URL http/https ที่ลงท้ายด้วยไฟล์ .php และไม่ใส่ query string';
            }

            if ($errors === []) {
                $pdo->beginTransaction();
                try {
                    save_app_setting($pdo, 'site_name', $siteName);
                    save_app_setting($pdo, 'institution_name', $institutionName);
                    save_app_setting($pdo, 'qr_report_url', $qrReportUrl);
                    $pdo->commit();
                } catch (Throwable $exception) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $exception;
                }
                header('Location: settings.php?saved=profile_saved&section=profile', true, 303);
                exit;
            }
        } elseif ($section === 'security' && $action === 'change_password') {
            $currentPassword = is_string($_POST['current_password'] ?? null)
                ? $_POST['current_password']
                : '';
            $newPassword = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
            $confirmPassword = is_string($_POST['confirm_password'] ?? null)
                ? $_POST['confirm_password']
                : '';
            $newPasswordLength = preg_match_all('/./us', $newPassword);

            $statement = $pdo->prepare(
                'SELECT password_hash FROM users WHERE id = :id AND role = :role AND status = :status'
            );
            $statement->execute([
                'id' => (int) $_SESSION['auth_user_id'],
                'role' => 'super_admin',
                'status' => 'active',
            ]);
            $currentHash = $statement->fetchColumn();

            if (!is_string($currentHash) || !password_verify($currentPassword, $currentHash)) {
                $errors[] = 'รหัสผ่านปัจจุบันไม่ถูกต้อง';
            }
            if ($newPasswordLength === false || $newPasswordLength < 8) {
                $errors[] = 'รหัสผ่านใหม่ต้องมีอย่างน้อย 8 ตัวอักษร';
            }
            if ($newPassword !== $confirmPassword) {
                $errors[] = 'ยืนยันรหัสผ่านใหม่ไม่ตรงกัน';
            }
            if ($currentPassword === $newPassword) {
                $errors[] = 'รหัสผ่านใหม่ต้องไม่ซ้ำกับรหัสผ่านปัจจุบัน';
            }

            if ($errors === []) {
                $statement = $pdo->prepare(
                    'UPDATE users SET password_hash = :password_hash WHERE id = :id'
                );
                $statement->execute([
                    'password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
                    'id' => (int) $_SESSION['auth_user_id'],
                ]);
                header('Location: settings.php?saved=password_saved&section=security', true, 303);
                exit;
            }
        } else {
            $errors[] = 'ไม่พบคำสั่งตั้งค่าที่ต้องการ';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['edit_computer'])) {
    $editComputerId = filter_var($_GET['edit_computer'], FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
    if ($editComputerId === false) {
        $errors[] = 'รหัสคอมพิวเตอร์ไม่ถูกต้อง';
    } else {
        $statement = $pdo->prepare(
            'SELECT id, computer_code, room_number FROM computers WHERE id = :id'
        );
        $statement->execute(['id' => $editComputerId]);
        $computerToEdit = $statement->fetch();
        if ($computerToEdit === false) {
            $errors[] = 'ไม่พบคอมพิวเตอร์ที่ต้องการแก้ไข';
        } else {
            $computerForm = [
                'id' => (string) $computerToEdit['id'],
                'computer_code' => $computerToEdit['computer_code'],
                'room_number' => $computerToEdit['room_number'],
            ];
        }
    }
}

$computers = $pdo->query(
    'SELECT c.id, c.computer_code, c.room_number, c.is_active,
            (SELECT COUNT(*) FROM tickets t WHERE t.computer_id = c.id) AS ticket_count
     FROM computers c
     ORDER BY c.is_active DESC, c.room_number, c.computer_code'
)->fetchAll();
$staff = $pdo->query(
    "SELECT id, username, role, status, created_at
     FROM users
     WHERE role <> 'super_admin'
     ORDER BY FIELD(status, 'pending', 'active', 'rejected'), username"
)->fetchAll();
$siteName = app_setting($pdo, 'site_name', 'Smart Lab Repair');
$institutionName = app_setting($pdo, 'institution_name', 'ระบบแจ้งซ่อมคอมพิวเตอร์');
$qrReportUrl = app_setting($pdo, 'qr_report_url', 'http://localhost/repair_system/report.php');
$statusLabels = [
    'pending' => ['label' => 'รออนุมัติ', 'class' => 'status-progress'],
    'active' => ['label' => 'ใช้งาน', 'class' => 'status-completed'],
    'rejected' => ['label' => 'ปิดใช้งาน', 'class' => 'status-pending'],
];
?>
<!doctype html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ตั้งค่าระบบ | <?= $escape($siteName) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="app.css" rel="stylesheet">
</head>
<body>
<header class="app-topbar">
    <nav class="container-fluid container-xxl d-flex justify-content-between align-items-center py-3 gap-3">
        <a class="app-brand" href="dashboard.php">
            <span class="brand-mark">S</span>
            <span><?= $escape($siteName) ?><span class="brand-caption"><?= $escape($institutionName) ?></span></span>
        </a>
        <a class="btn btn-sm btn-outline-secondary" href="dashboard.php">กลับ Dashboard</a>
    </nav>
</header>

<main class="app-content">
    <div class="page-eyebrow">ผู้ดูแลระบบ</div>
    <h1 class="page-heading">ตั้งค่าระบบ</h1>
    <p class="page-subtitle mb-4">จัดการข้อมูลคอมพิวเตอร์ บัญชีเจ้าหน้าที่ และค่าที่ใช้แสดงในระบบ</p>

    <?php if ($flashMessage !== null): ?>
        <div class="alert alert-success rounded-4 border-0 shadow-sm" role="status"><?= $escape($flashMessage) ?></div>
    <?php endif; ?>
    <?php foreach ($errors as $error): ?>
        <div class="alert alert-danger rounded-4" role="alert"><?= $escape($error) ?></div>
    <?php endforeach; ?>

    <div class="row g-4">
        <aside class="col-12 col-lg-3">
            <nav class="surface-card p-2 d-flex flex-row flex-lg-column gap-1" aria-label="หมวดตั้งค่า">
                <a class="btn text-start <?= $activeSection === 'computers' ? 'btn-primary' : 'btn-light' ?>" href="settings.php?section=computers#computers">คอมพิวเตอร์</a>
                <a class="btn text-start <?= $activeSection === 'staff' ? 'btn-primary' : 'btn-light' ?>" href="settings.php?section=staff#staff">เจ้าหน้าที่</a>
                <a class="btn text-start <?= $activeSection === 'profile' ? 'btn-primary' : 'btn-light' ?>" href="settings.php?section=profile#profile">ข้อมูลระบบและ QR</a>
                <a class="btn text-start <?= $activeSection === 'security' ? 'btn-primary' : 'btn-light' ?>" href="settings.php?section=security#security">ความปลอดภัย</a>
            </nav>
        </aside>

        <div class="col-12 col-lg-9">
            <?php if ($activeSection === 'computers'): ?>
                <section id="computers" class="surface-card mb-4">
                    <div class="p-4 border-bottom">
                        <div class="page-eyebrow">คลังอุปกรณ์</div>
                        <h2 class="h5 mb-1">จัดการคอมพิวเตอร์</h2>
                        <p class="text-secondary small mb-0">เพิ่มหรือแก้ไขรหัสเครื่องและห้อง ปิดใช้งานเครื่องเพื่อหยุดรับแจ้งใหม่โดยเก็บประวัติเดิมไว้</p>
                    </div>
                    <form method="post" class="p-4">
                        <input type="hidden" name="csrf_token" value="<?= $escape(auth_csrf_token()) ?>">
                        <input type="hidden" name="section" value="computers">
                        <input type="hidden" name="action" value="save">
                        <input type="hidden" name="computer_id" value="<?= $escape($computerForm['id']) ?>">
                        <h3 class="h6 mb-3"><?= $computerForm['id'] !== '' ? 'แก้ไขเครื่อง' : 'เพิ่มคอมพิวเตอร์' ?></h3>
                        <div class="row g-3">
                            <div class="col-md-5">
                                <label for="computer-code" class="form-label">รหัสเครื่อง</label>
                                <input class="form-control" id="computer-code" name="computer_code" maxlength="50" pattern="[a-zA-Z0-9._-]{1,50}" value="<?= $escape($computerForm['computer_code']) ?>" required>
                            </div>
                            <div class="col-md-5">
                                <label for="room-number" class="form-label">ห้อง</label>
                                <input class="form-control" id="room-number" name="room_number" maxlength="100" value="<?= $escape($computerForm['room_number']) ?>" required>
                            </div>
                            <div class="col-md-2 d-flex align-items-end">
                                <button class="btn btn-primary w-100" type="submit">บันทึก</button>
                            </div>
                        </div>
                    </form>
                    <div class="table-responsive border-top">
                        <table class="table align-middle mb-0">
                            <thead><tr><th>เครื่อง / ห้อง</th><th>ใบแจ้ง</th><th>สถานะ</th><th class="text-end">จัดการ</th></tr></thead>
                            <tbody>
                            <?php foreach ($computers as $computer): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?= $escape($computer['computer_code']) ?></div>
                                        <div class="small text-secondary"><?= $escape($computer['room_number']) ?></div>
                                    </td>
                                    <td><?= (int) $computer['ticket_count'] ?></td>
                                    <td><span class="badge <?= (int) $computer['is_active'] === 1 ? 'status-completed' : 'status-pending' ?>"><?= (int) $computer['is_active'] === 1 ? 'ใช้งาน' : 'ปิดใช้งาน' ?></span></td>
                                    <td>
                                        <div class="d-flex justify-content-end gap-2">
                                            <a class="btn btn-sm btn-outline-primary" href="settings.php?section=computers&edit_computer=<?= (int) $computer['id'] ?>#computers">แก้ไข</a>
                                            <form method="post">
                                                <input type="hidden" name="csrf_token" value="<?= $escape(auth_csrf_token()) ?>">
                                                <input type="hidden" name="section" value="computers">
                                                <input type="hidden" name="action" value="toggle">
                                                <input type="hidden" name="computer_id" value="<?= (int) $computer['id'] ?>">
                                                <input type="hidden" name="new_status" value="<?= (int) $computer['is_active'] === 1 ? '0' : '1' ?>">
                                                <button class="btn btn-sm <?= (int) $computer['is_active'] === 1 ? 'btn-outline-danger' : 'btn-outline-success' ?>" type="submit"><?= (int) $computer['is_active'] === 1 ? 'ปิดใช้งาน' : 'เปิดใช้งาน' ?></button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if ($computers === []): ?>
                                <tr><td colspan="4" class="text-center text-secondary py-4">ยังไม่มีข้อมูลคอมพิวเตอร์</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            <?php elseif ($activeSection === 'staff'): ?>
                <section id="staff" class="surface-card">
                    <div class="p-4 border-bottom d-flex flex-column flex-sm-row justify-content-between gap-2">
                        <div>
                            <div class="page-eyebrow">การเข้าถึงระบบ</div>
                            <h2 class="h5 mb-1">บัญชีเจ้าหน้าที่</h2>
                            <p class="text-secondary small mb-0">จัดการบทบาทและเปิด/ปิดบัญชี ผู้สมัครใหม่จะรออนุมัติก่อนใช้งาน</p>
                        </div>
                        <a class="btn btn-sm btn-outline-primary align-self-start" href="register.php">เพิ่มบัญชีโดยตรง</a>
                    </div>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead><tr><th>ชื่อผู้ใช้</th><th>สิทธิ์</th><th>สถานะ</th><th class="text-end">บันทึก</th></tr></thead>
                            <tbody>
                            <?php foreach ($staff as $member): ?>
                                <?php
                                $status = $statusLabels[$member['status']] ?? ['label' => 'ไม่ทราบสถานะ', 'class' => 'bg-light text-secondary'];
                                $isEditing = $staffForm['id'] === (string) $member['id'];
                                $formRole = $isEditing ? $staffForm['role'] : $member['role'];
                                $formStatus = $isEditing ? $staffForm['status'] : $member['status'];
                                ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?= $escape($member['username']) ?></div>
                                        <div class="small text-secondary">สมัคร <?= $escape($member['created_at']) ?></div>
                                    </td>
                                    <td colspan="2">
                                        <form method="post" id="staff-form-<?= (int) $member['id'] ?>">
                                            <input type="hidden" name="csrf_token" value="<?= $escape(auth_csrf_token()) ?>">
                                            <input type="hidden" name="section" value="staff">
                                            <input type="hidden" name="action" value="update">
                                            <input type="hidden" name="user_id" value="<?= (int) $member['id'] ?>">
                                            <div class="d-flex flex-wrap gap-2">
                                                <select class="form-select form-select-sm w-auto" name="role" aria-label="สิทธิ์ <?= $escape($member['username']) ?>">
                                                    <option value="technician" <?= $formRole === 'technician' ? 'selected' : '' ?>>ช่าง</option>
                                                    <option value="admin" <?= $formRole === 'admin' ? 'selected' : '' ?>>แอดมิน</option>
                                                </select>
                                                <select class="form-select form-select-sm w-auto" name="status" aria-label="สถานะ <?= $escape($member['username']) ?>">
                                                    <option value="pending" <?= $formStatus === 'pending' ? 'selected' : '' ?>>รออนุมัติ</option>
                                                    <option value="active" <?= $formStatus === 'active' ? 'selected' : '' ?>>ใช้งาน</option>
                                                    <option value="rejected" <?= $formStatus === 'rejected' ? 'selected' : '' ?>>ปิดใช้งาน</option>
                                                </select>
                                            </div>
                                        </form>
                                    </td>
                                    <td class="text-end">
                                        <span class="badge <?= $escape($status['class']) ?> me-2"><?= $escape($status['label']) ?></span>
                                        <button class="btn btn-sm btn-primary" type="submit" form="staff-form-<?= (int) $member['id'] ?>">บันทึก</button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if ($staff === []): ?>
                                <tr><td colspan="4" class="text-center text-secondary py-4">ยังไม่มีบัญชีเจ้าหน้าที่</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            <?php elseif ($activeSection === 'profile'): ?>
                <section id="profile" class="surface-card">
                    <div class="p-4 border-bottom">
                        <div class="page-eyebrow">ปรับแต่งระบบ</div>
                        <h2 class="h5 mb-1">ข้อมูลระบบและ QR Code</h2>
                        <p class="text-secondary small mb-0">ข้อมูลนี้ใช้บนหัวเว็บและเป็นปลายทางที่เข้ารหัสอยู่ใน QR Code ที่สร้างใหม่</p>
                    </div>
                    <form method="post" class="p-4">
                        <input type="hidden" name="csrf_token" value="<?= $escape(auth_csrf_token()) ?>">
                        <input type="hidden" name="section" value="profile">
                        <input type="hidden" name="action" value="save">
                        <div class="mb-3">
                            <label for="site-name" class="form-label">ชื่อระบบ</label>
                            <input class="form-control" id="site-name" name="site_name" maxlength="100" value="<?= $escape($siteName) ?>" required>
                        </div>
                        <div class="mb-3">
                            <label for="institution-name" class="form-label">ชื่อวิทยาลัยหรือหน่วยงาน</label>
                            <input class="form-control" id="institution-name" name="institution_name" maxlength="150" value="<?= $escape($institutionName) ?>" required>
                        </div>
                        <div class="mb-4">
                            <label for="qr-report-url" class="form-label">URL หน้าแจ้งซ่อมสำหรับ QR Code</label>
                            <input class="form-control" type="url" id="qr-report-url" name="qr_report_url" value="<?= $escape($qrReportUrl) ?>" placeholder="http://192.168.1.10/repair_system/report.php" required>
                            <div class="form-text">ระบุ URL แบบเต็มที่โทรศัพท์ในเครือข่ายวิทยาลัยเข้าถึงได้ ลงท้ายด้วย report.php และไม่ต้องใส่ comp_id</div>
                        </div>
                        <button class="btn btn-primary" type="submit">บันทึกการตั้งค่า</button>
                    </form>
                </section>
            <?php else: ?>
                <section id="security" class="surface-card">
                    <div class="p-4 border-bottom">
                        <div class="page-eyebrow">บัญชีของฉัน</div>
                        <h2 class="h5 mb-1">เปลี่ยนรหัสผ่าน</h2>
                        <p class="text-secondary small mb-0">ตั้งรหัสผ่านใหม่อย่างน้อย 8 ตัวอักษร และอย่าใช้ซ้ำกับบริการอื่น</p>
                    </div>
                    <form method="post" class="p-4">
                        <input type="hidden" name="csrf_token" value="<?= $escape(auth_csrf_token()) ?>">
                        <input type="hidden" name="section" value="security">
                        <input type="hidden" name="action" value="change_password">
                        <div class="mb-3">
                            <label for="current-password" class="form-label">รหัสผ่านปัจจุบัน</label>
                            <input class="form-control" type="password" id="current-password" name="current_password" autocomplete="current-password" required>
                        </div>
                        <div class="mb-3">
                            <label for="new-password" class="form-label">รหัสผ่านใหม่</label>
                            <input class="form-control" type="password" id="new-password" name="new_password" autocomplete="new-password" minlength="8" required>
                        </div>
                        <div class="mb-4">
                            <label for="confirm-password" class="form-label">ยืนยันรหัสผ่านใหม่</label>
                            <input class="form-control" type="password" id="confirm-password" name="confirm_password" autocomplete="new-password" minlength="8" required>
                        </div>
                        <button class="btn btn-primary" type="submit">เปลี่ยนรหัสผ่าน</button>
                    </form>
                </section>
            <?php endif; ?>
        </div>
    </div>
</main>
</body>
</html>
