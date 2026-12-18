<?php
ob_start();
session_start();
require_once 'db_connect.php';

// ==============================================================================
// 0. AUTO-MIGRATE FAIL-SAFE FOR ANTI-CHEATING DEVICE LOCKS TABLE
// ==============================================================================
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `session_device_locks` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `session_id` INT(11) NOT NULL,
            `device_uid` VARCHAR(64) NOT NULL,
            `client_uid` VARCHAR(64) DEFAULT NULL,
            `student_id` INT(11) NOT NULL,
            `student_name` VARCHAR(100) NOT NULL,
            `attendance_status` VARCHAR(20) NOT NULL,
            `ip_address` VARCHAR(45) DEFAULT NULL,
            `user_agent` VARCHAR(255) DEFAULT NULL,
            `locked_at` DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `unique_session_device` (`session_id`, `device_uid`),
            KEY `idx_session_client` (`session_id`, `client_uid`),
            KEY `idx_session_ip` (`session_id`, `ip_address`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
    ");
} catch (Throwable $e) {
    // Silent fail-safe
}

// ==============================================================================
// 0.5 PERSISTENT DEVICE IDENTITY COOKIE (HttpOnly, SameSite=Lax)
// ==============================================================================
$is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? 80) == 443);

if (empty($_COOKIE['att_device_uid']) || !preg_match('/^[a-f0-9]{32}$/', $_COOKIE['att_device_uid'])) {
    $device_uid = bin2hex(random_bytes(16));
    setcookie('att_device_uid', $device_uid, [
        'expires'  => time() + (86400 * 365),
        'path'     => '/',
        'secure'   => $is_https,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
} else {
    $device_uid = $_COOKIE['att_device_uid'];
}

// Resolve Client IP & User-Agent safely for audit logging
$client_ip = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
    $ip_parts = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
    $client_ip = trim($ip_parts[0]);
}
$client_ua = substr($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown', 0, 250);

// Initialize session trackers
if (!isset($_SESSION['marked_sessions'])) {
    $_SESSION['marked_sessions'] = [];
}
if (!isset($_SESSION['view_login_attempts'])) {
    $_SESSION['view_login_attempts'] = 0;
}
if (!isset($_SESSION['view_lockout_time'])) {
    $_SESSION['view_lockout_time'] = 0;
}

// Helper: Check if current device/browser is already locked for a specific session
function getSessionDeviceLock($pdo, $session_id, $device_uid, $client_uid = '') {
    // 1. Check PHP Session
    if (isset($_SESSION['marked_sessions'][$session_id]) && is_array($_SESSION['marked_sessions'][$session_id])) {
        return $_SESSION['marked_sessions'][$session_id];
    }

    // 2. Check Database Lock (matches Cookie Device UID OR LocalStorage Client UID)
    try {
        if (!empty($client_uid) && preg_match('/^[a-f0-9\-]{16,64}$/i', $client_uid)) {
            $stmt = $pdo->prepare("
                SELECT student_name, attendance_status, locked_at 
                FROM session_device_locks 
                WHERE session_id = ? AND (device_uid = ? OR client_uid = ?) 
                LIMIT 1
            ");
            $stmt->execute([$session_id, $device_uid, $client_uid]);
        } else {
            $stmt = $pdo->prepare("
                SELECT student_name, attendance_status, locked_at 
                FROM session_device_locks 
                WHERE session_id = ? AND device_uid = ? 
                LIMIT 1
            ");
            $stmt->execute([$session_id, $device_uid]);
        }

        if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $receipt = [
                'name'   => $row['student_name'],
                'status' => $row['attendance_status'],
                'time'   => date('h:i A', strtotime($row['locked_at']))
            ];
            $_SESSION['marked_sessions'][$session_id] = $receipt;
            return $receipt;
        }
    } catch (Throwable $e) {}

    // 3. Check Signed Per-Session Lock Cookie Fallback
    $cookie_key = 'att_sess_lock_' . (int)$session_id;
    if (!empty($_COOKIE[$cookie_key])) {
        $decoded = json_decode(base64_decode($_COOKIE[$cookie_key]), true);
        if (is_array($decoded) && !empty($decoded['name']) && !empty($decoded['sig'])) {
            $expected_sig = hash_hmac('sha256', $session_id . '|' . $decoded['name'] . '|' . ($decoded['status'] ?? ''), 'BSIT_ATT_LOCK_KEY_2026');
            if (hash_equals($expected_sig, $decoded['sig'])) {
                $receipt = [
                    'name'   => $decoded['name'],
                    'status' => $decoded['status'] ?? 'Present',
                    'time'   => $decoded['time'] ?? ''
                ];
                $_SESSION['marked_sessions'][$session_id] = $receipt;
                return $receipt;
            }
        }
    }

    return null;
}

// Retrieve Flash Messages (Post-Redirect-Get prevents duplicate submission on mobile refresh)
$success = '';
$success_is_late = false;
$error = '';
$warning_banner = '';
if (isset($_SESSION['att_flash'])) {
    $success         = $_SESSION['att_flash']['success'] ?? '';
    $success_is_late = $_SESSION['att_flash']['is_late'] ?? false;
    $warning_banner  = $_SESSION['att_flash']['warning'] ?? '';
    $error           = $_SESSION['att_flash']['error'] ?? '';
    unset($_SESSION['att_flash']);
}

$record_error = '';
$require_clarification = false;
$clarification_matches = [];
$clarification_session_id = '';
$searched_name = '';

$tz = new DateTimeZone('Asia/Manila');
$dt = new DateTime('now', $tz);
$current_date = $dt->format('Y-m-d');
$current_time = $dt->format('H:i:s');

// ==============================================================================
// 1. SECURE SESSION TOKEN VALIDATION
// ==============================================================================
$token = trim($_GET['token'] ?? '');
$active_token_session = null;
$token_status = '';
$token_message = '';
$token_desc = '';

if (empty($token)) {
    $token_status = 'missing';
    $token_message = "Waiting for Session Link";
    $token_desc = "To mark your attendance, please open the secure session link provided by your class officers.";
} else {
    $stmt = $pdo->prepare("SELECT * FROM attendance_sessions WHERE session_token = ? AND session_date = ? AND deleted_at IS NULL");
    $stmt->execute([$token, $current_date]);
    $active_token_session = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$active_token_session) {
        $token_status = 'invalid';
        $token_message = "Invalid or Closed Link";
        $token_desc = "This attendance link does not exist, has already been closed, or is from a previous date.";
    } elseif ($active_token_session['end_time'] < $current_time) {
        $token_status = 'expired';
        $token_message = "Session Expired";
        $token_desc = "This attendance session closed at " . date('h:i A', strtotime($active_token_session['end_time'])) . ".";
        $active_token_session = null;
    }
}

// ==============================================================================
// 2. RATE-LIMIT COOLDOWN CHECK (CHECK RECORDS)
// ==============================================================================
$lockout_duration = 300; // 5 minutes
$time_remaining = 0;
if ($_SESSION['view_lockout_time'] > 0) {
    $elapsed = time() - $_SESSION['view_lockout_time'];
    if ($elapsed < $lockout_duration) {
        $time_remaining = $lockout_duration - $elapsed;
    } else {
        $_SESSION['view_login_attempts'] = 0;
        $_SESSION['view_lockout_time'] = 0;
    }
}

if (isset($_GET['error']) && $_GET['error'] === 'invalid_credentials') {
    $record_error = "Invalid Student ID Number or Password. Please try again.";
} elseif (isset($_GET['error']) && $_GET['error'] === 'timeout') {
    $record_error = "Your guest session expired after 5 minutes of inactivity. Please sign in again.";
}

// ==============================================================================
// 3. HANDLE POST ACTIONS
// ==============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // A. STUDENT ATTENDANCE SUBMISSION (WITH STRICT ANTI-PROXY LOCK)
    if (isset($_POST['mark_my_attendance'])) {
        $login_method = $_POST['login_method'] ?? 'id';
        $identifier = trim($_POST['student_identifier'] ?? '');
        $session_id = (int)($_POST['session_id'] ?? 0);
        $client_uid = trim($_POST['client_uid'] ?? '');
        if (!preg_match('/^[a-f0-9\-]{16,64}$/i', $client_uid)) {
            $client_uid = '';
        }

        $stmt = $pdo->prepare("SELECT * FROM attendance_sessions WHERE id = ? AND session_date = ? AND deleted_at IS NULL");
        $stmt->execute([$session_id, $current_date]);
        $session = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($session) {
            if (!empty($session['session_token']) && $session['end_time'] >= $current_time) {

                // HARD SERVER-SIDE ANTI-CHEATING GUARD (Checks Session + DB Device Lock + Cookie)
                $existing_device_lock = getSessionDeviceLock($pdo, $session_id, $device_uid, $client_uid);

                if ($existing_device_lock) {
                    $locked_name = htmlspecialchars($existing_device_lock['name']);
                    $error = "<b>Submission Blocked (1 Per Device):</b> This device has already logged attendance for <b>{$locked_name}</b> in <b>" . htmlspecialchars($session['subject']) . "</b>. Submitting on behalf of another classmate is strictly prohibited.";

                    if (function_exists('logAudit')) {
                        logAudit(
                            $pdo,
                            'SECURITY',
                            'Attendance',
                            "Blocked repeat/proxy submission on locked device for '{$session['subject']}' ({$session['term']}). Original student: '{$existing_device_lock['name']}'. Attempted input: '{$identifier}'.",
                            null,
                            'Anti-Cheat Guard'
                        );
                    }
                } else {
                    $matched_students = [];

                    if ($login_method === 'id' && !ctype_digit($identifier)) {
                        $error = "Student ID Number must contain digits only.";
                    } else {
                        if ($login_method === 'id') {
                            $stmt = $pdo->prepare("SELECT id, student_name, account_status, student_type FROM students WHERE student_id_number = ? AND deleted_at IS NULL");
                            $stmt->execute([$identifier]);
                            if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                                $matched_students[] = $row;
                            }
                        } elseif ($login_method === 'exact_db_id') {
                            $stmt = $pdo->prepare("SELECT id, student_name, account_status, student_type FROM students WHERE id = ? AND deleted_at IS NULL");
                            $stmt->execute([$identifier]);
                            if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                                $matched_students[] = $row;
                            }
                        } else {
                            $all_students = $pdo->query("SELECT id, student_name, account_status, student_type FROM students WHERE deleted_at IS NULL")->fetchAll(PDO::FETCH_ASSOC);
                            $input_clean = strtolower(preg_replace('/[^a-zA-Z0-9\s]/', '', $identifier));
                            $input_parts = array_filter(explode(' ', $input_clean));
                            $searched_name = $identifier;

                            foreach ($all_students as $s) {
                                $db_name_clean = strtolower(preg_replace('/[^a-zA-Z0-9\s]/', '', $s['student_name']));
                                if ($db_name_clean === $input_clean) {
                                    $matched_students = [$s];
                                    break;
                                }
                                if (!empty($input_parts)) {
                                    $all_words_match = true;
                                    foreach ($input_parts as $part) {
                                        if (strpos($db_name_clean, $part) === false) {
                                            $all_words_match = false;
                                            break;
                                        }
                                    }
                                    if ($all_words_match) {
                                        $matched_students[] = $s;
                                    }
                                }
                            }
                        }
                    }

                    if (!$error) {
                        if (count($matched_students) === 1) {
                            $student_id = $matched_students[0]['id'];
                            $matched_name = $matched_students[0]['student_name'];
                            $account_status = $matched_students[0]['account_status'] ?? 'Active';
                            $student_type = $matched_students[0]['student_type'] ?? 'Regular';

                            // Check Irregular subject enrollment
                            $is_not_enrolled_subject = false;
                            if ($student_type === 'Irregular') {
                                $sub_check = $pdo->prepare("SELECT COUNT(*) FROM student_subjects WHERE student_id = ? AND subject_code = ?");
                                $sub_check->execute([$student_id, $session['subject']]);
                                if ($sub_check->fetchColumn() == 0) {
                                    $is_not_enrolled_subject = true;
                                }
                            }

                            // Check active warning level
                            $warn_query = $pdo->prepare("SELECT warning_level, warning_subject FROM student_warnings WHERE student_id = ? AND deleted_at IS NULL ORDER BY warning_level DESC LIMIT 1");
                            $warn_query->execute([$student_id]);
                            $warning_data = $warn_query->fetch(PDO::FETCH_ASSOC);
                            $warning_level = $warning_data ? (int)$warning_data['warning_level'] : 0;
                            $warning_subject = $warning_data ? $warning_data['warning_subject'] : '';

                            if ($account_status === 'Inactive') {
                                $error = "Your account is marked as <b>Inactive</b>. Please contact your class officer or administrator.";
                            } elseif ($warning_level >= 3) {
                                $error = "<b>Attendance Restricted:</b> <b>" . htmlspecialchars($matched_name) . "</b> has an active <u>Final Warning</u> and cannot self-log attendance. Please contact the administrator.";
                            } elseif ($is_not_enrolled_subject) {
                                $error = "<b>Not Enrolled:</b> <b>" . htmlspecialchars($matched_name) . "</b> is an <u>Irregular</u> student and is not enrolled in <b>" . htmlspecialchars($session['subject']) . "</b>.";
                            } else {
                                // Check existing attendance record for this student & session
                                $check = $pdo->prepare("SELECT id, attendance_status, time_marked FROM attendance WHERE student_id = ? AND semester = ? AND subject = ? AND attendance_date = ? AND term = ?");
                                $check->execute([$student_id, $session['semester'], $session['subject'], $current_date, $session['term']]);
                                $existing_log = $check->fetch(PDO::FETCH_ASSOC);

                                if (!$existing_log) {
                                    $exact_time_now = $dt->format('Y-m-d H:i:s');
                                    $formatted_logged_time = $dt->format('h:i A');
                                    $has_late_time = (!empty($session['late_time']) && $session['late_time'] !== '00:00:00');
                                    $is_late = ($has_late_time && $current_time >= $session['late_time']);
                                    $final_status = $is_late ? 'Late' : 'Present';

                                    // 1. Record Attendance
                                    $pdo->prepare("INSERT INTO attendance (student_id, semester, subject, term, attendance_status, attendance_date, time_marked) VALUES (?, ?, ?, ?, ?, ?, ?)")
                                        ->execute([$student_id, $session['semester'], $session['subject'], $session['term'], $final_status, $current_date, $exact_time_now]);

                                    // 2. Soft Incognito/Proxy Detection (Identical IP + Identical User-Agent within 2 mins)
                                    try {
                                        $proxy_check = $pdo->prepare("
                                            SELECT student_name, locked_at 
                                            FROM session_device_locks 
                                            WHERE session_id = ? 
                                              AND ip_address = ? 
                                              AND user_agent = ? 
                                              AND student_id != ?
                                              AND locked_at >= DATE_SUB(?, INTERVAL 2 MINUTE)
                                            ORDER BY locked_at DESC LIMIT 1
                                        ");
                                        $proxy_check->execute([$session_id, $client_ip, $client_ua, $student_id, $exact_time_now]);
                                        if ($sus = $proxy_check->fetch(PDO::FETCH_ASSOC)) {
                                            if (function_exists('logAudit')) {
                                                logAudit(
                                                    $pdo,
                                                    'SECURITY',
                                                    'Attendance',
                                                    "Possible Incognito/Proxy Attendance Flag: '{$matched_name}' logged in for '{$session['subject']}' shortly after '{$sus['student_name']}' using the exact same IP ({$client_ip}) and browser signature.",
                                                    null,
                                                    'Anti-Cheat Monitor'
                                                );
                                            }
                                        }
                                    } catch (Throwable $e) {}

                                    // 3. Engage Persistent Database Device Lock
                                    try {
                                        $pdo->prepare("
                                            INSERT IGNORE INTO session_device_locks 
                                            (session_id, device_uid, client_uid, student_id, student_name, attendance_status, ip_address, user_agent, locked_at)
                                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                                        ")->execute([
                                            $session_id, $device_uid, ($client_uid ?: null), $student_id, $matched_name, $final_status, $client_ip, $client_ua, $exact_time_now
                                        ]);
                                    } catch (Throwable $e) {}

                                    // 4. Engage Session Lock + Signed Per-Session HttpOnly Cookie (Valid 24 hrs)
                                    $receipt_data = [
                                        'name'   => $matched_name,
                                        'status' => $final_status,
                                        'time'   => $formatted_logged_time
                                    ];
                                    $_SESSION['marked_sessions'][$session_id] = $receipt_data;

                                    $cookie_payload = [
                                        'name'   => $matched_name,
                                        'status' => $final_status,
                                        'time'   => $formatted_logged_time,
                                        'sig'    => hash_hmac('sha256', $session_id . '|' . $matched_name . '|' . $final_status, 'BSIT_ATT_LOCK_KEY_2026')
                                    ];
                                    setcookie('att_sess_lock_' . $session_id, base64_encode(json_encode($cookie_payload)), [
                                        'expires'  => time() + 86400,
                                        'path'     => '/',
                                        'secure'   => $is_https,
                                        'httponly' => true,
                                        'samesite' => 'Lax'
                                    ]);

                                    // 5. Build Flash Success & Redirect (PRG Pattern)
                                    if ($is_late) {
                                        $flash_success = "<b>" . htmlspecialchars($matched_name) . "</b> — Recorded as <span class='badge text-white px-2 py-1 ms-1' style='background-color:#fd7e14;'>Late</span> for <b>" . htmlspecialchars($session['subject']) . "</b> (" . htmlspecialchars($session['term']) . ") at <b>$formatted_logged_time</b>.";
                                    } else {
                                        $flash_success = "<b>" . htmlspecialchars($matched_name) . "</b> — Recorded as <span class='badge bg-success px-2 py-1 ms-1'>Present</span> for <b>" . htmlspecialchars($session['subject']) . "</b> (" . htmlspecialchars($session['term']) . ") at <b>$formatted_logged_time</b>.";
                                    }

                                    $flash_warning = '';
                                    if ($warning_level === 1) {
                                        $flash_warning = "Advisory: You currently have an active <b>First Warning</b> (" . htmlspecialchars($warning_subject) . "). Please maintain strict attendance compliance.";
                                    } elseif ($warning_level === 2) {
                                        $flash_warning = "Advisory: You currently have an active <b>Second Warning</b> (" . htmlspecialchars($warning_subject) . "). Further violations will result in a Final Warning.";
                                    }

                                    $_SESSION['att_flash'] = [
                                        'success' => $flash_success,
                                        'is_late' => $is_late,
                                        'warning' => $flash_warning
                                    ];

                                    header("Location: index.php?token=" . urlencode($session['session_token']));
                                    exit();
                                } else {
                                    $prev_status = htmlspecialchars($existing_log['attendance_status']);
                                    $prev_time = !empty($existing_log['time_marked']) ? date('h:i A', strtotime($existing_log['time_marked'])) : '';
                                    $error = "<b>" . htmlspecialchars($matched_name) . "</b> is already logged as <b>$prev_status</b>" . ($prev_time ? " ($prev_time)" : "") . " for <b>" . htmlspecialchars($session['subject']) . "</b>.";
                                }
                            }
                        } elseif (count($matched_students) > 1) {
                            $require_clarification = true;
                            $clarification_matches = $matched_students;
                            $clarification_session_id = $session_id;
                        } else {
                            if ($login_method === 'id') {
                                $error = "Student ID Number not found. Please double-check your digits or try searching by Full Name.";
                            } else {
                                $error = "<b>" . htmlspecialchars($identifier) . "</b> was not found on the class roster. Try typing your Last Name or Student ID Number.";
                            }
                        }
                    }
                }
            } else {
                $error = "This attendance session has already closed.";
            }
        } else {
            $error = "This attendance session no longer exists.";
        }
    }

    // B. STUDENT PORTAL RECORD LOGIN
    if (isset($_POST['login_view'])) {
        if ($time_remaining > 0) {
            $record_error = "Too many failed attempts. Please wait " . ceil($time_remaining / 60) . " minute(s) before trying again.";
        } else {
            $view_id = trim($_POST['view_id'] ?? '');
            $view_pass = trim($_POST['view_pass'] ?? '');

            $stmt = $pdo->prepare("SELECT * FROM students WHERE student_id_number = ? AND deleted_at IS NULL");
            $stmt->execute([$view_id]);
            $student = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($student && ($student['view_password'] === $view_pass || password_verify($view_pass, $student['view_password']))) {
                $_SESSION['view_login_attempts'] = 0;
                $_SESSION['view_lockout_time'] = 0;
                $_SESSION['guest_student_id'] = $student['id'];
                header("Location: guest_view.php");
                exit();
            } else {
                $_SESSION['view_login_attempts']++;
                $remaining_attempts = 5 - $_SESSION['view_login_attempts'];

                if ($_SESSION['view_login_attempts'] >= 5) {
                    $_SESSION['view_lockout_time'] = time();
                    $time_remaining = $lockout_duration;
                    $record_error = "Maximum attempt limit reached (5/5). Access locked for 5 minutes.";
                } else {
                    $record_error = "Invalid Student ID Number or Password. Attempts remaining: {$remaining_attempts}/5";
                }
            }
        }
    }
}

