<?php
declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/db_connect.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/app_helpers.php';
require_login($pdo);

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

$escape = static fn (string $value): string => htmlspecialchars(
    $value,
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);

$reportBaseUrl = app_setting($pdo, 'qr_report_url', 'http://localhost/repair_system/report.php');
$siteName = app_setting($pdo, 'site_name', 'Smart Lab Repair');
$institutionName = app_setting($pdo, 'institution_name', 'ระบบแจ้งซ่อมคอมพิวเตอร์');

$statement = $pdo->query(
    'SELECT id, computer_code, room_number, asset_name, department, location
     FROM computers
     WHERE is_active = 1
     ORDER BY room_number, computer_code'
);
$computers = $statement->fetchAll();

$qrOptions = new QROptions([
    'outputType' => QRCode::OUTPUT_MARKUP_SVG,
    'eccLevel' => QRCode::ECC_M,
    'scale' => 6,
]);
?>
<!doctype html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ป้าย QR Code แจ้งซ่อม | <?= $escape($siteName) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="app.css" rel="stylesheet">
    <style>
        .qr-image {
            display: block;
            width: min(100%, 240px);
            height: auto;
            margin-inline: auto;
        }

    </style>
</head>
<body>
<header class="app-topbar no-print">
    <nav class="container-fluid container-xxl d-flex justify-content-between align-items-center py-3">
        <a class="app-brand" href="dashboard.php">
            <span class="brand-mark">S</span>
            <span><?= $escape($siteName) ?><span class="brand-caption"><?= $escape($institutionName) ?></span></span>
        </a>
        <a class="btn btn-sm btn-outline-secondary" href="dashboard.php">กลับ Dashboard</a>
    </nav>
</header>
<main class="app-content">
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-end gap-3 mb-4 no-print">
        <div>
            <div class="page-eyebrow">สำหรับติดตั้งที่เครื่อง</div>
            <h1 class="page-heading">ป้าย QR Code แจ้งซ่อม</h1>
            <p class="page-subtitle">นักเรียนสแกนเพื่อเปิดแบบฟอร์มของเครื่องนั้นได้ทันที</p>
        </div>
        <button type="button" class="btn btn-primary" onclick="window.print()">พิมพ์ป้ายทั้งหมด</button>
    </div>

    <?php if ($computers === []): ?>
        <div class="alert alert-info" role="status">ยังไม่มีข้อมูลคอมพิวเตอร์ในระบบ</div>
    <?php else: ?>
        <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 g-4">
            <?php foreach ($computers as $computer): ?>
                <?php
                $reportUrl = $reportBaseUrl . '?comp_id=' . (int) $computer['id'];
                $qrDataUri = (new QRCode($qrOptions))->render($reportUrl);
                ?>
                <div class="col">
                    <article class="surface-card computer-card h-100 text-center p-4 p-md-5">
                        <div>
                            <img
                                class="qr-image mb-3"
                                src="<?= $escape($qrDataUri) ?>"
                                alt="QR Code สำหรับแจ้งซ่อม <?= $escape($computer['computer_code']) ?>"
                                width="240"
                                height="240"
                            >
                            <div class="page-eyebrow mb-1">Computer ID</div>
                            <h2 class="h5 fw-bold mb-1"><?= $escape($computer['computer_code']) ?></h2>
                            <p class="fw-medium mb-1"><?= $escape($computer['asset_name'] ?: $computer['computer_code']) ?></p>
                            <p class="text-secondary mb-0"><?= $escape($computer['department']) ?> · <?= $escape($computer['location'] ?: $computer['room_number']) ?></p>
                        </div>
                    </article>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>
</body>
</html>
