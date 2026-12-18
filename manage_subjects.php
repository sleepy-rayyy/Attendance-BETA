<?php
ob_start();
require_once 'db_connect.php';
include 'header.php';
if (!isset($_SESSION['admin_id'])) { header("Location: index.php"); exit(); }

$success = ''; $error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // 1. Update Active Semester
    if (isset($_POST['set_active_semester'])) {
        $sem_id = $_POST['semester_id'];
        $pdo->query("UPDATE semesters SET is_active = 0");
        $pdo->prepare("UPDATE semesters SET is_active = 1 WHERE id = ?")->execute([$sem_id]);

        $sem_name = $pdo->query("SELECT semester_name FROM semesters WHERE id = " . (int)$sem_id)->fetchColumn();
        logAudit($pdo, 'UPDATE', 'Subjects & Terms', "Changed Active Semester to '{$sem_name}'.");

        $success = "Active Semester updated successfully!";
    }
    
    // 2. Update Active Term & Auto-Connect to Guest Visibility
    if (isset($_POST['set_active_term'])) {
        $term_name = $_POST['term_name'];
        $pdo->query("UPDATE term_settings SET is_active = 0");
        $pdo->prepare("UPDATE term_settings SET is_active = 1 WHERE term_name = ?")->execute([$term_name]);
        $pdo->prepare("UPDATE term_settings SET is_visible = 1 WHERE term_name = ?")->execute([$term_name]);

        logAudit($pdo, 'UPDATE', 'Subjects & Terms', "Set Active Term to '{$term_name}' and enabled guest portal visibility.");
        
        $success = "Active Term set to <b>$term_name</b> (and automatically enabled for guest viewing)!";
    }

    // 3. Manual Guest Viewer Term Visibility Toggles
    if (isset($_POST['update_guest_visibility'])) {
        $pdo->query("UPDATE term_settings SET is_visible = 0");
        $visible_list = $_POST['visible_terms'] ?? [];
        if (!empty($visible_list)) {
            foreach ($visible_list as $t) {
                $pdo->prepare("UPDATE term_settings SET is_visible = 1 WHERE term_name = ?")->execute([$t]);
            }
        }
        $vis_label = !empty($visible_list) ? implode(', ', $visible_list) : 'None';
        logAudit($pdo, 'UPDATE', 'Subjects & Terms', "Updated Guest Viewer Term Visibility to: {$vis_label}.");

        $success = "Guest Viewer Term Visibility updated manually!";
    }

    // 4. Add New Subject
    if (isset($_POST['add_subject'])) {
        $semester_id = $_POST['target_semester'];
        $subject_name = trim($_POST['subject_name']);
        $subject_code = strtoupper(trim($_POST['subject_code']));
        
        $check = $pdo->prepare("SELECT id FROM subjects WHERE semester_id = ? AND subject_code = ? AND deleted_at IS NULL");
        $check->execute([$semester_id, $subject_code]);
        
        if ($check->rowCount() > 0) {
            $error = "Subject code <b>$subject_code</b> already exists in this semester.";
        } else {
            $pdo->prepare("INSERT INTO subjects (semester_id, subject_name, subject_code) VALUES (?, ?, ?)")
                ->execute([$semester_id, $subject_name, $subject_code]);
            $sem_name = $pdo->query("SELECT semester_name FROM semesters WHERE id = " . (int)$semester_id)->fetchColumn();
            logAudit($pdo, 'CREATE', 'Subjects & Terms', "Created subject '{$subject_code}' ({$subject_name}) under {$sem_name}.");

            $success = "Subject <b>$subject_code</b> added successfully!";
        }
    }

    // 5. UPDATE EXISTING SUBJECT
    if (isset($_POST['update_subject'])) {
        $subj_id = $_POST['subject_id'];
        $subject_name = trim($_POST['subject_name']);
        $subject_code = strtoupper(trim($_POST['subject_code']));

        $pdo->prepare("UPDATE subjects SET subject_name = ?, subject_code = ? WHERE id = ?")
            ->execute([$subject_name, $subject_code, $subj_id]);
        logAudit($pdo, 'UPDATE', 'Subjects & Terms', "Updated subject ID #{$subj_id} to '{$subject_code}' ({$subject_name}).");

        $success = "Subject <b>$subject_code</b> successfully updated!";
    }

    // 6. SOFT Delete Subject (Moves to Trash Can)
    if (isset($_POST['delete_subject'])) {
        $subj_id = $_POST['delete_subject_id'];
        $sub_info = $pdo->query("SELECT subject_code, subject_name FROM subjects WHERE id = " . (int)$subj_id)->fetch(PDO::FETCH_ASSOC);
        $pdo->prepare("UPDATE subjects SET deleted_at = NOW() WHERE id = ?")->execute([$subj_id]);
        
        $sub_label = $sub_info ? "{$sub_info['subject_code']} ({$sub_info['subject_name']})" : "ID #{$subj_id}";
        logAudit($pdo, 'DELETE', 'Subjects & Terms', "Moved subject '{$sub_label}' to the Trash Can.");

        $success = "Subject successfully moved to the Trash Can.";
    }
}

