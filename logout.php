<?php
session_start();
require_once 'db_connect.php';

if (isset($_SESSION['admin_id'])) {
    try {
        $tz = new DateTimeZone('Asia/Manila');
        $dt = new DateTime('now', $tz);
        
        $pdo->prepare("UPDATE users SET is_online = 0, last_active = ? WHERE id = ?")
            ->execute([$dt->format('Y-m-d H:i:s'), $_SESSION['admin_id']]);

        $admin_name = $_SESSION['admin_name'] ?? 'Administrator';
        logAudit($pdo, 'LOGOUT', 'Authentication', "Administrator '{$admin_name}' signed out.", $_SESSION['admin_id'], $admin_name);
    } catch (PDOException $e) {}
}

session_unset();
session_destroy();
header("Location: admin_login.php");
exit();