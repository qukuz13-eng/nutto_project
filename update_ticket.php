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

$rawTicketId = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($_POST['ticket_id'] ?? '')
    : ($_GET['ticket_id'] ?? '');
$ticketId = filter_var($rawTicketId, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);

if ($ticketId === false) {
    http_response_code(400);
}

if (!isset($_SESSION['ticket_csrf_token'])) {
    $_SESSION['ticket_csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$resolutionDetails = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $ticketId !== false) {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['ticket_csrf_token'], $token)) {
        $errors[] = 'เซสชันหมดอายุหรือข้อมูลไม่ถูกต้อง กรุณาลองอีกครั้ง';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'accept') {
            $statement = $pdo->prepare(
                "UPDATE tickets
                 SET status = 'in_progress'
                 WHERE id = :id AND status = 'pending'"
            );
            $statement->execute(['id' => $ticketId]);

            if ($statement->rowCount() === 1) {
                header('Location: dashboard.php?section=tickets&updated=accepted', true, 303);
                exit;
            }

            $errors[] = 'ไม่สามารถรับเรื่องได้ เนื่องจากสถานะรายการถูกเปลี่ยนไปแล้ว';
        } elseif ($action === 'wait_parts') {
            $statement = $pdo->prepare(
                "UPDATE tickets
                 SET status = 'waiting_parts'
                 WHERE id = :id AND status = 'in_progress'"
            );
            $statement->execute(['id' => $ticketId]);
            if ($statement->rowCount() === 1) {
                header('Location: dashboard.php?section=tickets&ticket_action=updated', true, 303);
                exit;
            }
            $errors[] = 'ไม่สามารถเปลี่ยนสถานะได้ เนื่องจากรายการถูกเปลี่ยนไปแล้ว';
        } elseif ($action === 'resume') {
            $statement = $pdo->prepare(
                "UPDATE tickets
                 SET status = 'in_progress'
                 WHERE id = :id AND status = 'waiting_parts'"
            );
            $statement->execute(['id' => $ticketId]);
            if ($statement->rowCount() === 1) {
                header('Location: dashboard.php?section=tickets&ticket_action=updated', true, 303);
                exit;
            }
            $errors[] = 'ไม่สามารถดำเนินงานต่อได้ เนื่องจากรายการถูกเปลี่ยนไปแล้ว';
        } elseif ($action === 'complete') {
            $resolutionDetails = is_string($_POST['resolution_details'] ?? null)
                ? trim($_POST['resolution_details'])
                : '';
            $detailLength = preg_match_all('/./us', $resolutionDetails);

            if ($resolutionDetails === '') {
                $errors[] = 'กรุณากรอกรายละเอียดการแก้ไขก่อนปิดงาน';
            } elseif ($detailLength === false || $detailLength > 5000) {
                $errors[] = 'รายละเอียดการแก้ไขยาวเกินกำหนด (ไม่เกิน 5,000 ตัวอักษร)';
            }

            if ($errors === []) {
                $statement = $pdo->prepare(
                    "UPDATE tickets
                     SET status = 'completed',
                         resolution_details = :resolution_details,
                         completed_at = CURRENT_TIMESTAMP
                     WHERE id = :id AND status IN ('in_progress', 'waiting_parts')"
                );
                $statement->execute([
                    'resolution_details' => $resolutionDetails,
                    'id' => $ticketId,
                ]);

                if ($statement->rowCount() === 1) {
                    header('Location: dashboard.php?section=tickets&updated=completed', true, 303);
                    exit;
                }

                $errors[] = 'ไม่สามารถปิดงานได้ เนื่องจากสถานะรายการถูกเปลี่ยนไปแล้ว';
            }
        } else {
            $errors[] = 'ไม่พบคำสั่งที่ต้องการ กรุณาลองใหม่อีกครั้ง';
        }
    }
}

$statement = $pdo->prepare(
    'SELECT
        t.id,
        t.reporter_name,
        t.reporter_contact,
        t.issue_category,
        t.urgency,
        t.technician,
        t.symptom,
        t.additional_details,
        t.status,
        t.reported_at,
        t.completed_at,
        t.resolution_details,
        c.computer_code,
        c.room_number
     FROM tickets AS t
     INNER JOIN computers AS c ON c.id = t.computer_id
     WHERE t.id = :id'
);
$statement->execute(['id' => $ticketId === false ? 0 : $ticketId]);
$ticket = $statement->fetch();

if ($ticket === false) {
    http_response_code($ticketId === false ? 400 : 404);
    $ticket = null;
}

