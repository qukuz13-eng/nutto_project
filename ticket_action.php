<?php
declare(strict_types=1);

require __DIR__ . '/db_connect.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/app_helpers.php';
require_login($pdo);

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
$ticketId = filter_var($_POST['ticket_id'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);

if ($action === 'delete') {
    require_admin($pdo);
    if ($ticketId === false) {
        http_response_code(400);
        exit('รหัสใบงานไม่ถูกต้อง');
    }
    $statement = $pdo->prepare('DELETE FROM tickets WHERE id = :id');
    $statement->execute(['id' => $ticketId]);
    header(
        'Location: dashboard.php?section=tickets&ticket_action='
            . ($statement->rowCount() === 1 ? 'deleted' : 'not_found'),
        true,
        303
    );
    exit;
}

if ($action !== 'save') {
    http_response_code(400);
    exit('ไม่พบคำสั่งจัดการใบงาน');
}

$computerId = filter_var($_POST['computer_id'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
$symptom = is_string($_POST['symptom'] ?? null) ? trim($_POST['symptom']) : '';
$reporterName = is_string($_POST['reporter_name'] ?? null) ? trim($_POST['reporter_name']) : '';
$reporterContact = is_string($_POST['reporter_contact'] ?? null) ? trim($_POST['reporter_contact']) : '';
$issueCategory = is_string($_POST['issue_category'] ?? null) ? $_POST['issue_category'] : '';
$urgency = is_string($_POST['urgency'] ?? null) ? $_POST['urgency'] : '';
$additionalDetails = is_string($_POST['additional_details'] ?? null)
    ? trim($_POST['additional_details'])
    : '';
$resolutionDetails = is_string($_POST['resolution_details'] ?? null)
    ? trim($_POST['resolution_details'])
    : '';
$technician = is_string($_POST['technician'] ?? null) ? trim($_POST['technician']) : '';
$status = is_string($_POST['status'] ?? null) ? $_POST['status'] : '';
$reportedAtInput = is_string($_POST['reported_at'] ?? null) ? trim($_POST['reported_at']) : '';
$completedAtInput = is_string($_POST['completed_at'] ?? null) ? trim($_POST['completed_at']) : '';
$errors = [];
$symptoms = ['จอไม่ติด', 'เล่นเน็ตไม่ได้', 'เมาส์/คีย์บอร์ดค้าง', 'เปิดไม่ติด', 'อื่นๆ'];

if ($computerId === false || !in_array($symptom, $symptoms, true)) {
    $errors[] = 'กรุณาเลือกเครื่องและอาการให้ถูกต้อง';
}
if ($reporterName === '' || mb_strlen($reporterName, 'UTF-8') > 100) {
    $errors[] = 'กรุณาระบุชื่อผู้แจ้ง ความยาวไม่เกิน 100 ตัวอักษร';
}
if ($reporterContact === '' || mb_strlen($reporterContact, 'UTF-8') > 100) {
    $errors[] = 'กรุณาระบุช่องทางติดต่อ ความยาวไม่เกิน 100 ตัวอักษร';
}
if (!array_key_exists($issueCategory, issue_category_options())) {
    $errors[] = 'หมวดหมู่ปัญหาไม่ถูกต้อง';
}
if (!array_key_exists($urgency, urgency_options())) {
    $errors[] = 'ระดับความเร่งด่วนไม่ถูกต้อง';
}
if (!array_key_exists($status, ticket_status_options())) {
    $errors[] = 'สถานะใบงานไม่ถูกต้อง';
}
if (mb_strlen($technician, 'UTF-8') > 100) {
    $errors[] = 'ชื่อช่างต้องไม่เกิน 100 ตัวอักษร';
}
$detailsLength = preg_match_all('/./us', $additionalDetails);
if ($detailsLength === false || $detailsLength > 5000) {
    $errors[] = 'รายละเอียดอาการต้องไม่เกิน 5,000 ตัวอักษร';
}
$resolutionLength = preg_match_all('/./us', $resolutionDetails);
if ($resolutionLength === false || $resolutionLength > 5000) {
    $errors[] = 'รายละเอียดการแก้ไขต้องไม่เกิน 5,000 ตัวอักษร';
}
if ($status === 'completed' && $resolutionDetails === '') {
    $errors[] = 'กรุณาบันทึกรายละเอียดการซ่อมก่อนปิดงาน';
}
if (($_POST['ticket_id'] ?? '') !== '' && $ticketId === false) {
    $errors[] = 'รหัสใบงานไม่ถูกต้อง';
}

$parseDateTime = static function (string $value): ?string {
    if ($value === '') {
        return null;
    }
    $dateTime = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value);
    $dateErrors = DateTimeImmutable::getLastErrors();
    if (
        $dateTime === false
        || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
        || $dateTime->format('Y-m-d\TH:i') !== $value
    ) {
        return null;
    }

    return $dateTime->format('Y-m-d H:i:s');
};

$reportedAt = null;
$completedAt = null;
if ($ticketId !== false) {
    $reportedAt = $parseDateTime($reportedAtInput);
    if ($reportedAt === null) {
        $errors[] = 'วันเวลาที่แจ้งไม่ถูกต้อง';
    }
}
if ($status === 'completed') {
    $completedAt = $completedAtInput === '' ? date('Y-m-d H:i:s') : $parseDateTime($completedAtInput);
    if ($completedAt === null) {
        $errors[] = 'วันเวลาปิดงานไม่ถูกต้อง';
    }
}
if ($errors !== []) {
    http_response_code(422);
    exit(implode(' ', $errors));
}

$statement = $pdo->prepare('SELECT is_active FROM computers WHERE id = :id');
$statement->execute(['id' => $computerId]);
$computerIsActive = $statement->fetchColumn();
if ($computerIsActive === false) {
    http_response_code(404);
    exit('ไม่พบเครื่องคอมพิวเตอร์ที่เลือก');
}
if ($ticketId === false && (int) $computerIsActive !== 1) {
    http_response_code(422);
    exit('เครื่องนี้ปิดใช้งานอยู่ ไม่สามารถเปิดใบงานใหม่ได้');
}

$values = [
    'computer_id' => $computerId,
    'symptom' => $symptom,
    'additional_details' => $additionalDetails !== '' ? $additionalDetails : null,
    'reporter_name' => $reporterName,
    'reporter_contact' => $reporterContact,
    'issue_category' => $issueCategory,
    'urgency' => $urgency,
    'technician' => $technician !== '' ? $technician : null,
    'status' => $status,
    'completed_at' => $completedAt,
    'resolution_details' => $resolutionDetails !== '' ? $resolutionDetails : null,
];

if ($ticketId === false) {
    $statement = $pdo->prepare(
        'INSERT INTO tickets (
           computer_id, symptom, additional_details, reporter_name, reporter_contact,
           issue_category, urgency, technician, status, completed_at, resolution_details
         ) VALUES (
            :computer_id, :symptom, :additional_details, :reporter_name, :reporter_contact,
            :issue_category, :urgency, :technician, :status, :completed_at, :resolution_details
         )'
    );
    $statement->execute($values);
    $result = 'created';
} else {
    $values['id'] = $ticketId;
    $values['reported_at'] = $reportedAt;
    $statement = $pdo->prepare(
        'UPDATE tickets
         SET computer_id = :computer_id,
             symptom = :symptom,
             additional_details = :additional_details,
             reporter_name = :reporter_name,
             reporter_contact = :reporter_contact,
             issue_category = :issue_category,
             urgency = :urgency,
             technician = :technician,
             status = :status,
             reported_at = :reported_at,
             completed_at = :completed_at,
             resolution_details = :resolution_details
         WHERE id = :id'
    );
    $statement->execute($values);
    if ($statement->rowCount() > 0) {
        $result = 'updated';
    } else {
        $statement = $pdo->prepare('SELECT 1 FROM tickets WHERE id = :id');
        $statement->execute(['id' => $ticketId]);
        if ($statement->fetchColumn() === false) {
            http_response_code(404);
            exit('ไม่พบใบงานที่ต้องการแก้ไข');
        }
        $result = 'unchanged';
    }
}

header('Location: dashboard.php?section=tickets&ticket_action=' . $result, true, 303);
exit;
