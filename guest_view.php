<?php
ob_start();
session_start();
require_once 'db_connect.php';

// --- AUTO-LOGOUT INACTIVITY CHECK (5 Minutes) ---
$timeout_duration = 300; 

// Handle Manual Logout
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    unset($_SESSION['guest_student_id']);
    unset($_SESSION['guest_last_activity']);
    header("Location: index.php");
    exit();
}

// Handle Auto-Logout
if (isset($_SESSION['guest_last_activity'])) {
    $elapsed_time = time() - $_SESSION['guest_last_activity'];
    if ($elapsed_time > $timeout_duration) {
        unset($_SESSION['guest_student_id']);
        unset($_SESSION['guest_last_activity']);
        header("Location: index.php?error=timeout");
        exit();
    }
}

// Update last activity time because they are active right now
$_SESSION['guest_last_activity'] = time();

// If the student hasn't successfully logged in, redirect back to index
if (!isset($_SESSION['guest_student_id'])) {
    header("Location: index.php?error=invalid_credentials");
    exit();
}

$student_id = $_SESSION['guest_student_id'];
$student_data = [];
$stats = ['present' => 0, 'late' => 0, 'absent' => 0, 'excuse' => 0, 'percentage' => 0];
$student_info = null;
$available_subjects = [];
$error = '';
$toast_success = '';
$toast_error = '';
$selected_subject = isset($_GET['subject']) ? trim($_GET['subject']) : '';

// ==============================================================================
// HANDLE SELF-SERVICE PASSWORD CHANGE
// ==============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $current_pass = $_POST['current_password'];
    $new_pass = $_POST['new_password'];
    $confirm_pass = $_POST['confirm_password'];
    
    if ($new_pass !== $confirm_pass) {
        $toast_error = "Your new passwords do not match.";
    } elseif (strlen($new_pass) < 6) {
        $toast_error = "Your new password must be at least 6 characters long.";
    } else {
        $stmt = $pdo->prepare("SELECT view_password FROM students WHERE id = ?");
        $stmt->execute([$student_id]);
        $current_db_pass = $stmt->fetchColumn();
        
        if ($current_db_pass === $current_pass || password_verify($current_pass, $current_db_pass)) {
            $hashed_new = password_hash($new_pass, PASSWORD_DEFAULT);
            $update = $pdo->prepare("UPDATE students SET view_password = ? WHERE id = ?");
            if ($update->execute([$hashed_new, $student_id])) {
                $toast_success = "Your password has been successfully updated! Please use this new password next time you log in.";
            } else {
                $toast_error = "Failed to update password due to a system error. Please try again.";
            }
        } else {
            $toast_error = "The current password you entered is incorrect.";
        }
    }
}

// ==============================================================================
// FETCH STUDENT INFO & WARNINGS
// ==============================================================================
$stmt = $pdo->prepare("SELECT * FROM students WHERE id = ? AND deleted_at IS NULL");
$stmt->execute([$student_id]);
$student_info = $stmt->fetch(PDO::FETCH_ASSOC);

$active_warnings = [];
$warning_level = 0;
$latest_warning = null;

