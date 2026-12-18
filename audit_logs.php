<?php
ob_start();
require_once 'db_connect.php';
include 'header.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: index.php");
    exit();
}

$tz = new DateTimeZone('Asia/Manila');
$today = (new DateTime('now', $tz))->format('Y-m-d');
$first_day_month = (new DateTime('first day of this month', $tz))->format('Y-m-d');

// Filter Inputs
$filter_module = $_GET['module'] ?? 'All';
$filter_action = $_GET['action_type'] ?? 'All';
$filter_admin  = $_GET['admin_id'] ?? 'All';
$start_date    = $_GET['start_date'] ?? $first_day_month;
$end_date      = $_GET['end_date'] ?? $today;

// Build Dynamic Query
$where_clauses = ["DATE(created_at) BETWEEN :start_date AND :end_date"];
$params = [
    ':start_date' => $start_date,
    ':end_date'   => $end_date
];

if ($filter_module !== 'All') {
    $where_clauses[] = "module = :module";
    $params[':module'] = $filter_module;
}
if ($filter_action !== 'All') {
    $where_clauses[] = "action_type = :action_type";
    $params[':action_type'] = $filter_action;
}
if ($filter_admin !== 'All') {
    $where_clauses[] = "admin_id = :admin_id";
    $params[':admin_id'] = $filter_admin;
}

$where_sql = implode(" AND ", $where_clauses);