// Check device lock status for the currently loaded active session
$active_session_lock = null;
if ($active_token_session) {
    $active_session_lock = getSessionDeviceLock($pdo, (int)$active_token_session['id'], $device_uid);
}

include 'header.php';
?>

<style>
    /* =========================================================================
       SCOPED MOBILE-FIRST PORTAL STYLES (Overrides header.php mobile conflicts)
       ========================================================================= */
    #studentPortalRoot {
        max-width: 1080px;
        overflow-x: hidden;
    }
    #studentPortalRoot .portal-card {
        border-radius: 16px;
        transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.3s ease;
    }
    @media (hover: none) {
        #studentPortalRoot .dashboard-card:hover {
            transform: none !important;
        }
    }
    #studentPortalRoot .session-box-themed {
        background-color: var(--bg-main);
        border: 1px solid var(--border-light);
        border-radius: 14px;
    }
    #studentPortalRoot .portal-input-group {
        background-color: var(--input-bg);
        border: 1px solid var(--border-light);
        border-radius: 12px;
        overflow: hidden;
        transition: border-color 0.2s ease, box-shadow 0.2s ease;
    }
    #studentPortalRoot .portal-input-group:focus-within {
        border-color: var(--primary-blue);
        box-shadow: 0 0 0 3px rgba(13, 110, 253, 0.15);
    }
    #studentPortalRoot .portal-select-prefix {
        background-color: rgba(13, 110, 253, 0.08) !important;
        color: var(--primary-blue) !important;
        border: none !important;
        border-right: 1px solid var(--border-light) !important;
        border-radius: 0 !important;
        min-height: 46px;
    }
    #studentPortalRoot .portal-text-input {
        background-color: transparent !important;
        color: var(--text-main) !important;
        border: none !important;
        box-shadow: none !important;
        min-height: 46px;
    }
    #studentPortalRoot .badge-late-pill {
        background-color: rgba(253, 126, 20, 0.14);
        color: #fd7e14;
        border: 1px solid rgba(253, 126, 20, 0.35);
    }
    #studentPortalRoot .badge-ontime-pill {
        background-color: rgba(25, 135, 84, 0.14);
        color: #198754;
        border: 1px solid rgba(25, 135, 84, 0.35);
    }
    #studentPortalRoot .verified-receipt-card {
        background-color: rgba(25, 135, 84, 0.08);
        border: 1px solid rgba(25, 135, 84, 0.3);
        border-radius: 12px;
    }
    #studentPortalRoot .verified-receipt-card.late-receipt {
        background-color: rgba(253, 126, 20, 0.09);
        border: 1px solid rgba(253, 126, 20, 0.35);
    }

    /* Neutralize header.php @media (max-width: 768px) overrides */
    @media (max-width: 768px) {
        #studentPortalRoot .dashboard-card .no-wrap-mobile {
            flex-wrap: nowrap !important;
        }
        #studentPortalRoot .dashboard-card .btn-icon-inline {
            width: 46px !important;
            min-width: 46px !important;
            max-width: 46px !important;
            margin-top: 0 !important;
            padding: 0 !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            flex-shrink: 0 !important;
        }
        #studentPortalRoot .dashboard-card .attendance-submit-btn {
            margin-top: 0 !important;
        }
    }

    /* Compact Phone Layout (< 576px) */
    @media (max-width: 575.98px) {
        #studentPortalRoot {
            padding-left: 12px !important;
            padding-right: 12px !important;
        }
        #studentPortalRoot .portal-card {
            padding: 1.15rem !important;
            border-radius: 14px;
            margin-bottom: 0 !important;
        }
        #studentPortalRoot .session-box-themed {
            padding: 1rem !important;
        }
        #studentPortalRoot .portal-select-prefix {
            width: 112px !important;
            max-width: 112px !important;
            flex-shrink: 0 !important;
            font-size: 0.9rem !important;
            padding-left: 10px !important;
            padding-right: 24px !important;
        }
        #studentPortalRoot .portal-text-input,
        #studentPortalRoot .form-select {
            font-size: 16px !important; /* Prevents iOS Safari auto-zoom */
        }
        #studentPortalRoot .attendance-submit-btn {
            width: 100% !important;
            min-height: 48px !important;
            border-radius: 0 !important;
            border-top: 1px solid var(--border-light) !important;
            font-size: 1rem !important;
        }
        #studentPortalRoot .clarify-btn {
            font-size: 0.92rem !important;
            white-space: normal;
            text-align: left;
            line-height: 1.35;
        }
    }

    @keyframes pulseBadge {
        0% { transform: scale(1); opacity: 1; }
        50% { transform: scale(1.04); opacity: 0.85; }
        100% { transform: scale(1); opacity: 1; }
    }
