<?php
ob_start();
require_once 'db_connect.php';

$tz = new DateTimeZone('Asia/Manila');

// ==============================================================================
// AJAX ENDPOINT: FETCH LIVE PRESENCE STATUS & ACTIVE HEARTBEAT
// ==============================================================================
if (isset($_GET['ajax_fetch_presence'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json');
    try {
        if (session_status() === PHP_SESSION_NONE) { session_start(); }
        $current_poll_admin_id = $_SESSION['admin_id'] ?? 0;
        session_write_close();

        $now_dt = new DateTime('now', $tz);
        $now_sql = $now_dt->format('Y-m-d H:i:s');
        $current_epoch = $now_dt->getTimestamp();

        if ($current_poll_admin_id > 0) {
            $pdo->prepare("UPDATE users SET last_active = ? WHERE id = ?")->execute([$now_sql, $current_poll_admin_id]);
        }

        $stmt = $pdo->query("SELECT id, last_active, profile_photo FROM users WHERE deleted_at IS NULL");
        $admins_presence = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $data = [];
        foreach ($admins_presence as $ap) {
            $raw_last_active = $ap['last_active'];
            $is_never_active = empty($raw_last_active);
            
            if ($is_never_active) {
                $seconds_ago = 999999;
            } else {
                $last_active_dt = new DateTime($raw_last_active, $tz);
                $seconds_ago = $current_epoch - $last_active_dt->getTimestamp();
            }

            $is_online = (!$is_never_active && $seconds_ago >= 0 && $seconds_ago < 60);
            
            if ($is_never_active) {
                $status_label = '<span class="text-muted">Never active</span>';
                $dot_class = 'offline';
                $modal_status_text = 'Never active';
            } elseif ($is_online) {
                $status_label = '<span class="text-success fw-bold">Active Now</span>';
                $dot_class = 'online';
                $modal_status_text = 'Active Now';
            } else {
                if ($seconds_ago < 3600) {
                    $mins = max(1, floor($seconds_ago / 60));
                    $time_text = "{$mins}m ago";
                } elseif ($seconds_ago < 86400) {
                    $hours = floor($seconds_ago / 3600);
                    $time_text = "{$hours}h ago";
                } elseif ($seconds_ago < 604800) {
                    $days = floor($seconds_ago / 86400);
                    $time_text = "{$days}d ago";
                } else {
                    $time_text = date('M d, Y', strtotime($raw_last_active));
                }
                
                $status_label = '<span class="text-muted">Last active ' . $time_text . '</span>';
                $dot_class = 'offline';
                $modal_status_text = 'Last active ' . date('M d, Y h:i A', strtotime($raw_last_active));
            }
            
            $data[$ap['id']] = [
                'is_online' => $is_online,
                'status_label' => $status_label,
                'dot_class' => $dot_class,
                'modal_status' => $modal_status_text
            ];
        }
        echo json_encode(['status' => 'success', 'data' => $data]);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit();
}

// ==============================================================================
// AJAX ENDPOINT: DELETE ADMIN
// ==============================================================================
if (isset($_POST['ajax_delete_admin'])) {
    if (session_status() === PHP_SESSION_NONE) { session_start(); }
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json');
    
    $target_id = $_POST['ajax_delete_admin'];
    $current_admin_id = $_SESSION['admin_id'] ?? 0;
    
    if ($target_id == $current_admin_id) {
        echo json_encode(['status' => 'error', 'message' => 'You cannot delete your own active session account!']);
    } else {
        try {
            $u_stmt = $pdo->prepare("SELECT name, username FROM users WHERE id = ?");
            $u_stmt->execute([$target_id]);
            $u_info = $u_stmt->fetch(PDO::FETCH_ASSOC);

            $pdo->prepare("UPDATE users SET deleted_at = NOW() WHERE id = ?")->execute([$target_id]);

            $u_label = $u_info ? "{$u_info['name']} (@{$u_info['username']})" : "Admin #{$target_id}";
            logAudit($pdo, 'DELETE', 'Admins', "Revoked root access and moved administrator '{$u_label}' to Trash Bin.");

            echo json_encode(['status' => 'success']);
        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }
    exit();
}

include 'header.php';
if (!isset($_SESSION['admin_id'])) { header("Location: index.php"); exit(); }

$admin_id = $_SESSION['admin_id'];
$success = ''; $error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_admin'])) {
    $name = trim($_POST['name']); 
    $username = trim($_POST['username']); 
    $password = $_POST['password'];
    
    $check = $pdo->prepare("SELECT id FROM users WHERE username = ?"); 
    $check->execute([$username]);
    
    if ($check->rowCount() > 0) { 
        $error = "The username <b>$username</b> is already taken."; 
    } else {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        $dt_now = new DateTime('now', $tz);
        $stmt = $pdo->prepare("INSERT INTO users (username, password, name, role, last_active) VALUES (?, ?, ?, 'admin', ?)");
        $stmt->execute([$username, $hashed_password, $name, $dt_now->format('Y-m-d H:i:s')]);

        logAudit($pdo, 'CREATE', 'Admins', "Created new root administrator account '{$name}' (@{$username}).");

        $success = "New Administrator <b>$name</b> has been created successfully!";
    }
}

$admins = $pdo->query("SELECT id, username, name, profile_photo, last_active FROM users WHERE deleted_at IS NULL ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
$current_epoch = (new DateTime('now', $tz))->getTimestamp();
?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<style>
    .badge-soft-warning { background-color: rgba(255, 193, 7, 0.15); color: #d39e00; border: 1px solid rgba(255, 193, 7, 0.3); }
    .badge-soft-primary { background-color: rgba(13, 110, 253, 0.15); color: #0d6efd; border: 1px solid rgba(13, 110, 253, 0.3); }
    
    .dataTables_wrapper .dataTables_filter input {
        border-radius: 20px;
        padding: 5px 15px;
        border: 1px solid var(--border-light);
        background-color: var(--input-bg);
        color: var(--text-main);
    }
    #adminsTable th, #adminsTable td { white-space: nowrap; }

    .btn-circle-action {
        width: 36px !important;
        height: 36px !important;
        min-width: 36px !important;
        max-width: 36px !important;
        min-height: 36px !important;
        max-height: 36px !important;
        padding: 0 !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        border-radius: 50% !important;
        box-sizing: border-box !important;
        flex-shrink: 0 !important;
        line-height: 1 !important;
    }
    .btn-circle-action i { margin: 0 !important; font-size: 1rem !important; }

    .presence-dot {
        width: 10px;
        height: 10px;
        border-radius: 50%;
        display: inline-block;
        margin-right: 6px;
        flex-shrink: 0;
    }
    .presence-dot.online {
        background-color: #10b981;
        box-shadow: 0 0 0 rgba(16, 185, 129, 0.4);
        animation: pulse-green 2s infinite;
    }
    .presence-dot.offline {
        background-color: #6c757d;
    }

    @keyframes pulse-green {
        0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); }
        70% { transform: scale(1); box-shadow: 0 0 0 6px rgba(16, 185, 129, 0); }
        100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
    }

    .admin-profile-trigger {
        cursor: pointer;
        transition: opacity 0.2s ease;
    }
    .admin-profile-trigger:hover {
        opacity: 0.8;
    }

    .table-avatar {
        width: 42px;
        height: 42px;
        border-radius: 50%;
        object-fit: cover;
    }

    .modal-status-badge {
        white-space: normal !important;
        text-align: center;
        line-height: 1.4;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 8px 16px;
        width: 100%;
    }

    .admin-status-cell {
        transition: background-color 0.3s ease;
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
    
    <div class="d-flex justify-content-between align-items-center mt-4 mb-4">
        <div>
            <h2 class="mb-0 fw-bold text-main">Administrator Management</h2>
            <p class="text-muted small mb-0">Control root access, view admin profiles, and monitor real-time online status.</p>
        </div>
    </div>
    
    <div class="row g-4 mt-1">
        <!-- ADD ADMIN PANEL -->
        <div class="col-lg-4">
            <div class="card dashboard-card border-0 shadow-sm rounded-4 bg-card h-100 border-top border-4 border-warning">
                <div class="card-body p-4 p-md-5">
                    <h4 class="text-warning mb-4 fw-bold" style="color: #d39e00 !important;"><i class="fas fa-user-shield me-2"></i> Add Admin</h4>
                    <form method="POST">
                        <div class="mb-3">
                            <label class="form-label fw-bold text-muted small">Display Name</label>
                            <input type="text" name="name" class="form-control shadow-none rounded-3 py-2" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" placeholder="e.g. Jane Doe" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold text-muted small">Username</label>
                            <input type="text" name="username" class="form-control shadow-none rounded-3 py-2" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" placeholder="Unique login name" required>
                        </div>
                        <div class="mb-4">
                            <label class="form-label fw-bold text-muted small">Password</label>
                            <input type="password" name="password" class="form-control shadow-none rounded-3 py-2" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" placeholder="Must be strong and secure" required>
                        </div>
                        
                        <div class="alert alert-warning shadow-sm small p-3 mb-4 rounded-3" style="background-color: rgba(255, 193, 7, 0.05); border: 1px dashed rgba(255, 193, 7, 0.3); color: var(--text-main);">
                            <i class="fas fa-exclamation-triangle text-warning me-1"></i> Administrators have full root access to attendance, students, and system settings.
                        </div>

                        <button type="submit" name="add_admin" class="btn btn-warning w-100 fw-bold shadow-sm py-3 rounded-pill text-dark"><i class="fas fa-save me-1"></i> Create Admin Account</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- MAIN DATA TABLE -->
        <div class="col-lg-8">
            <div class="card dashboard-card border-0 shadow-sm rounded-4 bg-card h-100 overflow-hidden">
                <div class="card-header bg-transparent border-bottom p-4" style="border-color: var(--border-light) !important;">
                    <h5 class="fw-bold mb-0 text-main"><i class="fas fa-users-cog text-secondary me-2"></i> Active Admin Accounts & Presence</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table id="adminsTable" class="table table-hover align-middle mb-0 text-main w-100">
                            <thead style="background-color: var(--bg-main); color: var(--text-muted); font-size: 0.85rem; letter-spacing: 0.5px;">
                                <tr>
                                    <th class="ps-4 py-3 border-0">Administrator Profile</th>
                                    <th class="py-3 border-0">Username</th>
                                    <th class="py-3 border-0">Status</th>
                                    <th class="pe-4 py-3 border-0 text-center">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($admins as $admin): 
                                    $is_current_user = ($admin['id'] == $admin_id);
                                    
                                    $raw_last_active = $admin['last_active'];
                                    $is_never_active = empty($raw_last_active);
                                    
                                    if ($is_never_active) {
                                        $seconds_ago = 999999;
                                    } else {
                                        $last_active_dt = new DateTime($raw_last_active, $tz);
                                        $seconds_ago = $current_epoch - $last_active_dt->getTimestamp();
                                    }

                                    $is_online = (!$is_never_active && $seconds_ago >= 0 && $seconds_ago < 60);
                                    
                                    if ($is_never_active) {
                                        $status_label = '<span class="text-muted">Never active</span>';
                                        $dot_class = 'offline';
                                        $modal_status_text = 'Never active';
                                    } elseif ($is_online) {
                                        $status_label = '<span class="text-success fw-bold">Active Now</span>';
                                        $dot_class = 'online';
                                        $modal_status_text = 'Active Now';
                                    } else {
                                        if ($seconds_ago < 3600) {
                                            $mins = max(1, floor($seconds_ago / 60));
                                            $time_text = "{$mins}m ago";
                                        } elseif ($seconds_ago < 86400) {
                                            $hours = floor($seconds_ago / 3600);
                                            $time_text = "{$hours}h ago";
                                        } elseif ($seconds_ago < 604800) {
                                            $days = floor($seconds_ago / 86400);
                                            $time_text = "{$days}d ago";
                                        } else {
                                            $time_text = date('M d, Y', strtotime($raw_last_active));
                                        }
                                        $status_label = '<span class="text-muted">Last active ' . $time_text . '</span>';
                                        $dot_class = 'offline';
                                        $modal_status_text = 'Last active ' . date('M d, Y h:i A', strtotime($raw_last_active));
                                    }

                                    $a_name = $admin['name'] ?? 'Admin';
                                    $initials = strtoupper(substr($a_name, 0, 1));
                                    if (strpos($a_name, ' ') !== false) {
                                        $parts = explode(' ', $a_name);
                                        $initials = strtoupper(substr($parts[0], 0, 1) . substr(end($parts), 0, 1));
                                    }

                                    $json_admin = htmlspecialchars(json_encode([
                                        'name' => $admin['name'],
                                        'username' => '@' . $admin['username'],
                                        'photo' => (!empty($admin['profile_photo']) && file_exists($admin['profile_photo'])) ? $admin['profile_photo'] : '',
                                        'initials' => $initials,
                                        'status' => $modal_status_text,
                                        'is_online' => $is_online
                                    ]), ENT_QUOTES, 'UTF-8');
                                ?>
                                <tr id="admin-row-<?= $admin['id'] ?>" style="border-bottom: 1px solid var(--border-light);">
                                    <td class="ps-4 py-3">
                                        <div class="d-flex align-items-center admin-profile-trigger" onclick="viewAdminProfile(<?= $json_admin ?>)" title="Click to view profile">
                                            <?php if (!empty($admin['profile_photo']) && file_exists($admin['profile_photo'])): ?>
                                                <img src="<?= htmlspecialchars($admin['profile_photo']) ?>" alt="Avatar" class="table-avatar me-3 shadow-sm">
                                            <?php else: ?>
                                                <div class="rounded-circle text-white d-flex align-items-center justify-content-center fw-bold me-3 flex-shrink-0 shadow-sm" style="width: 42px; height: 42px; font-size: 1.1rem; background-color: var(--bs-primary);">
                                                    <?= $initials ?>
                                                </div>
                                            <?php endif; ?>
                                            <div>
                                                <h6 class="mb-0 fw-bold text-main hover-primary">
                                                    <?= htmlspecialchars($admin['name']) ?> <i class="fas fa-eye text-muted small ms-1 opacity-50"></i>
                                                </h6>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="fw-medium text-muted">
                                        @<?= htmlspecialchars($admin['username']) ?>
                                    </td>
                                    <td class="admin-status-cell" data-admin-id="<?= $admin['id'] ?>">
                                        <div class="d-flex align-items-center">
                                            <span class="presence-dot <?= $dot_class ?>"></span>
                                            <?= $status_label ?>
                                        </div>
                                    </td>
                                    <td class="pe-4 text-center">
                                        <?php if ($is_current_user): ?>
                                            <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 px-3 py-2 rounded-pill fw-bold">
                                                <i class="fas fa-user-check me-1"></i> Logged In (You)
                                            </span>
                                        <?php else: ?>
                                            <div class="d-flex justify-content-center align-items-center flex-nowrap">
                                                <button type="button" class="btn btn-sm btn-outline-danger fw-bold shadow-sm btn-circle-action" onclick="deleteAdminAjax(<?= $admin['id'] ?>, '<?= addslashes(htmlspecialchars($admin['name'])) ?>')" title="Move to Trash">
                                                    <i class="fas fa-trash-alt"></i>
                                                </button>
                                            </div>
                                        <?php endif; ?>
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

<!-- ADMIN PROFILE PREVIEW MODAL -->
<div class="modal fade" id="adminProfileModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 380px;">
        <div class="modal-content border-0 shadow-lg rounded-4 bg-card text-main overflow-hidden text-center pb-4">
            <div class="profile-cover" style="height: 100px; background: linear-gradient(135deg, var(--bs-primary) 0%, #6610f2 100%);"></div>
            <div style="margin-top: -50px;" class="position-relative d-inline-block mx-auto">
                <div id="modalAvatarContainer"></div>
            </div>
            <div class="px-4 pt-2">
                <h4 id="modalAdminName" class="fw-bold mb-1 text-main">Admin Name</h4>
                <p id="modalAdminUsername" class="text-muted small mb-3">@username</p>
                <div id="modalAdminStatusBadge" class="mb-3 px-2"></div>
                <hr class="opacity-10 my-3">
                <button type="button" class="btn btn-sm btn-outline-secondary w-100 rounded-pill fw-bold py-2 shadow-sm" data-bs-dismiss="modal">Close Profile</button>
            </div>
        </div>
    </div>
</div>

<script>
    $(document).ready(function() {
        $('#adminsTable').DataTable({
            scrollX: true, 
            autoWidth: false,
            pageLength: 10,
            dom: '<"d-flex flex-column flex-md-row justify-content-between align-items-center mb-3 p-3 pb-0"f>rt<"d-flex flex-column flex-md-row justify-content-between align-items-center mt-3 p-3 pt-0"ip>',
            language: { 
                search: "", 
                searchPlaceholder: "Search administrators...",
                emptyTable: "No administrators found."
            }
        });

        setInterval(updatePresenceLive, 4000);
    });

    function updatePresenceLive() {
        fetch('manage_users.php?ajax_fetch_presence=1')
            .then(res => res.json())
            .then(response => {
                if (response.status === 'success') {
                    const data = response.data;
                    for (const id in data) {
                        const presenceInfo = data[id];
                        const statusCell = document.querySelector(`.admin-status-cell[data-admin-id="${id}"]`);
                        if (statusCell) {
                            statusCell.innerHTML = `
                                <div class="d-flex align-items-center">
                                    <span class="presence-dot ${presenceInfo.dot_class}"></span>
                                    ${presenceInfo.status_label}
                                </div>
                            `;
                        }
                    }
                }
            })
            .catch(err => console.error('Presence live poll error:', err));
    }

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

    function viewAdminProfile(admin) {
        document.getElementById('modalAdminName').textContent = admin.name;
        document.getElementById('modalAdminUsername').textContent = admin.username;
        
        const avatarContainer = document.getElementById('modalAvatarContainer');
        if (admin.photo) {
            avatarContainer.innerHTML = `<img src="${admin.photo}" alt="Avatar" class="rounded-circle shadow" style="width: 90px; height: 90px; object-fit: cover; border: 4px solid var(--bg-card);">`;
        } else {
            avatarContainer.innerHTML = `<div class="rounded-circle text-white d-flex align-items-center justify-content-center fw-bold shadow" style="width: 90px; height: 90px; font-size: 2.2rem; background-color: var(--bs-primary); border: 4px solid var(--bg-card);">${admin.initials}</div>`;
        }

        const statusBadge = document.getElementById('modalAdminStatusBadge');
        if (admin.is_online) {
            statusBadge.innerHTML = `<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-50 rounded-pill fw-bold modal-status-badge"><span class="presence-dot online m-0 me-2"></span> ${admin.status}</span>`;
        } else {
            statusBadge.innerHTML = `<span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-50 rounded-pill fw-bold modal-status-badge"><span class="presence-dot offline m-0 me-2"></span> ${admin.status}</span>`;
        }

        var profileModal = new bootstrap.Modal(document.getElementById('adminProfileModal'));
        profileModal.show();
    }

    function deleteAdminAjax(id, adminName) {
        Swal.fire({
            title: 'Move to Trash Bin?',
            html: `Are you sure you want to revoke root access and delete <b class="text-danger">${adminName}</b>?<br>You can restore them later from the Trash Bin.`,
            icon: 'error',
            showCancelButton: true,
            confirmButtonColor: '#dc3545',
            cancelButtonColor: '#6c757d',
            confirmButtonText: '<i class="fas fa-trash-alt me-1"></i> Yes, delete admin'
        }).then((result) => {
            if (result.isConfirmed) {
                const fd = new URLSearchParams(); 
                fd.append('ajax_delete_admin', id);
                
                fetch('manage_users.php', { method: 'POST', body: fd })
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') { 
                        Toast.fire({ icon: 'success', title: 'Admin moved to trash.' });
                        const row = document.getElementById('admin-row-' + id);
                        row.style.transition = 'opacity 0.3s ease';
                        row.style.opacity = '0';
                        setTimeout(() => row.remove(), 300);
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
            html: `<?= addslashes($error) ?>`,
            icon: 'error',
            confirmButtonColor: '#dc3545'
        });
    });
</script>
<?php endif; ?>

<?php ob_end_flush(); include 'footer.php'; ?>