if ($student_info) {
    // FETCH ALL ACTIVE WARNINGS
    $w_stmt = $pdo->prepare("
        SELECT * FROM student_warnings 
        WHERE student_id = ? AND deleted_at IS NULL 
        ORDER BY warning_level DESC, warning_date DESC
    ");
    $w_stmt->execute([$student_id]);
    $active_warnings = $w_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (count($active_warnings) > 0) {
        $warning_level = (int)$active_warnings[0]['warning_level'];
        $latest_warning = $active_warnings[0];
    }
    
    // Only process attendance data if they are NOT locked out (Level < 3)
    if ($warning_level < 3) {
        $visible_terms = $pdo->query("SELECT term_name FROM term_settings WHERE is_visible = 1")->fetchAll(PDO::FETCH_COLUMN);
        
        if (count($visible_terms) > 0) {
            $inQuery = implode(',', array_fill(0, count($visible_terms), '?'));
            
            $query = "SELECT attendance_date, time_marked, term, subject, attendance_status, excuse_reason, excuse_attachment FROM attendance WHERE student_id = ? AND term IN ($inQuery)";
            $params = array_merge([$student_info['id']], $visible_terms);
            
            if (!empty($selected_subject)) {
                $query .= " AND subject = ?";
                $params[] = $selected_subject;
            }
            $query .= " ORDER BY attendance_date DESC, time_marked DESC";
            
            $stmt = $pdo->prepare($query);
            $stmt->execute($params);
            $student_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            foreach ($student_data as $row) {
                if ($row['attendance_status'] === 'Present') $stats['present']++;
                elseif ($row['attendance_status'] === 'Late') $stats['late']++;
                elseif ($row['attendance_status'] === 'Absent') $stats['absent']++;
                elseif ($row['attendance_status'] === 'Excuse') $stats['excuse']++;
            }
            $attended = $stats['present'] + $stats['late'];
            $computable = $attended + $stats['absent'];
            $stats['percentage'] = $computable > 0 ? round(($attended / $computable) * 100, 1) : 0;
        }

        // FETCH SUBJECTS FOR FILTER
        $sub_stmt = $pdo->prepare("
            SELECT DISTINCT a.subject 
            FROM attendance a
            JOIN subjects s ON a.subject = s.subject_code
            JOIN semesters sem ON s.semester_id = sem.id
            WHERE a.student_id = ? AND sem.is_active = 1 AND s.deleted_at IS NULL
            ORDER BY a.subject ASC
        ");
        $sub_stmt->execute([$student_info['id']]);
        $available_subjects = $sub_stmt->fetchAll(PDO::FETCH_COLUMN);
    }
} else {
    $error = "Student record not found or account disabled.";
}
include 'header.php';
?>

<style>
    /* =========================================================================
       SCOPED MOBILE-FIRST GUEST VIEW STYLES (Overrides header.php conflicts)
       ========================================================================= */
    #guestViewRoot {
        max-width: 960px;
        overflow-x: hidden;
    }

    @keyframes warning-pulse {
        0% { transform: scale(1); opacity: 1; }
        50% { transform: scale(1.1); opacity: 0.8; }
        100% { transform: scale(1); opacity: 1; }
    }
    .icon-pulse { animation: warning-pulse 1.5s infinite; cursor: pointer; }

    /* Prevent hover jumping on touchscreens */
    @media (hover: none) {
        #guestViewRoot .dashboard-card:hover,
        #guestViewRoot .stat-box:hover {
            transform: none !important;
        }
    }

    /* Stats Card Polish */
    #guestViewRoot .stat-box {
        background-color: var(--bg-main);
        border-radius: 12px;
        padding: 1rem 0.75rem;
        transition: transform 0.2s;
        height: 100%;
    }
    #guestViewRoot .stat-box:hover { transform: translateY(-2px); }

    /* Bulletproof Sticky Table Wrapper */
    #guestViewRoot .table-wrapper {
        max-height: 440px;
        overflow-y: auto;
        overflow-x: auto;
        border: 1px solid var(--border-light);
        border-radius: 12px;
        background-color: var(--bg-card);
        -webkit-overflow-scrolling: touch;
    }
    #guestViewRoot .table-wrapper table {
        border-collapse: separate;
        border-spacing: 0;
        margin-bottom: 0;
        min-width: 100%;
    }
    #guestViewRoot .table-wrapper th,
    #guestViewRoot .table-wrapper td {
        white-space: nowrap;
    }
    #guestViewRoot .table-wrapper thead th {
        position: sticky;
        top: 0;
        background-color: var(--bg-card) !important;
        color: var(--text-muted);
        z-index: 5;
        border-bottom: 2px solid var(--border-light);
        padding: 0.9rem 1rem;
        font-size: 0.8rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    #guestViewRoot .table-wrapper td {
        border-bottom: 1px solid var(--border-light);
        padding: 0.85rem 1rem;
        vertical-align: middle;
    }
    #guestViewRoot .table-wrapper::-webkit-scrollbar { width: 6px; height: 6px; }
    #guestViewRoot .table-wrapper::-webkit-scrollbar-track { background: transparent; }
    #guestViewRoot .table-wrapper::-webkit-scrollbar-thumb { background-color: rgba(150, 150, 150, 0.3); border-radius: 10px; }

    /* Responsive Status Badges */
    #guestViewRoot .status-badge,
    #guestViewRoot .view-excuse-btn {
        display: inline-flex !important;
        align-items: center;
        justify-content: center;
        gap: 6px;
        font-size: 0.8rem;
        font-weight: 600;
        padding: 6px 14px;
        border-radius: 50rem;
        white-space: nowrap;
        border: none;
    }
    #guestViewRoot .badge-late-soft {
        background-color: rgba(253, 126, 20, 0.14);
        color: #fd7e14;
        border: 1px solid rgba(253, 126, 20, 0.35);
    }

    /* CRITICAL QA FIX: Neutralize header.php @media (max-width: 768px) overrides */
    @media (max-width: 768px) {
        #guestViewRoot .dashboard-card .view-excuse-btn {
            width: auto !important;
            margin-top: 0 !important;
            padding: 6px 14px !important;
        }
        #guestViewRoot .top-action-btn {
            min-height: 44px;
        }
        #guestViewRoot .form-select,
        #changePasswordModal .form-control {
            font-size: 16px !important; /* Prevents iOS Safari auto-zoom */
            min-height: 44px;
        }
    }

    @media (max-width: 575.98px) {
        #guestViewRoot {
            padding-left: 12px !important;
            padding-right: 12px !important;
        }
        #guestViewRoot .table-wrapper thead th,
        #guestViewRoot .table-wrapper td {
            padding: 0.75rem 0.65rem;
            font-size: 0.85rem;
        }
        #guestViewRoot .status-badge,
        #guestViewRoot .view-excuse-btn {
            font-size: 0.75rem;
            padding: 5px 10px !important;
        }
    }
