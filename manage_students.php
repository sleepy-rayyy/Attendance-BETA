<?php
ob_start();
require_once 'db_connect.php';

// ==============================================================================
// AUTO-MIGRATE FAIL-SAFE FOR REGULAR / IRREGULAR SUPPORT
// ==============================================================================
try {
    $cols = $pdo->query("SHOW COLUMNS FROM students")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('student_type', $cols)) {
        $pdo->exec("ALTER TABLE students ADD COLUMN student_type ENUM('Regular','Irregular') NOT NULL DEFAULT 'Regular' AFTER account_status");
    }
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS student_subjects (
            id INT(11) NOT NULL AUTO_INCREMENT,
            student_id INT(11) NOT NULL,
            subject_code VARCHAR(50) NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY unique_student_subject (student_id, subject_code),
            CONSTRAINT fk_ss_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");
} catch (Throwable $e) {}

// Handle AJAX Deletion
if (isset($_POST['ajax_delete'])) {
    ob_clean();
    header('Content-Type: application/json');
    if (session_status() === PHP_SESSION_NONE) { session_start(); }
    $student_id = $_POST['ajax_delete'];
    try {
        $st_stmt = $pdo->prepare("SELECT student_name, student_id_number FROM students WHERE id = ?");
        $st_stmt->execute([$student_id]);
        $st_info = $st_stmt->fetch(PDO::FETCH_ASSOC);

        $pdo->prepare("UPDATE students SET deleted_at = NOW() WHERE id = ?")->execute([$student_id]);

        $st_label = $st_info ? "{$st_info['student_name']} (ID: {$st_info['student_id_number']})" : "ID #{$student_id}";
        logAudit($pdo, 'DELETE', 'Students', "Moved student '{$st_label}' to the Trash Bin.");

        echo json_encode(['status' => 'success']);
    } catch (PDOException $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit();
}

// Handle AJAX Password Reset to Default (123456)
if (isset($_POST['ajax_reset'])) {
    ob_clean();
    header('Content-Type: application/json');
    if (session_status() === PHP_SESSION_NONE) { session_start(); }
    $student_id = $_POST['ajax_reset'];
    $default_hash = password_hash('123456', PASSWORD_DEFAULT);
    try {
        $st_stmt = $pdo->prepare("SELECT student_name, student_id_number FROM students WHERE id = ?");
        $st_stmt->execute([$student_id]);
        $st_info = $st_stmt->fetch(PDO::FETCH_ASSOC);

        $pdo->prepare("UPDATE students SET view_password = ? WHERE id = ?")->execute([$default_hash, $student_id]);

        $st_label = $st_info ? "{$st_info['student_name']} (ID: {$st_info['student_id_number']})" : "ID #{$student_id}";
        logAudit($pdo, 'SECURITY', 'Students', "Reset portal password to default (123456) for student '{$st_label}'.");

        echo json_encode(['status' => 'success']);
    } catch (PDOException $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit();
}

include 'header.php';
if (!isset($_SESSION['admin_id'])) { header("Location: index.php"); exit(); }

// Fetch active semester's subjects for Irregular student assignment
$active_subjects = $pdo->query("
    SELECT s.subject_code, s.subject_name 
    FROM subjects s 
    JOIN semesters sem ON s.semester_id = sem.id 
    WHERE sem.is_active = 1 AND s.deleted_at IS NULL 
    ORDER BY s.subject_code ASC
")->fetchAll(PDO::FETCH_ASSOC);

if (empty($active_subjects)) {
    $active_subjects = $pdo->query("SELECT subject_code, subject_name FROM subjects WHERE deleted_at IS NULL ORDER BY subject_code ASC")->fetchAll(PDO::FETCH_ASSOC);
}

$success = ''; $error = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['add_student'])) {
        $name = trim($_POST['student_name']);
        $id_num = trim($_POST['student_id_number']);
        $status = trim($_POST['account_status']);
        $student_type = ($_POST['student_type'] ?? 'Regular') === 'Irregular' ? 'Irregular' : 'Regular';
        $selected_subjects = $_POST['enrolled_subjects'] ?? [];
        
        $hashed_default = password_hash('123456', PASSWORD_DEFAULT);
        
        if ($student_type === 'Irregular' && empty($selected_subjects)) {
            $error = "Please select at least one subject for an Irregular student.";
        } else {
            try {
                $pdo->prepare("INSERT INTO students (student_name, student_id_number, view_password, account_status, student_type) VALUES (?, ?, ?, ?, ?)")
                    ->execute([$name, $id_num, $hashed_default, $status, $student_type]);
                $new_student_id = $pdo->lastInsertId();

                if ($student_type === 'Irregular' && !empty($selected_subjects)) {
                    $ins_sub = $pdo->prepare("INSERT IGNORE INTO student_subjects (student_id, subject_code) VALUES (?, ?)");
                    foreach ($selected_subjects as $sub_code) {
                        $ins_sub->execute([$new_student_id, trim($sub_code)]);
                    }
                }

                $sub_note = ($student_type === 'Irregular') ? " with enrolled subjects: " . implode(', ', $selected_subjects) : "";
                logAudit($pdo, 'CREATE', 'Students', "Registered {$student_type} student '{$name}' (ID: {$id_num}, Status: {$status}){$sub_note}.");

                $success = "Student profile ($student_type) created successfully! Default password is set to 123456.";
            } catch (PDOException $e) {
                $error = ($e->getCode() == 23000) ? "A student with this Name or ID already exists!" : "Database error: " . $e->getMessage();
            }
        }
    } elseif (isset($_POST['edit_student'])) {
        $id = $_POST['student_id'];
        $name = trim($_POST['student_name']);
        $id_num = trim($_POST['student_id_number']);
        $status = trim($_POST['account_status']);
        $student_type = ($_POST['student_type'] ?? 'Regular') === 'Irregular' ? 'Irregular' : 'Regular';
        $selected_subjects = $_POST['enrolled_subjects'] ?? [];

        if ($student_type === 'Irregular' && empty($selected_subjects)) {
            $error = "Please select at least one subject for an Irregular student.";
        } else {
            try {
                $pdo->prepare("UPDATE students SET student_name = ?, student_id_number = ?, account_status = ?, student_type = ? WHERE id = ?")
                    ->execute([$name, $id_num, $status, $student_type, $id]);

                $pdo->prepare("DELETE FROM student_subjects WHERE student_id = ?")->execute([$id]);
                if ($student_type === 'Irregular' && !empty($selected_subjects)) {
                    $ins_sub = $pdo->prepare("INSERT IGNORE INTO student_subjects (student_id, subject_code) VALUES (?, ?)");
                    foreach ($selected_subjects as $sub_code) {
                        $ins_sub->execute([$id, trim($sub_code)]);
                    }
                }

                $sub_note = ($student_type === 'Irregular') ? " | Subjects: " . implode(', ', $selected_subjects) : "";
                logAudit($pdo, 'UPDATE', 'Students', "Updated student '{$name}' (ID: {$id_num}, Role: {$student_type}, Status: {$status}{$sub_note}).");

                $success = "Student profile updated successfully!";
            } catch (PDOException $e) {
                $error = ($e->getCode() == 23000) ? "Name or ID belongs to someone else!" : "Database error: " . $e->getMessage();
            }
        }
    }
}