</style>

<div class="container mt-3 mt-md-4 mb-5 px-3 px-sm-4" id="studentPortalRoot">
    <div class="text-center mb-3 mb-md-4">
        <h2 class="text-primary fw-bold mb-1 fs-4 fs-md-2"><i class="fas fa-school me-2"></i> Student Attendance Portal</h2>
        <p class="text-muted small mb-0">Log your live class attendance or review your personal academic attendance records.</p>
    </div>

    <!-- DYNAMIC FEEDBACK ALERTS -->
    <?php if ($success): ?>
        <div class="alert <?= $success_is_late ? 'alert-warning' : 'alert-success' ?> text-start text-sm-center shadow-sm rounded-4 py-3 px-3 px-sm-4 mb-3 border-0" style="<?= $success_is_late ? 'background-color: rgba(253, 126, 20, 0.14); color: var(--text-main); border-left: 4px solid #fd7e14 !important;' : '' ?>">
            <i class="fas <?= $success_is_late ? 'fa-clock text-warning' : 'fa-check-circle text-success' ?> me-2 fs-5 align-middle"></i>
            <span class="align-middle small"><?= $success ?></span>
        </div>
    <?php endif; ?>

    <?php if ($warning_banner): ?>
        <div class="alert alert-warning text-start text-sm-center shadow-sm rounded-4 py-2 px-3 mb-3 small">
            <i class="fas fa-exclamation-triangle me-1"></i> <?= $warning_banner ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-danger text-start text-sm-center shadow-sm rounded-4 py-3 px-3 px-sm-4 mb-3 small">
            <i class="fas fa-times-circle me-2"></i> <?= $error ?>
        </div>
    <?php endif; ?>

    <!-- AMBIGUOUS NAME CLARIFICATION -->
    <?php if ($require_clarification): ?>
        <div class="alert alert-warning text-center shadow-sm border-warning rounded-4 p-3 p-sm-4 mb-4">
            <h5 class="fw-bold text-main mb-1"><i class="fas fa-users me-2 text-warning"></i> Multiple Students Matched</h5>
            <p class="text-muted small mb-3">More than one student matched "<b><?= htmlspecialchars($searched_name) ?></b>". Tap your exact name below to confirm:</p>
            
            <div class="d-grid gap-2 col-12 col-md-8 mx-auto">
                <?php foreach ($clarification_matches as $match): ?>
                    <form action="index.php?token=<?= htmlspecialchars($token) ?>" method="POST" class="m-0 clarify-form">
                        <input type="hidden" name="session_id" value="<?= htmlspecialchars($clarification_session_id) ?>">
                        <input type="hidden" name="login_method" value="exact_db_id">
                        <input type="hidden" name="student_identifier" value="<?= $match['id'] ?>">
                        <input type="hidden" name="client_uid" class="client-uid-field" value="">
                        <button type="submit" name="mark_my_attendance" class="btn btn-outline-primary clarify-btn w-100 fw-bold py-2 px-3 rounded-3 shadow-sm" style="min-height: 46px;">
                            <i class="fas fa-user-check me-2 flex-shrink-0"></i>
                            <span><?= htmlspecialchars($match['student_name']) ?></span>
                        </button>
                    </form>
                <?php endforeach; ?>
            </div>
            <a href="index.php?token=<?= htmlspecialchars($token) ?>" class="btn btn-link text-danger btn-sm mt-3 text-decoration-none fw-bold">Cancel</a>
        </div>
    <?php endif; ?>

    <div class="row justify-content-center g-3 g-md-4 mt-1">
        
        <!-- =============================================================== -->
        <!-- LEFT CARD: LIVE CLASS ATTENDANCE                                -->
        <!-- =============================================================== -->
        <div class="col-12 col-md-6">
            <?php
                $is_currently_late = false;
                $has_late_time = false;
                if ($active_token_session) {
                    $has_late_time = (!empty($active_token_session['late_time']) && $active_token_session['late_time'] !== '00:00:00');
                    $is_currently_late = ($has_late_time && $current_time >= $active_token_session['late_time']);
                }
            ?>
            <div class="card dashboard-card portal-card p-4 h-100 border-top border-4 <?= $is_currently_late ? 'border-warning' : 'border-success' ?> shadow-sm" id="activeClassCard">
                <div class="text-center mb-3 mb-md-4">
                    <div class="rounded-circle d-inline-flex align-items-center justify-content-center mb-2 mb-md-3 <?= $is_currently_late ? 'bg-warning bg-opacity-10 text-warning' : 'bg-success bg-opacity-10 text-success' ?>" style="width: 56px; height: 56px;" id="activeClassIconWrap">
                        <i class="fas <?= $active_session_lock ? 'fa-shield-alt' : 'fa-clock' ?> fa-xl" id="activeClassIcon"></i>
                    </div>
                    <h4 class="fw-bold mb-1 text-main fs-5 fs-md-4">Active Class Session</h4>
                    <p class="text-muted small mb-0">Verify your identity to log attendance</p>
                </div>
                
                <?php if ($active_token_session): ?>
                    <?php 
                        $session = $active_token_session;
                        $formatted_end_time = date('h:i A', strtotime($session['end_time']));
                        $formatted_late_time = $has_late_time ? date('h:i A', strtotime($session['late_time'])) : '';
                        
                        $end_timestamp = strtotime($current_date . ' ' . $session['end_time']);
                        $now_timestamp = strtotime($current_time);
                        $seconds_remaining = max(0, $end_timestamp - $now_timestamp);

                        $seconds_until_late = 0;
                        if ($has_late_time && !$is_currently_late) {
                            $late_timestamp = strtotime($current_date . ' ' . $session['late_time']);
                            $seconds_until_late = max(0, $late_timestamp - $now_timestamp);
                        }
                    ?>
                    <div class="session-box-themed p-3 p-sm-4 shadow-sm">
                        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
                            <div>
                                <h5 class="fw-bold mb-1 <?= $is_currently_late ? 'text-warning' : 'text-success' ?>" id="sessionSubjectHeading">
                                    <?= htmlspecialchars($session['subject']) ?>
                                </h5>
                                <span class="badge bg-secondary fw-semibold"><?= htmlspecialchars($session['term']) ?></span>
                                <span class="badge bg-dark fw-normal ms-1"><?= htmlspecialchars($session['semester']) ?></span>
                            </div>

                            <?php if ($active_session_lock): ?>
                                <span class="badge rounded-pill px-3 py-2 fw-bold bg-success bg-opacity-10 text-success border border-success" id="windowStatusBadge">
                                    <i class="fas fa-lock me-1"></i> Logged &amp; Locked
                                </span>
                            <?php elseif ($has_late_time): ?>
                                <span class="badge rounded-pill px-3 py-2 fw-bold <?= $is_currently_late ? 'badge-late-pill' : 'badge-ontime-pill' ?>" id="windowStatusBadge">
                                    <?php if ($is_currently_late): ?>
                                        <i class="fas fa-exclamation-circle me-1"></i> Late Window
                                    <?php else: ?>
                                        <i class="fas fa-check-circle me-1"></i> On-Time Window
                                    <?php endif; ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <?php if ($has_late_time && !$active_session_lock): ?>
                            <div class="small mt-2 mb-1 fw-semibold" id="lateStatusNotice" style="color: #fd7e14;">
                                <?php if ($is_currently_late): ?>
                                    <i class="fas fa-clock me-1"></i> On-time cutoff passed at <b><?= $formatted_late_time ?></b>. Submissions now record as <b>Late</b>.
                                <?php else: ?>
                                    <i class="fas fa-hourglass-half me-1"></i> On-time until <b><?= $formatted_late_time ?></b>
                                    <span id="lateCountdownBadge" class="badge badge-late-pill ms-1"></span>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <div class="small text-danger fw-semibold mb-3" id="sessionTimerDisplay">
                            <i class="fas fa-hourglass-end me-1"></i> Session closes at <b><?= $formatted_end_time ?></b>
                            <span id="liveCountdown" class="badge bg-danger ms-1" style="display: none; animation: pulseBadge 1.5s infinite;"></span>
                        </div>
                        
                        <div id="attendanceActionContainer">
                            <?php if ($active_session_lock): 
                                $is_lock_late = ($active_session_lock['status'] === 'Late');
                            ?>
                                <!-- STRICT LOCKED RECEIPT (NO RE-SUBMISSION ALLOWED) -->
                                <div class="verified-receipt-card <?= $is_lock_late ? 'late-receipt' : '' ?> p-3 text-center">
                                    <div class="fw-bold text-main mb-1">
                                        <i class="fas <?= $is_lock_late ? 'fa-clock text-warning' : 'fa-user-check text-success' ?> me-1"></i>
                                        <?= htmlspecialchars($active_session_lock['name']) ?>
                                    </div>
                                    <div class="small text-muted mb-2">
                                        Recorded as
                                        <?php if ($is_lock_late): ?>
                                            <span class="badge text-white px-2 py-1" style="background-color:#fd7e14;">Late</span>
                                        <?php else: ?>
                                            <span class="badge bg-success px-2 py-1">Present</span>
                                        <?php endif; ?>
                                        <?php if (!empty($active_session_lock['time'])): ?>
                                            at <b><?= htmlspecialchars($active_session_lock['time']) ?></b>
                                        <?php endif; ?>
                                    </div>
                                    <div class="pt-2 mt-2 border-top small text-muted" style="border-color: var(--border-light) !important; font-size: 0.76rem; line-height: 1.4;">
                                        <i class="fas fa-shield-alt text-primary me-1"></i>
                                        <strong>Device Locked for This Session:</strong> Only one attendance entry per device is permitted to prevent proxy attendance. Wait for the next class session or contact your officer if you need manual assistance.
                                    </div>
                                </div>
                            <?php else: ?>
                                <form action="index.php?token=<?= htmlspecialchars($token) ?>" method="POST" id="attendanceSubmitForm">
                                    <input type="hidden" name="session_id" value="<?= $session['id'] ?>">
                                    <input type="hidden" name="client_uid" class="client-uid-field" value="">
                                    <div class="d-flex flex-column flex-sm-row portal-input-group shadow-sm w-100">
                                        <div class="d-flex no-wrap-mobile flex-grow-1 w-100">
                                            <select name="login_method" id="loginMethodSelect" class="form-select portal-select-prefix fw-bold" style="max-width: 125px;" onchange="switchLoginIdentifier(this)">
                                                <option value="id">ID Number</option>
                                                <option value="name">Full Name</option>
                                            </select>
                                            <input type="text" name="student_identifier" id="studentIdentifierInput" class="form-control portal-text-input px-3" placeholder="Ex. 240115059" maxlength="10" inputmode="numeric" enterkeyhint="go" oninput="this.value=this.value.replace(/[^0-9]/g, '')" required>
                                        </div>
                                        <button type="submit" name="mark_my_attendance" class="btn <?= $is_currently_late ? 'btn-warning text-dark' : 'btn-success' ?> fw-bold px-3 attendance-submit-btn flex-shrink-0" id="submitAttendanceBtn">
                                            <?php if ($is_currently_late): ?>
                                                <i class="fas fa-clock me-1"></i> Log Late
                                            <?php else: ?>
                                                <i class="fas fa-check me-1"></i> Present
                                            <?php endif; ?>
                                        </button>
                                    </div>
                                    <small class="text-muted d-block mt-2" id="identifierHelperText" style="font-size: 0.74rem;">
                                        <i class="fas fa-shield-alt text-primary me-1"></i> Strict 1 submission per device per session. Enter your own ID or Full Name.
                                    </small>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="session-box-themed d-flex flex-column justify-content-center align-items-center text-center p-4" style="min-height: 185px;">
                        <?php if ($token_status === 'missing'): ?>
                            <div class="rounded-circle bg-secondary bg-opacity-10 text-secondary d-flex align-items-center justify-content-center mb-3" style="width: 52px; height: 52px;">
                                <i class="fas fa-qrcode fa-xl"></i>
                            </div>
                            <h5 class="fw-bold text-main mb-1"><?= $token_message ?></h5>
                            <p class="text-muted small mb-0 px-2"><?= $token_desc ?></p>
                        <?php else: ?>
                            <div class="rounded-circle bg-danger bg-opacity-10 text-danger d-flex align-items-center justify-content-center mb-3" style="width: 52px; height: 52px;">
                                <i class="fas fa-ban fa-xl"></i>
                            </div>
                            <h5 class="text-danger fw-bold mb-1"><?= $token_message ?></h5>
                            <p class="text-muted small mb-0 px-2"><?= $token_desc ?></p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- =============================================================== -->
        <!-- RIGHT CARD: SECURE RECORD LOOKUP                                -->
        <!-- =============================================================== -->
        <div class="col-12 col-md-6">
            <div class="card dashboard-card portal-card p-4 h-100 border-top border-4 border-primary shadow-sm">
                <div class="text-center mb-3 mb-md-4">
                    <div class="rounded-circle bg-primary bg-opacity-10 text-primary d-inline-flex align-items-center justify-content-center mb-2 mb-md-3" style="width: 56px; height: 56px;">
                        <i class="fas fa-user-lock fa-xl"></i>
                    </div>
                    <h4 class="fw-bold mb-1 text-main fs-5 fs-md-4">Check Personal Records</h4>
                    <p class="text-muted small mb-0">Sign in to view your attendance history &amp; warnings</p>
                </div>

                <?php if ($record_error): ?>
                    <div class="alert alert-danger text-center p-2 small rounded-3 mb-3">
                        <i class="fas fa-exclamation-triangle me-1"></i> <?= $record_error ?>
                    </div>
                <?php endif; ?>

                <form action="index.php<?= !empty($token) ? '?token='.htmlspecialchars($token) : '' ?>" method="POST" id="recordLookupForm">
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Student ID Number</label>
                        <div class="d-flex align-items-center no-wrap-mobile portal-input-group w-100">
                            <span class="px-3 text-muted flex-shrink-0"><i class="fas fa-id-badge"></i></span>
                            <input type="text" name="view_id" id="viewIdInput" class="form-control portal-text-input py-2 pe-3" placeholder="Enter your Student ID" inputmode="numeric" enterkeyhint="next" maxlength="10" oninput="this.value=this.value.replace(/[^0-9]/g, '').slice(0, 10)" <?= ($time_remaining > 0) ? 'disabled' : 'required' ?>>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Password</label>
                        <div class="d-flex align-items-center no-wrap-mobile portal-input-group w-100">
                            <span class="px-3 text-muted flex-shrink-0"><i class="fas fa-key"></i></span>
                            <input type="password" name="view_pass" id="viewPassInput" class="form-control portal-text-input py-2" placeholder="Enter your password" enterkeyhint="go" <?= ($time_remaining > 0) ? 'disabled' : 'required' ?>>
                            <button type="button" class="btn border-0 bg-transparent text-muted shadow-none btn-icon-inline" id="toggleViewPass" tabindex="-1" aria-label="Show or hide password">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>

                    <button type="submit" name="login_view" id="loginViewBtn" class="btn btn-primary w-100 fw-bold py-2 rounded-pill shadow-sm mb-3" style="min-height: 46px;" <?= ($time_remaining > 0) ? 'disabled' : '' ?>>
                        <i class="fas fa-search me-1"></i> 
                        <span id="loginViewBtnText"><?= ($time_remaining > 0) ? 'Locked Out (Wait 5 Mins)' : 'View My Records' ?></span>
                    </button>
                </form>

                <div class="alert alert-secondary text-start text-sm-center small mb-0 p-2 px-3 rounded-3" role="alert">
                    <i class="fas fa-shield-alt me-1"></i> <strong>Privacy Notice:</strong> Keep your Student ID and password confidential. Do not share your credentials with others.
                </div>
            </div>
        </div>
    </div>
