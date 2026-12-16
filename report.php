<?php
declare(strict_types=1);

session_start();
require __DIR__ . '/db_connect.php';
require __DIR__ . '/app_helpers.php';

// รายการอาการต้องตรงกับค่าที่กำหนดไว้ใน ENUM ของตาราง tickets
$symptoms = [
    'จอไม่ติด',
    'เล่นเน็ตไม่ได้',
    'เมาส์/คีย์บอร์ดค้าง',
    'เปิดไม่ติด',
    'อื่นๆ',
];
$issueCategories = issue_category_options();
$urgencyOptions = urgency_options();

$escape = static fn (string $value): string => htmlspecialchars(
    $value,
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);

$rawComputerId = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($_POST['comp_id'] ?? '')
    : ($_GET['comp_id'] ?? '');
$computerId = filter_var($rawComputerId, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);

if ($computerId === false) {
    http_response_code(400);
    $computer = null;
} else {
    $statement = $pdo->prepare(
        'SELECT id, computer_code, room_number, asset_name, category, department,
                location, owner, specs
         FROM computers
         WHERE id = :id AND is_active = 1'
    );
    $statement->execute(['id' => $computerId]);
    $computer = $statement->fetch();

    if ($computer === false) {
        $computer = null;
        http_response_code(404);
    }
}

if (!isset($_SESSION['report_csrf_token'])) {
    $_SESSION['report_csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$selectedSymptom = '';
$additionalDetails = '';
$reporterName = '';
$reporterContact = '';
$issueCategory = 'hardware';
$urgency = 'normal';
$submitted = isset($_GET['submitted']) && $_GET['submitted'] === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $computer !== null) {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['report_csrf_token'], $token)) {
        $errors[] = 'เซสชันหมดอายุหรือข้อมูลไม่ถูกต้อง กรุณาลองส่งแบบฟอร์มอีกครั้ง';
    }

    $selectedSymptom = is_string($_POST['symptom'] ?? null)
        ? trim($_POST['symptom'])
        : '';
    if (!in_array($selectedSymptom, $symptoms, true)) {
        $errors[] = 'กรุณาเลือกอาการเสียจากรายการ';
    }

    $additionalDetails = is_string($_POST['additional_details'] ?? null)
        ? trim($_POST['additional_details'])
        : '';
    $detailLength = preg_match_all('/./us', $additionalDetails);
    if ($detailLength === false || $detailLength > 5000) {
        $errors[] = 'รายละเอียดเพิ่มเติมยาวเกินกำหนด (ไม่เกิน 5,000 ตัวอักษร)';
    }

    $reporterName = is_string($_POST['reporter_name'] ?? null)
        ? trim($_POST['reporter_name'])
        : '';
    $reporterContact = is_string($_POST['reporter_contact'] ?? null)
        ? trim($_POST['reporter_contact'])
        : '';
    $issueCategory = is_string($_POST['issue_category'] ?? null)
        ? trim($_POST['issue_category'])
        : '';
    $urgency = is_string($_POST['urgency'] ?? null) ? $_POST['urgency'] : '';
    if ($reporterName === '' || mb_strlen($reporterName, 'UTF-8') > 100) {
        $errors[] = 'กรุณาระบุชื่อผู้แจ้ง ความยาวไม่เกิน 100 ตัวอักษร';
    }
    if ($reporterContact === '' || mb_strlen($reporterContact, 'UTF-8') > 100) {
        $errors[] = 'กรุณาระบุเบอร์ติดต่อหรือ LINE ID ความยาวไม่เกิน 100 ตัวอักษร';
    }
    if (!array_key_exists($issueCategory, $issueCategories)) {
        $errors[] = 'กรุณาเลือกหมวดหมู่ปัญหาจากรายการ';
    }
    if (!array_key_exists($urgency, $urgencyOptions)) {
        $errors[] = 'กรุณาเลือกระดับความเร่งด่วนจากรายการ';
    }

    if ($errors === []) {
        $statement = $pdo->prepare(
            "INSERT INTO tickets (
                computer_id, symptom, additional_details, reporter_name, reporter_contact,
                issue_category, urgency, status
             ) VALUES (
                :computer_id, :symptom, :additional_details, :reporter_name, :reporter_contact,
                :issue_category, :urgency, 'pending'
             )"
        );
        $statement->execute([
            'computer_id' => $computerId,
            'symptom' => $selectedSymptom,
            'additional_details' => $additionalDetails !== '' ? $additionalDetails : null,
            'reporter_name' => $reporterName,
            'reporter_contact' => $reporterContact,
            'issue_category' => $issueCategory,
            'urgency' => $urgency,
        ]);

        // เปลี่ยน token หลังบันทึกสำเร็จ และ redirect เพื่อป้องกันการส่งซ้ำเมื่อ refresh
        $_SESSION['report_csrf_token'] = bin2hex(random_bytes(32));
        header('Location: report.php?comp_id=' . $computerId . '&submitted=1', true, 303);
        exit;
    }
}

