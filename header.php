<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }

// Determine the current page
$current_page = basename($_SERVER['PHP_SELF']);
$is_login_page = ($current_page == 'admin_login.php');

// Include database connection early for system configurations
require_once 'db_connect.php';

// ==============================================================================
// GLOBAL ADMIN PRESENCE HEARTBEAT (TIMEZONE-SAFE ASIA/MANILA)
// ==============================================================================
if (isset($_SESSION['admin_id'])) {
    try {
        $tz = new DateTimeZone('Asia/Manila');
        $dt = new DateTime('now', $tz);
        $current_timestamp_sql = $dt->format('Y-m-d H:i:s');

        $pdo->prepare("UPDATE users SET last_active = ? WHERE id = ?")->execute([$current_timestamp_sql, $_SESSION['admin_id']]);
    } catch (Throwable $e) {
        // Silent fail-safe
    }
}

// ==============================================================================
// 1. ADVANCED MAINTENANCE MODE TOGGLE HANDLER (ADMIN ONLY)
// ==============================================================================
if (isset($_SESSION['admin_id']) && isset($_POST['maintenance_action'])) {
    try {
        $action = $_POST['maintenance_action'];
        
        if ($action === 'turn_off') {
            $pdo->prepare("UPDATE site_settings SET setting_value = '0' WHERE setting_key = 'maintenance_mode'")->execute();
            if (function_exists('logAudit')) {
                logAudit($pdo, 'SYSTEM', 'Profile & System', 'Disabled Maintenance Mode (Portal brought back online).');
            }
        } elseif ($action === 'turn_on') {
            $end_time = $_POST['maintenance_end_time'];
            
            // Turn on the maintenance flag
            $pdo->prepare("UPDATE site_settings SET setting_value = '1' WHERE setting_key = 'maintenance_mode'")->execute();
            
            // Upsert the end time setting safely
            $check = $pdo->query("SELECT COUNT(*) FROM site_settings WHERE setting_key = 'maintenance_end_time'")->fetchColumn();
            if ($check > 0) {
                $pdo->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'maintenance_end_time'")->execute([$end_time]);
            } else {
                $pdo->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES ('maintenance_end_time', ?)")->execute([$end_time]);
            }

            if (function_exists('logAudit')) {
                logAudit($pdo, 'SYSTEM', 'Profile & System', "Enabled Maintenance Mode until " . date('M d, Y h:i A', strtotime($end_time)) . ".");
            }
        }
        
        $redirect_url = strtok($_SERVER["REQUEST_URI"], '?');
        header("Location: " . $redirect_url);
        exit();
    } catch (Throwable $e) {
        // Handle silently if table is not yet created
    }
}

// ==============================================================================
// 1.5 FETCH MAINTENANCE STATUS & AUTO-UNLOCK DAEMON
// ==============================================================================
$is_maintenance_mode = false;
try {
    $m_check = $pdo->query("SELECT setting_value FROM site_settings WHERE setting_key = 'maintenance_mode'");
    if ($m_check && $m_check->fetchColumn() === '1') {
        $is_maintenance_mode = true;
        
        // Auto-Unlock Logic: Check if the scheduled maintenance time has expired
        $time_check = $pdo->query("SELECT setting_value FROM site_settings WHERE setting_key = 'maintenance_end_time'");
        $end_time_str = $time_check->fetchColumn();
        
        if (!empty($end_time_str)) {
            $tz = new DateTimeZone('Asia/Manila');
            $now = new DateTime('now', $tz);
            $end_time_dt = new DateTime($end_time_str, $tz);
            
            if ($now >= $end_time_dt) {
                // Time is up! Unlock the system.
                $pdo->prepare("UPDATE site_settings SET setting_value = '0' WHERE setting_key = 'maintenance_mode'")->execute();
                $is_maintenance_mode = false;
            }
        }
    }
} catch (Throwable $e) {
    // Fail safe if table is missing
}

