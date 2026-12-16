<?php
declare(strict_types=1);

require __DIR__ . '/db_connect.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/app_helpers.php';
require_admin($pdo);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method Not Allowed');
}
if (!auth_csrf_is_valid($_POST['csrf_token'] ?? null)) {
    http_response_code(400);
    exit('เซสชันหมดอายุ กรุณากลับไปหน้าเดิมแล้วลองอีกครั้ง');
}

$action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
$assetId = filter_var($_POST['asset_id'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);

if ($action === 'delete') {
    if ($assetId === false) {
        http_response_code(400);
        exit('รหัสเครื่องไม่ถูกต้อง');
    }

    $pdo->beginTransaction();
    try {
        $statement = $pdo->prepare('SELECT id FROM computers WHERE id = :id FOR UPDATE');
        $statement->execute(['id' => $assetId]);
        if ($statement->fetchColumn() === false) {
            $pdo->rollBack();
            header('Location: dashboard.php?section=assets&asset_action=not_found', true, 303);
            exit;
        }

        $statement = $pdo->prepare('SELECT COUNT(*) FROM tickets WHERE computer_id = :id');
        $statement->execute(['id' => $assetId]);
        if ((int) $statement->fetchColumn() > 0) {
            $statement = $pdo->prepare(
                "UPDATE computers
                 SET is_active = 0, asset_status = 'retired'
                 WHERE id = :id"
            );
            $statement->execute(['id' => $assetId]);
            $result = 'asset_retired';
        } else {
            $statement = $pdo->prepare('DELETE FROM computers WHERE id = :id');
            $statement->execute(['id' => $assetId]);
            $result = 'asset_deleted';
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    header('Location: dashboard.php?section=assets&asset_action=' . $result, true, 303);
    exit;
}

if ($action === 'save') {
    $computerCode = is_string($_POST['computer_code'] ?? null) ? trim($_POST['computer_code']) : '';
    $assetName = is_string($_POST['asset_name'] ?? null) ? trim($_POST['asset_name']) : '';
    $category = is_string($_POST['category'] ?? null) ? $_POST['category'] : '';
    $department = is_string($_POST['department'] ?? null) ? trim($_POST['department']) : '';
    $roomNumber = is_string($_POST['room_number'] ?? null) ? trim($_POST['room_number']) : '';
    $location = is_string($_POST['location'] ?? null) ? trim($_POST['location']) : '';
    $owner = is_string($_POST['owner'] ?? null) ? trim($_POST['owner']) : '';
    $specs = is_string($_POST['specs'] ?? null) ? trim($_POST['specs']) : '';
    $assetStatus = is_string($_POST['asset_status'] ?? null) ? $_POST['asset_status'] : '';
    $activeInput = $_POST['is_active'] ?? null;
    $isActive = $activeInput === '1' ? 1 : 0;
    $errors = [];

    if (!preg_match('/\A[a-zA-Z0-9._-]{1,50}\z/', $computerCode)) {
        $errors[] = 'รหัสทรัพย์สินไม่ถูกต้อง';
    }
    if ($assetName === '' || mb_strlen($assetName, 'UTF-8') > 150) {
        $errors[] = 'ชื่อเครื่องต้องมีความยาว 1-150 ตัวอักษร';
    }
    if (!array_key_exists($category, asset_category_options())) {
        $errors[] = 'ประเภทอุปกรณ์ไม่ถูกต้อง';
    }
    if ($department === '' || mb_strlen($department, 'UTF-8') > 100) {
        $errors[] = 'กรุณาระบุแผนก ความยาวไม่เกิน 100 ตัวอักษร';
    }
    if ($roomNumber === '' || mb_strlen($roomNumber, 'UTF-8') > 100) {
        $errors[] = 'กรุณาระบุห้อง ความยาวไม่เกิน 100 ตัวอักษร';
    }
    if (mb_strlen($location, 'UTF-8') > 150 || mb_strlen($owner, 'UTF-8') > 100) {
        $errors[] = 'สถานที่หรือผู้ถือครองยาวเกินกำหนด';
    }
    $specsLength = preg_match_all('/./us', $specs);
    if ($specsLength === false || $specsLength > 5000) {
        $errors[] = 'รายละเอียดสเปกต้องไม่เกิน 5,000 ตัวอักษร';
    }
    if (!array_key_exists($assetStatus, asset_status_options())) {
        $errors[] = 'สถานะอุปกรณ์ไม่ถูกต้อง';
    }
    if (!in_array($activeInput, ['0', '1'], true)) {
        $errors[] = 'สถานะการใช้งานไม่ถูกต้อง';
    }
    if (($_POST['asset_id'] ?? '') !== '' && $assetId === false) {
        $errors[] = 'รหัสเครื่องไม่ถูกต้อง';
    }

    if ($errors !== []) {
        http_response_code(422);
        exit(implode(' ', $errors));
    }
    if ($assetStatus === 'retired') {
        $isActive = 0;
    }

    try {
        if ($assetId === false) {
            $statement = $pdo->prepare(
                'INSERT INTO computers (
                    computer_code, room_number, asset_name, category, department,
                    location, owner, specs, asset_status, is_active
                 ) VALUES (
                    :computer_code, :room_number, :asset_name, :category, :department,
                    :location, :owner, :specs, :asset_status, :is_active
                 )'
            );
            $statement->execute([
                'computer_code' => $computerCode,
                'room_number' => $roomNumber,
                'asset_name' => $assetName,
                'category' => $category,
                'department' => $department,
                'location' => $location,
                'owner' => $owner,
                'specs' => $specs !== '' ? $specs : null,
                'asset_status' => $assetStatus,
                'is_active' => $isActive,
            ]);
        } else {
            $statement = $pdo->prepare(
                'UPDATE computers
                 SET computer_code = :computer_code,
                     room_number = :room_number,
                     asset_name = :asset_name,
                     category = :category,
                     department = :department,
                     location = :location,
                     owner = :owner,
                     specs = :specs,
                     asset_status = :asset_status,
                     is_active = :is_active
                 WHERE id = :id'
            );
            $statement->execute([
                'computer_code' => $computerCode,
                'room_number' => $roomNumber,
                'asset_name' => $assetName,
                'category' => $category,
                'department' => $department,
                'location' => $location,
                'owner' => $owner,
                'specs' => $specs !== '' ? $specs : null,
                'asset_status' => $assetStatus,
                'is_active' => $isActive,
                'id' => $assetId,
            ]);
            if ($statement->rowCount() === 0) {
                $statement = $pdo->prepare('SELECT 1 FROM computers WHERE id = :id');
                $statement->execute(['id' => $assetId]);
                if ($statement->fetchColumn() === false) {
                    http_response_code(404);
                    exit('ไม่พบข้อมูลเครื่องที่ต้องการแก้ไข');
                }
            }
        }
    } catch (PDOException $exception) {
        if (($exception->errorInfo[1] ?? null) !== 1062) {
            throw $exception;
        }
        http_response_code(409);
        exit('รหัสทรัพย์สินนี้มีในระบบแล้ว');
    }

    header('Location: dashboard.php?section=assets&asset_action=saved', true, 303);
    exit;
}

http_response_code(400);
exit('ไม่พบคำสั่งจัดการทะเบียนเครื่อง');