$pageTitle = 'แจ้งซ่อมคอมพิวเตอร์';
$siteName = app_setting($pdo, 'site_name', 'Smart Lab Repair');
$institutionName = app_setting($pdo, 'institution_name', 'ระบบแจ้งซ่อมคอมพิวเตอร์');
?>
<!doctype html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $escape($pageTitle) ?> | <?= $escape($siteName) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="app.css" rel="stylesheet">
</head>
<body>
<header class="app-topbar">
    <div class="container-fluid container-xxl d-flex align-items-center gap-3 py-3">
        <span class="app-brand">
            <span class="brand-mark">S</span>
            <span><?= $escape($siteName) ?><span class="brand-caption"><?= $escape($institutionName) ?></span></span>
        </span>
    </div>
</header>
<main class="app-content">
    <div class="row justify-content-center">
        <div class="col-12 col-lg-8">
            <section class="surface-card">
                <div class="card-body p-4 p-md-5">
                    <div class="page-eyebrow">แจ้งปัญหาอุปกรณ์</div>
                    <h1 class="h3 mb-2">แจ้งซ่อมคอมพิวเตอร์</h1>
                    <p class="page-subtitle mb-4">บอกอาการที่พบ ทีมช่างจะได้รับข้อมูลและเข้าตรวจสอบให้เร็วที่สุด</p>

                    <?php if ($computer === null): ?>
                        <div class="alert alert-danger rounded-4 mb-0" role="alert">
                            ไม่พบข้อมูลเครื่องคอมพิวเตอร์ กรุณาตรวจสอบ QR Code หรือติดต่อเจ้าหน้าที่
                        </div>
                    <?php else: ?>
                        <div class="computer-summary d-flex align-items-center gap-3 p-3 p-md-4 mb-4">
                            <span class="computer-summary-icon" aria-hidden="true">▣</span>
                            <div class="min-w-0">
                                <div class="small text-secondary mb-1">กำลังแจ้งซ่อมเครื่อง</div>
                                <div class="fw-semibold"><?= $escape($computer['computer_code']) ?></div>
                                <div class="small text-secondary"><?= $escape($computer['asset_name'] ?: $computer['computer_code']) ?></div>
                                <div class="small text-secondary"><?= $escape($computer['department'] ?: $computer['room_number']) ?> · <?= $escape($computer['location'] ?: $computer['room_number']) ?></div>
                                <div class="small text-secondary"><?= $escape($computer['category']) ?><?= $computer['owner'] !== '' ? ' · ผู้ถือครอง ' . $escape($computer['owner']) : '' ?></div>
                                <?php if ($computer['specs'] !== null && $computer['specs'] !== ''): ?>
                                    <div class="small text-secondary mt-1">สเปก: <?= $escape($computer['specs']) ?></div>
                                <?php endif; ?>
                            </div>
                            <span class="badge status-progress ms-auto">ระบุเครื่องแล้ว</span>
                        </div>

                        <?php foreach ($errors as $error): ?>
                            <div class="alert alert-danger" role="alert"><?= $escape($error) ?></div>
                        <?php endforeach; ?>

                        <form method="post" action="report.php?comp_id=<?= (int) $computer['id'] ?>">
                            <input type="hidden" name="comp_id" value="<?= (int) $computer['id'] ?>">
                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= $escape($_SESSION['report_csrf_token']) ?>"
                            >

                            <div class="row g-3 mb-4">
                                <div class="col-md-6">
                                    <label for="reporter-name" class="form-label">ชื่อผู้แจ้งซ่อม <span class="text-danger">*</span></label>
                                    <input
                                        class="form-control"
                                        id="reporter-name"
                                        name="reporter_name"
                                        maxlength="100"
                                        value="<?= $escape($reporterName) ?>"
                                        autocomplete="name"
                                        required
                                    >
                                </div>
                                <div class="col-md-6">
                                    <label for="reporter-contact" class="form-label">เบอร์ติดต่อ / LINE ID <span class="text-danger">*</span></label>
                                    <input
                                        class="form-control"
                                        id="reporter-contact"
                                        name="reporter_contact"
                                        maxlength="100"
                                        value="<?= $escape($reporterContact) ?>"
                                        autocomplete="tel"
                                        required
                                    >
                                </div>
                                <div class="col-md-6">
                                    <label for="issue-category" class="form-label">หมวดหมู่ปัญหา <span class="text-danger">*</span></label>
                                    <select class="form-select" id="issue-category" name="issue_category" required>
                                        <?php foreach ($issueCategories as $value => $category): ?>
                                            <option value="<?= $escape($value) ?>" <?= $issueCategory === $value ? 'selected' : '' ?>><?= $escape($category) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label for="urgency" class="form-label">ระดับความเร่งด่วน <span class="text-danger">*</span></label>
                                    <select class="form-select" id="urgency" name="urgency" required>
                                        <?php foreach ($urgencyOptions as $value => $label): ?>
                                            <option value="<?= $escape($value) ?>" <?= $urgency === $value ? 'selected' : '' ?>><?= $escape($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <fieldset class="mb-4">
                                <legend class="form-label mb-3">
                                    อาการที่พบ <span class="text-danger">*</span>
                                </legend>
                                <div class="row g-2">
                                    <?php foreach ($symptoms as $index => $symptom): ?>
                                        <div class="col-12 col-sm-6">
                                            <label class="symptom-option" for="symptom-<?= $index ?>">
                                                <input
                                                    class="form-check-input"
                                                    type="radio"
                                                    name="symptom"
                                                    id="symptom-<?= $index ?>"
                                                    value="<?= $escape($symptom) ?>"
                                                    required
                                                    <?= $selectedSymptom === $symptom ? 'checked' : '' ?>
                                                >
                                                <span><?= $escape($symptom) ?></span>
                                            </label>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </fieldset>

                            <div class="mb-4">
                                <label for="additional-details" class="form-label">
                                    รายละเอียดเพิ่มเติม <span class="text-secondary fw-normal">(ถ้ามี)</span>
                                </label>
                                <textarea
                                    class="form-control"
                                    id="additional-details"
                                    name="additional_details"
                                    rows="4"
                                    maxlength="5000"
                                    placeholder="อธิบายอาการหรือสิ่งที่พบเพิ่มเติม"
                                ><?= $escape($additionalDetails) ?></textarea>
                                <div class="form-text">ไม่เกิน 5,000 ตัวอักษร</div>
                            </div>

                            <button type="submit" class="btn btn-primary btn-lg w-100">
                                ส่งข้อมูลแจ้งซ่อม
                            </button>
                            <p class="small text-secondary text-center mt-3 mb-0">
                                <span aria-hidden="true">🔒</span> ข้อมูลจะถูกส่งตรงถึงทีมช่างของวิทยาลัย
                            </p>
                        </form>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<?php if ($submitted && $computer !== null): ?>
<script>
    Swal.fire({
        icon: 'success',
        title: 'ส่งเรื่องสำเร็จ',
        text: 'บันทึกข้อมูลแจ้งซ่อมเรียบร้อยแล้ว',
        confirmButtonText: 'ตกลง'
    });
</script>
<?php endif; ?>
</body>
</html>
