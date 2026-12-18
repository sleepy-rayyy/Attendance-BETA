<?php
ob_start();
require_once 'db_connect.php';

// 1. AUTOMATIC 30-DAY CLEANUP FOR ALL TABLES
try {
    $pdo->exec("DELETE FROM students WHERE deleted_at IS NOT NULL AND deleted_at < (NOW() - INTERVAL 30 DAY)");
    $pdo->exec("DELETE FROM attendance_sessions WHERE deleted_at IS NOT NULL AND deleted_at < (NOW() - INTERVAL 30 DAY)");
    $pdo->exec("DELETE FROM users WHERE deleted_at IS NOT NULL AND deleted_at < (NOW() - INTERVAL 30 DAY)");
    $pdo->exec("DELETE FROM student_warnings WHERE deleted_at IS NOT NULL AND deleted_at < (NOW() - INTERVAL 30 DAY)");
    $pdo->exec("DELETE FROM subjects WHERE deleted_at IS NOT NULL AND deleted_at < (NOW() - INTERVAL 30 DAY)");
} catch (PDOException $e) {}

// Helper to resolve readable label for audit logs before restoring or permanently deleting
function getTrashItemLabel($pdo, $type, $id) {
    try {
        if ($type === 'student') {
            $stmt = $pdo->prepare("SELECT CONCAT(student_name, ' (ID: ', COALESCE(student_id_number, 'N/A'), ')') FROM students WHERE id = ?");
            $stmt->execute([$id]);
            return $stmt->fetchColumn() ?: "Student #{$id}";
        } elseif ($type === 'session') {
            $stmt = $pdo->prepare("SELECT CONCAT(subject, ' (', term, ') on ', session_date) FROM attendance_sessions WHERE id = ?");
            $stmt->execute([$id]);
            return $stmt->fetchColumn() ?: "Session #{$id}";
        } elseif ($type === 'admin') {
            $stmt = $pdo->prepare("SELECT CONCAT(name, ' (@', username, ')') FROM users WHERE id = ?");
            $stmt->execute([$id]);
            return $stmt->fetchColumn() ?: "Admin #{$id}";
        } elseif ($type === 'warning') {
            $stmt = $pdo->prepare("SELECT CONCAT('Level ', w.warning_level, ' - ', w.warning_subject, ' for ', COALESCE(s.student_name, 'Unknown')) FROM student_warnings w LEFT JOIN students s ON w.student_id = s.id WHERE w.id = ?");
            $stmt->execute([$id]);
            return $stmt->fetchColumn() ?: "Warning #{$id}";
        } elseif ($type === 'subject') {
            $stmt = $pdo->prepare("SELECT CONCAT(subject_code, ' (', COALESCE(subject_name, ''), ')') FROM subjects WHERE id = ?");
            $stmt->execute([$id]);
            return $stmt->fetchColumn() ?: "Subject #{$id}";
        }
    } catch (Throwable $e) {}
    return ucfirst($type) . " #{$id}";
}

