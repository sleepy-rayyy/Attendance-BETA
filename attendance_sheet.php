<?php
ob_start();
require_once 'db_connect.php';

// ==============================================================================
// AJAX ENDPOINT: Live Sync Record Fetcher
// ==============================================================================
if (isset($_POST['ajax_fetch_record'])) {
    ob_clean(); 
    header('Content-Type: application/json');
    if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }

    try {
        $stmt = $pdo->prepare("SELECT attendance_status, excuse_reason FROM attendance WHERE student_id = ? AND subject = ? AND term = ? AND DATE(attendance_date) = ?");
        $stmt->execute([$_POST['student_id'], $_POST['subject'], $_POST['term'], $_POST['date']]);
        if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            echo json_encode(['found' => true, 'status' => $row['attendance_status'], 'reason' => $row['excuse_reason']]);
        } else {
            echo json_encode(['found' => false]);
        }
    } catch (Throwable $e) {
        echo json_encode(['found' => false, 'error' => $e->getMessage()]);
    }
    exit();
}
// ==============================================================================

include 'header.php';
if (!isset($_SESSION['admin_id'])) { header("Location: index.php"); exit(); }

$success = ''; $error = '';
$terms = $pdo->query("SELECT term_name FROM term_settings")->fetchAll(PDO::FETCH_COLUMN);
$semesters = $pdo->query("SELECT id, semester_name FROM semesters")->fetchAll(PDO::FETCH_ASSOC);

$active_semester_id = $pdo->query("SELECT id FROM semesters WHERE is_active = 1")->fetchColumn();
$active_term_db = $pdo->query("SELECT term_name FROM term_settings WHERE is_active = 1")->fetchColumn();

// Setup Filters (Default to Today - Asia/Manila)
$tz = new DateTimeZone('Asia/Manila');
$today = (new DateTime('now', $tz))->format('Y-m-d');

$start_date = $_GET['start_date'] ?? $today;
$end_date = $_GET['end_date'] ?? $today;
$filter_term = $_GET['filter_term'] ?? $active_term_db;
$filter_semester_id = $_GET['filter_semester'] ?? $active_semester_id;
$active_subject = $_GET['filter_subject'] ?? 'All';

$sem_stmt = $pdo->prepare("SELECT semester_name FROM semesters WHERE id = ?");
$sem_stmt->execute([$filter_semester_id]);
$filter_semester_name = $sem_stmt->fetchColumn();

$sub_stmt = $pdo->prepare("SELECT subject_code FROM subjects WHERE semester_id = ? AND deleted_at IS NULL ORDER BY subject_code ASC");
$sub_stmt->execute([$filter_semester_id]);
$dynamic_subjects = $sub_stmt->fetchAll(PDO::FETCH_COLUMN);

// ==============================================================================
// QUICK EDIT FORM SUBMISSION LOGIC (WITH AUDIT LOGGING)
// ==============================================================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['quick_edit'])) {
    $student_id = $_POST['student_id'];
    $subject = $_POST['subject'];
    $term = $_POST['term'];
    $edit_date = $_POST['edit_date'];
    $status = $_POST['status'];
    $excuse_reason = ($status === 'Excuse') ? ($_POST['excuse_reason'] ?? null) : null;

    $st_stmt = $pdo->prepare("SELECT student_name FROM students WHERE id = ?");
    $st_stmt->execute([$student_id]);
    $target_student_name = $st_stmt->fetchColumn() ?: "Student #{$student_id}";
    
    try {
        if ($status === 'None') {
            $pdo->prepare("DELETE FROM attendance WHERE student_id = ? AND subject = ? AND term = ? AND DATE(attendance_date) = ?")->execute([$student_id, $subject, $term, $edit_date]);
            logAudit($pdo, 'DELETE', 'Attendance', "Excel Sheet Edit: Removed attendance record for '{$target_student_name}' in '{$subject}' ({$term}) on {$edit_date}.");
            $success = "Attendance record successfully removed for $subject on $edit_date!";
        } else {
            $check = $pdo->prepare("SELECT id FROM attendance WHERE student_id = ? AND subject = ? AND term = ? AND DATE(attendance_date) = ?");
            $check->execute([$student_id, $subject, $term, $edit_date]);
            
            $reason_note = ($status === 'Excuse' && !empty($excuse_reason)) ? " [Reason: {$excuse_reason}]" : "";
            if ($check->rowCount() > 0) {
                $pdo->prepare("UPDATE attendance SET attendance_status = ?, excuse_reason = ? WHERE student_id = ? AND subject = ? AND term = ? AND DATE(attendance_date) = ?")->execute([$status, $excuse_reason, $student_id, $subject, $term, $edit_date]);
                logAudit($pdo, 'UPDATE', 'Attendance', "Excel Sheet Edit: Updated '{$target_student_name}' in '{$subject}' ({$term}) on {$edit_date} to '{$status}'{$reason_note}.");
                $success = "Record updated to $status for $subject ($term) on $edit_date!";
            } else {
                $pdo->prepare("INSERT INTO attendance (student_id, semester, subject, term, attendance_status, excuse_reason, attendance_date, time_marked) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())")->execute([$student_id, $filter_semester_name, $subject, $term, $status, $excuse_reason, $edit_date]);
                logAudit($pdo, 'CREATE', 'Attendance', "Excel Sheet Edit: Added '{$status}' record for '{$target_student_name}' in '{$subject}' ({$term}) on {$edit_date}{$reason_note}.");
                $success = "New $status record added for $subject ($term) on $edit_date!";
            }
        }
    } catch (Throwable $e) {
        $error = "<strong>System Error:</strong> " . $e->getMessage();
    }
}

