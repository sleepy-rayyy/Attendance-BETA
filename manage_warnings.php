<?php
ob_start();
require_once 'db_connect.php';

// Handle AJAX Clearing / Deleting Warning
if (isset($_POST['ajax_clear'])) {
    if (session_status() === PHP_SESSION_NONE) { session_start(); }
    ob_clean();
    header('Content-Type: application/json');
    
    $warning_id = $_POST['ajax_clear'];
    try {
        $w_stmt = $pdo->prepare("
            SELECT w.warning_level, w.warning_subject, s.student_name 
            FROM student_warnings w 
            LEFT JOIN students s ON w.student_id = s.id 
            WHERE w.id = ?
        ");
        $w_stmt->execute([$warning_id]);
        $w_info = $w_stmt->fetch(PDO::FETCH_ASSOC);

        $pdo->prepare("UPDATE student_warnings SET deleted_at = NOW() WHERE id = ?")->execute([$warning_id]);

        $w_label = $w_info 
            ? "Level {$w_info['warning_level']} warning ({$w_info['warning_subject']}) for '{$w_info['student_name']}'" 
            : "Warning ID #{$warning_id}";
        logAudit($pdo, 'DELETE', 'Warnings', "Pardoned and moved {$w_label} to Trash Bin.");

        echo json_encode(['status' => 'success']);
    } catch (PDOException $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit();
}

include 'header.php';
if (!isset($_SESSION['admin_id'])) { header("Location: index.php"); exit(); }

$success = ''; $error = '';

// FETCH ACTIVE SEMESTER AND DYNAMIC SUBJECTS
$active_semester = $pdo->query("SELECT semester_name FROM semesters WHERE is_active = 1")->fetchColumn();
$stmt_sub = $pdo->prepare("SELECT subject_code FROM subjects JOIN semesters ON subjects.semester_id = semesters.id WHERE semesters.is_active = 1 AND subjects.deleted_at IS NULL ORDER BY subject_code ASC");
$stmt_sub->execute();
$subjects = $stmt_sub->fetchAll(PDO::FETCH_COLUMN);

$tz = new DateTimeZone('Asia/Manila');
$dt = new DateTime('now', $tz);
$default_date = $dt->format('Y-m-d');
$default_time = $dt->format('H:i');

// Handle Assigning Warnings
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['assign_warning'])) {
    $student_id = $_POST['student_id'];
    $level = (int)$_POST['warning_level'];
    $subject = $_POST['warning_subject'];
    $w_date = $_POST['warning_date'];
    $w_time = $_POST['warning_time'];
    $message = trim($_POST['warning_message']);
    
    if ($level > 0 && !empty($student_id)) {
        try {
            $stmt = $pdo->prepare("INSERT INTO student_warnings (student_id, warning_level, warning_subject, warning_message, warning_date, warning_time) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$student_id, $level, $subject, $message, $w_date, $w_time]);

            $st_stmt = $pdo->prepare("SELECT student_name FROM students WHERE id = ?");
            $st_stmt->execute([$student_id]);
            $st_name = $st_stmt->fetchColumn() ?: "Student #{$student_id}";

            logAudit($pdo, 'CREATE', 'Warnings', "Issued Level {$level} warning ({$subject}) to '{$st_name}' for incident on {$w_date} at {$w_time}.");

            $success = "Official disciplinary warning has been issued and logged.";
        } catch (PDOException $e) {
            $error = "Error issuing warning: " . $e->getMessage();
        }
    } else {
        $error = "Please select a valid student and warning level.";
    }
}

$all_students = $pdo->query("SELECT id, student_name, student_id_number FROM students WHERE deleted_at IS NULL ORDER BY student_name ASC")->fetchAll(PDO::FETCH_ASSOC);

$warned_students = $pdo->query("
    SELECT w.*, s.student_name, s.student_id_number 
    FROM student_warnings w 
    JOIN students s ON w.student_id = s.id 
    WHERE w.deleted_at IS NULL 
    ORDER BY w.warning_date DESC, w.id DESC
")->fetchAll(PDO::FETCH_ASSOC);

$count_lvl1 = 0; $count_lvl2 = 0; $count_lvl3 = 0;
foreach($warned_students as $w) {
    if($w['warning_level'] == 1) $count_lvl1++;
    if($w['warning_level'] == 2) $count_lvl2++;
    if($w['warning_level'] >= 3) $count_lvl3++;
}
$total_warnings = count($warned_students);
?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<style>
    .metric-card {
        background-color: var(--bg-card) !important;
        color: var(--text-main) !important;
        border: 1px solid var(--border-light) !important;
        transition: transform 0.2s ease, box-shadow 0.2s ease;
        border-radius: 12px;
    }
    .metric-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 8px 20px rgba(0,0,0,0.06);
    }
    .badge-soft-warning { background-color: rgba(245, 158, 11, 0.15); color: #d97706; border: 1px solid rgba(245, 158, 11, 0.3); }
    .badge-soft-danger { background-color: rgba(239, 68, 68, 0.15); color: #dc2626; border: 1px solid rgba(239, 68, 68, 0.3); }
    .badge-soft-dark { background-color: rgba(30, 41, 59, 0.15); color: #1e293b; border: 1px solid rgba(30, 41, 59, 0.3); }
    
    [data-theme="dark"] .badge-soft-dark { background-color: rgba(255, 255, 255, 0.1); color: #f8fafc; border: 1px solid rgba(255, 255, 255, 0.2); }

    [data-theme="dark"] .swal2-popup {
        background-color: var(--bg-card) !important;
        color: var(--text-main) !important;
    }
    [data-theme="dark"] .swal2-title, [data-theme="dark"] .swal2-content, [data-theme="dark"] .swal2-html-container {
        color: var(--text-main) !important;
    }
</style>

<div class="container-fluid px-4 mb-5">
    
    <div class="d-flex justify-content-between align-items-center mt-4 mb-4 flex-wrap gap-3">
        <div>
            <h2 class="mb-0 fw-bold text-main">Warning & Penalty Management</h2>
            <p class="text-muted small mb-0">Monitor policy violations, issue strikes, and manage account locks.</p>
        </div>
        <button class="btn btn-warning fw-bold text-dark px-4 shadow-sm rounded-pill" data-bs-toggle="modal" data-bs-target="#issueWarningModal">
            <i class="fas fa-plus-circle me-1"></i> Issue New Warning
        </button>
    </div>

    <!-- METRIC CARDS -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card metric-card p-3 h-100 border-start border-4 border-primary">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-muted fw-bold mb-1">Total Active</h6>
                        <h3 class="mb-0 fw-bold text-primary"><?= $total_warnings ?></h3>
                    </div>
                    <div class="d-flex align-items-center justify-content-center bg-primary bg-opacity-10 rounded-circle text-primary flex-shrink-0" style="width: 48px; height: 48px;"><i class="fas fa-list-alt fs-5"></i></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card metric-card p-3 h-100 border-start border-4 border-warning">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-muted fw-bold mb-1">Level 1 Strikes</h6>
                        <h3 class="mb-0 fw-bold text-warning"><?= $count_lvl1 ?></h3>
                    </div>
                    <div class="d-flex align-items-center justify-content-center bg-warning bg-opacity-10 rounded-circle text-warning flex-shrink-0" style="width: 48px; height: 48px;"><i class="fas fa-exclamation fs-5"></i></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card metric-card p-3 h-100 border-start border-4 border-danger">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-muted fw-bold mb-1">Level 2 Strikes</h6>
                        <h3 class="mb-0 fw-bold text-danger"><?= $count_lvl2 ?></h3>
                    </div>
                    <div class="d-flex align-items-center justify-content-center bg-danger bg-opacity-10 rounded-circle text-danger flex-shrink-0" style="width: 48px; height: 48px;"><i class="fas fa-exclamation-triangle fs-5"></i></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card metric-card p-3 h-100 border-start border-4 border-dark">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-muted fw-bold mb-1">Suspended / Locked</h6>
                        <h3 class="mb-0 fw-bold text-dark" style="color: var(--text-main) !important;"><?= $count_lvl3 ?></h3>
                    </div>
                    <div class="d-flex align-items-center justify-content-center bg-secondary bg-opacity-10 rounded-circle text-secondary flex-shrink-0" style="width: 48px; height: 48px;"><i class="fas fa-ban fs-5"></i></div>
                </div>
            </div>
        </div>
    </div>

    <!-- MAIN DATA TABLE -->
    <div class="card dashboard-card border-0 shadow-sm rounded-4 bg-card overflow-hidden">
        <div class="card-header bg-transparent border-bottom p-4" style="border-color: var(--border-light) !important;">
            <h5 class="fw-bold mb-0 text-main"><i class="fas fa-clipboard-list text-primary me-2"></i> Active Disciplinary Records</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 text-main text-nowrap" id="warningsTable">
                    <thead style="background-color: var(--bg-main); color: var(--text-muted); font-size: 0.85rem; letter-spacing: 0.5px;">
                        <tr>
                            <th class="ps-4 py-3 border-0 text-muted">Student Profile</th>
                            <th class="py-3 border-0 text-muted">Status Level</th>
                            <th class="py-3 border-0 text-muted">Subject & Time</th>
                            <th class="pe-4 py-3 border-0 text-center text-muted">Administrative Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($warned_students) > 0): ?>
                            <?php foreach($warned_students as $w): 
                                $js_student_name = addslashes(htmlspecialchars($w['student_name']));
                            ?>
                            <tr id="row-<?= $w['id'] ?>" style="border-bottom: 1px solid var(--border-light);">
                                <td class="ps-4 py-3">
                                    <div class="d-flex align-items-center">
                                        <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold me-3 flex-shrink-0" style="width: 40px; height: 40px; font-size: 1.1rem;">
                                            <?= strtoupper(substr($w['student_name'], 0, 1)) ?>
                                        </div>
                                        <div>
                                            <h6 class="mb-0 fw-bold text-main"><?= htmlspecialchars($w['student_name']) ?></h6>
                                            <small class="text-muted">ID: <?= htmlspecialchars($w['student_id_number'] ?? 'N/A') ?></small>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <?php if($w['warning_level'] == 1): ?>
                                        <span class="badge badge-soft-warning px-3 py-2 rounded-pill fw-bold">1st Warning</span>
                                    <?php elseif($w['warning_level'] == 2): ?>
                                        <span class="badge badge-soft-danger px-3 py-2 rounded-pill fw-bold">2nd Warning</span>
                                    <?php elseif($w['warning_level'] >= 3): ?>
                                        <span class="badge badge-soft-dark px-3 py-2 rounded-pill fw-bold"><i class="fas fa-lock me-1"></i> Final (Locked)</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="fw-bold text-main"><?= htmlspecialchars($w['warning_subject']) ?></div>
                                    <div class="text-muted small"><i class="far fa-calendar-alt me-1"></i> <?= date('M d, Y', strtotime($w['warning_date'])) ?> &bull; <?= date('h:i A', strtotime($w['warning_time'])) ?></div>
                                </td>
                                <td class="pe-4 text-center">
                                    <div class="btn-group shadow-sm" role="group">
                                        <button type="button" class="btn btn-sm border text-primary fw-bold read-notice-btn" style="background-color: var(--bg-main); border-color: var(--border-light) !important;" title="View Notice"
                                                data-student="<?= htmlspecialchars($w['student_name'], ENT_QUOTES) ?>"
                                                data-message="<?= htmlspecialchars($w['warning_message'], ENT_QUOTES) ?>">
                                            <i class="fas fa-envelope-open-text me-1"></i> Read Notice
                                        </button>
                                        
                                        <button type="button" class="btn btn-sm border text-success fw-bold" style="background-color: var(--bg-main); border-color: var(--border-light) !important;" title="Pardon & Clear" onclick="clearWarningAjax(<?= $w['id'] ?>, '<?= $js_student_name ?>')">
                                            <i class="fas fa-undo me-1"></i> Pardon
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr id="no-warnings-row">
                                <td colspan="4" class="text-center py-5">
                                    <div class="text-muted">
                                        <i class="fas fa-shield-alt fa-3x mb-3 opacity-25"></i>
                                        <h5 class="fw-bold text-main">No Active Warnings</h5>
                                        <p class="mb-0">All students are currently compliant with attendance policies.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- ISSUE NEW WARNING MODAL -->
<div class="modal fade" id="issueWarningModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg rounded-4 bg-card text-main">
            <form method="POST">
                <div class="modal-header bg-warning border-0 p-4 rounded-top-4">
                    <h5 class="modal-title fw-bold text-dark"><i class="fas fa-exclamation-triangle me-2"></i> Issue Disciplinary Warning</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    
                    <div class="mb-3">
                        <label class="form-label fw-bold text-muted small">Select Target Student</label>
                        <select name="student_id" class="form-select border-warning shadow-none fw-bold" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" required>
                            <option value="">-- Choose Student --</option>
                            <?php foreach($all_students as $s): ?>
                                <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['student_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label fw-bold text-muted small">Related Subject</label>
                            <select name="warning_subject" id="warningSubject" class="form-select shadow-none" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" onchange="refreshTemplate()" required>
                                <?php if(count($subjects) > 0): ?>
                                    <?php foreach($subjects as $sub): ?>
                                        <option value="<?= htmlspecialchars($sub) ?>"><?= htmlspecialchars($sub) ?></option>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <option value="General">General / No Subjects Found</option>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold text-muted small">Incident Date</label>
                            <input type="date" name="warning_date" id="warningDate" class="form-control shadow-none" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" value="<?= $default_date ?>" onchange="refreshTemplate()" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold text-muted small">Incident Time</label>
                            <input type="time" name="warning_time" id="warningTime" class="form-control shadow-none" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" value="<?= $default_time ?>" onchange="refreshTemplate()" required>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label fw-bold text-muted small">Severity Level</label>
                        <select name="warning_level" id="warningLevelSelect" class="form-select fw-bold shadow-none" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" required onchange="refreshTemplate()">
                            <option value="" disabled selected>-- Select Strike Level --</option>
                            <option value="1" class="text-warning">Strike 1: First Warning</option>
                            <option value="2" class="text-danger">Strike 2: Second Warning</option>
                            <option value="3" class="text-danger fw-bold">Strike 3: Final Warning (Locks Account)</option>
                        </select>
                    </div>

                    <div class="mb-2">
                        <label class="form-label fw-bold text-muted small d-flex justify-content-between">
                            <span>Official Notice Template</span>
                            <span class="fw-normal fst-italic">Auto-generates based on selections</span>
                        </label>
                        <textarea name="warning_message" id="warningMessageBox" class="form-control shadow-none" rows="7" placeholder="Select a severity level above to generate the administrative notice..." required style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);"></textarea>
                    </div>
                </div>
                <div class="modal-footer border-top-0 p-4 pt-0 bg-transparent">
                    <button type="button" class="btn border fw-bold px-4 rounded-pill" style="background-color: var(--bg-main); color: var(--text-main); border-color: var(--border-light) !important;" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="assign_warning" class="btn btn-warning fw-bold text-dark px-4 shadow-sm rounded-pill"><i class="fas fa-paper-plane me-1"></i> Issue Official Notice</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- VIEW MESSAGE MODAL (Read-Only) -->
<div class="modal fade" id="readMessageModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 bg-card text-main">
            <div class="modal-header border-bottom-0 pb-0 p-4">
                <h5 class="modal-title fw-bold text-primary"><i class="fas fa-envelope-open-text me-2"></i> Notice Sent To:</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 pt-2">
                <h6 id="readMessageStudentName" class="fw-bold mb-3 text-main">Student Name</h6>
                <div class="p-3 bg-primary bg-opacity-10 border border-primary border-opacity-25 rounded-3 text-main" style="white-space: pre-line; font-size: 0.95rem; line-height: 1.5;" id="readMessageBody">
                    Loading message...
                </div>
            </div>
            <div class="modal-footer border-0 p-4 pt-0 bg-transparent">
                <button type="button" class="btn border w-100 fw-bold rounded-pill" style="background-color: var(--bg-main); color: var(--text-main); border-color: var(--border-light) !important;" data-bs-dismiss="modal">Close Window</button>
            </div>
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

    function formatTime12Hour(timeStr) {
        if (!timeStr) return '';
        let [hours, minutes] = timeStr.split(':');
        let h = parseInt(hours, 10);
        let ampm = h >= 12 ? 'PM' : 'AM';
        h = h % 12;
        h = h ? h : 12;
        return h + ':' + minutes + ' ' + ampm;
    }

    function formatDateNice(dateStr) {
        if (!dateStr) return '';
        let options = { year: 'numeric', month: 'long', day: 'numeric' };
        let dateObj = new Date(dateStr + 'T00:00:00');
        return dateObj.toLocaleDateString('en-US', options);
    }

    function refreshTemplate() {
        const level = document.getElementById('warningLevelSelect').value;
        const subject = document.getElementById('warningSubject').value;
        const rawDate = document.getElementById('warningDate').value;
        const rawTime = document.getElementById('warningTime').value;

        const dateFormatted = formatDateNice(rawDate);
        const timeFormatted = formatTime12Hour(rawTime);
        const textBox = document.getElementById('warningMessageBox');

        if (level === "1") {
            textBox.value = `FIRST WARNING — ATTENDANCE VIOLATION\n\nSubject: ${subject}\nDate: ${dateFormatted}\nTime: ${timeFormatted}\n\nThis serves as your official First Warning regarding attendance verification for the online class session.\n\nPlease be reminded that submitting attendance without being physically present and actively participating violates institutional policy. Attendance logs are subject to audit.\n\nKindly ensure strict compliance moving forward.`;
        } else if (level === "2") {
            textBox.value = `SECOND WARNING — ATTENDANCE VIOLATION\n\nSubject: ${subject}\nDate: ${dateFormatted}\nTime: ${timeFormatted}\n\nThis is your Second Warning for repeated attendance non-compliance and unauthorized log submissions.\n\nDespite prior reminders, identical infractions have been recorded. Continued violations will jeopardize your academic standing and lead to full account suspension.\n\nPlease rectify this behavior immediately.`;
        } else if (level === "3") {
            textBox.value = `FINAL WARNING — ACCOUNT SUSPENSION NOTICE\n\nSubject: ${subject}\nDate: ${dateFormatted}\nTime: ${timeFormatted}\n\nThis serves as your Final Warning and notice of administrative account restriction.\n\nDue to multiple unresolved attendance violations, your portal access has been locked. You are required to coordinate directly with the system administrator or adviser to address this penalty.`;
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('.read-notice-btn').forEach(button => {
            button.addEventListener('click', function() {
                const studentName = this.getAttribute('data-student');
                const message = this.getAttribute('data-message');
                
                document.getElementById('readMessageStudentName').textContent = studentName;
                document.getElementById('readMessageBody').textContent = message;
                
                var readModal = new bootstrap.Modal(document.getElementById('readMessageModal'));
                readModal.show();
            });
        });
    });

    function clearWarningAjax(warningId, studentName) {
        Swal.fire({
            title: 'Pardon this Warning?',
            html: `Are you sure you want to pardon <b class="text-success">${studentName}</b> and completely remove this strike from their record?`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#198754',
            cancelButtonColor: '#6c757d',
            confirmButtonText: '<i class="fas fa-undo me-1"></i> Yes, pardon them'
        }).then((result) => {
            if (result.isConfirmed) {
                const formData = new URLSearchParams();
                formData.append('ajax_clear', warningId);

                fetch('manage_warnings.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.status === 'success') {
                        Toast.fire({ icon: 'success', title: 'Warning successfully pardoned!' });
                        const row = document.getElementById('row-' + warningId);
                        if (row) {
                            row.style.transition = 'opacity 0.4s ease, transform 0.4s ease';
                            row.style.opacity = '0';
                            row.style.transform = 'translateX(20px)';
                            setTimeout(() => {
                                row.remove();
                                const tbody = document.querySelector('#warningsTable tbody');
                                if (tbody.children.length === 0) {
                                    window.location.reload();
                                }
                            }, 400);
                        }
                    } else {
                        Swal.fire('Error!', data.message, 'error');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    Swal.fire('Error!', 'A network error occurred.', 'error');
                });
            }
        });
    }
</script>

<?php if($success): ?>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        Swal.fire({
            title: 'Warning Issued!',
            text: '<?= strip_tags($success) ?>',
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