// Handle AJAX Restore Requests
if (isset($_POST['ajax_restore_type']) && isset($_POST['ajax_restore_id'])) {
    if (session_status() === PHP_SESSION_NONE) { session_start(); }
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json');
    
    $type = $_POST['ajax_restore_type'];
    $id = $_POST['ajax_restore_id'];
    $item_label = getTrashItemLabel($pdo, $type, $id);

    try {
        if ($type === 'student') {
            $pdo->prepare("UPDATE students SET deleted_at = NULL WHERE id = ?")->execute([$id]);
        } elseif ($type === 'session') {
            $pdo->prepare("UPDATE attendance_sessions SET deleted_at = NULL WHERE id = ?")->execute([$id]);
        } elseif ($type === 'admin') {
            $pdo->prepare("UPDATE users SET deleted_at = NULL WHERE id = ?")->execute([$id]);
        } elseif ($type === 'warning') {
            $pdo->prepare("UPDATE student_warnings SET deleted_at = NULL WHERE id = ?")->execute([$id]);
        } elseif ($type === 'subject') {
            $pdo->prepare("UPDATE subjects SET deleted_at = NULL WHERE id = ?")->execute([$id]);
        }

        logAudit($pdo, 'RESTORE', 'Trash Bin', "Restored {$type} record: '{$item_label}' back to active records.");

        echo json_encode(['status' => 'success']);
    } catch (PDOException $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit();
}

// Handle AJAX Permanent Delete Requests
if (isset($_POST['ajax_perm_type']) && isset($_POST['ajax_perm_id'])) {
    if (session_status() === PHP_SESSION_NONE) { session_start(); }
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json');
    
    $type = $_POST['ajax_perm_type'];
    $id = $_POST['ajax_perm_id'];
    $item_label = getTrashItemLabel($pdo, $type, $id);

    try {
        if ($type === 'student') {
            $pdo->prepare("DELETE FROM attendance WHERE student_id = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM students WHERE id = ?")->execute([$id]);
        } elseif ($type === 'session') {
            $pdo->prepare("DELETE FROM attendance_sessions WHERE id = ?")->execute([$id]);
        } elseif ($type === 'admin') {
            $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$id]);
        } elseif ($type === 'warning') {
            $pdo->prepare("DELETE FROM student_warnings WHERE id = ?")->execute([$id]);
        } elseif ($type === 'subject') {
            $pdo->prepare("DELETE FROM subjects WHERE id = ?")->execute([$id]);
        }

        logAudit($pdo, 'PERMANENT_DELETE', 'Trash Bin', "Permanently erased {$type} record: '{$item_label}' from database.");

        echo json_encode(['status' => 'success']);
    } catch (PDOException $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit();
}

include 'header.php';
if (!isset($_SESSION['admin_id'])) { header("Location: index.php"); exit(); }

