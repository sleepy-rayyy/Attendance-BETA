<?php
ob_start();
require_once 'db_connect.php';

// ==============================================================================
// AUTO-MIGRATE FAIL-SAFE FOR LATE ATTENDANCE SUPPORT
// ==============================================================================
try {
    $sess_cols = $pdo->query("SHOW COLUMNS FROM attendance_sessions")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('late_time', $sess_cols)) {
        $pdo->exec("ALTER TABLE attendance_sessions ADD COLUMN late_time TIME DEFAULT NULL AFTER session_date");
    }
    $pdo->exec("ALTER TABLE attendance MODIFY COLUMN attendance_status ENUM('Present','Late','Absent','Excuse') NOT NULL");
} catch (Throwable $e) {}

$tz = new DateTimeZone('Asia/Manila');
$dt = new DateTime('now', $tz);
$current_date = $dt->format('Y-m-d');
$current_time = $dt->format('H:i:s');

// ==============================================================================
// AJAX ENDPOINT: DELETE SESSION
// ==============================================================================
if (isset($_POST['ajax_delete_session'])) {
    ob_clean();
    header('Content-Type: application/json');
    if (session_status() === PHP_SESSION_NONE) { session_start(); }
    $session_id = $_POST['ajax_delete_session'];
    try {
        $s_stmt = $pdo->prepare("SELECT subject, term, session_date FROM attendance_sessions WHERE id = ?");
        $s_stmt->execute([$session_id]);
        $s_info = $s_stmt->fetch(PDO::FETCH_ASSOC);

        $pdo->prepare("UPDATE attendance_sessions SET deleted_at = NOW() WHERE id = ?")->execute([$session_id]);

        $s_label = $s_info ? "{$s_info['subject']} ({$s_info['term']}) on {$s_info['session_date']}" : "ID #{$session_id}";
        logAudit($pdo, 'DELETE', 'Sessions', "Moved attendance session '{$s_label}' to the Trash Bin.");

        echo json_encode(['status' => 'success']);
    } catch (PDOException $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit();
}

// ==============================================================================
// AJAX ENDPOINT: CLOSE SESSION EARLY (MANUAL OVERRIDE - IRREGULAR SAFE)
// ==============================================================================
if (isset($_POST['ajax_close_session'])) {
    ob_clean();
    header('Content-Type: application/json');
    if (session_status() === PHP_SESSION_NONE) { session_start(); }
    $session_id = $_POST['ajax_close_session'];
    
    try {
        $stmt = $pdo->prepare("SELECT * FROM attendance_sessions WHERE id = ? AND deleted_at IS NULL");
        $stmt->execute([$session_id]);
        $sess = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($sess) {
            $stmt_unmarked = $pdo->prepare("
                SELECT s.id FROM students s 
                WHERE s.deleted_at IS NULL 
                  AND (s.account_status IS NULL OR s.account_status != 'Inactive')
                  AND (
                      s.student_type = 'Regular' 
                      OR s.student_type IS NULL 
                      OR EXISTS (SELECT 1 FROM student_subjects ss WHERE ss.student_id = s.id AND ss.subject_code = ?)
                  )
                  AND s.id NOT IN (
                      SELECT student_id FROM attendance 
                      WHERE attendance_date = ? AND subject = ? AND term = ? AND semester = ?
                  )
            ");
            $stmt_unmarked->execute([$sess['subject'], $sess['session_date'], $sess['subject'], $sess['term'], $sess['semester']]);
            $unmarked = $stmt_unmarked->fetchAll(PDO::FETCH_COLUMN);
            
            $exact_cutoff_time = $current_date . ' ' . $current_time;

            if (count($unmarked) > 0) {
                $insert = $pdo->prepare("INSERT INTO attendance (student_id, semester, subject, term, attendance_status, attendance_date, time_marked) VALUES (?, ?, ?, ?, 'Absent', ?, ?)");
                foreach($unmarked as $sid) { 
                    $insert->execute([$sid, $sess['semester'], $sess['subject'], $sess['term'], $sess['session_date'], $exact_cutoff_time]); 
                }
            }

            $pdo->prepare("UPDATE attendance_sessions SET end_time = ?, session_token = NULL WHERE id = ?")->execute([$current_time, $session_id]);

            $absent_count = count($unmarked);
            logAudit($pdo, 'UPDATE', 'Sessions', "Closed session '{$sess['subject']} ({$sess['term']})' early and auto-marked {$absent_count} unlogged enrolled student(s) Absent.");
            
            echo json_encode(['status' => 'success']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Session not found.']);
        }
    } catch (PDOException $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit();
}

include 'header.php';
if (!isset($_SESSION['admin_id'])) { header("Location: index.php"); exit(); }

$active_semester = $pdo->query("SELECT semester_name FROM semesters WHERE is_active = 1")->fetchColumn();
$active_term = $pdo->query("SELECT term_name FROM term_settings WHERE is_active = 1")->fetchColumn();

$stmt = $pdo->prepare("SELECT subject_code FROM subjects JOIN semesters ON subjects.semester_id = semesters.id WHERE semesters.is_active = 1 AND subjects.deleted_at IS NULL ORDER BY subject_code ASC");
$stmt->execute();
$subjects = $stmt->fetchAll(PDO::FETCH_COLUMN);

$success = ''; $error = '';
$require_clarification = false;
$clarification_matches = [];
$searched_name = '';

$show_student_modal = false;
$view_student = null;
$student_attendance_history = [];
$modal_stats = ['present' => 0, 'late' => 0, 'absent' => 0, 'excuse' => 0, 'percentage' => 0];

// ==============================================================================
// 1. AUTO-ABSENT DAEMON (BULLETPROOF & IRREGULAR-SAFE)
// ==============================================================================
$expired_sessions = $pdo->prepare("SELECT * FROM attendance_sessions WHERE deleted_at IS NULL AND session_token IS NOT NULL AND session_date = ? AND end_time <= ?");
$expired_sessions->execute([$current_date, $current_time]);

foreach ($expired_sessions->fetchAll(PDO::FETCH_ASSOC) as $sess) {
    $stmt = $pdo->prepare("
        SELECT s.id FROM students s 
        WHERE s.deleted_at IS NULL 
          AND (s.account_status IS NULL OR s.account_status != 'Inactive')
          AND (
              s.student_type = 'Regular' 
              OR s.student_type IS NULL 
              OR EXISTS (SELECT 1 FROM student_subjects ss WHERE ss.student_id = s.id AND ss.subject_code = ?)
          )
          AND s.id NOT IN (
              SELECT student_id FROM attendance 
              WHERE attendance_date = ? AND subject = ? AND term = ? AND semester = ?
          )
    ");
    $stmt->execute([$sess['subject'], $sess['session_date'], $sess['subject'], $sess['term'], $sess['semester']]);
    $unmarked = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    if (count($unmarked) > 0) {
        $exact_cutoff_time = $sess['session_date'] . ' ' . $sess['end_time'];
        $insert = $pdo->prepare("INSERT INTO attendance (student_id, semester, subject, term, attendance_status, attendance_date, time_marked) VALUES (?, ?, ?, ?, 'Absent', ?, ?)");
        foreach($unmarked as $sid) { 
            $insert->execute([$sid, $sess['semester'], $sess['subject'], $sess['term'], $sess['session_date'], $exact_cutoff_time]); 
        }
    }

    $pdo->prepare("UPDATE attendance_sessions SET session_token = NULL WHERE id = ?")->execute([$sess['id']]);
}
// ==============================================================================

if ($_SERVER['REQUEST_METHOD'] == 'POST' && !isset($_POST['ajax_delete_session']) && !isset($_POST['ajax_close_session'])) {
    
    // 2. CREATE SESSION (WITH OPTIONAL LATE TRIGGER TIME)
    if (isset($_POST['create_session'])) {
        $subject = $_POST['subject']; 
        $term = $active_term; 
        $late_time = !empty($_POST['late_time']) ? $_POST['late_time'] : null;
        $end_time = $_POST['end_time'];

        if ($late_time !== null && strtotime($late_time) >= strtotime($end_time)) {
            $error = "Late Trigger Time must be earlier than the Auto-Close Time!";
        } else {
            $session_token = bin2hex(random_bytes(8)); 
            
            $pdo->prepare("INSERT INTO attendance_sessions (session_token, semester, subject, term, session_date, late_time, end_time) VALUES (?, ?, ?, ?, ?, ?, ?)")
                ->execute([$session_token, $active_semester, $subject, $term, $current_date, $late_time, $end_time]);

            $late_audit = $late_time ? " (Late trigger: " . date('h:i A', strtotime($late_time)) . ")" : "";
            logAudit($pdo, 'CREATE', 'Sessions', "Opened live session for '{$subject}' ({$term}, {$active_semester}), auto-closing at " . date('h:i A', strtotime($end_time)) . "{$late_audit}.");
            
            setcookie('admin_session_auth', '1', time() + 7200, '/', '', true, true);
            
            $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https://" : "http://";
            $domain = $_SERVER['HTTP_HOST'];
            $folder = dirname($_SERVER['PHP_SELF']);
            $secure_link = $protocol . $domain . $folder . "/index.php?token=" . $session_token;

            $late_note = $late_time ? "<br><small class='text-warning fw-bold'><i class='fas fa-hourglass-half'></i> Late triggers at " . date('h:i A', strtotime($late_time)) . "</small>" : "";
            
            $success = "<div class='mt-2 text-center'>
                            <p class='mb-1'>Session generated for <b class='text-success'>$subject ($term)</b>.$late_note</p>
                            <div class='p-3 bg-light border rounded text-dark mt-2 shadow-sm' style='user-select: text; -webkit-user-select: text;'>
                                <strong class='text-danger'><i class='fas fa-link'></i> Share this exact link:</strong><br><br>
                                <a href='$secure_link' target='_blank' class='fs-6 text-break fw-bold text-primary'>$secure_link</a>
                            </div>
                        </div>";
        }
    }
    
    // 3. ADMIN VIEW RECORD
    if (isset($_POST['admin_view_record'])) {
        $login_method = $_POST['login_method']; 
        $identifier = trim($_POST['student_identifier']); 
        
        $matched_students = [];

        if ($login_method === 'id' && !ctype_digit($identifier)) {
            $error = "Error: ID Number must only contain numbers.";
        } else {
            if ($login_method === 'id') {
                $stmt = $pdo->prepare("SELECT id, student_name, student_id_number FROM students WHERE student_id_number = ? AND deleted_at IS NULL");
                $stmt->execute([$identifier]);
                if ($row = $stmt->fetch()) { $matched_students[] = $row; }
                
            } elseif ($login_method === 'exact_db_id') {
                $stmt = $pdo->prepare("SELECT id, student_name, student_id_number FROM students WHERE id = ?");
                $stmt->execute([$identifier]);
                if ($row = $stmt->fetch()) { $matched_students[] = $row; }
                
            } else {
                $all_students = $pdo->query("SELECT id, student_name, student_id_number FROM students WHERE deleted_at IS NULL")->fetchAll(PDO::FETCH_ASSOC);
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
                        if ($all_words_match) { $matched_students[] = $s; }
                    }
                }
            }
        }
        
        if (!$error) {
            if (count($matched_students) === 1) {
                $view_student = $matched_students[0];
                $show_student_modal = true;
                
                $stmt = $pdo->prepare("SELECT * FROM attendance WHERE student_id = ? ORDER BY attendance_date DESC, time_marked DESC");
                $stmt->execute([$view_student['id']]);
                $student_attendance_history = $stmt->fetchAll(PDO::FETCH_ASSOC);

                foreach ($student_attendance_history as $row) {
                    if ($row['attendance_status'] === 'Present') $modal_stats['present']++;
                    elseif ($row['attendance_status'] === 'Late') $modal_stats['late']++;
                    elseif ($row['attendance_status'] === 'Absent') $modal_stats['absent']++;
                    elseif ($row['attendance_status'] === 'Excuse') $modal_stats['excuse']++;
                }
                $attended = $modal_stats['present'] + $modal_stats['late'];
                $computable = $attended + $modal_stats['absent'];
                $modal_stats['percentage'] = $computable > 0 ? round(($attended / $computable) * 100, 1) : 0;

            } elseif (count($matched_students) > 1) {
                $require_clarification = true;
                $clarification_matches = $matched_students;
            } else {
                if ($login_method === 'id') {
                    $error = "ID Number not found in the database.";
                } else {
                    $error = "<b>" . htmlspecialchars($identifier) . "</b> not found. Please check spelling.";
                }
            }
        }
    }
}

$all_sessions = $pdo->query("SELECT * FROM attendance_sessions WHERE deleted_at IS NULL ORDER BY session_date DESC, end_time DESC")->fetchAll(PDO::FETCH_ASSOC);
?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<style>
    .btn-circle-action {
        width: 36px !important;
        height: 36px !important;
        flex: 0 0 36px !important; 
        padding: 0 !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        border-radius: 50% !important;
        line-height: 1 !important;
    }
    .btn-circle-action i {
        margin: 0 !important;
        font-size: 1rem !important;
    }
    #sessionsTable th, #sessionsTable td {
        white-space: nowrap;
    }
    .admin-modal-table-wrapper {
        max-height: 400px;
        overflow-y: auto;
        overflow-x: auto;
        border: 1px solid var(--border-light);
        border-radius: 12px;
        background-color: var(--bg-card);
        -webkit-overflow-scrolling: touch;
    }
    .admin-modal-table-wrapper table { border-collapse: separate; border-spacing: 0; min-width: 100%; }
    .admin-modal-table-wrapper thead th {
        position: sticky;
        top: 0;
        background-color: var(--bg-card) !important;
        color: var(--text-muted);
        z-index: 5;
        border-bottom: 2px solid var(--border-light);
        padding: 1rem;
        font-size: 0.85rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        white-space: nowrap;
    }
    .admin-modal-table-wrapper td {
        border-bottom: 1px solid var(--border-light);
        padding: 1rem;
        vertical-align: middle;
        white-space: nowrap;
    }
    .admin-modal-table-wrapper::-webkit-scrollbar { width: 6px; height: 6px; }
    .admin-modal-table-wrapper::-webkit-scrollbar-track { background: transparent; }
    .admin-modal-table-wrapper::-webkit-scrollbar-thumb { background-color: rgba(150, 150, 150, 0.3); border-radius: 10px; }
    .status-badge-admin {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        font-size: 0.8rem;
        font-weight: 600;
        padding: 6px 14px;
        border-radius: 50rem;
        border: none;
    }
    .badge-late-soft {
        background-color: rgba(253, 126, 20, 0.15);
        color: #fd7e14;
        border: 1px solid rgba(253, 126, 20, 0.35);
    }
    .admin-stat-box {
        background-color: var(--bg-main);
        border-radius: 12px;
        padding: 1rem;
        border: 1px solid var(--border-light);
    }
    [data-theme="dark"] .swal2-popup {
        background-color: var(--bg-card) !important;
        color: var(--text-main) !important;
    }
    [data-theme="dark"] .swal2-title, [data-theme="dark"] .swal2-content, [data-theme="dark"] .swal2-html-container {
        color: var(--text-main) !important;
    }
</style>

<div class="container-fluid px-4 mb-5">

    <?php if($require_clarification): ?>
        <div class="alert alert-warning text-center shadow-sm border-warning mt-4 rounded-4">
            <h4 class="fw-bold text-dark"><i class="fas fa-users"></i> Multiple Matches Found!</h4>
            <p class="text-dark">We found more than one student matching "<b><?= htmlspecialchars($searched_name) ?></b>".<br>Please select the exact student to view their records:</p>
            
            <div class="d-grid gap-2 col-md-8 mx-auto mt-4 mb-2">
                <?php foreach($clarification_matches as $match): ?>
                    <form method="POST">
                        <input type="hidden" name="login_method" value="exact_db_id">
                        <input type="hidden" name="student_identifier" value="<?= $match['id'] ?>">
                        <button type="submit" name="admin_view_record" class="btn btn-outline-dark w-100 fw-bold p-2 rounded-pill" style="font-size: 1.1rem; border-width: 2px;">
                            <i class="fas fa-user me-2"></i> <?= htmlspecialchars($match['student_name']) ?>
                        </button>
                    </form>
                <?php endforeach; ?>
            </div>
            <a href="manage_attendance.php" class="btn btn-link text-danger mt-2 text-decoration-none fw-bold">Cancel Search</a>
        </div>
    <?php endif; ?>
    
    <div class="row g-4 mt-1">
        <!-- CREATE SESSION CARD -->
        <div class="col-md-6">
            <div class="card dashboard-card p-4 p-md-5 border-top border-4 border-success h-100 shadow-sm bg-card rounded-4">
                <div class="mb-4">
                    <h4 class="text-success fw-bold"><i class="fas fa-clock me-2"></i> Open Session</h4>
                    <p class="text-muted small mb-0">Generate a live, secure link for students to submit attendance.</p>
                </div>
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label fw-bold text-main">Select Subject</label>
                        <select name="subject" class="form-select shadow-none rounded-3 py-2" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" required>
                            <?php foreach($subjects as $sub): ?><option value="<?= htmlspecialchars($sub) ?>"><?= htmlspecialchars($sub) ?></option><?php endforeach; ?>
                        </select>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-sm-6">
                            <label class="form-label fw-bold" style="color: #fd7e14;"><i class="fas fa-hourglass-half me-1"></i> Late Trigger (Optional)</label>
                            <input type="time" name="late_time" class="form-control fw-bold shadow-none rounded-3 py-2" style="border-color: #fd7e14; background-color: rgba(253, 126, 20, 0.1); color: #fd7e14;">
                            <small class="text-muted d-block mt-1" style="font-size: 0.72rem;">Submissions at or after this time are marked <strong>Late (L)</strong>.</small>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label fw-bold text-danger"><i class="fas fa-stopwatch me-1"></i> Auto-Close At (Absent)</label>
                            <input type="time" name="end_time" class="form-control border-danger bg-danger bg-opacity-10 text-danger fw-bold shadow-none rounded-3 py-2" required>
                            <small class="text-muted d-block mt-1" style="font-size: 0.72rem;">Unlogged students are auto-marked <strong>Absent (A)</strong>.</small>
                        </div>
                    </div>

                    <button type="submit" name="create_session" class="btn btn-success w-100 fw-bold py-3 rounded-pill shadow-sm"><i class="fas fa-link me-1"></i> Generate Secure Link</button>
                </form>
            </div>
        </div>
        
        <!-- ADMIN VIEW RECORD CARD -->
        <div class="col-md-6">
            <div class="card dashboard-card p-4 p-md-5 border-top border-4 border-primary h-100 shadow-sm bg-card rounded-4">
                <div class="mb-4">
                    <h4 class="text-primary fw-bold"><i class="fas fa-user-check me-2"></i> View Student Record</h4>
                    <p class="text-muted small mb-0">Instantly lookup an individual student's comprehensive attendance and analytics.</p>
                </div>
                <form method="POST">
                    <label class="form-label fw-bold text-main">Lookup Student By:</label>
                    <div class="input-group mb-4 shadow-sm border rounded-3 p-1" style="border-color: var(--border-light) !important; background-color: var(--input-bg);">
                        <select name="login_method" class="form-select fw-bold text-primary border-0 shadow-none rounded-3" style="max-width: 150px; background-color: rgba(13, 110, 253, 0.1);" onchange="
                            var inputEl = this.nextElementSibling;
                            inputEl.value = '';
                            if(this.value === 'id') {
                                inputEl.placeholder = 'Ex. 240115059';
                                inputEl.setAttribute('inputmode', 'numeric');
                                inputEl.setAttribute('oninput', 'this.value=this.value.replace(/[^0-9]/g, \'\')');
                            } else {
                                inputEl.placeholder = 'Ex. Dordines, John Raymart';
                                inputEl.removeAttribute('inputmode');
                                inputEl.removeAttribute('oninput');
                            }
                        ">
                            <option value="name">Full Name</option>
                            <option value="id">ID Number</option>
                        </select>
                        <input type="text" name="student_identifier" class="form-control border-0 shadow-none bg-transparent text-main px-3" placeholder="Ex. Dordines, John Raymart" required>
                    </div>
                    
                    <button type="submit" name="admin_view_record" class="btn btn-primary w-100 fw-bold py-3 rounded-pill shadow-sm"><i class="fas fa-search me-1"></i> Open Analytics & Records</button>
                </form>
            </div>
        </div>
    </div>
    
    <div class="card dashboard-card p-4 mt-4 shadow-sm bg-card rounded-4">
        <h4 class="fw-bold mb-4 text-main"><i class="fas fa-history text-secondary me-2"></i> Active & Past Sessions</h4>
        <div class="table-responsive">
            <table id="sessionsTable" class="table table-hover align-middle text-center w-100 text-main" style="border: 1px solid var(--border-light);">
                <thead style="background-color: var(--sidebar-bg); color: #fff;">
                    <tr>
                        <th class="border-0">Date</th>
                        <th class="border-0">Semester</th>
                        <th class="border-0">Term</th>
                        <th class="border-0">Subject</th>
                        <th class="border-0">Late Trigger</th>
                        <th class="border-0">End Time</th>
                        <th class="border-0">Status</th>
                        <th class="border-0">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($all_sessions as $sess): 
                        $is_active = (!empty($sess['session_token']) && $sess['session_date'] === $current_date && $sess['end_time'] >= $current_time); 
                        $js_subject = addslashes(htmlspecialchars($sess['subject']));
                    ?>
                    <tr id="session-row-<?= $sess['id'] ?>" style="border-bottom: 1px solid var(--border-light);">
                        <td class="fw-medium"><?= date('M d, Y', strtotime($sess['session_date'])) ?></td>
                        <td><?= htmlspecialchars($sess['semester']) ?></td>
                        <td><span class="badge bg-dark fw-normal shadow-sm"><?= $sess['term'] ?></span></td>
                        <td class="fw-bold text-primary"><?= htmlspecialchars($sess['subject']) ?></td>
                        <td>
                            <?php if (!empty($sess['late_time'])): ?>
                                <span class="badge badge-late-soft shadow-sm"><i class="fas fa-hourglass-half me-1"></i> <?= date('h:i A', strtotime($sess['late_time'])) ?></span>
                            <?php else: ?>
                                <span class="text-muted small">—</span>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge bg-light text-dark border border-secondary shadow-sm"><i class="far fa-clock"></i> <?= date('h:i A', strtotime($sess['end_time'])) ?></span></td>
                        <td><?= $is_active ? '<span class="status-badge-admin bg-success bg-opacity-10 text-success border border-success"><i class="fas fa-satellite-dish"></i> Active</span>' : '<span class="status-badge-admin bg-secondary bg-opacity-10 text-secondary border border-secondary"><i class="fas fa-door-closed"></i> Closed</span>' ?></td>
                        <td>
                            <div class="d-flex gap-2 justify-content-center align-items-center flex-nowrap">
                                <?php if ($is_active): ?>
                                    <?php 
                                        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https://" : "http://";
                                        $domain = $_SERVER['HTTP_HOST'];
                                        $folder = dirname($_SERVER['PHP_SELF']);
                                        $sess_link = $protocol . $domain . $folder . "/index.php?token=" . $sess['session_token'];
                                    ?>
                                    <button type="button" class="btn btn-sm btn-primary fw-bold rounded-pill px-3 shadow-sm flex-shrink-0" onclick="copySessionLink('<?= $sess_link ?>')" title="Copy Link"><i class="fas fa-copy"></i> Link</button>
                                    
                                    <button type="button" class="btn btn-sm btn-warning text-dark fw-bold rounded-pill px-3 shadow-sm flex-shrink-0" onclick="closeSessionAjax(<?= $sess['id'] ?>, '<?= $js_subject ?>')" title="Close Session Early & Mark Absents"><i class="fas fa-stop-circle"></i> Close</button>
                                <?php endif; ?>
                                
                                <button type="button" class="btn btn-sm btn-outline-danger fw-bold shadow-sm btn-circle-action" onclick="deleteSessionAjax(<?= $sess['id'] ?>, '<?= $js_subject ?>')" title="Delete Session">
                                    <i class="fas fa-trash-alt"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ADMIN VIEW STUDENT RECORD MODAL -->
<?php if ($show_student_modal && $view_student): ?>
<div class="modal fade" id="viewStudentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content dashboard-card border-0 shadow-lg rounded-4 overflow-hidden bg-card">
            
            <div class="modal-header bg-dark text-white border-0 p-4 d-flex justify-content-between align-items-center">
                <div>
                    <h4 class="modal-title fw-bold mb-1"><i class="fas fa-user-graduate text-primary me-2"></i> <?= htmlspecialchars($view_student['student_name']) ?></h4>
                    <p class="mb-0 text-white-50 small fw-semibold"><i class="fas fa-id-card me-1"></i> Student ID: <span class="text-white"><?= htmlspecialchars($view_student['student_id_number'] ?? 'Not Assigned') ?></span></p>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            
            <div class="modal-body p-4" style="background-color: var(--bg-main);">
                
                <div class="row row-cols-2 row-cols-md-5 g-3 text-center mb-4">
                    <div class="col">
                        <div class="admin-stat-box shadow-sm" style="border-left: 4px solid var(--bs-success);">
                            <div class="text-success small fw-bold mb-1">PRESENT</div>
                            <div class="fs-4 fw-bold text-main"><?= $modal_stats['present'] ?></div>
                        </div>
                    </div>
                    <div class="col">
                        <div class="admin-stat-box shadow-sm" style="border-left: 4px solid #fd7e14;">
                            <div class="small fw-bold mb-1" style="color: #fd7e14;">LATE</div>
                            <div class="fs-4 fw-bold text-main"><?= $modal_stats['late'] ?></div>
                        </div>
                    </div>
                    <div class="col">
                        <div class="admin-stat-box shadow-sm" style="border-left: 4px solid var(--bs-danger);">
                            <div class="text-danger small fw-bold mb-1">ABSENT</div>
                            <div class="fs-4 fw-bold text-main"><?= $modal_stats['absent'] ?></div>
                        </div>
                    </div>
                    <div class="col">
                        <div class="admin-stat-box shadow-sm" style="border-left: 4px solid #d97706;">
                            <div class="text-warning small fw-bold mb-1" style="color: #d97706 !important;">EXCUSED</div>
                            <div class="fs-4 fw-bold text-main"><?= $modal_stats['excuse'] ?></div>
                        </div>
                    </div>
                    <div class="col">
                        <div class="admin-stat-box shadow-sm" style="border-left: 4px solid var(--bs-primary);">
                            <div class="text-primary small fw-bold mb-1">RATE</div>
                            <div class="fs-4 fw-bold text-main"><?= $modal_stats['percentage'] ?>%</div>
                        </div>
                    </div>
                </div>

                <div class="admin-modal-table-wrapper shadow-sm">
                    <table class="table table-hover mb-0 align-middle text-main text-center">
                        <thead>
                            <tr>
                                <th class="text-start border-0">Date</th>
                                <th class="border-0">Subject</th>
                                <th class="border-0">Term</th>
                                <th class="border-0">Status</th>
                                <th class="border-0">Time Logged</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(empty($student_attendance_history)): ?>
                                <tr>
                                    <td colspan="5" class="text-center py-5 text-muted">
                                        <i class="fas fa-folder-open fa-2x mb-3 opacity-25 d-block"></i>
                                        No attendance records found for this student.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach($student_attendance_history as $record): ?>
                                    <tr>
                                        <td class="text-start px-4 py-3 fw-medium text-main">
                                            <?= date('M d, Y', strtotime($record['attendance_date'])) ?>
                                        </td>
                                        <td>
                                            <span class="status-badge-admin bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25" style="padding: 4px 10px;">
                                                <i class="fas fa-book opacity-75"></i> <?= htmlspecialchars($record['subject']) ?>
                                            </span>
                                        </td>
                                        <td><span class="badge bg-dark shadow-sm px-2 py-1 fw-normal"><?= htmlspecialchars($record['term']) ?></span></td>
                                        <td>
                                            <?php 
                                                $status = $record['attendance_status'];
                                                if($status === 'Present') {
                                                    echo '<span class="status-badge-admin bg-success bg-opacity-10 text-success border border-success border-opacity-25"><i class="fas fa-check-circle"></i> Present</span>';
                                                } elseif($status === 'Late') {
                                                    echo '<span class="status-badge-admin badge-late-soft"><i class="fas fa-clock"></i> Late</span>';
                                                } elseif($status === 'Absent') {
                                                    echo '<span class="status-badge-admin bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25"><i class="fas fa-times-circle"></i> Absent</span>';
                                                } else {
                                                    $reason_text = htmlspecialchars($record['excuse_reason'] ?? 'No specific reason provided.');
                                                    $attachment_file = htmlspecialchars($record['excuse_attachment'] ?? '');
                                                    
                                                    echo '<button type="button" class="btn btn-warning status-badge-admin text-dark shadow-sm view-excuse-btn" data-reason="' . $reason_text . '" data-date="' . date('M d, Y', strtotime($record['attendance_date'])) . '" data-attachment="' . $attachment_file . '">';
                                                    echo '<i class="fas fa-info-circle"></i> Excuse';
                                                    echo '</button>';
                                                }
                                            ?>
                                        </td>
                                        <td class="text-muted small fw-semibold">
                                            <i class="far fa-clock me-1"></i> <?= date('h:i A', strtotime($record['time_marked'])) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <div class="modal-footer border-top p-3" style="border-color: var(--border-light) !important; background-color: var(--bg-card);">
                <button type="button" class="btn btn-secondary px-4 fw-bold shadow-sm rounded-pill" data-bs-dismiss="modal">Close Window</button>
            </div>
        </div>
    </div>
</div>

<!-- DYNAMIC EXCUSE REASON MODAL -->
<div class="modal fade" id="excuseReasonModal" tabindex="-1" aria-hidden="true" style="z-index: 1060;">
    <div class="modal-dialog modal-dialog-centered modal-sm">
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
                    <button type="button" id="excuseModalViewEvidenceBtn" class="btn btn-sm btn-outline-primary fw-bold w-100 shadow-sm rounded-pill" style="border-color: var(--primary-blue);">
                        <i class="fas fa-image me-1"></i> View Attached Evidence
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- EVIDENCE LIGHTBOX MODAL -->
<div class="modal fade" id="evidenceModal" tabindex="-1" aria-hidden="true" style="z-index: 1070;">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content shadow-lg border-0 rounded-4 overflow-hidden" style="background-color: var(--bg-card); color: var(--text-main);">
            <div class="modal-header bg-dark text-white border-0 px-4 py-3">
                <h5 class="modal-title fw-bold" id="evidenceModalLabel">
                    <i class="fas fa-paperclip me-2 text-primary"></i> Attached Evidence
                </h5>
                <button type="button" class="btn-close btn-close-white shadow-none" data-bs-dismiss="modal"></button>
            </div>
            
            <div class="modal-body p-0 text-center position-relative d-flex justify-content-center align-items-center" style="background-color: #121212; min-height: 350px;">
                <div id="evidenceLoader" class="position-absolute">
                    <div class="spinner-border text-primary" role="status" style="width: 3rem; height: 3rem;"></div>
                </div>
                <img id="evidenceImage" src="" alt="Excuse Evidence" class="img-fluid w-100" style="display: none; max-height: 75vh; object-fit: contain;">
            </div>
            
            <div class="modal-footer border-0 px-4 py-3" style="background-color: var(--bg-main);">
                <a id="downloadEvidenceBtn" href="#" download class="btn btn-outline-primary fw-bold w-100 shadow-sm py-2 rounded-pill">
                    <i class="fas fa-download me-2"></i> Download Attachment
                </a>
            </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        var viewModalEl = document.getElementById('viewStudentModal');
        if (viewModalEl) {
            var viewModal = new bootstrap.Modal(viewModalEl);
            viewModal.show();
        }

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
                <div class="text-danger my-4">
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
<?php endif; ?>

<script>
    $(document).ready(function() {
        $('#sessionsTable').DataTable({
            scrollX: true, 
            autoWidth: false,
            pageLength: 10,
            dom: '<"d-flex flex-column flex-md-row justify-content-between align-items-center mb-3"f>rt<"d-flex flex-column flex-md-row justify-content-between align-items-center mt-3"ip>',
            language: { 
                search: "", 
                searchPlaceholder: "Search sessions...",
                emptyTable: "No active or past sessions found."
            }
        });
    });

    const Toast = Swal.mixin({
        toast: true,
        position: 'top-end',
        showConfirmButton: false,
        timer: 3000,
        timerProgressBar: true,
        didOpen: (toast) => {
            toast.addEventListener('mouseenter', Swal.stopTimer)
            toast.addEventListener('mouseleave', Swal.resumeTimer)
        }
    });

    function copySessionLink(link) {
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(link).then(function() {
                Toast.fire({ icon: 'success', title: 'Link copied to clipboard!' });
            }, function() { prompt("Copy this link to share:", link); });
        } else { prompt("Copy this link to share:", link); }
    }

    function closeSessionAjax(id, sessionName) {
        Swal.fire({
            title: 'Close Session Early?',
            html: `You are about to close the session for <b class="text-warning">${sessionName}</b>.<br>This will kill the link and mark unlogged enrolled students as <b>ABSENT</b>.`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#f59e0b',
            cancelButtonColor: '#6c757d',
            confirmButtonText: '<i class="fas fa-stop-circle me-1"></i> Yes, close it!'
        }).then((result) => {
            if (result.isConfirmed) {
                const fd = new URLSearchParams(); 
                fd.append('ajax_close_session', id);
                
                fetch('manage_attendance.php', { method: 'POST', body: fd })
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') { 
                        window.location.reload(); 
                    }
                    else { 
                        Swal.fire('Error!', data.message, 'error'); 
                    }
                });
            }
        });
    }

    function deleteSessionAjax(id, sessionName) {
        Swal.fire({
            title: 'Move to Trash Bin?',
            html: `You are about to delete the session for <b class="text-danger">${sessionName}</b>.<br>You can restore it later from the Trash Bin.`,
            icon: 'error',
            showCancelButton: true,
            confirmButtonColor: '#dc3545',
            cancelButtonColor: '#6c757d',
            confirmButtonText: '<i class="fas fa-trash-alt me-1"></i> Yes, delete it'
        }).then((result) => {
            if (result.isConfirmed) {
                const fd = new URLSearchParams(); 
                fd.append('ajax_delete_session', id);
                
                fetch('manage_attendance.php', { method: 'POST', body: fd })
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') { 
                        Toast.fire({ icon: 'success', title: 'Session moved to trash' });
                        document.getElementById('session-row-' + id).remove(); 
                    }
                    else { 
                        Swal.fire('Error!', data.message, 'error'); 
                    }
                });
            }
        });
    }
</script>

<?php if($success): ?>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        Swal.fire({
            title: 'Session Created!',
            html: `<?= $success ?>`,
            icon: 'success',
            confirmButtonText: 'Done',
            confirmButtonColor: '#198754'
        });
    });
</script>
<?php endif; ?>

<?php if($error): ?>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        Toast.fire({
            icon: 'error',
            title: `<?= strip_tags($error) ?>`
        });
    });
</script>
<?php endif; ?>

<?php ob_end_flush(); include 'footer.php'; ?>