</div>

<!-- TERMS AND CONDITIONS MODAL -->
<div class="modal fade" id="termsModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" aria-labelledby="termsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable mx-3 mx-sm-auto">
        <div class="modal-content shadow-lg border-0 rounded-4 bg-card text-main">
            <div class="modal-header bg-primary text-white border-0 rounded-top-4">
                <h5 class="modal-title fw-bold fs-6 fs-sm-5" id="termsModalLabel"><i class="fas fa-shield-alt me-2"></i> Terms &amp; Privacy Policy</h5>
            </div>
            <div class="modal-body px-3 px-sm-4 py-3">
                <p class="text-muted small mb-3">Welcome to the Student Attendance Management System of BSIT 32006 IS. Please review and accept our data privacy and academic integrity guidelines:</p>
                <div class="p-3 rounded-3 border small mb-3" style="max-height: 160px; overflow-y: auto; background-color: var(--bg-main); border-color: var(--border-light) !important; color: var(--text-main);">
                    <ul class="mb-0 ps-3">
                        <li class="mb-1">All attendance logs and student records are stored securely for academic monitoring.</li>
                        <li class="mb-1">Do not share your Student ID or password with unauthorized individuals.</li>
                        <li class="mb-1">Logging attendance on behalf of an absent classmate is strictly prohibited and subject to disciplinary warnings.</li>
                        <li>Only one attendance submission per device is permitted per class session.</li>
                    </ul>
                </div>
                <div class="form-check d-flex align-items-start gap-2">
                    <input class="form-check-input mt-1 flex-shrink-0" type="checkbox" id="agreeCheck" style="width: 20px; height: 20px; cursor: pointer;">
                    <label class="form-check-label fw-bold small text-main" for="agreeCheck" style="cursor: pointer;">
                        I have read and agree to the Terms and Conditions and Privacy Policy.
                    </label>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0 pb-3 px-3 px-sm-4">
                <button type="button" class="btn btn-primary w-100 fw-bold rounded-pill py-2" style="min-height: 46px;" id="agreeBtn" disabled>
                    <i class="fas fa-check-circle me-1"></i> I Agree &amp; Continue
                </button>
            </div>
        </div>
    </div>