$stmt = $pdo->prepare("SELECT * FROM audit_logs WHERE $where_sql ORDER BY created_at DESC, id DESC LIMIT 1000");
$stmt->execute($params);
$logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch distinct admins & modules for filter dropdowns
$admin_list = $pdo->query("SELECT id, name FROM users ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
$modules_list = [
    'Students',
    'Attendance',
    'Sessions',
    'Subjects & Terms',
    'Warnings',
    'Trash Bin',
    'Admins',
    'Profile & System',
    'Authentication'
];
$actions_list = [
    'CREATE',
    'UPDATE',
    'DELETE',
    'RESTORE',
    'PERMANENT_DELETE',
    'LOGIN',
    'LOGOUT',
    'SECURITY',
    'SYSTEM'
];

// Calculate Summary Metrics
$total_logs = count($logs);
$today_logs = 0;
$create_update_count = 0;
$delete_security_count = 0;

foreach ($logs as $l) {
    if (substr($l['created_at'], 0, 10) === $today) {
        $today_logs++;
    }
    if (in_array($l['action_type'], ['CREATE', 'UPDATE', 'RESTORE'])) {
        $create_update_count++;
    }
    if (in_array($l['action_type'], ['DELETE', 'PERMANENT_DELETE', 'SECURITY'])) {
        $delete_security_count++;
    }
}

function renderActionBadge($type) {
    switch ($type) {
        case 'CREATE':
            return '<span class="badge rounded-pill px-3 py-2 fw-bold" style="background-color: rgba(16, 185, 129, 0.15); color: #10b981; border: 1px solid rgba(16, 185, 129, 0.35);"><i class="fas fa-plus-circle me-1"></i> CREATE</span>';
        case 'UPDATE':
            return '<span class="badge rounded-pill px-3 py-2 fw-bold" style="background-color: rgba(13, 110, 253, 0.15); color: #0d6efd; border: 1px solid rgba(13, 110, 253, 0.35);"><i class="fas fa-pen me-1"></i> UPDATE</span>';
        case 'DELETE':
            return '<span class="badge rounded-pill px-3 py-2 fw-bold" style="background-color: rgba(245, 158, 11, 0.15); color: #d97706; border: 1px solid rgba(245, 158, 11, 0.35);"><i class="fas fa-trash-alt me-1"></i> TRASH / DELETE</span>';
        case 'PERMANENT_DELETE':
            return '<span class="badge rounded-pill px-3 py-2 fw-bold" style="background-color: rgba(220, 53, 69, 0.15); color: #dc3545; border: 1px solid rgba(220, 53, 69, 0.35);"><i class="fas fa-skull-crossbones me-1"></i> PURGED</span>';
        case 'RESTORE':
            return '<span class="badge rounded-pill px-3 py-2 fw-bold" style="background-color: rgba(20, 184, 166, 0.15); color: #14b8a6; border: 1px solid rgba(20, 184, 166, 0.35);"><i class="fas fa-trash-restore me-1"></i> RESTORE</span>';
        case 'LOGIN':
            return '<span class="badge rounded-pill px-3 py-2 fw-bold" style="background-color: rgba(99, 102, 241, 0.15); color: #6366f1; border: 1px solid rgba(99, 102, 241, 0.35);"><i class="fas fa-sign-in-alt me-1"></i> LOGIN</span>';
        case 'LOGOUT':
            return '<span class="badge rounded-pill px-3 py-2 fw-bold" style="background-color: rgba(108, 117, 125, 0.15); color: #6c757d; border: 1px solid rgba(108, 117, 125, 0.35);"><i class="fas fa-sign-out-alt me-1"></i> LOGOUT</span>';
        case 'SECURITY':
            return '<span class="badge rounded-pill px-3 py-2 fw-bold" style="background-color: rgba(220, 53, 69, 0.15); color: #dc3545; border: 1px solid rgba(220, 53, 69, 0.35);"><i class="fas fa-shield-alt me-1"></i> SECURITY</span>';
        default:
            return '<span class="badge rounded-pill px-3 py-2 fw-bold" style="background-color: rgba(111, 66, 193, 0.15); color: #8c68cd; border: 1px solid rgba(111, 66, 193, 0.35);"><i class="fas fa-cog me-1"></i> ' . htmlspecialchars($type) . '</span>';
    }
}
?>

<style>
    .audit-metric-card {
        background-color: var(--bg-card) !important;
        border: 1px solid var(--border-light) !important;
        border-radius: 14px;
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .audit-metric-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 8px 20px rgba(0, 0, 0, 0.06);
    }
    .audit-table-wrapper {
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
    #auditLogsTable td.desc-cell {
        white-space: normal !important;
        min-width: 280px;
        max-width: 480px;
        line-height: 1.45;
    }
</style>

<div class="container-fluid px-4 mb-5">
    
    <!-- Page Header -->
    <div class="d-flex justify-content-between align-items-center mt-4 mb-4 flex-wrap gap-3">
        <div>
            <h2 class="mb-0 fw-bold text-main"><i class="fas fa-clipboard-list text-primary me-2"></i> System Audit Logs</h2>
            <p class="text-muted small mb-0">Complete chronological trail of administrative creations, edits, deletions, restores, and security events.</p>
        </div>
    </div>

    <!-- 4 METRIC CARDS -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="card audit-metric-card p-3 h-100 border-start border-4 border-primary shadow-sm">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-muted fw-bold mb-1 small">Filtered Logs</h6>
                        <h3 class="mb-0 fw-bold text-primary"><?= $total_logs ?></h3>
                    </div>
                    <div class="rounded-circle bg-primary bg-opacity-10 text-primary d-flex align-items-center justify-content-center flex-shrink-0" style="width: 46px; height: 46px;">
                        <i class="fas fa-history fs-5"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-3">
            <div class="card audit-metric-card p-3 h-100 border-start border-4 border-info shadow-sm">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-muted fw-bold mb-1 small">Today's Activity</h6>
                        <h3 class="mb-0 fw-bold text-info"><?= $today_logs ?></h3>
                    </div>
                    <div class="rounded-circle bg-info bg-opacity-10 text-info d-flex align-items-center justify-content-center flex-shrink-0" style="width: 46px; height: 46px;">
                        <i class="fas fa-calendar-day fs-5"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-3">
            <div class="card audit-metric-card p-3 h-100 border-start border-4 border-success shadow-sm">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-muted fw-bold mb-1 small">Creates & Edits</h6>
                        <h3 class="mb-0 fw-bold text-success"><?= $create_update_count ?></h3>
                    </div>
                    <div class="rounded-circle bg-success bg-opacity-10 text-success d-flex align-items-center justify-content-center flex-shrink-0" style="width: 46px; height: 46px;">
                        <i class="fas fa-edit fs-5"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-3">
            <div class="card audit-metric-card p-3 h-100 border-start border-4 border-danger shadow-sm">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-muted fw-bold mb-1 small">Deletes & Security</h6>
                        <h3 class="mb-0 fw-bold text-danger"><?= $delete_security_count ?></h3>
                    </div>
                    <div class="rounded-circle bg-danger bg-opacity-10 text-danger d-flex align-items-center justify-content-center flex-shrink-0" style="width: 46px; height: 46px;">
                        <i class="fas fa-shield-alt fs-5"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- FILTER BAR & LOGS TABLE -->
    <div class="card dashboard-card border-0 shadow-sm rounded-4 bg-card p-4">
        <form method="GET" class="row g-2 mb-4 p-3 rounded-3 align-items-end shadow-sm" style="background-color: var(--bg-main); border: 1px solid var(--border-light);">
            <div class="col-md-2">
                <label class="form-label text-muted small fw-bold">Module</label>
                <select name="module" class="form-select shadow-none" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);">
                    <option value="All">All Modules</option>
                    <?php foreach ($modules_list as $m): ?>
                        <option value="<?= htmlspecialchars($m) ?>" <?= ($filter_module === $m) ? 'selected' : '' ?>><?= htmlspecialchars($m) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-2">
                <label class="form-label text-muted small fw-bold">Action Type</label>
                <select name="action_type" class="form-select shadow-none" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);">
                    <option value="All">All Actions</option>
                    <?php foreach ($actions_list as $act): ?>
                        <option value="<?= htmlspecialchars($act) ?>" <?= ($filter_action === $act) ? 'selected' : '' ?>><?= htmlspecialchars($act) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-2">
                <label class="form-label text-muted small fw-bold">Administrator</label>
                <select name="admin_id" class="form-select shadow-none" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);">
                    <option value="All">All Admins</option>
                    <?php foreach ($admin_list as $adm): ?>
                        <option value="<?= $adm['id'] ?>" <?= ($filter_admin == $adm['id']) ? 'selected' : '' ?>><?= htmlspecialchars($adm['name']) ?></option>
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

            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary w-100 fw-bold shadow-sm"><i class="fas fa-filter me-1"></i> Filter</button>
                <a href="audit_logs.php" class="btn btn-outline-secondary fw-bold shadow-sm" title="Reset Filters"><i class="fas fa-undo"></i></a>
            </div>
        </form>

        <div class="audit-table-wrapper shadow-sm">
            <div class="table-responsive">
                <table id="auditLogsTable" class="table table-hover align-middle mb-0 text-main w-100">
                    <thead style="background-color: var(--sidebar-bg); color: #fff; font-size: 0.85rem;">
                        <tr>
                            <th class="ps-4 py-3 border-0">Timestamp</th>
                            <th class="py-3 border-0">Administrator</th>
                            <th class="py-3 border-0">Action</th>
                            <th class="py-3 border-0">Module</th>
                            <th class="py-3 border-0">Activity Details</th>
                            <th class="pe-4 py-3 border-0 text-end">IP Address</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $log): 
                            $a_name = $log['admin_name'] ?? 'System';
                            $initial = strtoupper(substr($a_name, 0, 1));
                        ?>
                        <tr style="border-bottom: 1px solid var(--border-light);">
                            <td class="ps-4 py-3 text-nowrap">
                                <div class="fw-bold text-main" style="font-size: 0.88rem;"><?= date('M d, Y', strtotime($log['created_at'])) ?></div>
                                <small class="text-muted"><i class="far fa-clock me-1"></i><?= date('h:i:s A', strtotime($log['created_at'])) ?></small>
                            </td>
                            <td class="text-nowrap">
                                <div class="d-flex align-items-center">
                                    <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold me-2 flex-shrink-0" style="width: 32px; height: 32px; font-size: 0.85rem;">
                                        <?= $initial ?>
                                    </div>
                                    <span class="fw-bold text-main"><?= htmlspecialchars($a_name) ?></span>
                                </div>
                            </td>
                            <td class="text-nowrap">
                                <?= renderActionBadge($log['action_type']) ?>
                            </td>
                            <td class="text-nowrap">
                                <span class="badge bg-secondary bg-opacity-10 text-main border border-secondary border-opacity-25 px-3 py-1 rounded-pill fw-semibold">
                                    <?= htmlspecialchars($log['module']) ?>
                                </span>
                            </td>
                            <td class="desc-cell text-main" style="font-size: 0.9rem;">
                                <?= htmlspecialchars($log['description']) ?>
                            </td>
                            <td class="pe-4 text-end text-nowrap">
                                <span class="badge bg-dark bg-opacity-10 text-muted border border-secondary border-opacity-25 font-monospace">
                                    <?= htmlspecialchars($log['ip_address'] ?? 'N/A') ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
    $(document).ready(function() {
        $('#auditLogsTable').DataTable({
            destroy: true,
            order: [[0, 'desc']],
            pageLength: 25,
            scrollX: true,
            autoWidth: false,
            dom: '<"d-flex flex-column flex-md-row justify-content-between align-items-center mb-3 px-3 pt-3"Bf>rt<"d-flex flex-column flex-md-row justify-content-between align-items-center mt-3 px-3 pb-3"ip>',
            buttons: [
                { extend: 'excelHtml5', className: 'btn btn-success btn-sm fw-bold px-3 shadow-sm', title: 'Audit_Logs_Report' },
                { extend: 'pdfHtml5', className: 'btn btn-danger btn-sm fw-bold px-3 shadow-sm', title: 'Audit_Logs_Report' },
                { extend: 'print', className: 'btn btn-primary btn-sm fw-bold px-3 shadow-sm' }
            ],
            language: {
                search: "",
                searchPlaceholder: "Search logs, admin, or details...",
                emptyTable: "No audit logs recorded for the selected filters."
            }
        });
    });
</script>

<?php ob_end_flush(); include 'footer.php'; ?>