// ==============================================================================
// 2. GLOBAL MAINTENANCE MODE INTERCEPTOR (STUDENT & GUEST GUARD)
// ==============================================================================
if (!isset($_SESSION['admin_id']) && $is_maintenance_mode) {
    if ($current_page !== 'maintenance.php' && $current_page !== 'admin_login.php') {
        header("Location: maintenance.php");
        exit();
    }
}

// --- AUTO LOGOUT INACTIVE ADMIN (30 MINUTES) ---
if (isset($_SESSION['admin_id'])) {
    $timeout_duration = 1800; // 30 minutes (30 * 60 seconds)
    
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > $timeout_duration) {
        // Force offline status in DB before destroying session (push back by 36 seconds)
        try {
            $tz = new DateTimeZone('Asia/Manila');
            $dt = new DateTime('now', $tz);
            $dt->modify('-36 seconds');
            $pdo->prepare("UPDATE users SET last_active = ? WHERE id = ?")->execute([$dt->format('Y-m-d H:i:s'), $_SESSION['admin_id']]);

            if (function_exists('logAudit')) {
                logAudit($pdo, 'LOGOUT', 'Authentication', 'Session automatically timed out after 30 minutes of inactivity.');
            }
        } catch (Throwable $e) {}

        session_unset();    
        session_destroy();  
        
        if (!$is_login_page) {
            if (!headers_sent()) {
                header("Location: admin_login.php?error=timeout");
                exit();
            } else {
                echo '<script>window.location.href="admin_login.php?error=timeout";</script>';
                exit();
            }
        }
    }
    $_SESSION['last_activity'] = time();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Attendance of BSIT 32006 IS</title>
    <!-- Browser Tab Favicon Logo -->
    <link rel="icon" type="image/png" href="https://raw.githubusercontent.com/sleepy-rayyy/Videos/main/logo.png">
    <!-- Bootstrap & FontAwesome -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- SWEETALERT2 INJECTED GLOBALLY FOR HEADER TOGGLE -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    
    <!-- DataTables & Export Buttons CSS -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.3.6/css/buttons.bootstrap5.min.css">
    <!-- Instant Dark Theme Loader -->
    <script>
    const savedTheme = localStorage.getItem('theme') || 'light';
    document.documentElement.setAttribute('data-theme', savedTheme);
    </script>
    <!-- INLINE CSS: Bulletproof Layout & Cross-Browser Scrollbar Design -->
    <style>
    :root {
        --primary-blue: #0d6efd;
        --gradient-blue: linear-gradient(135deg, #0d6efd, #0a58ca);
        --bg-main: #f4f7f6;
        --bg-card: #ffffff;
        --text-main: #212529;
        --text-muted: #6c757d;
        --border-light: #eeeeee;
        --sidebar-bg: #1e293b;
        --sidebar-hover: #334155;
        --sidebar-text: #cbd5e1;
        --input-bg: #ffffff;
        
        /* Global Light Mode Scrollbar Variables */
        --scrollbar-track: transparent;
        --scrollbar-thumb: rgba(0, 0, 0, 0.2);
        --scrollbar-thumb-hover: rgba(0, 0, 0, 0.35);
    }
    [data-theme="dark"] {
        --bg-main: #121212;
        --bg-card: #1e1e1e;
        --text-main: #e0e0e0;
        --text-muted: #aaaaaa;
        --border-light: #333333;
        --sidebar-bg: #0f172a;
        --sidebar-hover: #1e293b;
        --sidebar-text: #94a3b8;
        --input-bg: #2a2a2a;
        /* Global Dark Mode Scrollbar Variables */
        --scrollbar-track: transparent;
        --scrollbar-thumb: rgba(255, 255, 255, 0.15);
        --scrollbar-thumb-hover: rgba(255, 255, 255, 0.3);
    }
    body {
        background-color: var(--bg-main);
        color: var(--text-main);
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        display: flex;
        flex-direction: column;
        min-height: 100vh;
        margin: 0;
        overflow-x: hidden;
    }
    a, img {
        -webkit-user-drag: none;
        -khtml-user-drag: none;
        -moz-user-drag: none;
        -o-user-drag: none;
        user-drag: none;
    }
    html, * {
        scrollbar-width: thin;
        scrollbar-color: var(--scrollbar-thumb) var(--scrollbar-track);
    }
    ::-webkit-scrollbar {
        width: 8px;  
        height: 8px; 
    }
    ::-webkit-scrollbar-track {
        background: var(--scrollbar-track);
        border-radius: 10px;
    }
    ::-webkit-scrollbar-thumb {
        background-color: var(--scrollbar-thumb);
        border-radius: 10px;
        border: 2px solid transparent; 
        background-clip: padding-box;
    }
    ::-webkit-scrollbar-thumb:hover {
        background-color: var(--scrollbar-thumb-hover);
    }
    #sidebar-wrapper::-webkit-scrollbar {
        width: 5px;
    }
    #sidebar-wrapper::-webkit-scrollbar-thumb {
        border: none; 
    }
    #loader-wrapper {
        position: fixed;
        top: 0;
        left: 0;
        width: 100vw;
        height: 100vh;
        background-color: var(--bg-main);
        z-index: 99999;
        display: flex;
        justify-content: center;
        align-items: center;
        transition: opacity 0.4s ease-out, visibility 0.4s ease-out;
    }
    .dots-container {
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .dot {
        height: 16px;
        width: 16px;
        margin-right: 12px;
        border-radius: 50%;
        background-color: #b3d4fc;
        animation: pulseDot 1.4s infinite ease-in-out both;
    }
    .dot:last-child {
        margin-right: 0;
    }
    .dot:nth-child(1) { animation-delay: -0.48s; }
    .dot:nth-child(2) { animation-delay: -0.32s; }
    .dot:nth-child(3) { animation-delay: -0.16s; }
    .dot:nth-child(4) { animation-delay: 0s; }
    .dot:nth-child(5) { animation-delay: 0.16s; }
    @keyframes pulseDot {
        0%, 80%, 100% {
            transform: scale(0.6);
            opacity: 0.3;
        }
        40% {
            transform: scale(1.2);
            background-color: var(--primary-blue);
            opacity: 1;
            box-shadow: 0 0 15px rgba(13, 110, 253, 0.5);
        }
    }
    @media (max-width: 768px) {
        .dashboard-card form,
        .dashboard-card .d-flex,
        .dashboard-card div[style*="flex"] {
            flex-wrap: wrap !important;
        }
        .dashboard-card button[name="save_visibility"],
        .dashboard-card .btn-warning,
        .dashboard-card .btn {
            width: 100% !important;
            margin-top: 10px !important;
        }
    }
    [data-theme="dark"] body,
    [data-theme="dark"] label,
    [data-theme="dark"] span:not(.badge),
    [data-theme="dark"] p,
    [data-theme="dark"] div {
        color: var(--text-main);
    }
    [data-theme="dark"] .text-dark,
    [data-theme="dark"] h1,
    [data-theme="dark"] h2,
    [data-theme="dark"] h3,
    [data-theme="dark"] h4,
    [data-theme="dark"] h5 {
        color: var(--text-main) !important;
    }
    [data-theme="dark"] .text-muted,
    [data-theme="dark"] .text-secondary {
        color: var(--text-muted) !important;
    }
    [data-theme="dark"] .bg-white,
    [data-theme="dark"] .bg-light {
        background-color: var(--bg-card) !important;
    }
    [data-theme="dark"] .border {
        border-color: var(--border-light) !important;
    }
    [data-theme="dark"] .table {
        color: var(--text-main) !important;
        border-color: var(--border-light) !important;
    }
    [data-theme="dark"] .table th,
    [data-theme="dark"] .table td {
        color: var(--text-main) !important;
        border-color: var(--border-light) !important;
        background-color: transparent !important;
    }
    [data-theme="dark"] .table-striped>tbody>tr:nth-of-type(odd)>* {
        color: var(--text-main) !important;
    }
    [data-theme="dark"] .table-hover>tbody>tr:hover>* {
        color: #fff !important;
        background-color: rgba(255, 255, 255, 0.05) !important;
    }
    [data-theme="dark"] .dataTables_info,
    [data-theme="dark"] .dataTables_length,
    [data-theme="dark"] .dataTables_filter {
        color: var(--text-main) !important;
    }
    [data-theme="dark"] .page-item.disabled .page-link {
        background-color: var(--bg-card);
        border-color: var(--border-light);
        color: var(--text-muted);
    }
    [data-theme="dark"] .page-item .page-link {
        background-color: var(--bg-card);
        border-color: var(--border-light);
        color: var(--primary-blue);
    }
    [data-theme="dark"] input.form-control,
    [data-theme="dark"] select.form-select,
    [data-theme="dark"] input[type="search"] {
        background-color: var(--input-bg);
        color: var(--text-main);
        border-color: var(--border-light);
    }
    [data-theme="dark"] input.form-control:focus,
    [data-theme="dark"] select.form-select:focus {
        background-color: #333;
        color: white;
        border-color: var(--primary-blue);
    }
    [data-theme="dark"] input::placeholder,
    [data-theme="dark"] textarea::placeholder {
        color: #888888 !important;
        opacity: 1;
    }
    [data-theme="dark"] .modal-content {
        background-color: var(--bg-card);
        color: var(--text-main);
        border-color: var(--border-light);
    }
    [data-theme="dark"] .btn-close {
        filter: invert(1) grayscale(100%) brightness(200%);
    }
    [data-theme="dark"] .alert-secondary {
        background-color: #2a2a2a !important;
        color: #e0e0e0 !important;
        border-color: #444 !important;
    }
    [data-theme="dark"] .alert-success {
        background-color: rgba(25, 135, 84, 0.15) !important;
        color: #75b798 !important;
        border-color: rgba(25, 135, 84, 0.3) !important;
    }
    [data-theme="dark"] .alert-danger {
        background-color: rgba(220, 53, 69, 0.15) !important;
        color: #ea868f !important;
        border-color: rgba(220, 53, 69, 0.3) !important;
    }
    [data-theme="dark"] .alert-warning {
        background-color: var(--bg-card) !important;
        color: var(--text-main) !important;
        border-color: #ca8a04 !important;
    }
    [data-theme="dark"] .alert-warning h4,
    [data-theme="dark"] .alert-warning p {
        color: var(--text-main) !important;
    }
    [data-theme="dark"] .alert-warning .btn-outline-dark {
        background-color: #2a2a2a !important;
        color: #ffffff !important;
        border-color: #555555 !important;
    }
    [data-theme="dark"] .alert-warning .btn-outline-dark:hover {
        background-color: var(--primary-blue) !important;
        color: #ffffff !important;
        border-color: var(--primary-blue) !important;
    }
    .container-fluid,
    .container {
        flex: 1;
    }
    .dashboard-card {
        background-color: var(--bg-card);
        border: 1px solid var(--border-light);
        border-radius: 12px;
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.02);
        transition: transform 0.2s ease, box-shadow 0.2s ease, background-color 0.3s;
    }
    .dashboard-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 6px 20px rgba(0, 0, 0, 0.08);
    }
    .bg-primary-custom {
        background: var(--gradient-blue);
        color: white;
    }
    .navbar-brand {
        font-size: 1.4rem;
        letter-spacing: 0.5px;
    }
    #excelTable th {
        white-space: nowrap;
    }
    #wrapper {
        display: flex;
        width: 100%;
        align-items: stretch;
    }
    #sidebar-wrapper {
        width: 260px;
        flex-shrink: 0;
        background-color: var(--sidebar-bg);
        transition: margin .25s ease-out, background-color 0.3s;
        display: flex;
        flex-direction: column;
        box-shadow: 4px 0 10px rgba(0, 0, 0, 0.1);
        z-index: 1040;
        position: sticky;
        top: 0;
        height: 100vh;
        overflow-y: auto;
        overflow-x: hidden;
    }
    .sidebar-heading {
        padding: 20px;
        font-size: 1.25rem;
        color: #fff;
        border-bottom: 1px solid var(--sidebar-hover);
        letter-spacing: 1px;
    }
    .sidebar-link {
        padding: 15px 25px;
        color: var(--sidebar-text);
        text-decoration: none;
        display: block;
        font-size: 1.05rem;
        transition: all 0.3s ease;
    }
    .sidebar-link i {
        width: 25px;
    }
    .sidebar-link:hover {
        background-color: var(--sidebar-hover);
        color: #fff;
        text-decoration: none;
    }
    .sidebar-link.active {
        background-color: var(--primary-blue);
        color: #fff;
    }
    
    /* QA FIX: Removed hardcoded padding to allow Bootstrap responsive classes to work perfectly */
    #page-content-wrapper {
        min-width: 0;
        width: 100%;
        max-width: 100%;
        flex: 1;
        display: flex;
        flex-direction: column;
        overflow-x: hidden;
    }
    .top-nav-toggle {
        background-color: var(--bg-card);
        border-bottom: 1px solid var(--border-light);
        display: flex;
        align-items: center;
        justify-content: space-between;
        transition: background-color 0.3s;
    }
    .cursor-pointer {
        cursor: pointer;
    }
    #sidebar-overlay {
        position: fixed;
        top: 0;
        left: 0;
        width: 100vw;
        height: 100vh;
        background: rgba(0, 0, 0, 0.5);
        z-index: 1030;
        display: none;
        opacity: 0;
        transition: opacity 0.3s ease-in-out;
    }
    @media (min-width: 768px) {
        #page-content-wrapper {
            min-width: 0;
            width: 100%;
        }
        #wrapper.toggled #sidebar-wrapper {
            margin-left: -260px;
        }
        #wrapper.guest-mode #sidebar-wrapper {
            margin-left: -260px; 
        }
        #wrapper.guest-mode.toggled #sidebar-wrapper {
            margin-left: 0; 
        }
    }
    @media (max-width: 768px) {
        .dashboard-card {
            margin-bottom: 15px;
        }
        h2, h3, h4 {
            font-size: 1.5rem;
        }
        #sidebar-wrapper {
            margin-left: -260px;
            position: fixed;
            height: 100%;
            z-index: 1040;
            overflow-y: auto;
            box-shadow: none;
        }
        #wrapper.toggled #sidebar-wrapper {
            margin-left: 0;
            box-shadow: 4px 0 15px rgba(0, 0, 0, 0.3);
        }
        #wrapper.toggled #sidebar-overlay {
            display: block;
            opacity: 1;
        }
    }
    </style>