function renderStatus($p, $l, $a, $e) {
    if ($p > 0) return '<span class="badge bg-success shadow-sm px-2 py-1">P</span>';
    if ($l > 0) return '<span class="badge shadow-sm px-2 py-1 text-white" style="background-color: #fd7e14;">L</span>';
    if ($a > 0) return '<span class="badge bg-danger shadow-sm px-2 py-1">A</span>';
    if ($e > 0) return '<span class="badge bg-warning text-dark shadow-sm px-2 py-1">E</span>';
    return '<span class="text-muted opacity-50">-</span>';
}

// Fetch Irregular student subject enrollments
$irregular_subjects_map = [];
try {
    $sub_rows = $pdo->query("SELECT student_id, subject_code FROM student_subjects")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($sub_rows as $sr) {
        $irregular_subjects_map[$sr['student_id']][] = $sr['subject_code'];
    }
} catch (Throwable $e) {}

// -------------------------------------------------------------
// ADVANCED DYNAMIC SQL PIVOT GENERATION (WITH LATE SUPPORT)
// -------------------------------------------------------------
$total_cond = "";
$params = ['term' => $filter_term, 'semester' => $filter_semester_name, 'start_date' => $start_date, 'end_date' => $end_date];

if ($active_subject !== 'All') {
    $total_cond = " AND a.subject = :subject_filter";
    $params['subject_filter'] = $active_subject;
}

$select_chunks = [];
foreach ($dynamic_subjects as $sub) {
    $clean_sub = preg_replace('/[^a-zA-Z0-9_]/', '', $sub);
    $select_chunks[] = "SUM(CASE WHEN a.subject = '$sub' AND a.attendance_status = 'Present' THEN 1 ELSE 0 END) as `{$clean_sub}_P`";
    $select_chunks[] = "SUM(CASE WHEN a.subject = '$sub' AND a.attendance_status = 'Late' THEN 1 ELSE 0 END) as `{$clean_sub}_L`";
    $select_chunks[] = "SUM(CASE WHEN a.subject = '$sub' AND a.attendance_status = 'Absent' THEN 1 ELSE 0 END) as `{$clean_sub}_A`";
    $select_chunks[] = "SUM(CASE WHEN a.subject = '$sub' AND a.attendance_status = 'Excuse' THEN 1 ELSE 0 END) as `{$clean_sub}_E`";
}
$dynamic_select = implode(", \n", $select_chunks);
if (!empty($dynamic_select)) $dynamic_select .= ",";