$students = $pdo->query("SELECT * FROM students WHERE deleted_at IS NULL ORDER BY student_name ASC")->fetchAll(PDO::FETCH_ASSOC);

$student_subjects_map = [];
$sub_rows = $pdo->query("SELECT student_id, subject_code FROM student_subjects")->fetchAll(PDO::FETCH_ASSOC);
foreach ($sub_rows as $sr) {
    $student_subjects_map[$sr['student_id']][] = $sr['subject_code'];
}
?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<style>
    .badge-soft-success { background-color: rgba(25, 135, 84, 0.15); color: #198754; border: 1px solid rgba(25, 135, 84, 0.3); }
    .badge-soft-danger { background-color: rgba(220, 53, 69, 0.15); color: #dc3545; border: 1px solid rgba(220, 53, 69, 0.3); }
    .badge-soft-primary { background-color: rgba(13, 110, 253, 0.15); color: #0d6efd; border: 1px solid rgba(13, 110, 253, 0.3); }
    .badge-soft-warning { background-color: rgba(255, 193, 7, 0.15); color: #d39e00; border: 1px solid rgba(255, 193, 7, 0.3); }
    .badge-soft-purple { background-color: rgba(111, 66, 193, 0.15); color: #8c68cd; border: 1px solid rgba(111, 66, 193, 0.35); }

    .irregular-subjects-box {
        background-color: var(--bg-main);
        border: 1px dashed rgba(111, 66, 193, 0.45);
        border-radius: 12px;
        padding: 12px;
    }
    .subject-check-pill {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 7px 10px;
        border-radius: 8px;
        background-color: var(--bg-card);
        border: 1px solid var(--border-light);
        cursor: pointer;
        transition: all 0.15s ease;
        font-size: 0.85rem;
    }
    .subject-check-pill:hover {
        border-color: var(--primary-blue);
    }
    .subject-check-pill input[type="checkbox"] {
        cursor: pointer;
    }

    .dataTables_wrapper .dataTables_filter input {
        border-radius: 20px;
        padding: 5px 15px;
        border: 1px solid var(--border-light);
        background-color: var(--input-bg);
        color: var(--text-main);
    }
    #studentsTable th, #studentsTable td { white-space: nowrap; }

    [data-theme="dark"] .swal2-popup {
        background-color: var(--bg-card) !important;
        color: var(--text-main) !important;
    }
    [data-theme="dark"] .swal2-title, [data-theme="dark"] .swal2-content, [data-theme="dark"] .swal2-html-container {
        color: var(--text-main) !important;
    }
</style>

<div class="container-fluid px-4 mb-5">
    
    <div class="d-flex justify-content-between align-items-center mt-4 mb-4">
        <div>
            <h2 class="mb-0 fw-bold text-main">Student Directory</h2>
            <p class="text-muted small mb-0">Manage Regular/Irregular roles, assigned subjects, and student credentials.</p>
        </div>
    </div>
    
    <div class="row g-4 mt-1">
        <!-- ADD STUDENT PANEL -->
        <div class="col-lg-4">
            <div class="card dashboard-card border-0 shadow-sm rounded-4 bg-card h-100 border-start border-4 border-primary">
                <div class="card-body p-4 p-md-5">
                    <h4 class="text-primary mb-4 fw-bold"><i class="fas fa-user-plus me-2"></i> Add Student</h4>
                    <form method="POST">
                        <div class="mb-3">
                            <label class="form-label fw-bold text-muted small">ID Number</label>
                            <input type="text" inputmode="numeric" pattern="[0-9]*" name="student_id_number" class="form-control shadow-none rounded-3 py-2" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" placeholder="Ex. 240115059" oninput="this.value = this.value.replace(/[^0-9]/g, '')" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold text-muted small">Full Name</label>
                            <input type="text" name="student_name" class="form-control shadow-none rounded-3 py-2" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" placeholder="Last, First M." required>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label fw-bold text-muted small">Account Status</label>
                                <select name="account_status" class="form-select fw-bold shadow-none rounded-3 py-2" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" required>
                                    <option value="Active" class="text-success">Active</option>
                                    <option value="Inactive" class="text-danger">Inactive</option>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label fw-bold text-muted small">Student Type</label>
                                <select name="student_type" id="addStudentType" class="form-select fw-bold shadow-none rounded-3 py-2" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" onchange="toggleSubjectPicker('addSubjectsBox', this.value)" required>
                                    <option value="Regular">Regular</option>
                                    <option value="Irregular">Irregular</option>
                                </select>
                            </div>
                        </div>

                        <!-- IRREGULAR SUBJECT PICKER -->
                        <div id="addSubjectsBox" class="irregular-subjects-box mb-3" style="display: none;">
                            <label class="form-label fw-bold small mb-2 d-block" style="color: #8c68cd;">
                                <i class="fas fa-book-open me-1"></i> Select Enrolled Subjects
                            </label>
                            <?php if (empty($active_subjects)): ?>
                                <p class="text-muted small mb-0">No active subjects found.</p>
                            <?php else: ?>
                                <div class="row g-2">
                                    <?php foreach ($active_subjects as $sub): ?>
                                        <div class="col-6">
                                            <label class="subject-check-pill m-0">
                                                <input type="checkbox" name="enrolled_subjects[]" value="<?= htmlspecialchars($sub['subject_code']) ?>" class="form-check-input m-0">
                                                <span class="fw-bold text-main text-truncate" title="<?= htmlspecialchars($sub['subject_name'] ?? $sub['subject_code']) ?>">
                                                    <?= htmlspecialchars($sub['subject_code']) ?>
                                                </span>
                                            </label>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <small class="text-muted d-block mt-2" style="font-size: 0.72rem;">
                                <i class="fas fa-shield-alt me-1"></i> Unchecked subjects will not mark this student Absent.
                            </small>
                        </div>
                        
                        <div class="alert alert-info shadow-sm small p-3 mb-4 rounded-3" style="background-color: rgba(13, 110, 253, 0.05); border: 1px dashed rgba(13, 110, 253, 0.2); color: var(--text-main);">
                            <i class="fas fa-info-circle text-primary me-1"></i> Default password will be automatically set to <strong>123456</strong> and securely hashed.
                        </div>

                        <button type="submit" name="add_student" class="btn btn-primary w-100 fw-bold shadow-sm py-3 rounded-pill"><i class="fas fa-save me-1"></i> Register Student</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- MAIN DATA TABLE -->
        <div class="col-lg-8">
            <div class="card dashboard-card border-0 shadow-sm rounded-4 bg-card h-100 overflow-hidden">
                <div class="card-header bg-transparent border-bottom p-4" style="border-color: var(--border-light) !important;">
                    <h5 class="fw-bold mb-0 text-main"><i class="fas fa-users text-secondary me-2"></i> Registered Students</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table id="studentsTable" class="table table-hover align-middle mb-0 text-main w-100">
                            <thead style="background-color: var(--bg-main); color: var(--text-muted); font-size: 0.85rem; letter-spacing: 0.5px;">
                                <tr>
                                    <th class="ps-4 py-3 border-0">Student Profile</th>
                                    <th class="py-3 border-0">Role / Subjects</th>
                                    <th class="py-3 border-0">Status</th>
                                    <th class="py-3 border-0">Security</th>
                                    <th class="pe-4 py-3 border-0 text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($students as $s): 
                                    $js_student_name = addslashes(htmlspecialchars($s['student_name'] ?? 'Unknown Student'));
                                    $s_type = $s['student_type'] ?? 'Regular';
                                    $s_subs = $student_subjects_map[$s['id']] ?? [];
                                ?>
                                <tr id="row-<?= $s['id'] ?>" style="border-bottom: 1px solid var(--border-light);">
                                    <td class="ps-4 py-3">
                                        <div class="d-flex align-items-center">
                                            <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold me-3 flex-shrink-0 shadow-sm" style="width: 40px; height: 40px; font-size: 1.1rem;">
                                                <?= strtoupper(substr($s['student_name'], 0, 1)) ?>
                                            </div>
                                            <div>
                                                <h6 class="mb-0 fw-bold text-main"><?= htmlspecialchars($s['student_name'] ?? '') ?></h6>
                                                <small class="text-muted">ID: <?= htmlspecialchars($s['student_id_number'] ?? '') ?></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if ($s_type === 'Irregular'): ?>
                                            <span class="badge badge-soft-purple px-3 py-1 rounded-pill fw-bold d-inline-block mb-1">
                                                <i class="fas fa-random me-1"></i> Irregular
                                            </span>
                                            <div class="text-muted" style="font-size: 0.72rem; max-width: 180px; white-space: normal;">
                                                <?= !empty($s_subs) ? htmlspecialchars(implode(', ', $s_subs)) : '<span class="text-danger">No subjects assigned</span>' ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="badge badge-soft-primary px-3 py-2 rounded-pill fw-bold">
                                                <i class="fas fa-user-check me-1"></i> Regular
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?= ($s['account_status'] === 'Inactive') ? '<span class="badge badge-soft-danger px-3 py-2 rounded-pill fw-bold"><i class="fas fa-ban me-1"></i> Inactive</span>' : '<span class="badge badge-soft-success px-3 py-2 rounded-pill fw-bold"><i class="fas fa-check-circle me-1"></i> Active</span>' ?>
                                    </td>
                                    <td>
                                        <?php if(strlen($s['view_password']) > 20): ?>
                                            <span class="badge badge-soft-primary px-3 py-2 rounded-pill fw-bold"><i class="fas fa-lock me-1"></i> Secured</span>
                                        <?php else: ?>
                                            <span class="badge badge-soft-warning px-3 py-2 rounded-pill fw-bold"><i class="fas fa-exclamation-triangle me-1"></i> Unhashed</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="pe-4 text-end">
                                        <div class="btn-group shadow-sm rounded-pill" role="group">
                                            <button class="btn btn-sm border text-primary fw-bold" style="background-color: var(--bg-main); border-color: var(--border-light) !important;" data-bs-toggle="modal" data-bs-target="#editStudent<?= $s['id'] ?>" title="Edit Profile">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm border text-warning fw-bold" style="background-color: var(--bg-main); border-color: var(--border-light) !important;" onclick="resetAuthAjax(<?= $s['id'] ?>, '<?= $js_student_name ?>')" title="Reset Password to Default">
                                                <i class="fas fa-key"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm border text-danger fw-bold" style="background-color: var(--bg-main); border-color: var(--border-light) !important;" onclick="deleteStudentAjax(<?= $s['id'] ?>, '<?= $js_student_name ?>')" title="Move to Trash">
                                                <i class="fas fa-trash"></i>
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
        </div>
    </div>
</div>

<!-- EDIT STUDENT MODALS -->
<?php foreach($students as $s): 
    $s_type = $s['student_type'] ?? 'Regular';
    $s_subs = $student_subjects_map[$s['id']] ?? [];
?>
<div class="modal fade" id="editStudent<?= $s['id'] ?>" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 bg-card text-main">
            <form method="POST">
                <div class="modal-header bg-primary text-white border-0 p-4 rounded-top-4">
                    <h5 class="modal-title fw-bold"><i class="fas fa-user-edit me-2"></i> Edit Student Profile</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <input type="hidden" name="student_id" value="<?= $s['id'] ?>">
                    
                    <div class="mb-3">
                        <label class="form-label fw-bold text-muted small">ID Number</label>
                        <input type="text" inputmode="numeric" pattern="[0-9]*" name="student_id_number" class="form-control shadow-none rounded-3 py-2" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" value="<?= htmlspecialchars($s['student_id_number'] ?? '') ?>" oninput="this.value = this.value.replace(/[^0-9]/g, '')" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label fw-bold text-muted small">Full Name</label>
                        <input type="text" name="student_name" class="form-control shadow-none rounded-3 py-2" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" value="<?= htmlspecialchars($s['student_name'] ?? '') ?>" required>
                    </div>
                    
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label fw-bold text-muted small">Account Status</label>
                            <select name="account_status" class="form-select fw-bold shadow-none rounded-3 py-2" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" required>
                                <option value="Active" <?= ($s['account_status'] === 'Active') ? 'selected' : '' ?> class="text-success">Active</option>
                                <option value="Inactive" <?= ($s['account_status'] === 'Inactive') ? 'selected' : '' ?> class="text-danger">Inactive</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-bold text-muted small">Student Type</label>
                            <select name="student_type" class="form-select fw-bold shadow-none rounded-3 py-2" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" onchange="toggleSubjectPicker('editSubjectsBox<?= $s['id'] ?>', this.value)" required>
                                <option value="Regular" <?= ($s_type === 'Regular') ? 'selected' : '' ?>>Regular</option>
                                <option value="Irregular" <?= ($s_type === 'Irregular') ? 'selected' : '' ?>>Irregular</option>
                            </select>
                        </div>
                    </div>

                    <div id="editSubjectsBox<?= $s['id'] ?>" class="irregular-subjects-box mb-2" style="display: <?= ($s_type === 'Irregular') ? 'block' : 'none' ?>;">
                        <label class="form-label fw-bold small mb-2 d-block" style="color: #8c68cd;">
                            <i class="fas fa-book-open me-1"></i> Enrolled Subjects
                        </label>
                        <div class="row g-2">
                            <?php foreach ($active_subjects as $sub): ?>
                                <div class="col-6">
                                    <label class="subject-check-pill m-0">
                                        <input type="checkbox" name="enrolled_subjects[]" value="<?= htmlspecialchars($sub['subject_code']) ?>" class="form-check-input m-0" <?= in_array($sub['subject_code'], $s_subs) ? 'checked' : '' ?>>
                                        <span class="fw-bold text-main text-truncate" title="<?= htmlspecialchars($sub['subject_name'] ?? $sub['subject_code']) ?>">
                                            <?= htmlspecialchars($sub['subject_code']) ?>
                                        </span>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top-0 p-4 pt-0 bg-transparent">
                    <button type="button" class="btn border fw-bold px-4 rounded-pill" style="background-color: var(--bg-main); color: var(--text-main); border-color: var(--border-light) !important;" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="edit_student" class="btn btn-primary fw-bold shadow-sm px-4 rounded-pill"><i class="fas fa-save me-1"></i> Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endforeach; ?>

<script>
    function toggleSubjectPicker(boxId, typeVal) {
        const box = document.getElementById(boxId);
        if (box) {
            box.style.display = (typeVal === 'Irregular') ? 'block' : 'none';
        }
    }

    $(document).ready(function() {
        $('#studentsTable').DataTable({
            scrollX: true, 
            autoWidth: false,
            pageLength: 10,
            dom: '<"d-flex flex-column flex-md-row justify-content-between align-items-center mb-3 p-3 pb-0"f>rt<"d-flex flex-column flex-md-row justify-content-between align-items-center mt-3 p-3 pt-0"ip>',
            language: { 
                search: "", 
                searchPlaceholder: "Search student directory...",
                emptyTable: "No students registered yet."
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

    function deleteStudentAjax(id, studentName) {
        Swal.fire({
            title: 'Move to Trash Bin?',
            html: `Are you sure you want to delete <b class="text-danger">${studentName}</b>?<br>You can restore them later from the Trash Bin.`,
            icon: 'error',
            showCancelButton: true,
            confirmButtonColor: '#dc3545',
            cancelButtonColor: '#6c757d',
            confirmButtonText: '<i class="fas fa-trash-alt me-1"></i> Yes, delete student'
        }).then((result) => {
            if (result.isConfirmed) {
                const fd = new URLSearchParams(); 
                fd.append('ajax_delete', id);
                
                fetch('manage_students.php', { method: 'POST', body: fd })
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') { 
                        Toast.fire({ icon: 'success', title: 'Student moved to trash.' });
                        const row = document.getElementById('row-' + id);
                        row.style.opacity = '0';
                        setTimeout(() => row.remove(), 300);
                    }
                    else { Swal.fire('Error!', data.message, 'error'); }
                });
            }
        });
    }

    function resetAuthAjax(id, studentName) {
        Swal.fire({
            title: 'Reset Password?',
            html: `Are you sure you want to reset the password for <b class="text-warning">${studentName}</b>?<br>It will be securely changed back to the default <b>"123456"</b>.`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#f59e0b',
            cancelButtonColor: '#6c757d',
            confirmButtonText: '<i class="fas fa-key me-1"></i> Yes, reset password'
        }).then((result) => {
            if (result.isConfirmed) {
                const fd = new URLSearchParams(); 
                fd.append('ajax_reset', id);
                
                fetch('manage_students.php', { method: 'POST', body: fd })
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') { 
                        Swal.fire({
                            title: 'Password Reset!',
                            text: 'The password has been successfully reset to "123456".',
                            icon: 'success',
                            confirmButtonColor: '#198754'
                        }).then(() => {
                            window.location.reload();
                        });
                    }
                    else { Swal.fire('Error!', data.message, 'error'); }
                });
            }
        });
    }
</script>

<?php if($success): ?>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        Toast.fire({ icon: 'success', title: `<?= addslashes(strip_tags($success)) ?>` });
    });
</script>
<?php endif; ?>

<?php if($error): ?>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        Swal.fire({
            title: 'Action Failed',
            text: `<?= addslashes(strip_tags($error)) ?>`,
            icon: 'error',
            confirmButtonColor: '#dc3545'
        });
    });
</script>
<?php endif; ?>

<?php ob_end_flush(); include 'footer.php'; ?>