</style>

<div class="container mt-3 mt-md-4 mb-5 px-3 px-sm-4" id="guestViewRoot">
    
    <!-- RESPONSIVE TOP NAVIGATION -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-stretch align-items-md-center mb-3 mb-md-4 gap-2 gap-md-3">
        <?php if ($student_info && $warning_level < 3): ?>
        <form method="GET" action="guest_view.php" class="w-100 flex-md-grow-1 d-flex align-items-center gap-2" style="max-width: 420px;">
            <label for="subjectFilter" class="fw-bold small mb-0 text-muted d-none d-sm-block text-nowrap"><i class="fas fa-filter"></i> Filter:</label>
            <select name="subject" id="subjectFilter" class="form-select shadow-sm flex-grow-1" onchange="this.form.submit()" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light); border-radius: 10px;">
                <option value="">All Active Subjects</option>
                <?php foreach ($available_subjects as $sub): ?>
                    <option value="<?= htmlspecialchars($sub) ?>" <?= ($selected_subject === $sub) ? 'selected' : '' ?>><?= htmlspecialchars($sub) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
        <?php else: ?>
        <div class="d-none d-md-block"></div>
        <?php endif; ?>
        
        <!-- Mobile-friendly touch buttons -->
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-outline-primary fw-bold shadow-sm flex-grow-1 flex-md-grow-0 text-nowrap top-action-btn" data-bs-toggle="modal" data-bs-target="#changePasswordModal" style="border-radius: 10px;">
                <i class="fas fa-key me-1"></i> Password
            </button>
            <a href="guest_view.php?action=logout" class="btn btn-danger fw-bold shadow-sm flex-grow-1 flex-md-grow-0 text-nowrap top-action-btn d-inline-flex align-items-center justify-content-center" style="border-radius: 10px;">
                <i class="fas fa-sign-out-alt me-1"></i> Log Out
            </a>
        </div>
    </div>
    
    <!-- ALERTS -->
    <?php if ($toast_success): ?>
        <div class="alert alert-success shadow-sm rounded-3 d-flex align-items-center small"><i class="fas fa-check-circle fs-5 me-2 flex-shrink-0"></i> <div><?= $toast_success ?></div></div>
    <?php endif; ?>
    <?php if ($toast_error): ?>
        <div class="alert alert-danger shadow-sm rounded-3 d-flex align-items-center small"><i class="fas fa-times-circle fs-5 me-2 flex-shrink-0"></i> <div><?= $toast_error ?></div></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger shadow-sm rounded-3 d-flex align-items-center small"><i class="fas fa-exclamation-circle fs-5 me-2 flex-shrink-0"></i> <div><?= $error ?></div></div>
    
    <?php elseif ($student_info && $warning_level >= 3): ?>
        <!-- STRIKE 3: ACCOUNT LOCKED -->
        <div class="card p-4 p-md-5 border-0 shadow-lg mt-4 text-center rounded-4" style="background-color: var(--bg-card);">
            <i class="fas fa-ban fa-4x text-danger mb-3"></i>
            <h3 class="fw-bold text-danger">ACCOUNT SUSPENDED</h3>
            <p class="fs-6 mt-2 text-main">You have reached the maximum of 3 warnings for policy violations.</p>
            <div class="alert alert-danger mt-3 mb-4 mx-auto text-start border-danger small" style="max-width: 500px;">
                <strong><i class="fas fa-envelope-open-text me-2"></i> Latest Admin Notice:</strong><br>
                <?= nl2br(htmlspecialchars($latest_warning['warning_message'] ?? 'Your account has been locked.')) ?>
            </div>
            <p class="text-muted small">Access to your attendance records has been locked. Contact the System Administrator to appeal your status.</p>
            <a href="index.php" class="btn btn-danger mt-3 px-5 py-2 rounded-pill fw-bold shadow-sm">Return to Login</a>
        </div>
    <?php else: ?>
        
        <!-- DASHBOARD CONTAINER -->
        <div class="card dashboard-card p-0 border-0 rounded-4 shadow-sm overflow-hidden" style="background-color: var(--bg-card);">
            
            <!-- HEADER -->
            <div class="p-3 p-md-4 border-bottom" style="border-color: var(--border-light) !important;">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <h4 class="text-primary d-flex align-items-center flex-wrap gap-2 mb-1 fw-bold fs-5 fs-md-4">
                            <i class="fas fa-user-circle text-primary"></i>
                            <span><?= htmlspecialchars($student_info['student_name']) ?></span>
                            <?php 
                            $status = !empty($student_info['account_status']) ? $student_info['account_status'] : 'Active';
                            if ($status === 'Inactive'): 
                            ?>
                                <span class="badge bg-danger shadow-sm rounded-pill" style="font-size: 0.7rem;"><i class="fas fa-times me-1"></i> Inactive</span>
                            <?php else: ?>
                                <span class="badge bg-success shadow-sm rounded-pill" style="font-size: 0.7rem;"><i class="fas fa-check me-1"></i> Active</span>
                            <?php endif; ?>

                            <?php if (isset($student_info['student_type']) && $student_info['student_type'] === 'Irregular'): ?>
                                <span class="badge rounded-pill" style="font-size: 0.7rem; background-color: rgba(111, 66, 193, 0.15); color: #8c68cd; border: 1px solid rgba(111, 66, 193, 0.35);">Irregular</span>
                            <?php endif; ?>
                        </h4>
                        <p class="text-muted mb-0 small">Student ID: <b><?= htmlspecialchars($student_info['student_id_number']) ?></b></p>
                    </div>

                    <?php if ($warning_level > 0): ?>
                        <button type="button" class="btn btn-link p-1 text-warning icon-pulse shadow-none" data-bs-toggle="modal" data-bs-target="#warningModal" title="You have active warning notices!" style="width: auto !important; margin-top: 0 !important;">
                            <i class="fas fa-exclamation-triangle fa-lg"></i>
                        </button>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- STATS WIDGETS (2x2 + Full-Width Rate on Mobile | 5 Equal Columns on Desktop) -->
            <div class="p-3 p-md-4">
                <div class="row g-2 g-md-3 text-center mb-4">
                    <div class="col-6 col-md">
                        <div class="stat-box shadow-sm" style="border: 1px solid rgba(25, 135, 84, 0.25);">
                            <div class="text-success small fw-bold mb-1" style="font-size: 0.75rem;">PRESENT</div>
                            <div class="fs-3 fw-bold text-main"><?= $stats['present'] ?></div>
                        </div>
                    </div>
                    <div class="col-6 col-md">
                        <div class="stat-box shadow-sm" style="border: 1px solid rgba(253, 126, 20, 0.35);">
                            <div class="small fw-bold mb-1" style="color: #fd7e14; font-size: 0.75rem;">LATE</div>
                            <div class="fs-3 fw-bold text-main"><?= $stats['late'] ?></div>
                        </div>
                    </div>
                    <div class="col-6 col-md">
                        <div class="stat-box shadow-sm" style="border: 1px solid rgba(220, 53, 69, 0.25);">
                            <div class="text-danger small fw-bold mb-1" style="font-size: 0.75rem;">ABSENT</div>
                            <div class="fs-3 fw-bold text-main"><?= $stats['absent'] ?></div>
                        </div>
                    </div>
                    <div class="col-6 col-md">
                        <div class="stat-box shadow-sm" style="border: 1px solid rgba(255, 193, 7, 0.4);">
                            <div class="text-warning small fw-bold mb-1" style="color: #d97706 !important; font-size: 0.75rem;">EXCUSE</div>
                            <div class="fs-3 fw-bold text-main"><?= $stats['excuse'] ?></div>
                        </div>
                    </div>
                    <div class="col-12 col-md">
                        <div class="stat-box shadow-sm" style="border: 1px solid rgba(13, 110, 253, 0.25);">
                            <div class="text-primary small fw-bold mb-1" style="font-size: 0.75rem;">ATTENDANCE</div>
                            <div class="fs-3 fw-bold text-primary"><?= $stats['percentage'] ?>%</div>
                        </div>
                    </div>
                </div>
                
                <!-- SCROLLABLE TABLE CONTAINER -->
                <div class="table-wrapper shadow-sm">
                    <table class="table table-hover align-middle text-center w-100">
                        <thead>
                            <tr>
                                <th class="text-start border-0">Date</th>
                                <th class="border-0">Term</th>
                                <th class="border-0 d-none d-sm-table-cell">Subject</th>
                                <th class="border-0">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($student_data) > 0): ?>
                                <?php foreach($student_data as $record): ?>
                                    <tr>
                                        <td class="text-start fw-medium text-main">
                                            <div><?= date('M d, Y', strtotime($record['attendance_date'])) ?></div>
                                            <?php if (!empty($record['time_marked'])): ?>
                                                <small class="text-muted" style="font-size: 0.72rem;"><i class="far fa-clock me-1"></i><?= date('h:i A', strtotime($record['time_marked'])) ?></small>
                                            <?php endif; ?>
                                            <!-- Sub-label for mobile view since subject column hides on tiny screens -->
                                            <div class="d-block d-sm-none text-primary fw-bold small mt-1">
                                                <i class="fas fa-book opacity-75 me-1"></i> <?= htmlspecialchars($record['subject']) ?>
                                            </div>
                                        </td>
                                        
                                        <td><span class="badge bg-dark fw-normal px-2 py-1 shadow-sm"><?= htmlspecialchars($record['term']) ?></span></td>
                                        
                                        <td class="d-none d-sm-table-cell">
                                            <span class="status-badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 shadow-sm" style="padding: 4px 10px;">
                                                <i class="fas fa-book opacity-75"></i> <?= htmlspecialchars($record['subject']) ?>
                                            </span>
                                        </td>
                                        
                                        <td>
                                            <?php 
                                                if ($record['attendance_status'] == 'Present') {
                                                    echo '<span class="status-badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 shadow-sm"><i class="fas fa-check-circle"></i> Present</span>';
                                                } elseif ($record['attendance_status'] == 'Late') {
                                                    echo '<span class="status-badge badge-late-soft shadow-sm"><i class="fas fa-clock"></i> Late</span>';
                                                } elseif ($record['attendance_status'] == 'Absent') {
                                                    echo '<span class="status-badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 shadow-sm"><i class="fas fa-times-circle"></i> Absent</span>';
                                                } elseif ($record['attendance_status'] == 'Excuse') {
                                                    $reason_text = htmlspecialchars($record['excuse_reason'] ?? 'No specific reason provided.');
                                                    $attachment_file = htmlspecialchars($record['excuse_attachment'] ?? '');
                                                    
                                                    echo '<button type="button" class="btn btn-warning text-dark shadow-sm view-excuse-btn" data-reason="' . $reason_text . '" data-date="' . date('M d, Y', strtotime($record['attendance_date'])) . '" data-attachment="' . $attachment_file . '">';
                                                    echo '<i class="fas fa-info-circle"></i> Excuse';
                                                    echo '</button>';
                                                }
                                            ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="4" class="text-muted py-5 text-center">
                                        <i class="fas fa-folder-open fa-2x mb-3 opacity-25 d-block"></i>
                                        <div class="fw-bold">No Records Found</div>
                                        <div class="small">Try adjusting your subject filter.</div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        
        <!-- WARNING NOTIFICATION MODAL -->
        <?php if ($warning_level > 0 && $latest_warning): ?>
        <div class="modal fade" id="warningModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable mx-3 mx-sm-auto">
                <div class="modal-content border-0 shadow-lg bg-card rounded-4">
                    <div class="modal-header bg-warning text-dark border-0 rounded-top-4">
                        <h5 class="modal-title fw-bold fs-6 fs-sm-5">
                            <i class="fas fa-exclamation-triangle me-2"></i> 
                            <?= $warning_level == 1 ? 'First Warning' : 'Second Warning' ?> Notice
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-3 p-sm-4 text-main">
                        <p class="text-danger fw-bold small mb-2">You have active warning notices issued by the system administrator:</p>
                        
                        <?php foreach($active_warnings as $w): ?>
                            <div class="p-3 border border-warning rounded-3 mb-3 shadow-sm" style="background-color: var(--bg-main) !important;">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="badge bg-dark"><?= htmlspecialchars($w['warning_subject']) ?></span>
                                    <small class="text-muted fw-bold"><?= date('M d, Y', strtotime($w['warning_date'])) ?></small>
                                </div>
                                <div class="fst-italic mt-2 text-main small" style="white-space: pre-line;">"<?= htmlspecialchars($w['warning_message']) ?>"</div>
                            </div>
                        <?php endforeach; ?>
                        <p class="mt-3 small text-muted mb-0">Please note: Reaching 3 warnings will result in a permanent lock on your account. Please ensure your attendance records are honest and accurate.</p>
                    </div>
                    <div class="modal-footer border-0 bg-transparent">
                        <button type="button" class="btn btn-secondary w-100 fw-bold shadow-sm rounded-pill py-2" data-bs-dismiss="modal">I Understand</button>
                    </div>
                </div>
            </div>
        </div>
        <script>
            document.addEventListener("DOMContentLoaded", function() {
                var myModal = new bootstrap.Modal(document.getElementById('warningModal'));
                myModal.show();
            });
        </script>
        <?php endif; ?>

        <!-- DYNAMIC EXCUSE REASON MODAL -->
        <div class="modal fade" id="excuseReasonModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-sm mx-3 mx-sm-auto">
                <div class="modal-content border-0 shadow-lg bg-card rounded-4">
                    <div class="modal-header border-bottom-0 pb-0">
                        <h5 class="modal-title fw-bold text-warning"><i class="fas fa-clipboard-list me-2"></i> Excuse Details</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body text-center pt-2 pb-4">
                        <p class="text-muted small mb-3 fw-bold" id="excuseModalDate">Date</p>
                        <div class="p-3 bg-primary bg-opacity-10 border border-primary border-opacity-25 rounded-3 text-start mb-3">
                            <span class="d-block text-primary small fw-bold mb-1">Administrator Note:</span>
                            <span class="text-main" id="excuseModalText" style="font-size: 0.95rem;">Reason goes here...</span>
                        </div>
                        
                        <div id="excuseModalAttachmentContainer" style="display: none;">
                            <button type="button" id="excuseModalViewEvidenceBtn" class="btn btn-sm btn-outline-primary fw-bold w-100 shadow-sm rounded-pill py-2" style="border-color: var(--primary-blue);">
                                <i class="fas fa-image me-1"></i> View Attached Evidence
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <script>
            document.addEventListener("DOMContentLoaded", function() {
                document.querySelectorAll('.view-excuse-btn').forEach(btn => {
                    btn.addEventListener('click', function() {
                        const reason = this.getAttribute('data-reason');
                        const date = this.getAttribute('data-date');
                        const attachment = this.getAttribute('data-attachment');
                        
                        document.getElementById('excuseModalText').textContent = reason;
                        document.getElementById('excuseModalDate').innerHTML = `<i class="fas fa-calendar-alt me-1"></i> Recorded on ${date}`;
                        
                        const downloadContainer = document.getElementById('excuseModalAttachmentContainer');
                        const viewEvidenceBtn = document.getElementById('excuseModalViewEvidenceBtn');
                        
                        if (attachment && attachment.trim() !== '') {
                            downloadContainer.style.display = 'block';
                            viewEvidenceBtn.setAttribute('onclick', `openEvidenceLightbox('${attachment}')`);
                        } else {
                            downloadContainer.style.display = 'none';
                            viewEvidenceBtn.removeAttribute('onclick');
                        }
                        
                        var excuseModal = new bootstrap.Modal(document.getElementById('excuseReasonModal'));
                        excuseModal.show();
                    });
                });
            });
        </script>
    <?php endif; ?>