$query = "SELECT s.id as student_id, s.student_name, s.student_id_number, s.account_status, s.student_type,
    $dynamic_select
    SUM(CASE WHEN a.attendance_status = 'Present' {$total_cond} THEN 1 ELSE 0 END) as total_present,
    SUM(CASE WHEN a.attendance_status = 'Late' {$total_cond} THEN 1 ELSE 0 END) as total_late,
    SUM(CASE WHEN a.attendance_status = 'Absent' {$total_cond} THEN 1 ELSE 0 END) as total_absent,
    SUM(CASE WHEN a.attendance_status = 'Excuse' {$total_cond} THEN 1 ELSE 0 END) as total_excuse
    FROM students s 
    LEFT JOIN attendance a ON s.id = a.student_id 
        AND a.term = :term 
        AND a.semester = :semester
        AND DATE(a.attendance_date) BETWEEN :start_date AND :end_date
    WHERE s.deleted_at IS NULL
    GROUP BY s.id ORDER BY s.student_name ASC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$records = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<style>
    .table-container-scroll {
        border-radius: 12px;
        overflow-x: auto;
        overflow-y: visible;
        border: 1px solid var(--border-light);
        background-color: var(--bg-card);
        -webkit-overflow-scrolling: touch;
    }
    #excelTable th {
        white-space: nowrap !important;
    }
    .dataTables_wrapper .row {
        margin-left: 0;
        margin-right: 0;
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
    <div class="card dashboard-card p-4 border-top border-4 border-primary shadow-sm bg-card rounded-4">
        <div class="mb-4 border-bottom pb-3" style="border-color: var(--border-light) !important;">
            <h4 class="text-primary fw-bold mb-0">
                <i class="fas fa-file-excel me-2"></i> Master Attendance Report 
                <span class="text-secondary fs-6">(<?= htmlspecialchars($filter_semester_name) ?> | <?= htmlspecialchars($filter_term) ?>)</span>
            </h4>
        </div>
        
        <form method="GET" class="row g-2 mb-4 p-3 rounded-3 align-items-end shadow-sm" style="background-color: var(--bg-main) !important; border: 1px solid var(--border-light);">
            <div class="col-md-2">
                <label class="form-label text-muted small fw-bold">Select Semester</label>
                <select name="filter_semester" class="form-select border-primary fw-bold text-primary shadow-none" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);">
                    <?php foreach($semesters as $sem): ?>
                        <option value="<?= $sem['id'] ?>" <?= $sem['id'] == $filter_semester_id ? 'selected' : '' ?>><?= htmlspecialchars($sem['semester_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label text-muted small fw-bold">Select Term</label>
                <select name="filter_term" class="form-select shadow-none" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);">
                    <?php foreach($terms as $t): ?>
                        <option value="<?= htmlspecialchars($t) ?>" <?= $t == $filter_term ? 'selected' : '' ?>><?= htmlspecialchars($t) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label text-muted small fw-bold">Select Subject</label>
                <select name="filter_subject" class="form-select border-primary shadow-none" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);">
                    <option value="All" <?= $active_subject == 'All' ? 'selected' : '' ?>>All Subjects</option>
                    <?php foreach($dynamic_subjects as $sub): ?>
                        <option value="<?= htmlspecialchars($sub) ?>" <?= $sub == $active_subject ? 'selected' : '' ?>><?= htmlspecialchars($sub) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label text-muted small fw-bold">Date From</label>
                <input type="date" name="start_date" class="form-control shadow-none" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" value="<?= htmlspecialchars($start_date) ?>" required>
            </div>
            <div class="col-md-2">
                <label class="form-label text-muted small fw-bold">Date To</label>
                <input type="date" name="end_date" class="form-control shadow-none" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" value="<?= htmlspecialchars($end_date) ?>" required>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100 fw-bold shadow-sm"><i class="fas fa-filter me-1"></i> Apply Filter</button>
            </div>
        </form>
        
        <div class="table-container-scroll">
            <table id="excelTable" data-start="<?= htmlspecialchars($start_date) ?>" data-end="<?= htmlspecialchars($end_date) ?>" class="table table-hover align-middle text-center w-100 mb-0 text-main" style="font-size: 0.9rem;">
                <thead style="background-color: var(--bg-main); color: var(--text-muted); font-size: 0.85rem; letter-spacing: 0.5px; border-bottom: 2px solid var(--border-light);">
                    <tr>
                        <th class="text-start p-3">Student Profile</th>
                        
                        <?php foreach($dynamic_subjects as $sub): ?>
                            <?php if ($active_subject === 'All' || $active_subject === $sub): ?>
                                <th class="border-bottom-0 text-info fw-bold"><?= htmlspecialchars($sub) ?></th>
                            <?php endif; ?>
                        <?php endforeach; ?>

                        <th class="text-success border-bottom-0">Total P</th>
                        <th class="border-bottom-0" style="color: #fd7e14;">Total L</th>
                        <th class="text-danger border-bottom-0">Total A</th>
                        <th class="text-warning border-bottom-0">Total E</th>
                        <th class="border-bottom-0" style="width: 80px;">%</th>
                        <th class="border-bottom-0">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($records as $row): 
                        $is_irregular = (isset($row['student_type']) && $row['student_type'] === 'Irregular');
                        $taken_subs = $irregular_subjects_map[$row['student_id']] ?? [];

                        if ($active_subject !== 'All' && $is_irregular && !in_array($active_subject, $taken_subs)) {
                            continue;
                        }

                        $attended_classes = $row['total_present'] + $row['total_late'];
                        $computable_classes = $attended_classes + $row['total_absent']; 
                        $percentage = $computable_classes > 0 ? round(($attended_classes / $computable_classes) * 100, 1) : 0;
                        $is_inactive = (isset($row['account_status']) && $row['account_status'] === 'Inactive');
                    ?>
                    <tr style="border-bottom: 1px solid var(--border-light);">
                        
                        <td class="text-start text-nowrap p-3">
                            <div class="d-flex align-items-center">
                                <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold me-3 flex-shrink-0" style="width: 38px; height: 38px; font-size: 1rem;">
                                    <?= strtoupper(substr($row['student_name'], 0, 1)) ?>
                                </div>
                                <div>
                                    <div class="fw-bold <?= $is_inactive ? 'text-danger' : 'text-main' ?>">
                                        <?= htmlspecialchars($row['student_name']) ?>
                                        <?php if($is_inactive): ?><span class="badge bg-danger ms-1" style="font-size: 0.65rem;">Inactive</span><?php endif; ?>
                                        <?php if($is_irregular): ?><span class="badge bg-secondary ms-1" style="font-size: 0.65rem;">Irregular</span><?php endif; ?>
                                    </div>
                                    <small class="text-muted" style="font-size: 0.75rem;">ID: <?= htmlspecialchars($row['student_id_number']) ?></small>
                                </div>
                            </div>
                        </td>
                        
                        <?php foreach($dynamic_subjects as $sub): 
                            $clean_sub = preg_replace('/[^a-zA-Z0-9_]/', '', $sub);
                        ?>
                            <?php if ($active_subject === 'All' || $active_subject === $sub): ?>
                                <td>
                                    <?php if ($is_irregular && !in_array($sub, $taken_subs)): ?>
                                        <span class="badge bg-secondary bg-opacity-25 text-muted fw-normal">N/A</span>
                                    <?php else: ?>
                                        <?= renderStatus($row[$clean_sub.'_P'], $row[$clean_sub.'_L'], $row[$clean_sub.'_A'], $row[$clean_sub.'_E']) ?>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        
                        <td class="text-success fw-bold"><?= $row['total_present'] ?></td>
                        <td class="fw-bold" style="color: #fd7e14;"><?= $row['total_late'] ?></td>
                        <td class="text-danger fw-bold"><?= $row['total_absent'] ?></td>
                        <td class="text-warning fw-bold"><?= $row['total_excuse'] ?></td>
                        
                        <td style="width: 80px;">
                            <div class="progress shadow-sm mx-auto" style="height: 14px; width: 70px; border-radius: 4px; background-color: var(--border-light);">
                                <div class="progress-bar <?= $percentage >= 75 ? 'bg-success' : 'bg-danger' ?>" style="width: <?= $percentage ?>%; font-weight: bold; font-size: 0.65rem;">
                                    <?= $percentage ?>%
                                </div>
                            </div>
                        </td>
                        
                        <td>
                            <button type="button" class="btn btn-sm btn-primary edit-btn shadow-sm text-nowrap fw-bold px-3 py-1.5" 
                                data-id="<?= $row['student_id'] ?>" 
                                data-name="<?= htmlspecialchars($row['student_name']) ?>" 
                                data-term="<?= htmlspecialchars($filter_term) ?>" 
                                data-bs-toggle="modal" data-bs-target="#editModal">
                                <i class="fas fa-edit me-1"></i> Edit
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ADVANCED AJAX EDIT MODAL -->
<div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow-lg border-0 rounded-4 overflow-hidden bg-card text-main">
            <form method="POST">
                <div class="modal-header bg-primary text-white border-0 p-4">
                    <h5 class="modal-title fw-bold"><i class="fas fa-edit me-2"></i> Edit Record</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4" style="background-color: var(--bg-main);">
                    <input type="hidden" name="student_id" id="modal_student_id">
                    
                    <div class="d-flex justify-content-between align-items-end mb-3">
                        <div class="w-100 me-2">
                            <label class="form-label fw-bold text-muted small mb-1">Target Student</label>
                            <input type="text" id="modal_student_name" class="form-control fw-bold text-primary shadow-none" style="background-color: var(--input-bg); border-color: var(--border-light);" readonly>
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label fw-bold text-muted small mb-1">Target Date</label>
                            <input type="date" name="edit_date" id="modal_edit_date" class="form-control shadow-none ajax-trigger" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" value="<?= htmlspecialchars($end_date) ?>" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-bold text-muted small mb-1">Target Term</label>
                            <select name="term" id="modal_term" class="form-select shadow-none ajax-trigger" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" required>
                                <?php foreach($terms as $t): ?><option value="<?= htmlspecialchars($t) ?>"><?= htmlspecialchars($t) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold text-muted small mb-1">Target Subject</label>
                        <select name="subject" id="modal_subject" class="form-select shadow-none ajax-trigger" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" required>
                            <?php foreach($dynamic_subjects as $sub): ?>
                                <option value="<?= htmlspecialchars($sub) ?>" <?= ($active_subject !== 'All' && $active_subject === $sub) ? 'selected' : '' ?>><?= htmlspecialchars($sub) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-danger mt-1 d-block" style="font-size: 0.7rem;"><i class="fas fa-exclamation-triangle"></i> Ensure you select the exact subject and date you want to delete!</small>
                    </div>

                    <div class="p-2 mb-3 rounded-2 text-center" style="background-color: var(--bg-card); border: 1px dashed var(--border-light);">
                        <span id="sync_indicator" class="fw-bold small text-muted"><i class="fas fa-database me-1"></i> Checking Database...</span>
                    </div>

                    <div class="mb-2">
                        <label class="form-label fw-bold text-main">Record Status</label>
                        <select name="status" id="modal_status" class="form-select fw-bold shadow-none" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" required>
                            <option value="None" class="text-danger">None (Blank / Delete)</option>
                            <option value="Present" class="text-success">Present (P)</option>
                            <option value="Late" style="color: #fd7e14;">Late (L)</option>
                            <option value="Absent" class="text-danger">Absent (A)</option>
                            <option value="Excuse" class="text-primary">Excuse (E)</option>
                        </select>
                    </div>

                    <div id="modal_excuse_wrapper" style="display: none; animation: slideDown 0.3s ease-out forwards;">
                        <div class="p-3 mt-3 bg-primary bg-opacity-10 border border-primary border-opacity-25 rounded-3">
                            <label class="form-label fw-bold text-primary d-flex align-items-center mb-2">
                                <i class="fas fa-pen-alt me-2"></i> Reason for Excuse
                            </label>
                            <input type="text" name="excuse_reason" id="modal_excuse_reason" class="form-control shadow-none" placeholder="e.g., Medical Emergency..." style="background-color: var(--input-bg); color: var(--text-main); border-color: rgba(13, 110, 253, 0.3) !important;">
                        </div>
                    </div>

                </div>
                <div class="modal-footer border-top-0 p-3" style="background-color: var(--bg-card);">
                    <button type="button" class="btn border fw-bold px-4" style="background-color: var(--bg-main); color: var(--text-main); border-color: var(--border-light) !important;" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="quick_edit" class="btn btn-primary fw-bold px-4 shadow-sm"><i class="fas fa-save me-1"></i> Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
    @keyframes slideDown {
        from { opacity: 0; transform: translateY(-10px); }
        to { opacity: 1; transform: translateY(0); }
    }