</head>
<body>
    <div id="loader-wrapper">
        <div class="dots-container">
            <div class="dot"></div>
            <div class="dot"></div>
            <div class="dot"></div>
            <div class="dot"></div>
            <div class="dot"></div>
        </div>
    </div>
    <script>
    window.addEventListener('load', function() {
        const loader = document.getElementById('loader-wrapper');
        if (loader) {
            loader.style.opacity = '0';
            setTimeout(() => loader.style.display = 'none', 400);
        }
    });
    </script>
    
    <?php 
    $is_guest_page = (!isset($_SESSION['admin_id']) || in_array($current_page, ['index.php', 'guest_view.php', 'admin_login.php']));
    ?>
    
    <div class="d-flex <?= $is_guest_page ? 'guest-mode' : '' ?>" id="wrapper">
        
        <div id="sidebar-wrapper">
            <div class="sidebar-heading text-center fw-bold">
                <i class="fas fa-graduation-cap text-primary"></i> BSIT 32006 IS
            </div>
            <div class="list-group list-group-flush mt-3 flex-grow-1">
                <?php if(isset($_SESSION['admin_id'])): ?>
                <a href="admin_dashboard.php" class="sidebar-link <?= ($current_page == 'admin_dashboard.php') ? 'active' : '' ?>">
                    <i class="fas fa-th-large"></i> Dashboard
                </a>
                <a href="manage_warnings.php" class="sidebar-link <?= ($current_page == 'manage_warnings.php') ? 'active' : '' ?>">
                    <i class="fas fa-exclamation-triangle"></i> Warning Actions
                </a>
                <a href="manage_students.php" class="sidebar-link <?= ($current_page == 'manage_students.php') ? 'active' : '' ?>">
                    <i class="fas fa-users"></i> Students
                </a>
                <a href="manage_attendance.php" class="sidebar-link <?= ($current_page == 'manage_attendance.php') ? 'active' : '' ?>">
                    <i class="fas fa-clock"></i> Attendance
                </a>
                <a href="attendance_sheet.php" class="sidebar-link <?= ($current_page == 'attendance_sheet.php') ? 'active' : '' ?>">
                    <i class="fas fa-file-excel"></i> Excel Sheet
                </a>
                <a href="manual_attendance.php" class="sidebar-link <?= ($current_page == 'manual_attendance.php') ? 'active' : '' ?>">
                    <i class="fas fa-user-plus"></i> Manual Entry
                </a>
                <a href="trash_bin.php" class="sidebar-link <?= (basename($_SERVER['PHP_SELF']) == 'trash_bin.php') ? 'active' : '' ?>">
                    <i class="fas fa-trash-alt"></i> Trash Can
                </a>
                <a href="manage_users.php" class="sidebar-link <?= ($current_page == 'manage_users.php') ? 'active' : '' ?>">
                    <i class="fas fa-user-cog"></i> Admins
                </a>
                <a href="audit_logs.php" class="sidebar-link <?= ($current_page == 'audit_logs.php') ? 'active' : '' ?>">
                    <i class="fas fa-clipboard-list"></i> Audit Logs
                </a>

                <div class="px-4 py-2 mt-2 mb-1 text-uppercase fw-bold" style="font-size: 0.7rem; color: #64748b; letter-spacing: 1px;">Public View</div>
                <a href="index.php" class="sidebar-link <?= ($current_page == 'index.php') ? 'active' : '' ?>">
                    <i class="fas fa-external-link-alt"></i> View Student Portal
                </a>

                <?php else: ?>
                
                <?php if (!$is_maintenance_mode): ?>
                    <a href="index.php" class="sidebar-link <?= ($current_page == 'index.php') ? 'active' : '' ?>">
                        <i class="fas fa-school"></i> Student Portal
                    </a>
                <?php endif; ?>
                
                <a href="admin_login.php" class="sidebar-link <?= ($current_page == 'admin_login.php') ? 'active' : '' ?>">
                    <i class="fas fa-user-shield"></i> Admin Login
                </a>
                
                <?php endif; ?>
            </div>
            <div class="mt-auto mb-4 px-3 pt-3">
                <?php if(isset($_SESSION['admin_id'])): ?>
                <a href="admin_profile.php" class="btn btn-outline-light w-100 mb-2 text-start rounded-pill px-3 <?= ($current_page == 'admin_profile.php') ? 'active bg-primary border-primary' : '' ?>">
                    <i class="fas fa-user-circle me-2"></i> Admin Profile
                </a>
                <a href="logout.php" class="btn btn-danger w-100 text-start rounded-pill px-3">
                    <i class="fas fa-sign-out-alt me-2"></i> Logout
                </a>
                <?php endif; ?>
            </div>
        </div>
        <div id="page-content-wrapper">
            
            <!-- QA FIX: Applied responsive Bootstrap padding (px-3 px-md-4 py-3) for perfect mobile spacing -->
            <div class="top-nav-toggle shadow-sm px-3 px-md-4 py-3">
                <i class="fas fa-bars fs-4 cursor-pointer text-muted" id="menu-toggle"></i>
                
                <div class="d-flex align-items-center gap-2 gap-md-3">
                    <?php if (isset($_SESSION['admin_id'])): ?>
                    
                    <!-- QA FIX: Unified height to 35px so it matches the Moon button perfectly on mobile -->
                    <button type="button" onclick="triggerMaintenanceMode('<?= $is_maintenance_mode ? '1' : '0' ?>')" class="btn btn-sm <?= $is_maintenance_mode ? 'btn-danger' : 'btn-outline-secondary' ?> fw-bold shadow-sm d-flex align-items-center justify-content-center flex-shrink-0 px-2 px-sm-3" style="height: 35px; border-radius: 8px;" title="Toggle Maintenance Mode">
                        <i class="fas <?= $is_maintenance_mode ? 'fa-lock' : 'fa-lock-open' ?>"></i>
                        <span class="d-none d-sm-inline ms-2">Maintenance: <strong><?= $is_maintenance_mode ? 'ON' : 'OFF' ?></strong></span>
                    </button>

                    <?php endif; ?>
                    
                    <button id="themeToggle" class="btn btn-sm btn-outline-secondary rounded-circle flex-shrink-0 shadow-sm"
                        style="width: 35px; height: 35px; display: flex; align-items: center; justify-content: center; border-color: var(--border-light); color: var(--text-muted);">
                        <i class="fas fa-moon"></i>
                    </button>
                    
                    <!-- QA FIX: Shortened mobile date text and added sleek pill styling -->
                    <div class="fw-bold text-muted text-nowrap d-flex align-items-center px-2 py-1 px-md-3 py-md-2 rounded-pill shadow-sm" style="font-size: clamp(0.75rem, 3vw, 0.9rem); background-color: var(--input-bg); border: 1px solid var(--border-light);">
                        <i class="far fa-calendar-alt text-primary me-1 me-md-2"></i> 
                        <span class="d-none d-sm-inline"><?= date('F d, Y') ?></span>
                        <span class="d-inline d-sm-none"><?= date('M d') ?></span>
                    </div>
                </div>
            </div>