$statusLabels = [
    'pending' => ['label' => 'รอดำเนินการ', 'class' => 'status-pending'],
    'in_progress' => ['label' => 'กำลังดำเนินการ', 'class' => 'status-progress'],
    'waiting_parts' => ['label' => 'รออะไหล่', 'class' => 'status-waiting'],
    'completed' => ['label' => 'เสร็จสิ้น', 'class' => 'status-completed'],
    'cancelled' => ['label' => 'ยกเลิก', 'class' => 'status-cancelled'],
];
$status = $ticket !== null ? ($statusLabels[$ticket['status']] ?? null) : null;
$siteName = app_setting($pdo, 'site_name', 'Smart Lab Repair');
$institutionName = app_setting($pdo, 'institution_name', 'ระบบแจ้งซ่อมคอมพิวเตอร์');
?>
<!doctype html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>จัดการใบแจ้งซ่อม | <?= $escape($siteName) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="app.css" rel="stylesheet">
</head>
<body>
<header class="app-topbar">
    <nav class="container d-flex justify-content-between align-items-center py-3">
        <a class="app-brand" href="dashboard.php">
            <span class="brand-mark">S</span>
            <span><?= $escape($siteName) ?><span class="brand-caption"><?= $escape($institutionName) ?></span></span>
        </a>
        <a class="btn btn-sm btn-outline-secondary" href="dashboard.php">กลับ Dashboard</a>
    </nav>