</div>

<!-- CHANGE PASSWORD MODAL -->
<div class="modal fade" id="changePasswordModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered mx-3 mx-sm-auto">
        <div class="modal-content border-0 shadow-lg rounded-4 bg-card text-main">
            <form method="POST">
                <div class="modal-header bg-primary text-white border-0 p-3 p-sm-4 rounded-top-4">
                    <h5 class="modal-title fw-bold"><i class="fas fa-lock me-2"></i> Account Security</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-3 p-sm-4">
                    <div class="alert alert-info shadow-sm small mb-3 rounded-3" style="background-color: rgba(13, 110, 253, 0.1); border: 1px solid rgba(13, 110, 253, 0.2); color: var(--text-main);">
                        <i class="fas fa-shield-alt me-1 text-primary"></i> <strong>Security Notice:</strong> If your password is still set by default, you must change it immediately to prevent unauthorized access.
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold text-muted small">Current Password</label>
                        <input type="password" name="current_password" class="form-control shadow-none rounded-3" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold text-muted small">New Password</label>
                        <input type="password" name="new_password" class="form-control shadow-none rounded-3" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" required minlength="6">
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-bold text-muted small">Confirm New Password</label>
                        <input type="password" name="confirm_password" class="form-control shadow-none rounded-3" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" required minlength="6">
                    </div>
                </div>
                <div class="modal-footer border-top-0 p-3 p-sm-4 pt-0 bg-transparent d-flex gap-2">
                    <button type="button" class="btn border fw-bold px-4 rounded-pill shadow-sm flex-grow-1 flex-sm-grow-0" style="background-color: var(--bg-main); color: var(--text-main); border-color: var(--border-light) !important; min-height: 44px;" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="change_password" class="btn btn-primary fw-bold shadow-sm px-4 rounded-pill flex-grow-1 flex-sm-grow-0" style="min-height: 44px;"><i class="fas fa-save me-1"></i> Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- EVIDENCE LIGHTBOX MODAL -->
