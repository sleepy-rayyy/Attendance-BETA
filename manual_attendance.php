<?php
ob_start();
require_once 'db_connect.php';
include 'header.php';
if (!isset($_SESSION['admin_id'])) { header("Location: index.php"); exit(); }

$success = ''; $error = '';

$semesters = $pdo->query("SELECT id, semester_name FROM semesters")->fetchAll(PDO::FETCH_ASSOC);
$terms = $pdo->query("SELECT term_name FROM term_settings")->fetchAll(PDO::FETCH_COLUMN);
$active_semester_id = $pdo->query("SELECT id FROM semesters WHERE is_active = 1")->fetchColumn();

// Fetch subjects for the active semester (Excluding trashed subjects)
$stmt = $pdo->prepare("SELECT subject_code FROM subjects WHERE semester_id = ? AND deleted_at IS NULL ORDER BY subject_code ASC");
$stmt->execute([$active_semester_id]);
$subjects = $stmt->fetchAll(PDO::FETCH_COLUMN);

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['manual_attendance'])) {
    $student_ids = $_POST['student_ids'] ?? [];
    $subject = $_POST['subject'];
    $term = $_POST['term'];
    $semester_id = $_POST['semester_id']; 
    $edit_date = $_POST['edit_date'];
    $status = $_POST['status'];
    
    // Capture excuse reason if status is 'Excuse'
    $excuse_reason = ($status === 'Excuse') ? ($_POST['excuse_reason'] ?? null) : null;
    
    // Convert semester ID back to name for storage
    $sem_stmt = $pdo->prepare("SELECT semester_name FROM semesters WHERE id = ?");
    $sem_stmt->execute([$semester_id]);
    $semester_name = $sem_stmt->fetchColumn();

    // ==============================================================================
    // ENTERPRISE FILE UPLOAD ENGINE
    // ==============================================================================
    $attachment_path = null;
    if ($status === 'Excuse' && isset($_FILES['excuse_attachment']) && $_FILES['excuse_attachment']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = 'uploads/excuses/';
        
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        $file_ext = strtolower(pathinfo($_FILES['excuse_attachment']['name'], PATHINFO_EXTENSION));
        $allowed_exts = ['jpg', 'jpeg', 'png', 'pdf', 'doc', 'docx'];
        
        if (in_array($file_ext, $allowed_exts)) {
            $new_filename = uniqid('excuse_') . '_' . time() . '.' . $file_ext;
            $attachment_path = $upload_dir . $new_filename;
            
            if (!move_uploaded_file($_FILES['excuse_attachment']['tmp_name'], $attachment_path)) {
                $error = "Failed to save the uploaded file to the server.";
                $attachment_path = null;
            }
        } else {
            $error = "Invalid file format. Only JPG, PNG, PDF, and DOC files are allowed.";
        }
    }
    // ==============================================================================

    if (empty($error)) {
        if (!empty($student_ids) && is_array($student_ids)) {
            $count = 0;
            $removed_records = 0;

            // Resolve affected student names for detailed Audit Logs
            $placeholders = implode(',', array_fill(0, count($student_ids), '?'));
            $name_stmt = $pdo->prepare("SELECT student_name FROM students WHERE id IN ($placeholders) ORDER BY student_name ASC");
            $name_stmt->execute($student_ids);
            $affected_names = $name_stmt->fetchAll(PDO::FETCH_COLUMN);
            if (count($affected_names) <= 3) {
                $students_summary = implode('; ', $affected_names);
            } else {
                $students_summary = implode('; ', array_slice($affected_names, 0, 3)) . " and " . (count($affected_names) - 3) . " other(s)";
            }
            
            try {
                if ($status === 'Remove') {
                    // REMOVE / BLANK ATTENDANCE REMARK
                    $stmt_delete = $pdo->prepare("DELETE FROM attendance WHERE student_id = ? AND subject = ? AND term = ? AND semester = ? AND attendance_date = ?");
                    foreach ($student_ids as $student_id) {
                        $stmt_delete->execute([$student_id, $subject, $term, $semester_name, $edit_date]);
                        $removed_records += $stmt_delete->rowCount();
                        $count++;
                    }

                    if (function_exists('logAudit')) {
                        logAudit($pdo, 'DELETE', 'Attendance', "Manual Entry: Cleared/removed attendance remarks for {$count} student(s) [{$students_summary}] ({$removed_records} record(s) erased) in '{$subject}' ({$term}, {$semester_name}) on {$edit_date}.");
                    }

                    $success = "Attendance remarks cleared for <span class='text-secondary fw-bold'>$count student(s)</span> ($removed_records existing record(s) removed) for <b>$subject</b> ($term, $semester_name) on <b>" . date('M d, Y', strtotime($edit_date)) . "</b>.";
                } else {
                    $stmt_update = $pdo->prepare("UPDATE attendance SET attendance_status = ?, excuse_reason = ?, excuse_attachment = COALESCE(?, excuse_attachment) WHERE student_id = ? AND subject = ? AND term = ? AND semester = ? AND attendance_date = ?");
                    $stmt_insert = $pdo->prepare("INSERT INTO attendance (student_id, semester, subject, term, attendance_status, excuse_reason, excuse_attachment, attendance_date, time_marked) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())");
                    
                    if (!$stmt_update || !$stmt_insert) {
                        $db_error = $pdo->errorInfo();
                        throw new Exception("Database query preparation failed. DB Message: " . ($db_error[2] ?? 'Unknown SQL Error'));
                    }

                    foreach ($student_ids as $student_id) {
                        $check = $pdo->prepare("SELECT id FROM attendance WHERE student_id = ? AND subject = ? AND term = ? AND semester = ? AND attendance_date = ?");
                        $check->execute([$student_id, $subject, $term, $semester_name, $edit_date]);
                        
                        if ($check->rowCount() > 0) {
                            $stmt_update->execute([$status, $excuse_reason, $attachment_path, $student_id, $subject, $term, $semester_name, $edit_date]);
                        } else {
                            $stmt_insert->execute([$student_id, $semester_name, $subject, $term, $status, $excuse_reason, $attachment_path, $edit_date]);
                        }
                        $count++;
                    }

                    if (function_exists('logAudit')) {
                        $reason_audit = ($status === 'Excuse' && !empty($excuse_reason)) ? " [Reason: {$excuse_reason}]" : "";
                        $proof_audit = $attachment_path ? " [Proof Attached]" : "";
                        logAudit($pdo, 'UPDATE', 'Attendance', "Manual Entry: Marked {$count} student(s) [{$students_summary}] as '{$status}' for '{$subject}' ({$term}, {$semester_name}) on {$edit_date}{$reason_audit}{$proof_audit}.");
                    }
                    
                    $success = "<span class='text-success fw-bold'>$count student(s)</span> successfully recorded as <span class='fw-bold'>$status</span> for <b>$subject</b> ($term, $semester_name) on <b>" . date('M d, Y', strtotime($edit_date)) . "</b>.";
                    if ($attachment_path) {
                        $success .= " <br><br><strong><i class='fas fa-paperclip text-primary'></i> Evidence file attached successfully.</strong>";
                    }
                }
                
            } catch (Throwable $e) {
                $error = "<strong>System Error:</strong> " . $e->getMessage();
            }
        } else {
            $error = "Please select at least one student from the list.";
        }
    }
}

