<?php
declare(strict_types=1);

require __DIR__ . '/db_connect.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/app_helpers.php';
require_login($pdo);

$escape = static fn (string $value): string => htmlspecialchars(
    $value,
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);
$siteName = app_setting($pdo, 'site_name', 'Smart Lab Repair');
$institutionName = app_setting($pdo, 'institution_name', 'ระบบแจ้งซ่อมคอมพิวเตอร์');
$reportBaseUrl = app_setting($pdo, 'qr_report_url', 'http://localhost/repair_system/report.php');
$isAdmin = in_array($_SESSION['auth_role'] ?? null, ['super_admin', 'admin'], true);
$isSuperAdmin = ($_SESSION['auth_role'] ?? null) === 'super_admin';
$activeSection = is_string($_GET['section'] ?? null) ? $_GET['section'] : 'report';
if (!in_array($activeSection, ['report', 'tickets', 'assets'], true)) {
    $activeSection = 'tickets';
}

$statusLabels = [
    'pending' => ['label' => 'รอดำเนินการ', 'class' => 'status-pending'],
    'in_progress' => ['label' => 'กำลังซ่อม', 'class' => 'status-progress'],
    'waiting_parts' => ['label' => 'รออะไหล่', 'class' => 'status-waiting'],
    'completed' => ['label' => 'ซ่อมเสร็จสิ้น', 'class' => 'status-completed'],
    'cancelled' => ['label' => 'ยกเลิก', 'class' => 'status-cancelled'],
];
$assetStatusClasses = [
    'normal' => 'status-completed',
    'repair' => 'status-pending',
    'spare' => 'status-progress',
    'retired' => 'status-cancelled',
];
$flashMessages = [
    'accepted' => 'รับเรื่องเรียบร้อยแล้ว',
    'completed' => 'บันทึกผลการซ่อมและปิดงานเรียบร้อยแล้ว',
    'approved' => 'อนุมัติบัญชีเจ้าหน้าที่แล้ว สามารถเข้าสู่ระบบได้',
    'rejected' => 'ปฏิเสธคำขอสมัครเจ้าหน้าที่แล้ว',
    'unchanged' => 'คำขอนี้ถูกดำเนินการไปแล้ว หรือไม่พบคำขอที่รออนุมัติ',
    'created' => 'เพิ่มใบงานเรียบร้อยแล้ว',
    'updated' => 'บันทึกการแก้ไขใบงานแล้ว',
    'deleted' => 'ลบใบงานเรียบร้อยแล้ว',
    'not_found' => 'ไม่พบรายการที่ต้องการ หรือรายการถูกเปลี่ยนแปลงแล้ว',
];
$flashMessage = null;
if (isset($_GET['ticket_action']) && is_string($_GET['ticket_action'])) {
    $flashMessage = $flashMessages[$_GET['ticket_action']] ?? null;
}
if (isset($_GET['asset_action']) && is_string($_GET['asset_action'])) {
    $flashMessage = match ($_GET['asset_action']) {
        'saved' => 'บันทึกทะเบียนเครื่องเรียบร้อยแล้ว',
        'deleted' => 'ลบข้อมูลเครื่องเรียบร้อยแล้ว',
        'retired' => 'เครื่องนี้มีประวัติใบงาน จึงปิดใช้งานแทนการลบเพื่อเก็บประวัติไว้',
        'not_found' => 'ไม่พบเครื่องที่ต้องการจัดการ',
        default => $flashMessage,
    };
}
if (isset($_GET['updated']) && is_string($_GET['updated'])) {
    $flashMessage = $flashMessages[$_GET['updated']] ?? $flashMessage;
} elseif (($_GET['account'] ?? '') === 'created') {
    $flashMessage = 'สร้างบัญชีเจ้าหน้าที่เรียบร้อยแล้ว';
} elseif (isset($_GET['staff_request']) && is_string($_GET['staff_request'])) {
    $flashMessage = $flashMessages[$_GET['staff_request']] ?? $flashMessage;
}