<div class="modal fade" id="evidenceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg mx-3 mx-sm-auto">
        <div class="modal-content shadow-lg border-0 rounded-4 overflow-hidden" style="background-color: var(--bg-card); color: var(--text-main);">
            <div class="modal-header bg-dark text-white border-0 px-3 px-sm-4 py-3">
                <h5 class="modal-title fw-bold" id="evidenceModalLabel">
                    <i class="fas fa-paperclip me-2 text-primary"></i> Attached Evidence
                </h5>
                <button type="button" class="btn-close btn-close-white shadow-none" data-bs-dismiss="modal"></button>
            </div>
            
            <div class="modal-body p-0 text-center position-relative d-flex justify-content-center align-items-center" style="background-color: #121212; min-height: 300px;">
                <div id="evidenceLoader" class="position-absolute">
                    <div class="spinner-border text-primary" role="status" style="width: 3rem; height: 3rem;"></div>
                </div>
                <img id="evidenceImage" src="" alt="Excuse Evidence" class="img-fluid w-100" style="display: none; max-height: 75vh; object-fit: contain;">
            </div>
            
            <div class="modal-footer border-0 px-3 px-sm-4 py-3" style="background-color: var(--bg-main);">
                <a id="downloadEvidenceBtn" href="#" download class="btn btn-outline-primary fw-bold w-100 shadow-sm py-2 rounded-pill">
                    <i class="fas fa-download me-2"></i> Download Attachment
                </a>
            </div>
        </div>
    </div>