// Fetch students (including Regular/Irregular role if column exists)
try {
    $all_students_list = $pdo->query("SELECT id, student_name, student_type FROM students WHERE deleted_at IS NULL ORDER BY student_name ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $all_students_list = $pdo->query("SELECT id, student_name FROM students WHERE deleted_at IS NULL ORDER BY student_name ASC")->fetchAll(PDO::FETCH_ASSOC);
}
?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<style>
    :root {
        --emerald-accent: #10b981;
        --emerald-hover: #059669;
        --emerald-soft: rgba(16, 185, 129, 0.12);
    }

    .section-badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 28px;
        height: 28px;
        background-color: var(--emerald-soft);
        color: var(--emerald-accent);
        border-radius: 8px;
        font-weight: 700;
        font-size: 0.85rem;
        margin-right: 10px;
    }

    .student-row {
        min-height: 48px;
        display: flex;
        align-items: center;
        padding: 8px 16px;
        border-bottom: 1px solid var(--border-light);
        cursor: pointer;
        transition: background-color 0.15s ease;
    }
    .student-row:last-child { border-bottom: none; }
    .student-row:hover { background-color: rgba(16, 185, 129, 0.04); }
    .student-row.selected {
        background-color: var(--emerald-soft);
        border-left: 4px solid var(--emerald-accent);
    }

    .emerald-checkbox {
        appearance: none;
        -webkit-appearance: none;
        width: 22px;
        height: 22px;
        min-width: 22px;
        background-color: var(--bg-card);
        border: 2px solid var(--border-light);
        border-radius: 5px;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.2s ease;
        margin: 0;
        flex-shrink: 0;
    }
    .emerald-checkbox:checked {
        background-color: var(--emerald-accent);
        border-color: var(--emerald-accent);
    }
    .emerald-checkbox:checked::after {
        content: '\f00c';
        font-family: 'Font Awesome 6 Free';
        font-weight: 900;
        color: white;
        font-size: 0.85rem;
    }

    /* Status Selectable Cards */
    .status-card-option {
        cursor: pointer;
        border: 2px solid var(--border-light);
        border-radius: 10px;
        padding: 14px;
        background-color: var(--bg-card);
        transition: all 0.2s ease;
        display: flex;
        align-items: flex-start;
        height: 100%;
        position: relative;
    }
    .status-card-option:hover {
        border-color: var(--emerald-accent);
        transform: translateY(-1px);
    }
    .status-card-option.active-status {
        border-color: var(--emerald-accent);
        background-color: rgba(16, 185, 129, 0.08);
    }
    .status-card-option.active-late {
        border-color: #fd7e14;
        background-color: rgba(253, 126, 20, 0.09);
    }
    .status-card-option.active-remove {
        border-color: #6c757d;
        background-color: rgba(108, 117, 125, 0.1);
    }
    .status-card-option input[type="radio"] {
        position: absolute;
        opacity: 0;
        cursor: pointer;
    }

    .summary-panel { position: sticky; top: 90px; }

    .btn-emerald {
        background-color: var(--emerald-accent);
        color: #fff;
        font-weight: 600;
        border: none;
        transition: background-color 0.2s;
    }
    .btn-emerald:hover:not(:disabled) {
        background-color: var(--emerald-hover);
        color: #fff;
    }
    .btn-emerald:disabled {
        background-color: #6c757d;
        color: #fff;
        cursor: not-allowed;
    }

    .student-scroll-container {
        max-height: 320px;
        overflow-y: auto;
        border: 1px solid var(--border-light);
        border-radius: 8px;
        background-color: var(--bg-card);
    }
    .student-scroll-container::-webkit-scrollbar { width: 6px; }
    .student-scroll-container::-webkit-scrollbar-thumb { background: #ccc; border-radius: 3px; }
    
    #excuseReasonWrapper {
        display: none;
        animation: slideDown 0.3s ease-out forwards;
    }
    @keyframes slideDown {
        from { opacity: 0; transform: translateY(-10px); }
        to { opacity: 1; transform: translateY(0); }
    }

    [data-theme="dark"] .swal2-popup {
        background-color: var(--bg-card) !important;
        color: var(--text-main) !important;
    }
    [data-theme="dark"] .swal2-title, [data-theme="dark"] .swal2-content, [data-theme="dark"] .swal2-html-container {
        color: var(--text-main) !important;
    }