<!-- Advanced Maintenance Mode Trigger Script -->
<script>
// QA FIX: Dynamically inject CSS to force the SweetAlert Validation box to respect Dark Mode
if (!document.getElementById('swal-dark-fix')) {
    const style = document.createElement('style');
    style.id = 'swal-dark-fix';
    style.innerHTML = `
        [data-theme="dark"] .swal2-validation-message {
            background-color: var(--input-bg) !important;
            color: #ea868f !important;
            border: 1px solid rgba(220, 53, 69, 0.3) !important;
        }
    `;
    document.head.appendChild(style);
}

function triggerMaintenanceMode(currentState) {
    const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
    const rootStyles = getComputedStyle(document.documentElement);
    const popupBg = rootStyles.getPropertyValue('--bg-card').trim() || (isDark ? '#1e1e1e' : '#ffffff');
    const popupColor = rootStyles.getPropertyValue('--text-main').trim() || (isDark ? '#e0e0e0' : '#212529');
    const colorScheme = isDark ? 'dark' : 'light';
    const cancelBtnColor = isDark ? '#334155' : '#94a3b8';

    if (currentState === '1') {
        Swal.fire({
            title: '<i class="fas fa-satellite-dish text-success mb-2 d-block fa-2x"></i> System Online',
            html: '<span style="font-size: 0.95rem; color: var(--text-muted);">Are you sure? This will remove the maintenance lock. All students and guests will immediately regain access to the portal.</span>',
            background: popupBg, 
            color: popupColor,   
            showCancelButton: true,
            confirmButtonColor: '#10b981', 
            cancelButtonColor: cancelBtnColor,
            confirmButtonText: '<i class="fas fa-check-circle me-1"></i> Bring Online',
            cancelButtonText: 'Cancel'
        }).then((result) => {
            if (result.isConfirmed) {
                // UI UPGRADE: Success Processing Pop-up
                Swal.fire({
                    title: 'System Unlocked!',
                    html: 'Bringing the portal back online...',
                    icon: 'success',
                    background: popupBg,
                    color: popupColor,
                    showConfirmButton: false,
                    timer: 1500,
                    didOpen: () => { Swal.showLoading(); }
                }).then(() => {
                    submitMaintenanceForm('turn_off', '');
                });
            }
        });
    } else {
        const now = new Date();
        now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
        const minDateTime = now.toISOString().slice(0, 16);

        Swal.fire({
            title: '<i class="fas fa-lock text-danger mb-2 d-block fa-2x"></i> Lockdown System',
            html: `
                <div class="text-start mt-3">
                    <div class="p-3 mb-4 rounded-3 d-flex align-items-start" style="background-color: rgba(239, 68, 68, 0.08); border: 1px solid rgba(239, 68, 68, 0.2);">
                        <i class="fas fa-exclamation-triangle text-danger mt-1 me-3 fs-5"></i>
                        <div style="font-size: 0.85rem; color: var(--text-main); line-height: 1.5;">
                            <strong class="text-danger d-block mb-1" style="letter-spacing: 0.5px;">MAINTENANCE WARNING</strong>
                            Enabling this will immediately lock out all student sessions and display the live countdown timer. The portal will automatically unlock at the time specified below.
                        </div>
                    </div>
                    <label class="form-label fw-bold mb-2" style="color: var(--text-muted); font-size: 0.75rem; text-transform: uppercase; letter-spacing: 1px;">Expected Online Time</label>
                    <div class="input-group shadow-sm border rounded-3 p-1" style="border-color: var(--border-light) !important; background-color: var(--input-bg);">
                        <span class="input-group-text border-0 bg-transparent text-primary"><i class="fas fa-calendar-check"></i></span>
                        <input type="datetime-local" id="swal-maintenance-time" class="form-control border-0 bg-transparent shadow-none fw-bold" 
                            style="color: var(--text-main); color-scheme: ${colorScheme}; cursor: pointer;" 
                            min="${minDateTime}">
                    </div>
                </div>
            `,
            background: popupBg, 
            color: popupColor,   
            showCancelButton: true,
            confirmButtonText: '<i class="fas fa-power-off me-1"></i> Initiate Lockdown',
            confirmButtonColor: '#ef4444', 
            cancelButtonColor: cancelBtnColor,
            preConfirm: () => {
                const timeInput = document.getElementById('swal-maintenance-time').value;
                
                if (!timeInput) { 
                    Swal.showValidationMessage('<i class="fas fa-exclamation-triangle me-1"></i> Please select a valid end date and time.'); 
                    return false;
                }
                
                const selectedTime = new Date(timeInput).getTime();
                const currentTime = new Date().getTime();
                
                if (selectedTime <= currentTime) {
                    Swal.showValidationMessage('<i class="fas fa-history me-1"></i> Expected end time must be set in the future.');
                    return false;
                }
                
                return timeInput;
            }
        }).then((result) => {
            if (result.isConfirmed) {
                // UI UPGRADE: Warning Processing Pop-up
                Swal.fire({
                    title: 'Lockdown Initiated',
                    html: 'Securing the portal and starting countdown...',
                    icon: 'warning',
                    iconColor: '#ef4444',
                    background: popupBg,
                    color: popupColor,
                    showConfirmButton: false,
                    timer: 1500,
                    didOpen: () => { Swal.showLoading(); }
                }).then(() => {
                    submitMaintenanceForm('turn_on', result.value);
                });
            }
        });
    }
}

function submitMaintenanceForm(action, endTime) {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = window.location.href.split('?')[0];

    const actionInput = document.createElement('input');
    actionInput.type = 'hidden'; actionInput.name = 'maintenance_action'; actionInput.value = action;
    form.appendChild(actionInput);

    const timeInput = document.createElement('input');
    timeInput.type = 'hidden'; timeInput.name = 'maintenance_end_time'; timeInput.value = endTime;
    form.appendChild(timeInput);

    document.body.appendChild(form);
    form.submit();
}
</script>