</div>

<script>
    function switchLoginIdentifier(selectEl) {
        const inputEl = document.getElementById('studentIdentifierInput');
        const helperEl = document.getElementById('identifierHelperText');
        inputEl.value = '';

        if (selectEl.value === 'id') {
            inputEl.placeholder = 'Ex. 240115059';
            inputEl.maxLength = 10;
            inputEl.setAttribute('inputmode', 'numeric');
            inputEl.setAttribute('oninput', "this.value=this.value.replace(/[^0-9]/g, '')");
            if (helperEl) helperEl.innerHTML = '<i class="fas fa-shield-alt text-primary me-1"></i> Strict 1 submission per device. Enter your Student ID Number (digits only).';
        } else {
            inputEl.placeholder = 'Ex. Dordines, John Raymart';
            inputEl.maxLength = 255;
            inputEl.removeAttribute('inputmode');
            inputEl.removeAttribute('oninput');
            if (helperEl) helperEl.innerHTML = '<i class="fas fa-shield-alt text-primary me-1"></i> Strict 1 submission per device. Enter your Last Name or Full Name.';
        }
        inputEl.focus();
    }

    // Generate or retrieve persistent localStorage Client UID (survives cookie clearing)
    function getOrCreateClientUid() {
        let uid = localStorage.getItem('att_client_uid');
        if (!uid || !/^[a-f0-9\-]{16,64}$/i.test(uid)) {
            if (window.crypto && typeof window.crypto.randomUUID === 'function') {
                uid = window.crypto.randomUUID();
            } else {
                uid = 'xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx'.replace(/x/g, () => Math.floor(Math.random() * 16).toString(16));
            }
            localStorage.setItem('att_client_uid', uid);
        }
        return uid;
    }

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text || '';
        return div.innerHTML;
    }

    document.addEventListener('DOMContentLoaded', function() {

        // 0. ATTACH PERSISTENT CLIENT UID TO ALL ATTENDANCE FORMS
        const clientUid = getOrCreateClientUid();
        document.querySelectorAll('.client-uid-field').forEach(el => {
            el.value = clientUid;
        });

        // 1. TERMS MODAL LOGIC
        const termsModalEl = document.getElementById('termsModal');
        const agreeCheck = document.getElementById('agreeCheck');
        const agreeBtn = document.getElementById('agreeBtn');

        if (!localStorage.getItem('system_terms_agreed') && termsModalEl) {
            const termsModal = new bootstrap.Modal(termsModalEl);
            termsModal.show();

            agreeCheck.addEventListener('change', function() {
                agreeBtn.disabled = !this.checked;
            });

            agreeBtn.addEventListener('click', function() {
                localStorage.setItem('system_terms_agreed', 'true');
                termsModal.hide();
            });
        }

        // 2. PASSWORD VISIBILITY TOGGLE
        const togglePassBtn = document.getElementById('toggleViewPass');
        const viewPassInput = document.getElementById('viewPassInput');
        if (togglePassBtn && viewPassInput) {
            togglePassBtn.addEventListener('click', function() {
                const isHidden = viewPassInput.type === 'password';
                viewPassInput.type = isHidden ? 'text' : 'password';
                this.innerHTML = isHidden ? '<i class="fas fa-eye-slash"></i>' : '<i class="fas fa-eye"></i>';
            });
        }

        // 3. DOUBLE-SUBMIT PREVENTION WITH LOADING SPINNER
        const attendanceForm = document.getElementById('attendanceSubmitForm');
        const submitBtn = document.getElementById('submitAttendanceBtn');
        if (attendanceForm && submitBtn) {
            attendanceForm.addEventListener('submit', function() {
                setTimeout(() => {
                    submitBtn.disabled = true;
                    submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Logging...';
                }, 10);
            });
        }

        // 4. LIVE LOCKOUT COUNTDOWN (CHECK RECORDS)
        let lockoutSeconds = <?= (int)$time_remaining ?>;
        if (lockoutSeconds > 0) {
            const lockoutEndAt = Date.now() + (lockoutSeconds * 1000);
            const loginBtn = document.getElementById('loginViewBtn');
            const loginBtnText = document.getElementById('loginViewBtnText');
            const viewIdInput = document.getElementById('viewIdInput');

            const lockoutTimer = setInterval(() => {
                const rem = Math.max(0, Math.ceil((lockoutEndAt - Date.now()) / 1000));
                if (rem <= 0) {
                    clearInterval(lockoutTimer);
                    if (loginBtn) loginBtn.disabled = false;
                    if (viewIdInput) viewIdInput.disabled = false;
                    if (viewPassInput) viewPassInput.disabled = false;
                    if (loginBtnText) loginBtnText.textContent = 'View My Records';
                } else if (loginBtnText) {
                    const mins = Math.floor(rem / 60).toString().padStart(2, '0');
                    const secs = (rem % 60).toString().padStart(2, '0');
                    loginBtnText.textContent = `Locked Out (${mins}:${secs})`;
                }
            }, 1000);
        }

        // 5. ACTIVE SESSION CLIENT-SIDE LOCK SYNC + DRIFT-FREE TIMER
        <?php if (isset($active_token_session) && $active_token_session): ?>
            const activeSessionId = <?= (int)$active_token_session['id'] ?>;
            const lsLockKey = 'att_locked_session_' + activeSessionId;
            const serverLockReceipt = <?= $active_session_lock ? json_encode($active_session_lock) : 'null' ?>;

            const actionContainer = document.getElementById('attendanceActionContainer');
            const windowStatusBadge = document.getElementById('windowStatusBadge');
            const lateNotice = document.getElementById('lateStatusNotice');
            const activeClassIcon = document.getElementById('activeClassIcon');

            function renderClientLockedUI(receipt) {
                const isLate = receipt.status === 'Late';
                if (lateNotice) lateNotice.style.display = 'none';
                if (activeClassIcon) {
                    activeClassIcon.className = 'fas fa-shield-alt fa-xl';
                }
                if (windowStatusBadge) {
                    windowStatusBadge.className = 'badge rounded-pill px-3 py-2 fw-bold bg-success bg-opacity-10 text-success border border-success';
                    windowStatusBadge.innerHTML = '<i class="fas fa-lock me-1"></i> Logged &amp; Locked';
                }
                if (actionContainer) {
                    actionContainer.innerHTML = `
                        <div class="verified-receipt-card ${isLate ? 'late-receipt' : ''} p-3 text-center">
                            <div class="fw-bold text-main mb-1">
                                <i class="fas ${isLate ? 'fa-clock text-warning' : 'fa-user-check text-success'} me-1"></i>
                                ${escapeHtml(receipt.name)}
                            </div>
                            <div class="small text-muted mb-2">
                                Recorded as
                                ${isLate
                                    ? '<span class="badge text-white px-2 py-1" style="background-color:#fd7e14;">Late</span>'
                                    : '<span class="badge bg-success px-2 py-1">Present</span>'}
                                ${receipt.time ? `at <b>${escapeHtml(receipt.time)}</b>` : ''}
                            </div>
                            <div class="pt-2 mt-2 border-top small text-muted" style="border-color: var(--border-light) !important; font-size: 0.76rem; line-height: 1.4;">
                                <i class="fas fa-shield-alt text-primary me-1"></i>
                                <strong>Device Locked for This Session:</strong> Only one attendance entry per device is permitted to prevent proxy attendance. Wait for the next class session or contact your officer if you need manual assistance.
                            </div>
                        </div>
                    `;
                }
            }

            // Persist server-confirmed lock into localStorage (locks other tabs too)
            if (serverLockReceipt) {
                localStorage.setItem(lsLockKey, JSON.stringify(serverLockReceipt));
            } else {
                // If cookies were cleared but localStorage still holds a lock for this session, enforce lock immediately
                const savedLsLock = localStorage.getItem(lsLockKey);
                if (savedLsLock) {
                    try {
                        renderClientLockedUI(JSON.parse(savedLsLock));
                    } catch (e) {}
                }
            }

            // Real-Time Cross-Tab Lock Sync: if Tab 1 submits, Tab 2 locks instantly
            window.addEventListener('storage', function(e) {
                if (e.key === lsLockKey && e.newValue) {
                    try {
                        renderClientLockedUI(JSON.parse(e.newValue));
                    } catch (err) {}
                }
            });

            // Drift-Free Countdown & Late Window Engine
            const endAtMs = Date.now() + (<?= (int)$seconds_remaining ?> * 1000);
            const lateAtMs = <?= ($seconds_until_late > 0) ? 'Date.now() + (' . (int)$seconds_until_late . ' * 1000)' : 'null' ?>;
            const lateFormattedTime = "<?= $formatted_late_time ?>";
            let transitionedToLate = <?= $is_currently_late ? 'true' : 'false' ?>;

            const timerDisplay = document.getElementById('liveCountdown');
            const sessionTimerDisplay = document.getElementById('sessionTimerDisplay');
            const lateCountdownBadge = document.getElementById('lateCountdownBadge');
            const activeClassCard = document.getElementById('activeClassCard');
            const activeClassIconWrap = document.getElementById('activeClassIconWrap');
            const sessionSubjectHeading = document.getElementById('sessionSubjectHeading');

            function formatMMSS(totalSeconds) {
                const mins = Math.floor(totalSeconds / 60);
                const secs = totalSeconds % 60;
                return `${mins.toString().padStart(2, '0')}:${secs.toString().padStart(2, '0')}`;
            }

            function syncSessionTimers() {
                const nowMs = Date.now();
                const timeLeft = Math.max(0, Math.ceil((endAtMs - nowMs) / 1000));
                const isAlreadyLocked = !!localStorage.getItem(lsLockKey) || !!serverLockReceipt;

                if (timeLeft <= 0) {
                    if (sessionTimerDisplay) {
                        sessionTimerDisplay.classList.remove('text-danger');
                        sessionTimerDisplay.classList.add('text-muted');
                        sessionTimerDisplay.innerHTML = '<i class="fas fa-times-circle me-1 text-danger"></i> <span class="text-danger fw-bold">Session Closed</span>';
                    }
                    if (lateNotice) lateNotice.style.display = 'none';
                    if (!isAlreadyLocked) {
                        if (windowStatusBadge) {
                            windowStatusBadge.className = 'badge rounded-pill px-3 py-2 fw-bold bg-danger bg-opacity-10 text-danger border border-danger';
                            windowStatusBadge.innerHTML = '<i class="fas fa-lock me-1"></i> Closed';
                        }
                        if (actionContainer) {
                            actionContainer.innerHTML = `
                                <div class="alert alert-danger m-0 py-3 text-center fw-bold rounded-3">
                                    <i class="fas fa-ban me-1"></i> This attendance session has officially closed.
                                </div>
                            `;
                        }
                    }
                    return false;
                }

                if (!isAlreadyLocked && lateAtMs !== null && !transitionedToLate) {
                    const lateLeft = Math.max(0, Math.ceil((lateAtMs - nowMs) / 1000));
                    if (lateLeft <= 0) {
                        transitionedToLate = true;
                        if (lateNotice) {
                            lateNotice.innerHTML = `<i class="fas fa-clock me-1"></i> On-time cutoff passed at <b>${lateFormattedTime}</b>. Submissions now record as <b>Late</b>.`;
                        }
                        if (windowStatusBadge) {
                            windowStatusBadge.className = 'badge rounded-pill px-3 py-2 fw-bold badge-late-pill';
                            windowStatusBadge.innerHTML = '<i class="fas fa-exclamation-circle me-1"></i> Late Window';
                        }
                        if (activeClassCard) {
                            activeClassCard.classList.remove('border-success');
                            activeClassCard.classList.add('border-warning');
                        }
                        if (activeClassIconWrap) {
                            activeClassIconWrap.className = 'rounded-circle d-inline-flex align-items-center justify-content-center mb-2 mb-md-3 bg-warning bg-opacity-10 text-warning';
                        }
                        if (sessionSubjectHeading) {
                            sessionSubjectHeading.classList.remove('text-success');
                            sessionSubjectHeading.classList.add('text-warning');
                        }
                        if (submitBtn && !submitBtn.disabled) {
                            submitBtn.classList.remove('btn-success');
                            submitBtn.classList.add('btn-warning', 'text-dark');
                            submitBtn.innerHTML = '<i class="fas fa-clock me-1"></i> Log Late';
                        }
                    } else if (lateCountdownBadge && lateLeft <= 3600) {
                        lateCountdownBadge.innerHTML = `${formatMMSS(lateLeft)} left`;
                    }
                }

                if (timeLeft <= 3600 && timerDisplay) {
                    timerDisplay.style.display = 'inline-block';
                    timerDisplay.innerHTML = `<i class="fas fa-stopwatch me-1"></i>${formatMMSS(timeLeft)}`;
                }

                return true;
            }

            if (syncSessionTimers()) {
                const sessionInterval = setInterval(() => {
                    if (!syncSessionTimers()) {
                        clearInterval(sessionInterval);
                    }
                }, 1000);
            }
        <?php endif; ?>
    });
</script>

<?php ob_end_flush(); include 'footer.php'; ?>