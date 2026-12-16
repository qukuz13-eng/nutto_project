-- สร้างฐานข้อมูลสำหรับระบบแจ้งซ่อมคอมพิวเตอร์
CREATE DATABASE IF NOT EXISTS smart_lab_repair
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE smart_lab_repair;

-- บัญชีผู้ดูแลระบบ/ช่าง ใช้เก็บรหัสผ่านในรูปแบบ hash เท่านั้น
CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username VARCHAR(50) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('super_admin', 'admin', 'technician') NOT NULL DEFAULT 'technician',
    status ENUM('pending', 'active', 'rejected') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_username (username)
) ENGINE=InnoDB
  DEFAULT CHARACTER SET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- เก็บข้อมูลคอมพิวเตอร์และตำแหน่งห้อง
CREATE TABLE IF NOT EXISTS computers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    computer_code VARCHAR(50) NOT NULL,
    room_number VARCHAR(100) NOT NULL,
    asset_name VARCHAR(150) NOT NULL DEFAULT '',
    category VARCHAR(80) NOT NULL DEFAULT 'PC',
    department VARCHAR(100) NOT NULL DEFAULT '',
    location VARCHAR(150) NOT NULL DEFAULT '',
    owner VARCHAR(100) NOT NULL DEFAULT '',
    specs TEXT NULL,
    asset_status ENUM('normal', 'repair', 'spare', 'retired') NOT NULL DEFAULT 'normal',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_computers_computer_code (computer_code)
) ENGINE=InnoDB
  DEFAULT CHARACTER SET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- ค่าตั้งค่าระบบที่ผู้ดูแลแก้ไขได้จากหลังบ้าน
CREATE TABLE IF NOT EXISTS system_settings (
    setting_key VARCHAR(100) NOT NULL,
    setting_value TEXT NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB
  DEFAULT CHARACTER SET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- เก็บใบแจ้งซ่อม โดย computer_id อ้างอิงไปยังคอมพิวเตอร์ที่แจ้ง
CREATE TABLE IF NOT EXISTS tickets (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    computer_id INT UNSIGNED NOT NULL,
    symptom ENUM(
        'จอไม่ติด',
        'เล่นเน็ตไม่ได้',
        'เมาส์/คีย์บอร์ดค้าง',
        'เปิดไม่ติด',
        'อื่นๆ'
    ) NOT NULL,
    additional_details TEXT NULL,
    reporter_name VARCHAR(100) NOT NULL DEFAULT '',
    reporter_contact VARCHAR(100) NOT NULL DEFAULT '',
    issue_category VARCHAR(100) NOT NULL DEFAULT 'other',
    urgency ENUM('normal', 'urgent', 'critical') NOT NULL DEFAULT 'normal',
    technician VARCHAR(100) NULL,
    status ENUM('pending', 'in_progress', 'waiting_parts', 'completed', 'cancelled') NOT NULL DEFAULT 'pending',
    reported_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at DATETIME NULL DEFAULT NULL,
    resolution_details TEXT NULL,
    PRIMARY KEY (id),
    KEY idx_tickets_computer_id (computer_id),
    KEY idx_tickets_status_reported_at (status, reported_at),
    CONSTRAINT fk_tickets_computer
        FOREIGN KEY (computer_id) REFERENCES computers (id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARACTER SET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- ข้อมูลจำลองสำหรับทดสอบระบบ
INSERT INTO computers (computer_code, room_number) VALUES
    ('PC-LAB1-001', 'ห้องปฏิบัติการคอมพิวเตอร์ 1'),
    ('PC-LAB1-002', 'ห้องปฏิบัติการคอมพิวเตอร์ 1'),
    ('PC-LAB1-003', 'ห้องปฏิบัติการคอมพิวเตอร์ 1'),
    ('PC-LAB2-001', 'ห้องปฏิบัติการคอมพิวเตอร์ 2'),
    ('PC-LAB2-002', 'ห้องปฏิบัติการคอมพิวเตอร์ 2');

UPDATE computers
SET asset_name = computer_code,
    department = room_number,
    location = room_number
WHERE asset_name = '';

INSERT INTO system_settings (setting_key, setting_value) VALUES
    ('site_name', 'Smart Lab Repair'),
    ('institution_name', 'ระบบแจ้งซ่อมคอมพิวเตอร์'),
    ('qr_report_url', 'http://localhost/repair_system/report.php')
ON DUPLICATE KEY UPDATE setting_key = VALUES(setting_key);