$trashed_students = $pdo->query("SELECT id, student_id_number as identifier, student_name as title, 'student' as type, deleted_at, DATEDIFF(NOW(), deleted_at) as days_in_trash FROM students WHERE deleted_at IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC);
$trashed_sessions = $pdo->query("SELECT id, CONCAT(subject, ' (', term, ')') as identifier, session_date as title, 'session' as type, deleted_at, DATEDIFF(NOW(), deleted_at) as days_in_trash FROM attendance_sessions WHERE deleted_at IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC);
$trashed_admins = $pdo->query("SELECT id, username as identifier, name as title, 'admin' as type, deleted_at, DATEDIFF(NOW(), deleted_at) as days_in_trash FROM users WHERE deleted_at IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC);

$trashed_warnings = $pdo->query("
    SELECT w.id, CONCAT('Level ', w.warning_level, ' - ', w.warning_subject) as identifier, s.student_name as title, 'warning' as type, w.deleted_at, DATEDIFF(NOW(), w.deleted_at) as days_in_trash 
    FROM student_warnings w 
    JOIN students s ON w.student_id = s.id 
    WHERE w.deleted_at IS NOT NULL
")->fetchAll(PDO::FETCH_ASSOC);

$trashed_subjects = $pdo->query("
    SELECT sub.id, sub.subject_code as identifier, sem.semester_name as title, 'subject' as type, sub.deleted_at, DATEDIFF(NOW(), sub.deleted_at) as days_in_trash 
    FROM subjects sub 
    JOIN semesters sem ON sub.semester_id = sem.id 
    WHERE sub.deleted_at IS NOT NULL
")->fetchAll(PDO::FETCH_ASSOC);

$all_trash = array_merge($trashed_students, $trashed_sessions, $trashed_admins, $trashed_warnings, $trashed_subjects);
usort($all_trash, function($a, $b) {
    return strtotime($b['deleted_at']) - strtotime($a['deleted_at']);
});
?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<style>
    .type-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 0.75rem;
        font-weight: 700;
        padding: 6px 12px;
        border-radius: 50rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    
    .table-wrapper {
        border: 1px solid var(--border-light);
        border-radius: 12px;
        background-color: var(--bg-card);
        overflow: hidden;
    }
    
    .dataTables_wrapper .dataTables_filter input {
        border-radius: 20px;
        padding: 5px 15px;
        border: 1px solid var(--border-light);
        background-color: var(--input-bg);
        color: var(--text-main);
    }
    @media (max-width: 768px) {
        .dataTables_wrapper .dataTables_filter { text-align: center; margin-bottom: 15px; }
        .dataTables_wrapper .dataTables_filter input { width: 100%; }
        .action-buttons { flex-direction: column; width: 100%; }
        .action-buttons button { width: 100%; }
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
    <div class="row mt-4">
        <div class="col-12">
            <div class="card dashboard-card p-4 p-md-5 border-top border-4 border-danger rounded-4 shadow-sm bg-card">
                
                <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
                    <div>
                        <h4 class="text-danger fw-bold mb-1"><i class="fas fa-trash-alt me-2"></i> Central Trash Bin</h4>
                        <p class="text-muted small mb-0">Records are securely stored here and <strong>automatically permanently purged after 30 days</strong>.</p>
                    </div>
                </div>
                
                <div class="table-wrapper shadow-sm">
                    <div class="table-responsive p-0 m-0">
                        <table class="table table-hover align-middle text-main mb-0 w-100 text-nowrap" id="trashTable">
                            <thead style="background-color: var(--sidebar-bg); color: #fff;">
                                <tr>
                                    <th class="border-0 py-3 px-4">Record Type</th>
                                    <th class="border-0 py-3">Details</th>
                                    <th class="border-0 py-3">Deleted Date</th>
                                    <th class="border-0 py-3 text-center">Countdown</th>
                                    <th class="border-0 py-3 text-center">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($all_trash) > 0): ?>
                                    <?php foreach($all_trash as $t): 
                                        $days_left = max(0, 30 - $t['days_in_trash']);
                                        $js_title = addslashes(htmlspecialchars($t['title']));
                                        
                                        $badge_class = 'bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25';
                                        $icon = 'fa-file';
                                        
                                        if ($t['type'] === 'student') { 
                                            $badge_class = 'bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25'; 
                                            $icon = 'fa-user-graduate'; 
                                        } elseif ($t['type'] === 'session') { 
                                            $badge_class = 'bg-info bg-opacity-10 text-info border border-info border-opacity-25'; 
                                            $icon = 'fa-satellite-dish'; 
                                        } elseif ($t['type'] === 'admin') { 
                                            $badge_class = 'bg-dark bg-opacity-10 text-main border border-dark border-opacity-25'; 
                                            $icon = 'fa-user-shield'; 
                                        } elseif ($t['type'] === 'warning') { 
                                            $badge_class = 'bg-warning bg-opacity-10 text-warning border border-warning border-opacity-50'; 
                                            $icon = 'fa-exclamation-triangle'; 
                                        } elseif ($t['type'] === 'subject') { 
                                            $badge_class = 'bg-success bg-opacity-10 text-success border border-success border-opacity-25'; 
                                            $icon = 'fa-book'; 
                                        }
                                        
                                        $countdown_class = 'bg-success bg-opacity-10 text-success border-success border-opacity-25';
                                        if ($days_left <= 5) {
                                            $countdown_class = 'bg-danger text-white shadow-sm';
                                        } elseif ($days_left <= 15) {
                                            $countdown_class = 'bg-warning text-dark shadow-sm';
                                        }
                                    ?>
                                    <tr id="trash-row-<?= $t['type'] ?>-<?= $t['id'] ?>" style="border-bottom: 1px solid var(--border-light);">
                                        <td class="px-4 py-3">
                                            <span class="type-badge <?= $badge_class ?>">
                                                <i class="fas <?= $icon ?>"></i> <?= htmlspecialchars($t['type']) ?>
                                            </span>
                                        </td>
                                        
                                        <td>
                                            <div class="fw-bold"><?= htmlspecialchars($t['title']) ?></div>
                                            <div class="text-muted small fw-semibold"><?= htmlspecialchars($t['identifier']) ?></div>
                                        </td>
                                        
                                        <td class="text-muted fw-medium">
                                            <?= date('M d, Y', strtotime($t['deleted_at'])) ?><br>
                                            <small><i class="far fa-clock"></i> <?= date('h:i A', strtotime($t['deleted_at'])) ?></small>
                                        </td>
                                        
                                        <td class="text-center">
                                            <span class="badge <?= $countdown_class ?> px-3 py-2 rounded-pill" style="font-size: 0.8rem;">
                                                <i class="fas fa-hourglass-half me-1"></i> <?= $days_left ?> Days Left
                                            </span>
                                        </td>
                                        
                                        <td class="text-center">
                                            <div class="d-flex gap-2 justify-content-center action-buttons">
                                                <button type="button" class="btn btn-sm btn-success fw-bold rounded-pill shadow-sm px-3" onclick="restoreItem('<?= $t['type'] ?>', <?= $t['id'] ?>, '<?= $js_title ?>')">
                                                    <i class="fas fa-trash-restore me-1"></i> Restore
                                                </button>
                                                <button type="button" class="btn btn-sm btn-outline-danger fw-bold rounded-pill shadow-sm px-3" onclick="permanentDeleteItem('<?= $t['type'] ?>', <?= $t['id'] ?>, '<?= $js_title ?>')">
                                                    <i class="fas fa-times me-1"></i> Delete
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>

<script>
    $(document).ready(function() {
        $('#trashTable').DataTable({
            destroy: true,
            pageLength: 10,
            order: [[2, "desc"]],
            dom: '<"d-flex flex-column flex-md-row justify-content-between align-items-center mb-3 px-3 pt-3"f>rt<"d-flex flex-column flex-md-row justify-content-between align-items-center mt-3 px-3 pb-3"ip>',
            language: { 
                search: "", 
                searchPlaceholder: "Search trash bin...",
                emptyTable: "Trash bin is empty! No deleted records found."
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

    function restoreItem(type, id, itemName) {
        Swal.fire({
            title: 'Restore Record?',
            html: `Are you sure you want to restore <b class="text-success">${itemName}</b> to the active database?`,
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#198754',
            cancelButtonColor: '#6c757d',
            confirmButtonText: '<i class="fas fa-trash-restore me-1"></i> Yes, restore it'
        }).then((result) => {
            if (result.isConfirmed) {
                const formData = new URLSearchParams();
                formData.append('ajax_restore_type', type);
                formData.append('ajax_restore_id', id);

                fetch('<?= basename($_SERVER['PHP_SELF']) ?>', { method: 'POST', body: formData })
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') {
                        Toast.fire({ icon: 'success', title: 'Record successfully restored!' });
                        const row = document.getElementById(`trash-row-${type}-${id}`);
                        if (row) {
                            row.style.transition = 'opacity 0.4s ease';
                            row.style.opacity = '0';
                            setTimeout(() => { 
                                if ($.fn.DataTable.isDataTable('#trashTable')) {
                                    $('#trashTable').DataTable().row($(row)).remove().draw();
                                } else {
                                    row.remove(); 
                                }
                            }, 400);
                        }
                    } else { Swal.fire('Error!', data.message, 'error'); }
                })
                .catch(err => {
                    console.error(err);
                    Swal.fire('Error!', 'A network error occurred. Please try again.', 'error');
                });
            }
        });
    }

    function permanentDeleteItem(type, id, itemName) {
        Swal.fire({
            title: 'Permanent Deletion',
            html: `Are you sure you want to permanently erase <b class="text-danger">${itemName}</b>?<br>This action <b>cannot</b> be undone.`,
            icon: 'error',
            showCancelButton: true,
            confirmButtonColor: '#dc3545',
            cancelButtonColor: '#6c757d',
            confirmButtonText: '<i class="fas fa-skull-crossbones me-1"></i> Erase Forever'
        }).then((result) => {
            if (result.isConfirmed) {
                const formData = new URLSearchParams();
                formData.append('ajax_perm_type', type);
                formData.append('ajax_perm_id', id);

                fetch('<?= basename($_SERVER['PHP_SELF']) ?>', { method: 'POST', body: formData })
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') {
                        Toast.fire({ icon: 'success', title: 'Record permanently erased.' });
                        const row = document.getElementById(`trash-row-${type}-${id}`);
                        if (row) {
                            row.style.transition = 'opacity 0.4s ease';
                            row.style.opacity = '0';
                            setTimeout(() => { 
                                if ($.fn.DataTable.isDataTable('#trashTable')) {
                                    $('#trashTable').DataTable().row($(row)).remove().draw();
                                } else {
                                    row.remove(); 
                                }
                            }, 400);
                        }
                    } else { Swal.fire('Error!', data.message, 'error'); }
                })
                .catch(err => {
                    console.error(err);
                    Swal.fire('Error!', 'A network error occurred. Please try again.', 'error');
                });
            }
        });
    }
</script>

<?php ob_end_flush(); include 'footer.php'; ?>