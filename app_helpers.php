<?php
declare(strict_types=1);

function app_setting(PDO $pdo, string $key, string $default = ''): string
{
    $statement = $pdo->prepare(
        'SELECT setting_value FROM system_settings WHERE setting_key = :setting_key'
    );
    $statement->execute(['setting_key' => $key]);
    $value = $statement->fetchColumn();

    return is_string($value) ? $value : $default;
}

function save_app_setting(PDO $pdo, string $key, string $value): void
{
    $statement = $pdo->prepare(
        'INSERT INTO system_settings (setting_key, setting_value)
         VALUES (:setting_key, :setting_value)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    $statement->execute([
        'setting_key' => $key,
        'setting_value' => $value,
    ]);
}

function issue_category_options(): array
{
    return [
        'hardware' => 'Hardware (อุปกรณ์คอมพิวเตอร์)',
        'software' => 'Software (โปรแกรม / Windows)',
        'network' => 'Network / Internet',
        'printer' => 'Printer / Peripheral',
        'erp' => 'ERP / ระบบภายในองค์กร',
        'other' => 'อื่นๆ',
    ];
}

function urgency_options(): array
{
    return [
        'normal' => 'ปกติ',
        'urgent' => 'ด่วน',
        'critical' => 'ด่วนที่สุด',
    ];
}

function ticket_status_options(): array
{
    return [
        'pending' => 'รอดำเนินการ',
        'in_progress' => 'กำลังซ่อม',
        'waiting_parts' => 'รออะไหล่',
        'completed' => 'ซ่อมเสร็จสิ้น',
        'cancelled' => 'ยกเลิก',
    ];
}

function asset_category_options(): array
{
    return [
        'PC' => 'PC (คอมพิวเตอร์ตั้งโต๊ะ)',
        'Notebook' => 'Notebook',
        'Printer' => 'Printer / Scanner',
        'Server / Network' => 'Server / Network / Firewall',
        'UPS / Peripheral' => 'UPS / อุปกรณ์ต่อพ่วง',
    ];
}

function asset_status_options(): array
{
    return [
        'normal' => 'ปกติ',
        'repair' => 'ส่งซ่อม',
        'spare' => 'สำรอง (Spare)',
        'retired' => 'ปลดระวาง',
    ];
}
