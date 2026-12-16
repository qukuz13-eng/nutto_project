<?php
declare(strict_types=1);

// อ่านค่าจาก environment หรือไฟล์ config เฉพาะเครื่อง พร้อมค่าเริ่มต้นสำหรับ XAMPP
$localConfig = [];
$localConfigPath = __DIR__ . '/db_config.local.php';
if (is_file($localConfigPath)) {
    $localConfig = require $localConfigPath;
    if (!is_array($localConfig)) {
        throw new RuntimeException('db_config.local.php must return an array.');
    }
}

$getConfigValue = static function (string $name, string $default) use ($localConfig): string {
    $value = getenv($name);
    if ($value === false || $value === '') {
        $value = $localConfig[$name] ?? $default;
    }
    if (!is_string($value)) {
        throw new RuntimeException($name . ' must be a string.');
    }

    return $value;
};

$host = $getConfigValue('DB_HOST', '127.0.0.1');
$database = $getConfigValue('DB_NAME', 'smart_lab_repair');
$username = $getConfigValue('DB_USER', 'root');
$password = $getConfigValue('DB_PASSWORD', '');

$dsn = "mysql:host={$host};dbname={$database};charset=utf8mb4";

// ใช้ PDO และตั้งค่าให้แจ้งข้อผิดพลาดเป็น Exception
$pdo = new PDO($dsn, $username, $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