</style>

<script>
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

    document.addEventListener('DOMContentLoaded', function() {
        $('#excelTable').DataTable({
            destroy: true,
            dom: '<"d-flex flex-column flex-md-row justify-content-between align-items-center mb-3"Bf>rt<"d-flex flex-column flex-md-row justify-content-between align-items-center mt-3"ip>',
            buttons: [
                { extend: 'excelHtml5', className: 'btn btn-success btn-sm fw-bold px-3 shadow-sm' },
                { extend: 'pdfHtml5', className: 'btn btn-danger btn-sm fw-bold px-3 shadow-sm' },
                { extend: 'print', className: 'btn btn-primary btn-sm fw-bold px-3 shadow-sm' }
            ],
            pageLength: 25,
            responsive: false,
            autoWidth: false,
            scrollX: false
        });

        const editModal = document.getElementById('editModal');
        const sidInput = document.getElementById('modal_student_id');
        const dateInput = document.getElementById('modal_edit_date');
        const termInput = document.getElementById('modal_term');
        const subjInput = document.getElementById('modal_subject');
        
        const statusSelect = document.getElementById('modal_status');
        const excuseWrap = document.getElementById('modal_excuse_wrapper');
        const excuseInput = document.getElementById('modal_excuse_reason');
        const syncIndicator = document.getElementById('sync_indicator');

        function fetchLiveRecord() {
            const sid = sidInput.value;
            const date = dateInput.value;
            const term = termInput.value;
            const subj = subjInput.value;

            if(!sid || !date || !term || !subj) return;

            syncIndicator.innerHTML = '<span class="text-warning"><i class="fas fa-spinner fa-spin me-1"></i> Syncing with database...</span>';

            const formData = new URLSearchParams();
            formData.append('ajax_fetch_record', '1');
            formData.append('student_id', sid);
            formData.append('date', date);
            formData.append('term', term);
            formData.append('subject', subj);

            fetch('attendance_sheet.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.found) {
                    syncIndicator.innerHTML = '<span class="text-success"><i class="fas fa-check-circle me-1"></i> Record Found</span>';
                    statusSelect.value = data.status;
                    
                    if (data.status === 'Excuse') {
                        excuseWrap.style.display = 'block';
                        excuseInput.value = data.reason || '';
                        excuseInput.setAttribute('required', 'true');
                    } else {
                        excuseWrap.style.display = 'none';
                        excuseInput.value = '';
                        excuseInput.removeAttribute('required');
                    }
                } else {
                    syncIndicator.innerHTML = '<span class="text-muted"><i class="fas fa-info-circle me-1"></i> No Record Found (Blank)</span>';
                    statusSelect.value = 'None';
                    excuseWrap.style.display = 'none';
                    excuseInput.value = '';
                    excuseInput.removeAttribute('required');
                }
            })
            .catch(err => {
                console.error("AJAX Error:", err);
                syncIndicator.innerHTML = '<span class="text-danger"><i class="fas fa-times-circle me-1"></i> Sync Failed</span>';
            });
        }

        const triggers = document.querySelectorAll('.ajax-trigger');
        triggers.forEach(trigger => {
            trigger.addEventListener('change', fetchLiveRecord);
        });

        statusSelect.addEventListener('change', function() {
            if (this.value === 'Excuse') {
                excuseWrap.style.display = 'block';
                excuseInput.setAttribute('required', 'true');
            } else {
                excuseWrap.style.display = 'none';
                excuseInput.removeAttribute('required');
                excuseInput.value = '';
            }
        });

        if (editModal) {
            editModal.addEventListener('show.bs.modal', function(event) {
                const button = event.relatedTarget;
                sidInput.value = button.getAttribute('data-id');
                document.getElementById('modal_student_name').value = button.getAttribute('data-name');
                termInput.value = button.getAttribute('data-term');
                
                excuseWrap.style.display = 'none';
                excuseInput.removeAttribute('required');
                statusSelect.value = 'None';
                
                fetchLiveRecord();
            });
        }
    });
</script>

<?php if($success): ?>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        Toast.fire({
            icon: 'success',
            title: `<?= strip_tags($success) ?>`
        });
    });
</script>
<?php endif; ?>

<?php if($error): ?>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        Swal.fire({
            title: 'Action Failed',
            html: `<?= $error ?>`,
            icon: 'error',
            confirmButtonColor: '#dc3545'
        });
    });
</script>
<?php endif; ?>

<?php ob_end_flush(); include 'footer.php'; ?>