</div>

<script>
    function openEvidenceLightbox(imagePath) {
        const evidenceModal = new bootstrap.Modal(document.getElementById('evidenceModal'));
        const evidenceImage = document.getElementById('evidenceImage');
        const evidenceLoader = document.getElementById('evidenceLoader');
        const downloadBtn = document.getElementById('downloadEvidenceBtn');

        evidenceImage.style.display = 'none';
        evidenceLoader.innerHTML = '<div class="spinner-border text-primary" role="status" style="width: 3rem; height: 3rem;"></div>';
        evidenceLoader.style.display = 'block';
        
        evidenceImage.src = imagePath;
        downloadBtn.href = imagePath;

        evidenceImage.onload = function() {
            evidenceLoader.style.display = 'none';
            evidenceImage.style.display = 'block';
        };

        evidenceImage.onerror = function() {
            evidenceLoader.innerHTML = `
                <div class="text-danger my-4 px-3">
                    <i class="fas fa-image-slash fa-3x mb-2 opacity-50"></i>
                    <h5 class="fw-bold mb-1">Image Not Found</h5>
                    <p class="small text-muted mb-0">The evidence file may have been moved, deleted, or corrupted.</p>
                </div>
            `;
            evidenceImage.style.display = 'none';
        };

        const excuseModalEl = document.getElementById('excuseReasonModal');
        if (excuseModalEl) {
            const excuseModal = bootstrap.Modal.getInstance(excuseModalEl);
            if (excuseModal) excuseModal.hide();
        }

        setTimeout(() => evidenceModal.show(), 300);
    }
</script>

<?php ob_end_flush(); include 'footer.php'; ?>