</header>
<main class="app-content">
    <div class="row justify-content-center">
        <div class="col-12 col-lg-8">
            <div class="mb-4">
                <div class="page-eyebrow">รายละเอียดคำขอ</div>
                <h1 class="page-heading">จัดการใบแจ้งซ่อม</h1>
                <p class="page-subtitle">ตรวจสอบอาการ บันทึกการดำเนินงาน และอัปเดตสถานะงาน</p>
            </div>

            <?php if ($ticket === null): ?>
                <div class="alert alert-danger" role="alert">
                    ไม่พบใบแจ้งซ่อมนี้ หรือรหัสใบแจ้งไม่ถูกต้อง
                </div>
            <?php else: ?>
                <section class="surface-card mb-4">
                    <div class="card-body p-4">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                            <h2 class="h5 mb-0">ใบแจ้งซ่อม #<?= (int) $ticket['id'] ?></h2>
                            <?php if ($status !== null): ?>
                                <span class="badge <?= $escape($status['class']) ?>">
                                    <?= $escape($status['label']) ?>
                                </span>
                            <?php else: ?>
                                <span class="badge text-bg-secondary">ไม่ทราบสถานะ</span>
                            <?php endif; ?>
                        </div>

                        <div class="computer-summary d-flex align-items-center gap-3 p-3 mb-4">
                            <span class="computer-summary-icon" aria-hidden="true">▣</span>
                            <div>
                                <div class="small text-secondary">เครื่องที่แจ้งซ่อม</div>
                                <div class="fw-semibold"><?= $escape($ticket['computer_code']) ?></div>
                                <div class="small text-secondary"><?= $escape($ticket['room_number']) ?></div>
                            </div>
                        </div>
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <div class="small text-secondary mb-1">ผู้แจ้ง / ช่องทางติดต่อ</div>
                                <div class="fw-semibold"><?= $escape($ticket['reporter_name'] ?: 'ไม่ระบุชื่อ') ?></div>
                                <div><?= $escape($ticket['reporter_contact'] ?: '-') ?></div>
                            </div>
                            <div class="col-sm-6">
                                <div class="small text-secondary mb-1">หมวดหมู่ / ความเร่งด่วน</div>
                                <div class="fw-semibold"><?= $escape(issue_category_options()[$ticket['issue_category']] ?? $ticket['issue_category']) ?></div>
                                <div><?= $escape(urgency_options()[$ticket['urgency']] ?? 'ปกติ') ?></div>
                            </div>
                            <?php if ($ticket['technician']): ?>
                                <div class="col-sm-6">
                                    <div class="small text-secondary mb-1">ช่างผู้รับผิดชอบ</div>
                                    <div class="fw-semibold"><?= $escape($ticket['technician']) ?></div>
                                </div>
                            <?php endif; ?>
                            <div class="col-sm-6">
                                <div class="small text-secondary mb-1">อาการเสีย</div>
                                <div class="fw-semibold">
                                    <?= $ticket['symptom'] !== ''
                                        ? $escape($ticket['symptom'])
                                        : '<span class="text-secondary">ไม่ระบุอาการ</span>' ?>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="small text-secondary mb-1">วันที่แจ้ง</div>
                                <time class="fw-semibold" datetime="<?= $escape($ticket['reported_at']) ?>">
                                    <?= $escape($ticket['reported_at']) ?>
                                </time>
                            </div>
                            <div class="col-12">
                                <div class="small text-secondary mb-1">รายละเอียดเพิ่มเติม</div>
                                <div>
                                    <?= $ticket['additional_details'] !== null && $ticket['additional_details'] !== ''
                                        ? nl2br($escape($ticket['additional_details']))
                                        : '<span class="text-secondary">ไม่มีรายละเอียดเพิ่มเติม</span>' ?>
                                </div>
                            </div>
                            <?php if ($ticket['status'] === 'completed'): ?>
                                <div class="col-12">
                                    <div class="small text-secondary mb-1">วันที่ซ่อมเสร็จ</div>
                                    <time class="fw-semibold" datetime="<?= $escape($ticket['completed_at'] ?? '') ?>">
                                        <?= $escape($ticket['completed_at'] ?? '') ?>
                                    </time>
                                </div>
                                <div class="col-12">
                                    <div class="small text-secondary mb-1">รายละเอียดการแก้ไข</div>
                                    <?= nl2br($escape($ticket['resolution_details'] ?? '')) ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </section>

                <?php foreach ($errors as $error): ?>
                    <div class="alert alert-danger" role="alert"><?= $escape($error) ?></div>
                <?php endforeach; ?>

                <?php if ($ticket['status'] === 'pending'): ?>
                    <form method="post" class="surface-card">
                        <div class="card-body p-4">
                            <div class="page-eyebrow">ขั้นตอนถัดไป</div>
                            <h2 class="h5 mb-2">เริ่มดำเนินการซ่อม</h2>
                            <p class="text-secondary mb-3">กดรับเรื่องเพื่อเปลี่ยนสถานะ และแจ้งให้ทีมทราบว่ากำลังดูแลรายการนี้</p>
                            <input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>">
                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= $escape($_SESSION['ticket_csrf_token']) ?>"
                            >
                            <input type="hidden" name="action" value="accept">
                            <button type="submit" class="btn btn-primary btn-lg w-100">
                                รับเรื่อง (In Progress)
                            </button>
                        </div>
                    </form>
                <?php elseif (in_array($ticket['status'], ['in_progress', 'waiting_parts'], true)): ?>
                    <form method="post" class="surface-card">
                        <div class="card-body p-4">
                            <div class="page-eyebrow">ปิดงานซ่อม</div>
                            <h2 class="h5 mb-2"><?= $ticket['status'] === 'waiting_parts' ? 'รออะไหล่ / ดำเนินงานต่อ' : 'บันทึกผลการซ่อม' ?></h2>
                            <p class="text-secondary mb-4">สรุปสิ่งที่แก้ไขหรืออุปกรณ์ที่เปลี่ยน เพื่อเก็บเป็นประวัติของเครื่อง</p>
                            <input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>">
                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= $escape($_SESSION['ticket_csrf_token']) ?>"
                            >
                            <?php if ($ticket['status'] === 'waiting_parts'): ?>
                                <button type="submit" name="action" value="resume" formnovalidate class="btn btn-outline-primary btn-lg w-100 mb-3">อะไหล่มาแล้ว ดำเนินงานต่อ</button>
                            <?php else: ?>
                                <button type="submit" name="action" value="wait_parts" formnovalidate class="btn btn-outline-warning btn-lg w-100 mb-3">เปลี่ยนเป็นรออะไหล่</button>
                            <?php endif; ?>
                            <div class="mb-3">
                                <label for="resolution-details" class="form-label fw-semibold">
                                    รายละเอียดการแก้ไข <span class="text-danger">*</span>
                                </label>
                                <textarea
                                    class="form-control"
                                    id="resolution-details"
                                    name="resolution_details"
                                    rows="4"
                                    maxlength="5000"
                                    required
                                    placeholder="ระบุวิธีแก้ไขหรืออุปกรณ์ที่เปลี่ยน"
                                ><?= $escape($resolutionDetails) ?></textarea>
                                <div class="form-text">ไม่เกิน 5,000 ตัวอักษร</div>
                            </div>
                            <button type="submit" name="action" value="complete" class="btn btn-primary btn-lg w-100">
                                บันทึกและปิดงาน (Completed)
                            </button>
                        </div>
                    </form>
                <?php elseif ($ticket['status'] === 'completed'): ?>
                    <div class="alert alert-success mb-0" role="status">
                        ใบแจ้งซ่อมนี้ปิดงานเรียบร้อยแล้ว
                    </div>
                <?php else: ?>
                    <div class="alert alert-secondary mb-0" role="status">
                        ใบแจ้งซ่อมนี้ถูกยกเลิกแล้ว
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</main>
</body>
</html>