</style>

<div class="container py-4 mb-5" style="max-width: 1200px;">
    
    <!-- Page Header -->
    <div class="d-flex align-items-center mb-4">
        <div class="p-3 rounded-3 bg-success bg-opacity-10 text-success me-3 fs-3 border border-success border-opacity-25">
            <i class="fas fa-user-check"></i>
        </div>
        <div>
            <h1 class="h3 fw-bold text-main mb-1">Manual Attendance Entry</h1>
            <p class="text-muted mb-0">Record, override, or clear attendance status for one or multiple students.</p>
        </div>
    </div>

    <form method="POST" id="manualAttendanceForm" enctype="multipart/form-data">
        <input type="hidden" name="manual_attendance" value="1">
        
        <div class="row g-4">
            <!-- MAIN FORM CONTAINER -->
            <div class="col-lg-8">
                <div class="dashboard-card border-0 shadow-sm rounded-4 overflow-hidden bg-card p-4 d-flex flex-column h-100">
                    
                    <!-- SECTION 1: SELECT STUDENTS -->
                    <div class="mb-4">
                        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                            <h5 class="fw-bold mb-0 text-main d-flex align-items-center">
                                <span class="section-badge">01</span> Select Students
                            </h5>
                            
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <div class="input-group input-group-sm border rounded overflow-hidden" style="width: 200px; border-color: var(--border-light) !important;">
                                    <span class="input-group-text bg-transparent border-0 pe-1"><i class="fas fa-search text-muted"></i></span>
                                    <input type="text" id="studentSearch" class="form-control form-control-sm border-0 bg-transparent shadow-none ps-0 text-main" placeholder="Search student...">
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-success px-3" id="selectAllBtn">Select All</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary px-3" id="deselectAllBtn">Clear</button>
                            </div>
                        </div>

                        <!-- Scrollable Student List -->
                        <div class="student-scroll-container mb-2" id="studentCheckboxContainer">
                            <?php if(count($all_students_list) > 0): ?>
                                <?php foreach($all_students_list as $st): 
                                    $is_irreg = (isset($st['student_type']) && $st['student_type'] === 'Irregular');
                                ?>
                                    <div class="student-row" data-search-text="<?= strtolower(htmlspecialchars($st['student_name'] . ($is_irreg ? ' irregular' : ' regular'))) ?>">
                                        <div class="w-100 d-flex align-items-center justify-content-between gap-2 m-0 px-2">
                                            <div class="d-flex align-items-center gap-3">
                                                <input class="emerald-checkbox student-checkbox flex-shrink-0" type="checkbox" name="student_ids[]" value="<?= $st['id'] ?>" id="student_<?= $st['id'] ?>">
                                                <label class="form-check-label cursor-pointer text-main fw-medium m-0 lh-sm" for="student_<?= $st['id'] ?>">
                                                    <?= htmlspecialchars($st['student_name']) ?>
                                                </label>
                                            </div>
                                            <?php if ($is_irreg): ?>
                                                <span class="badge rounded-pill px-2 py-1 fw-bold flex-shrink-0" style="font-size: 0.68rem; background-color: rgba(111, 66, 193, 0.15); color: #8c68cd; border: 1px solid rgba(111, 66, 193, 0.35);">
                                                    Irregular
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p class="text-muted text-center mb-0 py-4">No active students found in the database.</p>
                            <?php endif; ?>
                        </div>

                        <div class="d-flex justify-content-between align-items-center text-muted small px-1">
                            <span id="totalAvailableCount"><?= count($all_students_list) ?> students available</span>
                            <span id="selectedCountBadge" class="fw-semibold text-success">0 students selected</span>
                        </div>
                    </div>

                    <!-- SECTION 2: ATTENDANCE DETAILS -->
                    <div class="mb-4 pt-3 border-top border-light">
                        <h5 class="fw-bold mb-3 text-main d-flex align-items-center">
                            <span class="section-badge">02</span> Attendance Details
                        </h5>
                        <div class="row g-3">
                            <div class="col-md-6 col-xl-3">
                                <label class="form-label text-muted small fw-bold">Semester</label>
                                <select name="semester_id" id="inputSemester" class="form-select form-select-sm shadow-none" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" required>
                                    <?php foreach($semesters as $sem): ?>
                                        <option value="<?= $sem['id'] ?>" <?= $sem['id'] == $active_semester_id ? 'selected' : '' ?>><?= htmlspecialchars($sem['semester_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-6 col-xl-3">
                                <label class="form-label text-muted small fw-bold">Subject</label>
                                <select name="subject" id="inputSubject" class="form-select form-select-sm shadow-none" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" required>
                                    <?php foreach($subjects as $sub): ?>
                                        <option value="<?= htmlspecialchars($sub) ?>"><?= htmlspecialchars($sub) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-6 col-xl-3">
                                <label class="form-label text-muted small fw-bold">Term</label>
                                <select name="term" id="inputTerm" class="form-select form-select-sm shadow-none" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" required>
                                    <?php foreach($terms as $t): ?>
                                        <option value="<?= htmlspecialchars($t) ?>"><?= htmlspecialchars($t) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-6 col-xl-3">
                                <label class="form-label text-muted small fw-bold">Date</label>
                                <input type="date" name="edit_date" id="inputDate" class="form-control form-control-sm shadow-none" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" value="<?= date('Y-m-d') ?>" required>
                            </div>
                        </div>
                    </div>

                    <!-- SECTION 3: ATTENDANCE STATUS (5 OPTIONS INCLUDING LATE & BLANK/REMOVE) -->
                    <div class="mb-2 pt-3 border-top border-light mt-auto">
                        <h5 class="fw-bold mb-3 text-main d-flex align-items-center">
                            <span class="section-badge">03</span> Attendance Status
                        </h5>
                        <div class="row g-3">
                            <div class="col-sm-6 col-md-4">
                                <label class="status-card-option active-status">
                                    <input type="radio" name="status" value="Present" checked required>
                                    <div class="d-flex align-items-start">
                                        <div class="text-success fs-5 me-2 mt-0.5"><i class="fas fa-check-circle"></i></div>
                                        <div>
                                            <span class="fw-bold d-block text-main status-title">Present (P)</span>
                                            <small class="text-muted" style="font-size: 0.74rem;">Attended on time.</small>
                                        </div>
                                    </div>
                                </label>
                            </div>
                            <div class="col-sm-6 col-md-4">
                                <label class="status-card-option">
                                    <input type="radio" name="status" value="Late">
                                    <div class="d-flex align-items-start">
                                        <div class="fs-5 me-2 mt-0.5" style="color: #fd7e14;"><i class="fas fa-clock"></i></div>
                                        <div>
                                            <span class="fw-bold d-block text-main status-title">Late (L)</span>
                                            <small class="text-muted" style="font-size: 0.74rem;">Arrived after cutoff.</small>
                                        </div>
                                    </div>
                                </label>
                            </div>
                            <div class="col-sm-6 col-md-4">
                                <label class="status-card-option">
                                    <input type="radio" name="status" value="Absent">
                                    <div class="d-flex align-items-start">
                                        <div class="text-danger fs-5 me-2 mt-0.5"><i class="fas fa-times-circle"></i></div>
                                        <div>
                                            <span class="fw-bold d-block text-main status-title">Absent (A)</span>
                                            <small class="text-muted" style="font-size: 0.74rem;">Did not attend.</small>
                                        </div>
                                    </div>
                                </label>
                            </div>
                            <div class="col-sm-6 col-md-6">
                                <label class="status-card-option">
                                    <input type="radio" name="status" value="Excuse">
                                    <div class="d-flex align-items-start">
                                        <div class="text-primary fs-5 me-2 mt-0.5"><i class="fas fa-info-circle"></i></div>
                                        <div>
                                            <span class="fw-bold d-block text-main status-title">Excuse (E)</span>
                                            <small class="text-muted" style="font-size: 0.74rem;">Officially excused with note.</small>
                                        </div>
                                    </div>
                                </label>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="status-card-option">
                                    <input type="radio" name="status" value="Remove">
                                    <div class="d-flex align-items-start">
                                        <div class="text-secondary fs-5 me-2 mt-0.5"><i class="fas fa-eraser"></i></div>
                                        <div>
                                            <span class="fw-bold d-block text-main status-title">Blank / Remove</span>
                                            <small class="text-muted" style="font-size: 0.74rem;">Clear existing remark.</small>
                                        </div>
                                    </div>
                                </label>
                            </div>
                        </div>

                        <!-- EXCUSE REASON & MODERN DROPZONE ATTACHMENT BOX -->
                        <div id="excuseReasonWrapper" class="mt-3">
                            <div class="p-3 bg-primary bg-opacity-10 border border-primary border-opacity-25 rounded-3">
                                
                                <div class="mb-3">
                                    <label class="form-label fw-bold text-primary d-flex align-items-center mb-2">
                                        <i class="fas fa-pen-alt me-2"></i> Reason for Excuse
                                    </label>
                                    <input type="text" name="excuse_reason" id="excuseReasonInput" class="form-control shadow-none" placeholder="e.g., Medical Emergency, School Competition..." style="background-color: var(--input-bg); color: var(--text-main); border-color: rgba(13, 110, 253, 0.3) !important;">
                                </div>
                                
                                <div class="pt-2 border-top border-primary border-opacity-25">
                                    <label class="form-label fw-bold text-primary small d-flex align-items-center mb-2">
                                        <i class="fas fa-paperclip me-1"></i> Attach Proof / Supporting Document (Optional)
                                    </label>
                                    
                                    <div id="dropzoneContainer" class="position-relative border-2 border-dashed rounded-3 p-3 text-center cursor-pointer transition-all" style="border-color: rgba(13, 110, 253, 0.4); background-color: var(--bg-card);">
                                        <input type="file" name="excuse_attachment" id="excuseAttachmentInput" class="position-absolute top-0 start-0 w-100 h-100 opacity-0 cursor-pointer" accept=".jpg,.jpeg,.png,.pdf,.doc,.docx">
                                        
                                        <div id="dropzonePrompt" class="py-2">
                                            <i class="fas fa-cloud-upload-alt fa-2x text-primary mb-2 opacity-75"></i>
                                            <p class="mb-1 fw-bold text-main small">Drag & drop your file here, or <span class="text-primary text-decoration-underline">browse</span></p>
                                            <span class="text-muted" style="font-size: 0.7rem;">Supports PDF, JPG, PNG, DOC up to 10MB</span>
                                        </div>

                                        <div id="dropzoneFilePreview" class="d-none align-items-center justify-content-between bg-primary bg-opacity-10 p-2 rounded-2 text-start">
                                            <div class="d-flex align-items-center overflow-hidden me-2">
                                                <i class="fas fa-file-alt text-primary fs-4 me-2 flex-shrink-0"></i>
                                                <div class="overflow-hidden">
                                                    <span id="previewFileName" class="d-block fw-bold text-main small text-truncate">filename.pdf</span>
                                                    <span id="previewFileSize" class="text-muted" style="font-size: 0.65rem;">0 KB</span>
                                                </div>
                                            </div>
                                            <button type="button" id="removeFileBtn" class="btn btn-sm btn-link text-danger p-0 shadow-none" title="Remove file">
                                                <i class="fas fa-times-circle fs-5"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div>

                </div>
            </div>

            <!-- RIGHT COLUMN / MOBILE SUMMARY PANEL & ACTIONS -->
            <div class="col-lg-4">
                <div class="dashboard-card border-0 shadow-sm rounded-4 bg-card p-4 summary-panel d-flex flex-column">
                    <div>
                        <h5 class="fw-bold mb-3 pb-2 border-bottom text-main" style="border-color: var(--border-light) !important;">
                            <i class="fas fa-receipt text-success me-2"></i> Attendance Summary
                        </h5>
                        
                        <div class="mb-3">
                            <span class="text-muted small d-block">Students Selected</span>
                            <span id="summaryStudentCount" class="fw-bold text-danger fs-5">0</span>
                        </div>

                        <div class="mb-3">
                            <span class="text-muted small d-block">Semester</span>
                            <span id="summarySemester" class="fw-semibold text-main">
                                <?php 
                                    $active_sem_name = '';
                                    foreach($semesters as $sem) {
                                        if($sem['id'] == $active_semester_id) { $active_sem_name = $sem['semester_name']; break; }
                                    }
                                    echo htmlspecialchars($active_sem_name);
                                ?>
                            </span>
                        </div>

                        <div class="mb-3">
                            <span class="text-muted small d-block">Subject</span>
                            <span id="summarySubject" class="fw-semibold text-main"><?= htmlspecialchars($subjects[0] ?? 'N/A') ?></span>
                        </div>

                        <div class="mb-3">
                            <span class="text-muted small d-block">Term</span>
                            <span id="summaryTerm" class="fw-semibold text-main"><?= htmlspecialchars($terms[0] ?? 'Final') ?></span>
                        </div>

                        <div class="mb-3">
                            <span class="text-muted small d-block">Date</span>
                            <span id="summaryDate" class="fw-semibold text-main"><?= date('F d, Y') ?></span>
                        </div>

                        <div class="mb-0">
                            <span class="text-muted small d-block mb-1">Status</span>
                            <span id="summaryStatus" class="badge rounded-pill text-white shadow-sm border-0" style="background-color: #10b981; font-size: 0.85rem; padding: 0.4em 0.85em;">Present (P)</span>
                        </div>
                    </div>

                    <div class="mt-4 pt-4 border-top" style="border-color: var(--border-light) !important;">
                        <div class="small text-muted mb-3 lh-sm" id="footerHint">
                            <span class="fw-bold text-main" id="footerCountText">0 students selected</span><br>
                            <span id="footerActionText">Select at least one student to continue.</span>
                        </div>
                        <div class="d-flex flex-column gap-2">
                            <button type="submit" class="btn btn-emerald w-100 py-2 shadow-sm" id="saveAttendanceBtn" disabled>
                                <i class="fas fa-save me-1"></i> Save Manual Attendance
                            </button>
                            <a href="admin_dashboard.php" class="btn btn-outline-secondary w-100 fw-semibold">Cancel</a>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </form>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const searchInput = document.getElementById('studentSearch');
        const studentRows = document.querySelectorAll('.student-row');
        const selectAllBtn = document.getElementById('selectAllBtn');
        const deselectAllBtn = document.getElementById('deselectAllBtn');
        const checkboxes = document.querySelectorAll('.student-checkbox');
        const countBadge = document.getElementById('selectedCountBadge');
        
        const summaryStudentCount = document.getElementById('summaryStudentCount');
        const footerCountText = document.getElementById('footerCountText');
        const footerActionText = document.getElementById('footerActionText');
        const saveAttendanceBtn = document.getElementById('saveAttendanceBtn');

        const inputSemester = document.getElementById('inputSemester');
        const inputSubject = document.getElementById('inputSubject');
        const inputTerm = document.getElementById('inputTerm');
        const inputDate = document.getElementById('inputDate');
        const summaryStatus = document.getElementById('summaryStatus');

        const excuseReasonWrapper = document.getElementById('excuseReasonWrapper');
        const excuseReasonInput = document.getElementById('excuseReasonInput');
        
        const fileInput = document.getElementById('excuseAttachmentInput');
        const dropzone = document.getElementById('dropzoneContainer');
        const promptView = document.getElementById('dropzonePrompt');
        const previewView = document.getElementById('dropzoneFilePreview');
        const fileNameEl = document.getElementById('previewFileName');
        const fileSizeEl = document.getElementById('previewFileSize');
        const removeBtn = document.getElementById('removeFileBtn');

        if(fileInput) {
            fileInput.addEventListener('change', function() {
                if (this.files && this.files[0]) {
                    showPreview(this.files[0]);
                }
            });

            removeBtn.addEventListener('click', function(e) {
                e.stopPropagation();
                fileInput.value = '';
                promptView.classList.remove('d-none');
                previewView.classList.add('d-none');
                previewView.classList.remove('d-flex');
            });

            ['dragenter', 'dragover'].forEach(eventName => {
                dropzone.addEventListener(eventName, (e) => {
                    e.preventDefault();
                    dropzone.style.backgroundColor = 'rgba(13, 110, 253, 0.08)';
                    dropzone.style.borderColor = 'var(--primary-blue)';
                }, false);
            });

            ['dragleave', 'drop'].forEach(eventName => {
                dropzone.addEventListener(eventName, (e) => {
                    e.preventDefault();
                    dropzone.style.backgroundColor = 'var(--bg-card)';
                    dropzone.style.borderColor = 'rgba(13, 110, 253, 0.4)';
                }, false);
            });
        }

        function showPreview(file) {
            fileNameEl.textContent = file.name;
            fileSizeEl.textContent = formatBytes(file.size);
            promptView.classList.add('d-none');
            previewView.classList.remove('d-none');
            previewView.classList.add('d-flex');
        }

        function formatBytes(bytes, decimals = 2) {
            if (bytes === 0) return '0 Bytes';
            const k = 1024;
            const dm = decimals < 0 ? 0 : decimals;
            const sizes = ['Bytes', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return parseFloat((bytes / Math.pow(k, i)).toFixed(dm)) + ' ' + sizes[i];
        }

        if(inputSubject && inputSubject.value) {
            document.getElementById('summarySubject').textContent = inputSubject.value;
        }
        if(inputTerm && inputTerm.value) {
            document.getElementById('summaryTerm').textContent = inputTerm.value;
        }
        if(inputSemester && inputSemester.options.length > 0) {
            document.getElementById('summarySemester').textContent = inputSemester.options[inputSemester.selectedIndex].text;
        }

        inputSemester.addEventListener('change', () => {
            const selectedOpt = inputSemester.options[inputSemester.selectedIndex];
            document.getElementById('summarySemester').textContent = selectedOpt.text;
        });
        inputSubject.addEventListener('change', () => {
            document.getElementById('summarySubject').textContent = inputSubject.value;
        });
        inputTerm.addEventListener('change', () => {
            document.getElementById('summaryTerm').textContent = inputTerm.value;
        });
        inputDate.addEventListener('change', () => {
            if(inputDate.value) {
                const d = new Date(inputDate.value);
                document.getElementById('summaryDate').textContent = d.toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' });
            }
        });

        function updateSelectionState() {
            let checkedCount = 0;
            checkboxes.forEach(cb => {
                const row = cb.closest('.student-row');
                if (cb.checked) {
                    checkedCount++;
                    row.classList.add('selected');
                } else {
                    row.classList.remove('selected');
                }
            });

            countBadge.textContent = `${checkedCount} students selected`;
            summaryStudentCount.textContent = checkedCount;
            
            const selectedStatus = document.querySelector('input[name="status"]:checked')?.value || 'Present';
            if (checkedCount > 0) {
                footerCountText.textContent = `${checkedCount} student${checkedCount === 1 ? '' : 's'} selected`;
                footerActionText.textContent = (selectedStatus === 'Remove') ? `Ready to clear attendance remarks.` : `Ready to save attendance records.`;
                saveAttendanceBtn.removeAttribute('disabled');
                summaryStudentCount.className = "fw-bold text-success fs-5";
            } else {
                footerCountText.textContent = `0 students selected`;
                footerActionText.textContent = `Select at least one student to continue.`;
                saveAttendanceBtn.setAttribute('disabled', 'true');
                summaryStudentCount.className = "fw-bold text-danger fs-5";
            }
        }

        studentRows.forEach(row => {
            row.addEventListener('click', function(e) {
                if (e.target.tagName !== 'INPUT' && e.target.tagName !== 'LABEL') {
                    const cb = this.querySelector('.student-checkbox');
                    cb.checked = !cb.checked;
                    updateSelectionState();
                }
            });
        });

        checkboxes.forEach(cb => cb.addEventListener('change', updateSelectionState));

        if (searchInput) {
            searchInput.addEventListener('input', function() {
                const term = this.value.toLowerCase().trim();
                studentRows.forEach(row => {
                    const text = row.getAttribute('data-search-text');
                    if (text.includes(term)) {
                        row.style.display = 'flex';
                    } else {
                        row.style.display = 'none';
                    }
                });
            });
        }

        if (selectAllBtn) {
            selectAllBtn.addEventListener('click', function() {
                studentRows.forEach(row => {
                    if (row.style.display !== 'none') {
                        row.querySelector('.student-checkbox').checked = true;
                    }
                });
                updateSelectionState();
            });
        }

        if (deselectAllBtn) {
            deselectAllBtn.addEventListener('click', function() {
                checkboxes.forEach(cb => cb.checked = false);
                updateSelectionState();
            });
        }

        const statusCards = document.querySelectorAll('.status-card-option');
        statusCards.forEach(card => {
            card.addEventListener('click', function() {
                statusCards.forEach(c => c.classList.remove('active-status', 'active-late', 'active-remove'));
                const radio = this.querySelector('input[type="radio"]');
                if (radio) {
                    radio.checked = true;
                    const val = radio.value;

                    if (val === 'Remove') {
                        this.classList.add('active-remove');
                    } else if (val === 'Late') {
                        this.classList.add('active-late');
                    } else {
                        this.classList.add('active-status');
                    }
                    
                    if (val === 'Present') {
                        summaryStatus.textContent = 'Present (P)';
                        summaryStatus.style.backgroundColor = '#10b981';
                        saveAttendanceBtn.innerHTML = `<i class="fas fa-save me-1"></i> Save Manual Attendance`;
                        excuseReasonWrapper.style.display = 'none';
                        excuseReasonInput.removeAttribute('required');
                        excuseReasonInput.value = ''; 
                        fileInput.value = '';
                        promptView.classList.remove('d-none');
                        previewView.classList.add('d-none');
                        previewView.classList.remove('d-flex');
                    } else if (val === 'Late') {
                        summaryStatus.textContent = 'Late (L)';
                        summaryStatus.style.backgroundColor = '#fd7e14';
                        saveAttendanceBtn.innerHTML = `<i class="fas fa-save me-1"></i> Save Manual Attendance`;
                        excuseReasonWrapper.style.display = 'none';
                        excuseReasonInput.removeAttribute('required');
                        excuseReasonInput.value = ''; 
                        fileInput.value = '';
                        promptView.classList.remove('d-none');
                        previewView.classList.add('d-none');
                        previewView.classList.remove('d-flex');
                    } else if (val === 'Absent') {
                        summaryStatus.textContent = 'Absent (A)';
                        summaryStatus.style.backgroundColor = '#ef4444';
                        saveAttendanceBtn.innerHTML = `<i class="fas fa-save me-1"></i> Save Manual Attendance`;
                        excuseReasonWrapper.style.display = 'none';
                        excuseReasonInput.removeAttribute('required');
                        excuseReasonInput.value = ''; 
                        fileInput.value = '';
                        promptView.classList.remove('d-none');
                        previewView.classList.add('d-none');
                        previewView.classList.remove('d-flex');
                    } else if (val === 'Remove') {
                        summaryStatus.textContent = 'Blank / Remove';
                        summaryStatus.style.backgroundColor = '#6c757d';
                        saveAttendanceBtn.innerHTML = `<i class="fas fa-eraser me-1"></i> Clear Attendance Remarks`;
                        excuseReasonWrapper.style.display = 'none';
                        excuseReasonInput.removeAttribute('required');
                        excuseReasonInput.value = ''; 
                        fileInput.value = '';
                        promptView.classList.remove('d-none');
                        previewView.classList.add('d-none');
                        previewView.classList.remove('d-flex');
                    } else {
                        summaryStatus.textContent = 'Excuse (E)';
                        summaryStatus.style.backgroundColor = '#3b82f6';
                        saveAttendanceBtn.innerHTML = `<i class="fas fa-save me-1"></i> Save Manual Attendance`;
                        excuseReasonWrapper.style.display = 'block';
                        excuseReasonInput.setAttribute('required', 'true');
                    }
                    updateSelectionState();
                }
            });
        });

        const form = document.getElementById('manualAttendanceForm');
        form.addEventListener('submit', function(e) {
            e.preventDefault();

            const selectedCount = document.querySelectorAll('.student-checkbox:checked').length;
            const subject = inputSubject.value;
            const selectedStatus = document.querySelector('input[name="status"]:checked')?.value || 'Present';
            const activeStatusCard = document.querySelector('.status-card-option.active-status, .status-card-option.active-late, .status-card-option.active-remove');
            const statusText = activeStatusCard ? activeStatusCard.querySelector('.status-title').textContent : 'this status';

            let confirmBtnColor = '#10b981';
            let dialogTitle = 'Confirm Attendance';
            let dialogIcon = 'question';
            let dialogHtml = `You are about to mark <b class="text-primary">${selectedCount} student(s)</b> as <b style="color: ${confirmBtnColor}">${statusText}</b> for <b>${subject}</b>.<br><br>Do you want to proceed and save this manual attendance record?`;
            let confirmBtnText = '<i class="fas fa-save me-1"></i> Yes, save it!';

            if (selectedStatus === 'Late') {
                confirmBtnColor = '#fd7e14';
                dialogHtml = `You are about to mark <b class="text-primary">${selectedCount} student(s)</b> as <b style="color: ${confirmBtnColor}">${statusText}</b> for <b>${subject}</b>.<br><br>Do you want to proceed and save this manual attendance record?`;
            } else if (selectedStatus === 'Absent') {
                confirmBtnColor = '#dc3545';
                dialogHtml = `You are about to mark <b class="text-primary">${selectedCount} student(s)</b> as <b style="color: ${confirmBtnColor}">${statusText}</b> for <b>${subject}</b>.<br><br>Do you want to proceed and save this manual attendance record?`;
            } else if (selectedStatus === 'Excuse') {
                confirmBtnColor = '#0d6efd';
                dialogHtml = `You are about to mark <b class="text-primary">${selectedCount} student(s)</b> as <b style="color: ${confirmBtnColor}">${statusText}</b> for <b>${subject}</b>.<br><br>Do you want to proceed and save this manual attendance record?`;
            } else if (selectedStatus === 'Remove') {
                confirmBtnColor = '#dc3545';
                dialogTitle = 'Clear Attendance Remarks?';
                dialogIcon = 'warning';
                dialogHtml = `You are about to <b class="text-danger">remove / leave blank</b> the attendance remark for <b class="text-primary">${selectedCount} student(s)</b> in <b>${subject}</b>.<br><br>Any existing Present, Late, Absent, or Excuse record on this date will be erased.`;
                confirmBtnText = '<i class="fas fa-eraser me-1"></i> Yes, clear remarks';
            }

            if (selectedCount > 0) {
                Swal.fire({
                    title: dialogTitle,
                    html: dialogHtml,
                    icon: dialogIcon,
                    showCancelButton: true,
                    confirmButtonColor: confirmBtnColor,
                    cancelButtonColor: '#6c757d',
                    confirmButtonText: confirmBtnText
                }).then((result) => {
                    if (result.isConfirmed) {
                        saveAttendanceBtn.setAttribute('disabled', 'true');
                        saveAttendanceBtn.innerHTML = `<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span> ${selectedStatus === 'Remove' ? 'Clearing...' : 'Saving...'}`;
                        form.submit();
                    }
                });
            } else {
                Swal.fire('Error', 'Please select at least one student.', 'error');
            }
        });

        updateSelectionState();
    });
</script>

<?php if($success): ?>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        Swal.fire({
            title: 'Attendance Updated!',
            html: `<?= $success ?>`,
            icon: 'success',
            confirmButtonColor: '#10b981'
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