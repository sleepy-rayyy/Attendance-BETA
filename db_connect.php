<?php
// 1. Force PHP to use Philippine Time
date_default_timezone_set('Asia/Manila');

$host = 'localhost';
$dbname = 'attendance_system';
$username = 'root';
$password = ''; // Keep your actual password here

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // 2. Force MySQL Database to use Philippine Time
    $pdo->exec("SET time_zone = '+08:00'");

    // 3. Auto-create Audit Logs table if it does not exist yet
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `audit_logs` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `admin_id` INT(11) DEFAULT NULL,
            `admin_name` VARCHAR(100) NOT NULL DEFAULT 'System',
            `action_type` VARCHAR(30) NOT NULL,
            `module` VARCHAR(50) NOT NULL,
            `description` TEXT NOT NULL,
            `ip_address` VARCHAR(45) DEFAULT NULL,
            `created_at` DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_created_at` (`created_at`),
            KEY `idx_module` (`module`),
            KEY `idx_action_type` (`action_type`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
    ");
    
} catch(PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}

/**
 * Global Audit Log Helper Function
 * Captures CREATE, UPDATE, DELETE, RESTORE, PERMANENT_DELETE, LOGIN, LOGOUT, SECURITY, SYSTEM events.
 */
if (!function_exists('logAudit')) {
    function logAudit($pdo, $action_type, $module, $description, $override_admin_id = null, $override_admin_name = null) {
        try {
            if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
                session_start();
            }

            $admin_id = $override_admin_id ?? ($_SESSION['admin_id'] ?? null);
            $admin_name = $override_admin_name ?? ($_SESSION['admin_name'] ?? null);

            // Resolve admin name from DB if session only holds admin_id
            if ($admin_id && empty($admin_name)) {
                $stmt = $pdo->prepare("SELECT name FROM users WHERE id = ?");
                $stmt->execute([$admin_id]);
                $admin_name = $stmt->fetchColumn() ?: 'Administrator';
            }

            if (empty($admin_name)) {
                $admin_name = 'System';
            }

            // Determine client IP safely
            $ip = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
            if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
                $ip_list = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
                $ip = trim($ip_list[0]);
            }

            $tz = new DateTimeZone('Asia/Manila');
            $now = (new DateTime('now', $tz))->format('Y-m-d H:i:s');

            $stmt = $pdo->prepare("
                INSERT INTO audit_logs (admin_id, admin_name, action_type, module, description, ip_address, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $admin_id,
                $admin_name,
                strtoupper(trim($action_type)),
                trim($module),
                trim($description),
                $ip,
                $now
            ]);
        } catch (Throwable $e) {
            // Silent fail-safe so audit logging never interrupts main operations or JSON responses
        }
    }
}
?>