$tickets = $pdo->query(
    'SELECT t.id, t.computer_id, t.symptom, t.additional_details, t.reporter_name,
            t.reporter_contact, t.issue_category, t.urgency, t.technician, t.status,
            t.reported_at, t.completed_at, t.resolution_details,
            c.computer_code, c.asset_name, c.department, c.room_number, c.location
     FROM tickets t
     INNER JOIN computers c ON c.id = t.computer_id
     ORDER BY t.reported_at DESC, t.id DESC'
)->fetchAll();
$stats = ['total' => count($tickets), 'pending' => 0, 'in_progress' => 0, 'completed' => 0];
foreach ($tickets as $ticket) {
    if ($ticket['status'] === 'pending') {
        $stats['pending']++;
    } elseif (in_array($ticket['status'], ['in_progress', 'waiting_parts'], true)) {
        $stats['in_progress']++;
    } elseif ($ticket['status'] === 'completed') {
        $stats['completed']++;
    }
}
$computers = $pdo->query(
    'SELECT id, computer_code, room_number, asset_name, category, department,
            location, owner, specs, asset_status, is_active
     FROM computers
     ORDER BY is_active DESC, computer_code'
)->fetchAll();
$activeComputers = array_values(array_filter(
    $computers,
    static fn (array $computer): bool => (int) $computer['is_active'] === 1
));
$computerCount = count($activeComputers);
$pendingStaff = [];
if ($isSuperAdmin) {
    $pendingStatement = $pdo->query(
        "SELECT id, username, created_at
         FROM users
         WHERE role = 'technician' AND status = 'pending'
         ORDER BY created_at ASC, id ASC"
    );
    $pendingStaff = $pendingStatement->fetchAll();
}
$issueCategories = issue_category_options();
$urgencyOptions = urgency_options();
$ticketStatuses = ticket_status_options();
$assetCategories = asset_category_options();
$assetStatuses = asset_status_options();
?>
<!doctype html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="refresh" content="60">
    <title>Dashboard | <?= $escape($siteName) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="app.css" rel="stylesheet">
    <style>
        body { font-family: "Prompt", "Leelawadee UI", Tahoma, sans-serif; }
        .status-waiting { color: #6841a5; background: #f2eaff; }
        .status-cancelled { color: #475569; background: #e2e8f0; }
        .priority-critical { color: #b42318; background: #fff0ef; }
        .priority-urgent { color: #a64b00; background: #fff2df; }
        .priority-normal { color: #475569; background: #f1f5f9; }
        .table-actions { min-width: 120px; }
        .asset-specs { max-width: 220px; white-space: pre-wrap; overflow-wrap: anywhere; }
        .ticket-detail { max-width: 260px; white-space: pre-wrap; overflow-wrap: anywhere; }
        .modal-dialog-scrollable .modal-body { overflow-y: auto; }
        @media print {
            body * { visibility: hidden !important; }
            #printableArea, #printableArea * { visibility: visible !important; }
            #printableArea { position: fixed; inset: 0 auto auto 0; width: 100%; padding: 20px; }
        }
    </style>
</head>
<body>
<header class="helpdesk-header">
    <div class="container-fluid container-xxl py-3">
        <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3">
            <div class="d-flex justify-content-between align-items-center gap-3">
                <a class="app-brand" href="dashboard.php">
                    <span class="brand-mark">S</span>
                    <span><?= $escape($siteName) ?><span class="brand-caption"><?= $escape($institutionName) ?></span></span>
                </a>
                <button class="btn btn-sm btn-outline-primary d-lg-none" type="button" onclick="window.location.reload()" aria-label="รีเฟรชข้อมูล">
                    <i class="fa-solid fa-rotate"></i>
                </button>
            </div>
            <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-end gap-3">
                <nav class="nav helpdesk-nav" aria-label="เมนูหลัก">
                    <a class="nav-link <?= $activeSection === 'report' ? 'active' : '' ?>" href="dashboard.php?section=report">
                        <i class="fa-solid fa-qrcode"></i> แจ้งซ่อมด่วน
                    </a>
                    <a class="nav-link <?= $activeSection === 'tickets' ? 'active' : '' ?>" href="dashboard.php?section=tickets">
                        <i class="fa-solid fa-list-check"></i> ใบงานซ่อม
                    </a>
                    <a class="nav-link <?= $activeSection === 'assets' ? 'active' : '' ?>" href="dashboard.php?section=assets">
                        <i class="fa-solid fa-computer"></i> ทะเบียนเครื่อง / QR
                    </a>
                </nav>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <?php if ($isSuperAdmin): ?>
                        <a class="btn btn-sm btn-outline-primary" href="settings.php" title="ตั้งค่าระบบ"><i class="fa-solid fa-gear"></i></a>
                        <a class="btn btn-sm btn-outline-primary" href="register.php">เพิ่มเจ้าหน้าที่</a>
                        <?php if ($pendingStaff !== []): ?>
                            <a class="btn btn-sm btn-warning" href="#staff-approvals">อนุมัติ <?= count($pendingStaff) ?></a>
                        <?php endif; ?>
                    <?php endif; ?>
                    <span class="small text-secondary"><?= $escape($_SESSION['auth_username']) ?></span>
                    <form method="post" action="logout.php">
                        <input type="hidden" name="csrf_token" value="<?= $escape(auth_csrf_token()) ?>">
                        <button type="submit" class="btn btn-sm btn-outline-secondary">ออกจากระบบ</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</header>

<main class="app-content">
    <section class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-end gap-3 mb-4">
        <div>
            <div class="page-eyebrow">IT HELPDESK & ASSET SYSTEM</div>
            <h1 class="page-heading">สวัสดี, <?= $escape($_SESSION['auth_username']) ?></h1>
            <p class="page-subtitle">ระบบแจ้งซ่อมคอมพิวเตอร์และบริหารทะเบียนทรัพย์สินผ่าน QR Code</p>
        </div>
        <div class="d-flex align-items-center gap-3">
            <span class="small text-secondary"><i class="fa-solid fa-circle text-success me-1" style="font-size:.5rem"></i> รีเฟรชทุก 60 วินาที</span>
            <button type="button" class="btn btn-sm btn-outline-primary" onclick="window.location.reload()"><i class="fa-solid fa-rotate me-1"></i>รีเฟรช</button>
        </div>
    </section>

    <?php if ($flashMessage !== null): ?>
        <div class="alert alert-success rounded-4 border-0 shadow-sm mb-4" role="status"><?= $escape($flashMessage) ?></div>
    <?php endif; ?>

    <section class="row g-3 mb-4" aria-label="สรุปสถานะงาน">
        <div class="col-6 col-xl-3"><article class="surface-card stat-card"><div class="d-flex justify-content-between"><span class="stat-label">ใบงานทั้งหมด</span><span class="stat-icon icon-blue"><i class="fa-solid fa-clipboard-list"></i></span></div><div class="stat-value"><?= $stats['total'] ?></div><div class="stat-note">ทะเบียนเครื่องที่ใช้งาน <?= $computerCount ?> เครื่อง</div></article></div>
        <div class="col-6 col-xl-3"><article class="surface-card stat-card"><div class="d-flex justify-content-between"><span class="stat-label">รอดำเนินการ</span><span class="stat-icon icon-amber"><i class="fa-solid fa-clock"></i></span></div><div class="stat-value"><?= $stats['pending'] ?></div><div class="stat-note">ใบงานที่ต้องรับเรื่อง</div></article></div>
        <div class="col-6 col-xl-3"><article class="surface-card stat-card"><div class="d-flex justify-content-between"><span class="stat-label">กำลังซ่อม / รออะไหล่</span><span class="stat-icon icon-violet"><i class="fa-solid fa-gears"></i></span></div><div class="stat-value"><?= $stats['in_progress'] ?></div><div class="stat-note">ใบงานที่ยังดำเนินการ</div></article></div>
        <div class="col-6 col-xl-3"><article class="surface-card stat-card"><div class="d-flex justify-content-between"><span class="stat-label">ซ่อมเสร็จสิ้น</span><span class="stat-icon icon-green"><i class="fa-solid fa-circle-check"></i></span></div><div class="stat-value"><?= $stats['completed'] ?></div><div class="stat-note">ใบงานที่ปิดเรียบร้อย</div></article></div>
    </section>

    <div class="tab-content">
        <section class="tab-pane fade <?= $activeSection === 'report' ? 'show active' : '' ?>" id="report-panel">
            <div class="row g-4">
                <div class="col-lg-4">
                    <section class="surface-card h-100">
                        <div class="p-4 border-bottom">
                            <div class="page-eyebrow"><i class="fa-solid fa-barcode me-1"></i> 1. เลือกเครื่อง</div>
                            <h2 class="h5 mb-1">ทะเบียนอุปกรณ์</h2>
                            <p class="small text-secondary mb-0">เครื่องที่ปิดใช้งานจะไม่ปรากฏในรายการ</p>
                        </div>
                        <div class="p-4">
                            <label for="quickComputer" class="form-label">รหัสทรัพย์สิน</label>
                            <select class="form-select mb-3" id="quickComputer" onchange="fillQuickComputer(this.value)">
                                <option value="">-- เลือกเครื่อง --</option>
                                <?php foreach ($activeComputers as $computer): ?>
                                    <option value="<?= (int) $computer['id'] ?>"><?= $escape($computer['computer_code'] . ' | ' . $computer['asset_name'] . ' (' . $computer['room_number'] . ')') ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="button" class="btn btn-sm btn-outline-primary w-100 mb-3" id="toggle-qr-scanner">
                                <i class="fa-solid fa-camera me-2"></i>สแกนด้วยกล้อง
                            </button>
                            <div id="qrReaderBox" class="d-none mb-3 overflow-hidden rounded-3 border">
                                <div id="qr-reader" class="w-100"></div>
                                <button type="button" class="btn btn-sm btn-outline-danger w-100 rounded-0" id="stop-qr-scanner">ปิดกล้องสแกน</button>
                            </div>
                            <div class="computer-summary p-3">
                                <div class="d-flex justify-content-between border-bottom pb-2 mb-2"><span class="small text-secondary">รหัสทรัพย์สิน</span><strong id="quickCode">-</strong></div>
                                <div class="d-flex justify-content-between border-bottom pb-2 mb-2"><span class="small text-secondary">ชื่อเครื่อง / รุ่น</span><span id="quickName" class="text-end">-</span></div>
                                <div class="d-flex justify-content-between border-bottom pb-2 mb-2"><span class="small text-secondary">ประเภท</span><span id="quickCategory" class="text-end">-</span></div>
                                <div class="d-flex justify-content-between"><span class="small text-secondary">แผนก / สถานที่</span><span id="quickLocation" class="text-end">-</span></div>
                                <div class="small text-secondary mt-2">ผู้ถือครอง: <span id="quickOwner">-</span></div>
                                <div class="small text-secondary mt-2">สเปก: <span id="quickSpecs">-</span></div>
                            </div>
                            <a href="generate_qr.php" class="btn btn-outline-primary w-100 mt-3"><i class="fa-solid fa-qrcode me-2"></i>พิมพ์ป้าย QR Code</a>
                        </div>
                    </section>
                </div>
                <div class="col-lg-8">
                    <section class="surface-card">
                        <div class="p-4 border-bottom">
                            <div class="page-eyebrow"><i class="fa-solid fa-file-signature me-1"></i> 2. เปิดใบงานใหม่</div>
                            <h2 class="h5 mb-1">รายละเอียดการแจ้งซ่อม</h2>
                            <p class="small text-secondary mb-0">กรอกข้อมูลผู้แจ้ง อาการ และความเร่งด่วน</p>
                        </div>
                        <form method="post" action="ticket_action.php" class="p-4">
                            <input type="hidden" name="csrf_token" value="<?= $escape(auth_csrf_token()) ?>">
                            <input type="hidden" name="action" value="save">
                            <input type="hidden" name="status" value="pending">
                            <div class="row g-3">
                                <div class="col-md-6"><label for="quick-computer-id" class="form-label">รหัสเครื่อง <span class="text-danger">*</span></label><select class="form-select" id="quick-computer-id" name="computer_id" required><option value="">-- เลือกเครื่อง --</option><?php foreach ($activeComputers as $computer): ?><option value="<?= (int) $computer['id'] ?>"><?= $escape($computer['computer_code'] . ' | ' . $computer['room_number']) ?></option><?php endforeach; ?></select></div>
                                <div class="col-md-6"><label for="quick-symptom" class="form-label">อาการหลัก <span class="text-danger">*</span></label><select class="form-select" id="quick-symptom" name="symptom" required><option value="">-- เลือกอาการ --</option><?php foreach (['จอไม่ติด', 'เล่นเน็ตไม่ได้', 'เมาส์/คีย์บอร์ดค้าง', 'เปิดไม่ติด', 'อื่นๆ'] as $symptom): ?><option value="<?= $escape($symptom) ?>"><?= $escape($symptom) ?></option><?php endforeach; ?></select></div>
                                <div class="col-md-6"><label for="quick-reporter" class="form-label">ชื่อผู้แจ้ง <span class="text-danger">*</span></label><input class="form-control" id="quick-reporter" name="reporter_name" maxlength="100" required></div>
                                <div class="col-md-6"><label for="quick-contact" class="form-label">เบอร์ติดต่อ / LINE ID <span class="text-danger">*</span></label><input class="form-control" id="quick-contact" name="reporter_contact" maxlength="100" required></div>
                                <div class="col-md-6"><label for="quick-category" class="form-label">หมวดหมู่ปัญหา</label><select class="form-select" id="quick-category" name="issue_category"><?php foreach ($issueCategories as $value => $label): ?><option value="<?= $escape($value) ?>"><?= $escape($label) ?></option><?php endforeach; ?></select></div>
                                <div class="col-md-6"><label for="quick-urgency" class="form-label">ความเร่งด่วน</label><select class="form-select" id="quick-urgency" name="urgency"><?php foreach ($urgencyOptions as $value => $label): ?><option value="<?= $escape($value) ?>"><?= $escape($label) ?></option><?php endforeach; ?></select></div>
                                <div class="col-12"><label for="quick-details" class="form-label">รายละเอียดอาการเสีย <span class="text-danger">*</span></label><textarea class="form-control" id="quick-details" name="additional_details" rows="4" maxlength="5000" required placeholder="อธิบายอาการที่พบหรือสิ่งที่ได้ลองแก้ไขแล้ว"></textarea></div>
                            </div>
                            <div class="d-flex justify-content-end gap-2 mt-4"><button class="btn btn-outline-secondary" type="reset">ล้างข้อมูล</button><button class="btn btn-primary px-4" type="submit"><i class="fa-solid fa-paper-plane me-2"></i>ส่งใบแจ้งซ่อม</button></div>
                        </form>
                    </section>
                </div>
            </div>
        </section>

        <section class="tab-pane fade <?= $activeSection === 'tickets' ? 'show active' : '' ?>" id="tickets-panel">
            <section class="surface-card">
                <div class="p-4 border-bottom">
                    <div class="d-flex flex-column flex-md-row justify-content-between gap-3">
                        <div><div class="page-eyebrow"><i class="fa-solid fa-table-list me-1"></i> ใบงานซ่อม</div><h2 class="h5 mb-1">รายการแจ้งซ่อมทั้งหมด</h2><p class="small text-secondary mb-0">ค้นหา กรองสถานะ และแก้ไขข้อมูลใบงาน</p></div>
                        <div class="d-flex flex-wrap gap-2 align-items-start">
                            <input class="form-control form-control-sm" id="ticket-search" type="search" placeholder="ค้นหาใบงาน / เครื่อง / ผู้แจ้ง..." style="min-width:220px">
                            <select class="form-select form-select-sm" id="ticket-status-filter" style="min-width:165px"><option value="">ทุกสถานะ</option><?php foreach ($ticketStatuses as $value => $label): ?><option value="<?= $escape($value) ?>"><?= $escape($label) ?></option><?php endforeach; ?></select>
                        </div>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="tickets-table">
                        <thead><tr><th>ใบงาน / วันที่</th><th>เครื่อง / แผนก</th><th>ผู้แจ้ง</th><th>อาการ / หมวดหมู่</th><th>เร่งด่วน</th><th>สถานะ</th><th>ช่าง / วิธีแก้ไข</th><th class="text-end">จัดการ</th></tr></thead>
                        <tbody>
                        <?php foreach ($tickets as $ticket): ?>
                            <?php
                            $statusInfo = $statusLabels[$ticket['status']] ?? ['label' => 'ไม่ทราบสถานะ', 'class' => 'status-cancelled'];
                            $urgencyClass = match ($ticket['urgency']) {
                                'critical' => 'priority-critical',
                                'urgent' => 'priority-urgent',
                                default => 'priority-normal',
                            };
                            $categoryLabel = $issueCategories[$ticket['issue_category']] ?? $ticket['issue_category'];
                            $searchable = implode(' ', [
                                $ticket['id'], $ticket['computer_code'], $ticket['asset_name'], $ticket['department'],
                                $ticket['reporter_name'], $ticket['reporter_contact'], $ticket['symptom'],
                                $categoryLabel, $ticket['additional_details'], $ticket['technician'],
                            ]);
                            ?>
                            <tr data-ticket-row data-status="<?= $escape($ticket['status']) ?>" data-search="<?= $escape(mb_strtolower($searchable, 'UTF-8')) ?>">
                                <td class="text-nowrap"><div class="fw-bold text-primary">#<?= (int) $ticket['id'] ?></div><time class="small text-secondary" datetime="<?= $escape($ticket['reported_at']) ?>"><?= $escape($ticket['reported_at']) ?></time></td>
                                <td><div class="fw-semibold"><?= $escape($ticket['computer_code']) ?></div><div class="small text-secondary"><?= $escape($ticket['asset_name']) ?> · <?= $escape($ticket['department']) ?></div></td>
                                <td><div class="fw-semibold"><?= $escape($ticket['reporter_name'] !== '' ? $ticket['reporter_name'] : 'ไม่ระบุชื่อ') ?></div><div class="small text-secondary"><?= $escape($ticket['reporter_contact']) ?></div></td>
                                <td class="ticket-detail"><span class="badge bg-light text-secondary"><?= $escape($categoryLabel) ?></span><div class="fw-medium mt-1"><?= $escape($ticket['symptom'] !== '' ? $ticket['symptom'] : 'ไม่ระบุอาการ') ?></div><div class="small text-secondary"><?= $escape($ticket['additional_details'] ?? '') ?></div></td>
                                <td><span class="badge <?= $urgencyClass ?>"><?= $escape($urgencyOptions[$ticket['urgency']] ?? 'ปกติ') ?></span></td>
                                <td><span class="badge <?= $escape($statusInfo['class']) ?>"><?= $escape($statusInfo['label']) ?></span></td>
                                <td><div><?= $escape($ticket['technician'] ?: '-') ?></div><div class="small text-secondary ticket-detail"><?= $escape($ticket['resolution_details'] ?? '') ?></div></td>
                                <td class="text-end text-nowrap table-actions">
                                    <button type="button" class="btn btn-sm btn-outline-primary edit-ticket" data-ticket="<?= $escape(json_encode($ticket, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR)) ?>" title="แก้ไขใบงาน"><i class="fa-solid fa-pen-to-square"></i></button>
                                    <?php if ($isAdmin): ?>
                                        <form method="post" action="ticket_action.php" class="d-inline confirm-delete">
                                            <input type="hidden" name="csrf_token" value="<?= $escape(auth_csrf_token()) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="ลบใบงาน"><i class="fa-solid fa-trash"></i></button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr id="ticket-empty" <?= $tickets !== [] ? 'hidden' : '' ?>><td colspan="8" class="text-center text-secondary py-5">ไม่พบรายการใบแจ้งซ่อม</td></tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </section>

        <section class="tab-pane fade <?= $activeSection === 'assets' ? 'show active' : '' ?>" id="assets-panel">
            <section class="surface-card">
                <div class="p-4 border-bottom">
                    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                        <div><div class="page-eyebrow"><i class="fa-solid fa-server me-1"></i> Asset database</div><h2 class="h5 mb-1">ทะเบียนคอมพิวเตอร์และอุปกรณ์ IT</h2><p class="small text-secondary mb-0">จัดการรายละเอียดอุปกรณ์ สถานะ และสร้าง QR Code ประจำเครื่อง</p></div>
                        <div class="d-flex flex-wrap gap-2">
                            <input class="form-control form-control-sm" id="asset-search" type="search" placeholder="ค้นหารหัสเครื่อง, แผนก..." style="min-width:210px">
                            <?php if ($isAdmin): ?><button class="btn btn-sm btn-primary" type="button" id="add-asset"><i class="fa-solid fa-plus me-1"></i>เพิ่มเครื่องใหม่</button><?php endif; ?>
                            <a class="btn btn-sm btn-outline-primary" href="generate_qr.php"><i class="fa-solid fa-print me-1"></i>พิมพ์ QR ทั้งหมด</a>
                        </div>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="assets-table">
                        <thead><tr><th>รหัสทรัพย์สิน</th><th>ชื่อเครื่อง / รุ่น</th><th>ประเภท</th><th>แผนก / สถานที่</th><th>ผู้ถือครอง</th><th>สเปก</th><th>สถานะ</th><th class="text-end">QR / จัดการ</th></tr></thead>
                        <tbody>
                        <?php foreach ($computers as $computer): ?>
                            <?php
                            $assetStatusLabel = $assetStatuses[$computer['asset_status']] ?? 'ไม่ทราบสถานะ';
                            $assetSearch = implode(' ', [
                                $computer['computer_code'], $computer['asset_name'], $computer['category'],
                                $computer['department'], $computer['location'], $computer['room_number'],
                                $computer['owner'], $computer['specs'],
                            ]);
                            ?>
                            <tr data-asset-row data-search="<?= $escape(mb_strtolower($assetSearch, 'UTF-8')) ?>">
                                <td><div class="fw-bold text-primary"><?= $escape($computer['computer_code']) ?></div><div class="small text-secondary"><?= (int) $computer['is_active'] === 1 ? 'ใช้งาน' : 'ปิดใช้งาน' ?></div></td>
                                <td><?= $escape($computer['asset_name']) ?></td>
                                <td><?= $escape($assetCategories[$computer['category']] ?? $computer['category']) ?></td>
                                <td><div class="fw-medium"><?= $escape($computer['department']) ?></div><div class="small text-secondary"><?= $escape($computer['location'] ?: $computer['room_number']) ?></div></td>
                                <td><?= $escape($computer['owner'] ?: '-') ?></td>
                                <td class="asset-specs small text-secondary"><?= $escape($computer['specs'] ?: '-') ?></td>
                                <td><span class="badge <?= $escape($assetStatusClasses[$computer['asset_status']] ?? 'status-cancelled') ?>"><?= $escape($assetStatusLabel) ?></span></td>
                                <td class="text-end text-nowrap table-actions">
                                    <button type="button" class="btn btn-sm btn-dark open-qr" data-computer-id="<?= (int) $computer['id'] ?>" data-code="<?= $escape($computer['computer_code']) ?>" data-name="<?= $escape($computer['asset_name']) ?>" data-department="<?= $escape($computer['department']) ?>" data-location="<?= $escape($computer['location']) ?>" title="สร้าง QR"><i class="fa-solid fa-qrcode"></i></button>
                                    <?php if ($isAdmin): ?>
                                        <button type="button" class="btn btn-sm btn-outline-primary edit-asset" data-asset="<?= $escape(json_encode($computer, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR)) ?>" title="แก้ไขเครื่อง"><i class="fa-solid fa-pen"></i></button>
                                        <form method="post" action="asset_action.php" class="d-inline confirm-delete">
                                            <input type="hidden" name="csrf_token" value="<?= $escape(auth_csrf_token()) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="asset_id" value="<?= (int) $computer['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="ลบ / ปลดระวาง"><i class="fa-solid fa-trash"></i></button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr id="asset-empty" <?= $computers !== [] ? 'hidden' : '' ?>><td colspan="8" class="text-center text-secondary py-5">ไม่พบรายการเครื่องคอมพิวเตอร์</td></tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </section>
    </div>

    <?php if ($isSuperAdmin): ?>
        <section id="staff-approvals" class="surface-card mt-4">
            <div class="p-4 border-bottom d-flex justify-content-between align-items-center gap-2">
                <div><div class="page-eyebrow">ผู้ดูแลระบบ</div><h2 class="h5 mb-0">คำขอสมัครเจ้าหน้าที่</h2></div>
                <span class="badge <?= $pendingStaff === [] ? 'bg-light text-secondary' : 'status-progress' ?>">รออนุมัติ <?= count($pendingStaff) ?> รายการ</span>
            </div>
            <?php if ($pendingStaff === []): ?>
                <div class="p-4 text-secondary small">ไม่มีคำขอสมัครที่รออนุมัติ</div>
            <?php else: ?>
                <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>ชื่อผู้สมัคร</th><th>วันที่ส่งคำขอ</th><th class="text-end">ตรวจสอบคำขอ</th></tr></thead><tbody>
                    <?php foreach ($pendingStaff as $applicant): ?>
                        <tr><td class="fw-semibold"><?= $escape($applicant['username']) ?></td><td><?= $escape($applicant['created_at']) ?></td><td><div class="d-flex justify-content-end gap-2">
                            <form method="post" action="approve_signup.php"><input type="hidden" name="csrf_token" value="<?= $escape(auth_csrf_token()) ?>"><input type="hidden" name="user_id" value="<?= (int) $applicant['id'] ?>"><input type="hidden" name="decision" value="approve"><button class="btn btn-sm btn-primary" type="submit">อนุมัติ</button></form>
                            <form method="post" action="approve_signup.php"><input type="hidden" name="csrf_token" value="<?= $escape(auth_csrf_token()) ?>"><input type="hidden" name="user_id" value="<?= (int) $applicant['id'] ?>"><input type="hidden" name="decision" value="reject"><button class="btn btn-sm btn-outline-danger" type="submit">ปฏิเสธ</button></form>
                        </div></td></tr>
                    <?php endforeach; ?>
                </tbody></table></div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>

<div class="modal fade" id="ticketModal" tabindex="-1" aria-labelledby="ticketModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content border-0 rounded-4">
        <form method="post" action="ticket_action.php" id="ticketForm">
            <div class="modal-header"><div><div class="page-eyebrow mb-1">Repair ticket</div><h2 class="modal-title fs-5" id="ticketModalTitle">เปิดใบงานใหม่</h2></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="ปิด"></button></div>
            <div class="modal-body">
                <input type="hidden" name="csrf_token" value="<?= $escape(auth_csrf_token()) ?>"><input type="hidden" name="action" value="save"><input type="hidden" name="ticket_id" id="edit-ticket-id">
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label" for="edit-ticket-computer">เครื่อง</label><select class="form-select" name="computer_id" id="edit-ticket-computer" required><?php foreach ($computers as $computer): ?><option value="<?= (int) $computer['id'] ?>"><?= $escape($computer['computer_code'] . ' | ' . $computer['asset_name'] . ' (' . $computer['room_number'] . ')') ?><?= (int) $computer['is_active'] === 1 ? '' : ' — ปิดใช้งาน' ?></option><?php endforeach; ?></select></div>
                    <div class="col-md-6"><label class="form-label" for="edit-ticket-date">วัน-เวลาที่แจ้ง</label><input class="form-control" type="datetime-local" name="reported_at" id="edit-ticket-date"></div>
                    <div class="col-md-4"><label class="form-label" for="edit-ticket-symptom">อาการหลัก</label><select class="form-select" name="symptom" id="edit-ticket-symptom" required><?php foreach (['จอไม่ติด', 'เล่นเน็ตไม่ได้', 'เมาส์/คีย์บอร์ดค้าง', 'เปิดไม่ติด', 'อื่นๆ'] as $symptom): ?><option value="<?= $escape($symptom) ?>"><?= $escape($symptom) ?></option><?php endforeach; ?></select></div>
                    <div class="col-md-4"><label class="form-label" for="edit-ticket-category">หมวดหมู่</label><select class="form-select" name="issue_category" id="edit-ticket-category"><?php foreach ($issueCategories as $value => $label): ?><option value="<?= $escape($value) ?>"><?= $escape($label) ?></option><?php endforeach; ?></select></div>
                    <div class="col-md-4"><label class="form-label" for="edit-ticket-urgency">ความเร่งด่วน</label><select class="form-select" name="urgency" id="edit-ticket-urgency"><?php foreach ($urgencyOptions as $value => $label): ?><option value="<?= $escape($value) ?>"><?= $escape($label) ?></option><?php endforeach; ?></select></div>
                    <div class="col-md-6"><label class="form-label" for="edit-ticket-reporter">ชื่อผู้แจ้ง</label><input class="form-control" name="reporter_name" id="edit-ticket-reporter" maxlength="100" required></div>
                    <div class="col-md-6"><label class="form-label" for="edit-ticket-contact">เบอร์ติดต่อ / LINE</label><input class="form-control" name="reporter_contact" id="edit-ticket-contact" maxlength="100" required></div>
                    <div class="col-12"><label class="form-label" for="edit-ticket-details">รายละเอียดอาการ</label><textarea class="form-control" name="additional_details" id="edit-ticket-details" rows="3" maxlength="5000"></textarea></div>
                    <div class="col-md-4"><label class="form-label" for="edit-ticket-status">สถานะ</label><select class="form-select" name="status" id="edit-ticket-status"><?php foreach ($ticketStatuses as $value => $label): ?><option value="<?= $escape($value) ?>"><?= $escape($label) ?></option><?php endforeach; ?></select></div>
                    <div class="col-md-4"><label class="form-label" for="edit-ticket-technician">ช่างผู้รับผิดชอบ</label><input class="form-control" name="technician" id="edit-ticket-technician" maxlength="100"></div>
                    <div class="col-md-4"><label class="form-label" for="edit-ticket-completed">เวลาปิดงาน</label><input class="form-control" type="datetime-local" name="completed_at" id="edit-ticket-completed"></div>
                    <div class="col-12"><label class="form-label" for="edit-ticket-resolution">บันทึกการซ่อม / วิธีแก้ไข / อะไหล่ที่เปลี่ยน</label><textarea class="form-control" name="resolution_details" id="edit-ticket-resolution" rows="3" maxlength="5000"></textarea></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">ยกเลิก</button><button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk me-1"></i>บันทึกใบงาน</button></div>
        </form>
    </div></div>
</div>

<?php if ($isAdmin): ?>
<div class="modal fade" id="assetModal" tabindex="-1" aria-labelledby="assetModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content border-0 rounded-4">
        <form method="post" action="asset_action.php" id="assetForm">
            <div class="modal-header"><div><div class="page-eyebrow mb-1">IT asset database</div><h2 class="modal-title fs-5" id="assetModalTitle">เพิ่มเครื่องใหม่</h2></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="ปิด"></button></div>
            <div class="modal-body">
                <input type="hidden" name="csrf_token" value="<?= $escape(auth_csrf_token()) ?>"><input type="hidden" name="action" value="save"><input type="hidden" name="asset_id" id="asset-id">
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label" for="asset-code">รหัสทรัพย์สิน</label><input class="form-control" name="computer_code" id="asset-code" maxlength="50" pattern="[a-zA-Z0-9._-]{1,50}" required></div>
                    <div class="col-md-6"><label class="form-label" for="asset-category">ประเภทอุปกรณ์</label><select class="form-select" name="category" id="asset-category"><?php foreach ($assetCategories as $value => $label): ?><option value="<?= $escape($value) ?>"><?= $escape($label) ?></option><?php endforeach; ?></select></div>
                    <div class="col-12"><label class="form-label" for="asset-name">ชื่อเครื่อง / ยี่ห้อ / รุ่น</label><input class="form-control" name="asset_name" id="asset-name" maxlength="150" required></div>
                    <div class="col-md-6"><label class="form-label" for="asset-department">แผนก</label><input class="form-control" name="department" id="asset-department" maxlength="100" required></div>
                    <div class="col-md-6"><label class="form-label" for="asset-room">ห้อง</label><input class="form-control" name="room_number" id="asset-room" maxlength="100" required></div>
                    <div class="col-md-6"><label class="form-label" for="asset-location">สถานที่ตั้งเครื่อง</label><input class="form-control" name="location" id="asset-location" maxlength="150"></div>
                    <div class="col-md-6"><label class="form-label" for="asset-owner">ผู้ใช้งาน / ผู้ถือครอง</label><input class="form-control" name="owner" id="asset-owner" maxlength="100"></div>
                    <div class="col-md-6"><label class="form-label" for="asset-status">สถานะเครื่อง</label><select class="form-select" name="asset_status" id="asset-status"><?php foreach ($assetStatuses as $value => $label): ?><option value="<?= $escape($value) ?>"><?= $escape($label) ?></option><?php endforeach; ?></select></div>
                    <div class="col-md-6"><label class="form-label" for="asset-active">การใช้งานในระบบ</label><select class="form-select" name="is_active" id="asset-active"><option value="1">ใช้งาน / รับแจ้งซ่อมได้</option><option value="0">ปิดใช้งาน / เก็บประวัติ</option></select></div>
                    <div class="col-12"><label class="form-label" for="asset-specs">สเปก (CPU / RAM / Disk / IP / S/N)</label><textarea class="form-control" name="specs" id="asset-specs" rows="3" maxlength="5000"></textarea></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">ยกเลิก</button><button type="submit" class="btn btn-primary">บันทึกข้อมูล</button></div>
        </form>
    </div></div>
</div>
<?php endif; ?>

<div class="modal fade" id="qrModal" tabindex="-1" aria-labelledby="qrModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered"><div class="modal-content border-0 rounded-4 text-center">
        <div class="modal-header"><h2 class="modal-title fs-6" id="qrModalTitle"><i class="fa-solid fa-qrcode text-primary me-2"></i>QR Code ประจำเครื่อง</h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="ปิด"></button></div>
        <div class="modal-body">
            <div id="printableArea" class="border border-2 border-dashed rounded-3 p-3">
                <div class="small fw-bold mb-2">IT ASSET / แจ้งซ่อมสแกนที่นี่</div>
                <div id="qrcodeContainer" class="d-flex justify-content-center my-3"></div>
                <div id="qrStickerCode" class="fw-bold text-primary"></div>
                <div id="qrStickerName" class="small"></div>
                <div id="qrStickerLocation" class="small text-secondary"></div>
            </div>
            <label for="qrDirectUrl" class="form-label small text-secondary mt-3">ลิงก์แจ้งซ่อมของเครื่องนี้</label>
            <input class="form-control form-control-sm" id="qrDirectUrl" readonly>
        </div>
        <div class="modal-footer justify-content-center"><button class="btn btn-primary" type="button" onclick="window.print()"><i class="fa-solid fa-print me-1"></i>พิมพ์สติกเกอร์</button></div>
    </div></div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script src="https://unpkg.com/html5-qrcode"></script>
<script>
const computerRecords = <?= json_encode($computers, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?>;
const reportBaseUrl = <?= json_encode($reportBaseUrl, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?>;
const ticketModal = new bootstrap.Modal(document.getElementById('ticketModal'));
const qrModal = new bootstrap.Modal(document.getElementById('qrModal'));
const ticketForm = document.getElementById('ticketForm');
const assetModalElement = document.getElementById('assetModal');
const assetModal = assetModalElement ? new bootstrap.Modal(assetModalElement) : null;
let html5QrScanner = null;

function fillQuickComputer(computerId) {
    const computer = computerRecords.find((item) => String(item.id) === String(computerId));
    const values = {
        quickCode: computer ? computer.computer_code : '-',
        quickName: computer ? computer.asset_name : '-',
        quickCategory: computer ? computer.category : '-',
        quickLocation: computer ? `${computer.department} (${computer.location || computer.room_number})` : '-',
        quickOwner: computer ? (computer.owner || '-') : '-',
        quickSpecs: computer ? (computer.specs || '-') : '-'
    };
    Object.entries(values).forEach(([id, value]) => {
        document.getElementById(id).textContent = value;
    });
    document.getElementById('quick-computer-id').value = computerId;
}

document.getElementById('quick-computer-id').addEventListener('change', (event) => {
    document.getElementById('quickComputer').value = event.target.value;
    fillQuickComputer(event.target.value);
});

function stopCameraScanner() {
    const box = document.getElementById('qrReaderBox');
    box.classList.add('d-none');
    if (!html5QrScanner) return;
    const scanner = html5QrScanner;
    html5QrScanner = null;
    scanner.stop()
        .then(() => scanner.clear())
        .catch((error) => Swal.fire('ปิดกล้องไม่สำเร็จ', String(error), 'warning'));
}

function toggleCameraScanner() {
    const box = document.getElementById('qrReaderBox');
    if (!box.classList.contains('d-none')) {
        stopCameraScanner();
        return;
    }
    if (typeof Html5Qrcode === 'undefined') {
        Swal.fire('โหลดตัวสแกน QR ไม่สำเร็จ', 'ตรวจสอบการเชื่อมต่ออินเทอร์เน็ตแล้วลองใหม่', 'error');
        return;
    }
    box.classList.remove('d-none');
    html5QrScanner = new Html5Qrcode('qr-reader');
    html5QrScanner.start(
        { facingMode: 'environment' },
        { fps: 10, qrbox: { width: 220, height: 220 } },
        (decodedText) => {
            let scannedValue = decodedText.trim();
            try {
                scannedValue = new URL(scannedValue, window.location.href).searchParams.get('comp_id') || scannedValue;
            } catch (error) {
                Swal.fire('อ่าน QR Code ไม่สำเร็จ', String(error), 'error');
                stopCameraScanner();
                return;
            }
            const computer = computerRecords.find((item) =>
                String(item.id) === scannedValue || item.computer_code.toLocaleLowerCase() === scannedValue.toLocaleLowerCase()
            );
            stopCameraScanner();
            if (!computer || Number(computer.is_active) !== 1) {
                Swal.fire('ไม่พบเครื่องในระบบ', 'QR Code นี้ไม่ตรงกับเครื่องที่เปิดใช้งานอยู่', 'warning');
                return;
            }
            document.getElementById('quickComputer').value = String(computer.id);
            fillQuickComputer(computer.id);
            Swal.fire({ icon: 'success', title: 'สแกน QR Code สำเร็จ', text: computer.computer_code, timer: 1300, showConfirmButton: false });
        },
        () => {}
    ).catch((error) => {
        box.classList.add('d-none');
        html5QrScanner = null;
        Swal.fire('ไม่สามารถเปิดกล้องได้', String(error) + ' กรุณาอนุญาตการเข้าถึงกล้อง หรือสแกน QR ผ่านแอปกล้องมือถือ', 'warning');
    });
}
document.getElementById('toggle-qr-scanner').addEventListener('click', toggleCameraScanner);
document.getElementById('stop-qr-scanner').addEventListener('click', stopCameraScanner);

function setDateTimeInput(inputId, value) {
    const input = document.getElementById(inputId);
    if (!value) {
        input.value = '';
        return;
    }
    input.value = String(value).replace(' ', 'T').slice(0, 16);
}

document.querySelectorAll('.edit-ticket').forEach((button) => {
    button.addEventListener('click', () => {
        const ticket = JSON.parse(button.dataset.ticket);
        ticketForm.reset();
        document.getElementById('ticketModalTitle').textContent = `แก้ไขใบงาน #${ticket.id}`;
        document.getElementById('edit-ticket-id').value = ticket.id;
        document.getElementById('edit-ticket-computer').value = ticket.computer_id;
        document.getElementById('edit-ticket-symptom').value = ticket.symptom || 'อื่นๆ';
        document.getElementById('edit-ticket-category').value = ticket.issue_category || 'other';
        document.getElementById('edit-ticket-urgency').value = ticket.urgency || 'normal';
        document.getElementById('edit-ticket-reporter').value = ticket.reporter_name || '';
        document.getElementById('edit-ticket-contact').value = ticket.reporter_contact || '';
        document.getElementById('edit-ticket-details').value = ticket.additional_details || '';
        document.getElementById('edit-ticket-status').value = ticket.status;
        document.getElementById('edit-ticket-technician').value = ticket.technician || '';
        document.getElementById('edit-ticket-resolution').value = ticket.resolution_details || '';
        setDateTimeInput('edit-ticket-date', ticket.reported_at);
        setDateTimeInput('edit-ticket-completed', ticket.completed_at);
        ticketModal.show();
    });
});

document.querySelectorAll('.edit-asset').forEach((button) => {
    button.addEventListener('click', () => {
        const asset = JSON.parse(button.dataset.asset);
        document.getElementById('assetForm').reset();
        document.getElementById('assetModalTitle').textContent = `แก้ไขเครื่อง ${asset.computer_code}`;
        document.getElementById('asset-id').value = asset.id;
        document.getElementById('asset-code').value = asset.computer_code;
        document.getElementById('asset-category').value = asset.category;
        document.getElementById('asset-name').value = asset.asset_name;
        document.getElementById('asset-department').value = asset.department;
        document.getElementById('asset-room').value = asset.room_number;
        document.getElementById('asset-location').value = asset.location;
        document.getElementById('asset-owner').value = asset.owner;
        document.getElementById('asset-status').value = asset.asset_status;
        document.getElementById('asset-active').value = String(asset.is_active);
        document.getElementById('asset-specs').value = asset.specs || '';
        assetModal.show();
    });
});

document.getElementById('add-asset')?.addEventListener('click', () => {
    document.getElementById('assetForm').reset();
    document.getElementById('assetModalTitle').textContent = 'เพิ่มเครื่องใหม่';
    document.getElementById('asset-id').value = '';
    document.getElementById('asset-status').value = 'normal';
    document.getElementById('asset-active').value = '1';
    assetModal.show();
});

document.querySelectorAll('.open-qr').forEach((button) => {
    button.addEventListener('click', () => {
        if (typeof QRCode === 'undefined') {
            Swal.fire('โหลดตัวสร้าง QR ไม่สำเร็จ', 'ตรวจสอบการเชื่อมต่ออินเทอร์เน็ตแล้วลองใหม่', 'error');
            return;
        }
        const url = `${reportBaseUrl}?comp_id=${encodeURIComponent(button.dataset.computerId)}`;
        document.getElementById('qrStickerCode').textContent = button.dataset.code;
        document.getElementById('qrStickerName').textContent = button.dataset.name;
        document.getElementById('qrStickerLocation').textContent = `${button.dataset.department} | ${button.dataset.location}`;
        document.getElementById('qrDirectUrl').value = url;
        const container = document.getElementById('qrcodeContainer');
        container.replaceChildren();
        new QRCode(container, { text: url, width: 170, height: 170, colorDark: '#0f172a', colorLight: '#ffffff', correctLevel: QRCode.CorrectLevel.M });
        qrModal.show();
    });
});

function filterRows(inputId, rowSelector, emptyId, statusFilterId = null) {
    const keyword = document.getElementById(inputId).value.trim().toLocaleLowerCase();
    const selectedStatus = statusFilterId ? document.getElementById(statusFilterId).value : '';
    let visibleRows = 0;
    document.querySelectorAll(rowSelector).forEach((row) => {
        const matchesKeyword = !keyword || row.dataset.search.includes(keyword);
        const matchesStatus = !selectedStatus || row.dataset.status === selectedStatus;
        row.hidden = !(matchesKeyword && matchesStatus);
        if (!row.hidden) visibleRows++;
    });
    document.getElementById(emptyId).hidden = visibleRows !== 0;
}
document.getElementById('ticket-search').addEventListener('input', () => filterRows('ticket-search', '[data-ticket-row]', 'ticket-empty', 'ticket-status-filter'));
document.getElementById('ticket-status-filter').addEventListener('change', () => filterRows('ticket-search', '[data-ticket-row]', 'ticket-empty', 'ticket-status-filter'));
document.getElementById('asset-search').addEventListener('input', () => filterRows('asset-search', '[data-asset-row]', 'asset-empty'));

document.querySelectorAll('.confirm-delete').forEach((form) => {
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const isAsset = form.action.endsWith('asset_action.php');
        Swal.fire({
            title: isAsset ? 'ยืนยันการลบหรือปลดระวางเครื่อง?' : 'ยืนยันการลบใบงาน?',
            text: isAsset ? 'ถ้ามีประวัติแจ้งซ่อม ระบบจะปิดใช้งานเครื่องและเก็บประวัติไว้' : 'ใบงานที่ลบแล้วไม่สามารถกู้คืนได้',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc2626',
            confirmButtonText: isAsset ? 'ยืนยัน' : 'ลบใบงาน',
            cancelButtonText: 'ยกเลิก'
        }).then((result) => {
            if (result.isConfirmed) form.submit();
        });
    });
});
</script>
</body>
</html>
