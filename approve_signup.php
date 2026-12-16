<?php
declare(strict_types=1);

require __DIR__ . '/db_connect.php';
require __DIR__ . '/auth.php';
require_super_admin($pdo);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method Not Allowed');
}

if (!auth_csrf_is_valid($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    exit('คำขอไม่ถูกต้อง กรุณากลับไปโหลดหน้าใหม่แล้วลองอีกครั้ง');
}

$userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
$decision = $_POST['decision'] ?? '';

if ($userId === false || !in_array($decision, ['approve', 'reject'], true)) {
    http_response_code(400);
    exit('ข้อมูลคำขอไม่ถูกต้อง');
}

if ($decision === 'approve') {
    $statement = $pdo->prepare(
        "UPDATE users
         SET status = 'active'
         WHERE id = :id AND role = 'technician' AND status = 'pending'"
    );
    $statement->execute(['id' => $userId]);
    $result = $statement->rowCount() === 1 ? 'approved' : 'unchanged';
} else {
    $statement = $pdo->prepare(
        "UPDATE users
         SET status = 'rejected'
         WHERE id = :id AND role = 'technician' AND status = 'pending'"
    );
    $statement->execute(['id' => $userId]);
    $result = $statement->rowCount() === 1 ? 'rejected' : 'unchanged';
}

header('Location: dashboard.php?staff_request=' . $result . '#staff-approvals', true, 303);
exit;