$semesters = $pdo->query("SELECT * FROM semesters")->fetchAll(PDO::FETCH_ASSOC);
$terms = $pdo->query("SELECT * FROM term_settings")->fetchAll(PDO::FETCH_ASSOC);
?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<style>
    [data-theme="dark"] .swal2-popup {
        background-color: var(--bg-card) !important;
        color: var(--text-main) !important;
    }
    [data-theme="dark"] .swal2-title, [data-theme="dark"] .swal2-content, [data-theme="dark"] .swal2-html-container {
        color: var(--text-main) !important;
    }
</style>

<div class="container-fluid px-4 mb-5 mt-4">
    <div class="mb-4">
        <h2 class="fw-bold text-primary"><i class="fas fa-cogs me-2"></i> System Configuration</h2>
        <p class="text-muted">Manage active semesters, grading terms, guest visibility, and curriculum subjects in a unified control center.</p>
    </div>

    <div class="row g-4 mb-4">
        <!-- Active Semester Card -->
        <div class="col-lg-4">
            <div class="card dashboard-card p-4 border-top border-4 border-primary h-100 rounded-4 bg-card shadow-sm">
                <h5 class="fw-bold mb-3 text-main"><i class="fas fa-calendar-alt text-primary me-2"></i> Active Semester</h5>
                <p class="text-muted small">Select the current academic semester for attendance and reporting.</p>
                <form method="POST" class="d-flex flex-column justify-content-between h-100">
                    <div class="d-flex flex-column gap-2 mb-3">
                        <?php foreach($semesters as $sem): ?>
                            <div class="form-check fs-5">
                                <input class="form-check-input shadow-none" type="radio" name="semester_id" value="<?= $sem['id'] ?>" id="sem_<?= $sem['id'] ?>" <?= $sem['is_active'] ? 'checked' : '' ?>>
                                <label class="form-check-label fw-bold fs-6 <?= $sem['is_active'] ? 'text-primary' : 'text-main' ?>" for="sem_<?= $sem['id'] ?>">
                                    <?= htmlspecialchars($sem['semester_name']) ?>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="submit" name="set_active_semester" class="btn btn-primary w-100 fw-bold mt-3 rounded-pill shadow-sm py-2">Set Semester</button>
                </form>
            </div>
        </div>

        <!-- Active Term Card -->
        <div class="col-lg-4">
            <div class="card dashboard-card p-4 border-top border-4 border-success h-100 rounded-4 bg-card shadow-sm">
                <h5 class="fw-bold mb-3 text-main"><i class="fas fa-layer-group text-success me-2"></i> Active Term</h5>
                <p class="text-muted small">Sets the active grading period and auto-unlocks it for students.</p>
                <form method="POST" class="d-flex flex-column justify-content-between h-100">
                    <div class="d-flex flex-column gap-2 mb-3">
                        <?php foreach($terms as $t): ?>
                            <div class="form-check fs-5">
                                <input class="form-check-input shadow-none" type="radio" name="term_name" value="<?= htmlspecialchars($t['term_name']) ?>" id="term_<?= htmlspecialchars($t['term_name']) ?>" <?= $t['is_active'] ? 'checked' : '' ?>>
                                <label class="form-check-label fw-bold fs-6 <?= $t['is_active'] ? 'text-success' : 'text-main' ?>" for="term_<?= htmlspecialchars($t['term_name']) ?>">
                                    <?= htmlspecialchars($t['term_name']) ?>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="submit" name="set_active_term" class="btn btn-success w-100 fw-bold mt-3 rounded-pill shadow-sm py-2">Set Active Term</button>
                </form>
            </div>
        </div>

        <!-- Guest Viewer Term Visibility Card -->
        <div class="col-lg-4">
            <div class="card dashboard-card p-4 border-top border-4 border-warning h-100 rounded-4 bg-card shadow-sm">
                <h5 class="fw-bold mb-3 text-main"><i class="fas fa-eye text-warning me-2"></i> Guest Viewer Term Visibility</h5>
                <p class="text-muted small">Manually toggle terms visible on the student portal.</p>
                <form method="POST" class="d-flex flex-column justify-content-between h-100">
                    <div class="d-flex flex-column gap-2 mb-3">
                        <?php foreach($terms as $t): ?>
                            <div class="form-check form-switch fs-5">
                                <input class="form-check-input shadow-none" type="checkbox" name="visible_terms[]" value="<?= htmlspecialchars($t['term_name']) ?>" id="vis_<?= htmlspecialchars($t['term_name']) ?>" <?= $t['is_visible'] ? 'checked' : '' ?>>
                                <label class="form-check-label fw-bold fs-6 text-main" for="vis_<?= htmlspecialchars($t['term_name']) ?>">
                                    <?= htmlspecialchars($t['term_name']) ?>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="submit" name="update_guest_visibility" class="btn btn-warning fw-bold w-100 text-dark mt-3 rounded-pill shadow-sm py-2">Save Manual Visibility</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Subject Curriculum Management -->
    <div class="row g-4">
        <div class="col-12">
            <div class="card dashboard-card p-4 p-md-5 border-top border-4 border-info rounded-4 bg-card shadow-sm">
                <h5 class="fw-bold mb-2 text-main"><i class="fas fa-book text-info me-2"></i> Subject Curriculum Management</h5>
                <p class="text-muted small mb-4">Add, organize, update, or remove subjects categorized under First and Second Semesters.</p>
                
                <form method="POST" class="row g-3 mb-4 p-4 rounded-4 shadow-sm" style="background-color: var(--bg-main); border: 1px solid var(--border-light);">
                    <div class="col-md-3">
                        <label class="form-label fw-bold small text-muted">Assign to Semester</label>
                        <select name="target_semester" class="form-select shadow-none rounded-3 py-2" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" required>
                            <?php foreach($semesters as $sem): ?>
                                <option value="<?= $sem['id'] ?>"><?= htmlspecialchars($sem['semester_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold small text-muted">Subject Name</label>
                        <input type="text" name="subject_name" class="form-control shadow-none rounded-3 py-2" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" placeholder="Ex. Information Management" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold small text-muted">Subject Code</label>
                        <input type="text" name="subject_code" class="form-control shadow-none rounded-3 py-2" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" placeholder="Ex. IM101" required>
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <button type="submit" name="add_subject" class="btn btn-info text-white w-100 fw-bold rounded-pill shadow-sm py-2"><i class="fas fa-plus me-1"></i> Add Subject</button>
                    </div>
                </form>

                <ul class="nav nav-pills mb-3 gap-2" id="pills-tab" role="tablist">
                    <?php $first = true; foreach($semesters as $sem): ?>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link fw-bold rounded-pill px-4 <?= $first ? 'active' : '' ?>" id="tab-<?= $sem['id'] ?>" data-bs-toggle="pill" data-bs-target="#content-<?= $sem['id'] ?>" type="button">
                                <?= htmlspecialchars($sem['semester_name']) ?>
                            </button>
                        </li>
                    <?php $first = false; endforeach; ?>
                </ul>

                <div class="tab-content" id="pills-tabContent">
                    <?php $first = true; foreach($semesters as $sem): 
                        $stmt = $pdo->prepare("SELECT * FROM subjects WHERE semester_id = ? AND deleted_at IS NULL ORDER BY subject_code ASC");
                        $stmt->execute([$sem['id']]);
                        $subs = $stmt->fetchAll();
                    ?>
                        <div class="tab-pane fade <?= $first ? 'show active' : '' ?>" id="content-<?= $sem['id'] ?>">
                            <div class="table-responsive rounded-4 shadow-sm" style="border: 1px solid var(--border-light);">
                                <table class="table table-hover mb-0 align-middle text-main">
                                    <thead style="background-color: var(--bg-main); color: var(--text-muted); font-size: 0.85rem; letter-spacing: 0.5px;">
                                        <tr>
                                            <th class="ps-4 py-3 border-0 text-muted">Subject Name</th>
                                            <th class="py-3 border-0 text-muted">Subject Code</th>
                                            <th class="pe-4 py-3 border-0 text-center text-muted" style="width: 220px;">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if(count($subs) > 0): ?>
                                            <?php foreach($subs as $s): 
                                                $js_sub_code = addslashes(htmlspecialchars($s['subject_code']));
                                            ?>
                                                <tr style="border-bottom: 1px solid var(--border-light);" id="subject-row-<?= $s['id'] ?>">
                                                    <td class="fw-bold text-start ps-4 text-main"><?= htmlspecialchars($s['subject_name'] ?? 'N/A') ?></td>
                                                    <td class="fw-bold text-primary"><?= htmlspecialchars($s['subject_code']) ?></td>
                                                    <td class="pe-4 text-center">
                                                        <div class="d-flex justify-content-center gap-2">
                                                            <button type="button" class="btn btn-sm border text-primary fw-bold shadow-sm rounded-pill px-3" style="background-color: var(--bg-main); border-color: var(--border-light) !important;" 
                                                                    data-id="<?= $s['id'] ?>" 
                                                                    data-name="<?= htmlspecialchars($s['subject_name'] ?? '') ?>" 
                                                                    data-code="<?= htmlspecialchars($s['subject_code']) ?>" 
                                                                    data-bs-toggle="modal" data-bs-target="#editSubjectModal">
                                                                <i class="fas fa-edit me-1"></i> Edit
                                                            </button>
                                                            <button type="button" class="btn btn-sm border text-danger fw-bold shadow-sm rounded-pill px-3" style="background-color: var(--bg-main); border-color: var(--border-light) !important;" onclick="trashSubjectAjax(<?= $s['id'] ?>, '<?= $js_sub_code ?>')">
                                                                <i class="fas fa-trash me-1"></i> Trash
                                                            </button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <tr><td colspan="3" class="text-muted py-5 text-center">No active subjects found in this semester.</td></tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php $first = false; endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- EDIT SUBJECT MODAL -->
<div class="modal fade" id="editSubjectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow-lg border-0 rounded-4 bg-card text-main">
            <form method="POST">
                <div class="modal-header bg-primary text-white border-0 p-4 rounded-top-4">
                    <h5 class="modal-title fw-bold"><i class="fas fa-edit me-2"></i> Edit Subject Details</h5>
                    <button type="button" class="btn-close btn-close-white shadow-none" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <input type="hidden" name="subject_id" id="edit_subject_id">
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Subject Name</label>
                        <input type="text" name="subject_name" id="edit_subject_name" class="form-control shadow-none rounded-3 py-2" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Subject Code</label>
                        <input type="text" name="subject_code" id="edit_subject_code" class="form-control shadow-none rounded-3 py-2" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" required>
                    </div>
                </div>
                <div class="modal-footer border-top-0 p-4 pt-0 bg-transparent">
                    <button type="button" class="btn border fw-bold px-4 rounded-pill shadow-none" style="background-color: var(--bg-main); color: var(--text-main); border-color: var(--border-light) !important;" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="update_subject" class="btn btn-primary fw-bold px-4 rounded-pill shadow-sm"><i class="fas fa-save me-1"></i> Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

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
        const editSubjectModal = document.getElementById('editSubjectModal');
        if (editSubjectModal) {
            editSubjectModal.addEventListener('show.bs.modal', function(event) {
                const button = event.relatedTarget;
                document.getElementById('edit_subject_id').value = button.getAttribute('data-id');
                document.getElementById('edit_subject_name').value = button.getAttribute('data-name');
                document.getElementById('edit_subject_code').value = button.getAttribute('data-code');
            });
        }
    });

    function trashSubjectAjax(id, subjectCode) {
        Swal.fire({
            title: 'Move to Trash Bin?',
            html: `Are you sure you want to move <b class="text-danger">${subjectCode}</b> to the Trash Can?<br>You can restore it later if needed.`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc3545',
            cancelButtonColor: '#6c757d',
            confirmButtonText: '<i class="fas fa-trash me-1"></i> Yes, move to trash'
        }).then((result) => {
            if (result.isConfirmed) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = '';
                
                const inputId = document.createElement('input');
                inputId.type = 'hidden';
                inputId.name = 'delete_subject_id';
                inputId.value = id;
                
                const inputSubmit = document.createElement('input');
                inputSubmit.type = 'hidden';
                inputSubmit.name = 'delete_subject';
                inputSubmit.value = '1';
                
                form.appendChild(inputId);
                form.appendChild(inputSubmit);
                document.body.appendChild(form);
                form.submit();
            }
        });
    }
</script>

<?php if($success): ?>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        Toast.fire({ icon: 'success', title: `<?= strip_tags($success) ?>` });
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