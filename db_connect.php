<?php
declare(strict_types=1);

// ใช้ค่าจาก environment บนโฮสต์ และคงค่าเริ่มต้นสำหรับ XAMPP ในเครื่อง
$host = getenv('DB_HOST') ?: '127.0.0.1';
$database = getenv('DB_NAME') ?: 'smart_lab_repair';
$username = getenv('DB_USER') ?: 'root';
$password = getenv('DB_PASSWORD');
if ($password === false) {
    $password = '';
}

$dsn = "mysql:host={$host};dbname={$database};charset=utf8mb4";

// ใช้ PDO และตั้งค่าให้แจ้งข้อผิดพลาดเป็น Exception
$pdo = new PDO($dsn, $username, $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
