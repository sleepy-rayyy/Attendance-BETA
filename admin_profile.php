<?php
ob_start();
require_once 'db_connect.php';
include 'header.php';

if (!isset($_SESSION['admin_id'])) { 
    header("Location: index.php"); 
    exit(); 
}

$success = ''; 
$error = '';
$admin_id = $_SESSION['admin_id'];

// 1. HANDLE PROFILE INFO UPDATE (Name, Username & Optional Photo)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $new_name = trim($_POST['name']);
    $new_username = trim($_POST['username']);
    $photo_path = null;

    if (!empty($new_name) && !empty($new_username)) {
        try {
            $check = $pdo->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
            $check->execute([$new_username, $admin_id]);
            
            if ($check->rowCount() > 0) {
                $error = "The username '<b>$new_username</b>' is already taken by another administrator.";
            } else {
                if (isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] === UPLOAD_ERR_OK) {
                    $upload_dir = 'uploads/profiles/';
                    if (!is_dir($upload_dir)) {
                        mkdir($upload_dir, 0777, true);
                    }
                    
                    $file_ext = strtolower(pathinfo($_FILES['profile_photo']['name'], PATHINFO_EXTENSION));
                    $allowed_exts = ['jpg', 'jpeg', 'png', 'webp'];
                    
                    if (in_array($file_ext, $allowed_exts)) {
                        $old_photo_stmt = $pdo->prepare("SELECT profile_photo FROM users WHERE id = ?");
                        $old_photo_stmt->execute([$admin_id]);
                        $old_photo = $old_photo_stmt->fetchColumn();
                        if ($old_photo && file_exists($old_photo)) {
                            @unlink($old_photo);
                        }

                        $new_filename = 'admin_' . $admin_id . '_' . time() . '.' . $file_ext;
                        $photo_path = $upload_dir . $new_filename;
                        
                        if (!move_uploaded_file($_FILES['profile_photo']['tmp_name'], $photo_path)) {
                            $error = "Failed to move uploaded profile photo.";
                            $photo_path = null;
                        }
                    } else {
                        $error = "Invalid image format. Only JPG, PNG, and WEBP files are allowed.";
                    }
                }

                if (empty($error)) {
                    if ($photo_path) {
                        $stmt = $pdo->prepare("UPDATE users SET name = ?, username = ?, profile_photo = ? WHERE id = ?");
                        $stmt->execute([$new_name, $new_username, $photo_path, $admin_id]);
                    } else {
                        $stmt = $pdo->prepare("UPDATE users SET name = ?, username = ? WHERE id = ?");
                        $stmt->execute([$new_name, $new_username, $admin_id]);
                    }
                    $_SESSION['admin_name'] = $new_name;

                    $photo_note = $photo_path ? ", updated profile photo" : "";
                    logAudit($pdo, 'UPDATE', 'Profile & System', "Updated own administrator profile (Name: '{$new_name}', Username: '@{$new_username}'{$photo_note}).");

                    $success = "Admin profile information updated successfully!";
                }
            }
        } catch (PDOException $e) {
            $error = "Error updating profile: " . $e->getMessage();
        }
    } else {
        $error = "Full name and username fields are required.";
    }
}

// 2. HANDLE PASSWORD CHANGE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $current_pass = $_POST['current_password'];
    $new_pass = $_POST['new_password'];
    $confirm_pass = $_POST['confirm_password'];

    if (!empty($current_pass) && !empty($new_pass) && !empty($confirm_pass)) {
        if ($new_pass === $confirm_pass) {
            $stmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
            $stmt->execute([$admin_id]);
            $admin_data = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($admin_data && password_verify($current_pass, $admin_data['password'])) {
                $new_hash = password_hash($new_pass, PASSWORD_DEFAULT);
                $update_pass = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
                $update_pass->execute([$new_hash, $admin_id]);

                logAudit($pdo, 'SECURITY', 'Profile & System', "Changed own administrator account password.");

                $success = "Security credentials updated! Password changed successfully.";
            } else {
                $error = "Incorrect current password entered. Verification failed.";
            }
        } else {
            $error = "Your new passwords do not match. Please try again.";
        }
    } else {
        $error = "Please fill in all password fields.";
    }
}

// 3. HANDLE MASTER DATABASE RESET
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['clear_database'])) {
    $admin_password = $_POST['admin_password'] ?? '';

    $stmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
    $stmt->execute([$admin_id]);
    $admin_data = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($admin_data && password_verify($admin_password, $admin_data['password'])) {
        try {
            $pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");
            
            $tables_to_wipe = [
                'attendance',
                'attendance_sessions',
                'student_warnings',
                'students',
                'subjects'
            ];

            foreach ($tables_to_wipe as $table) {
                $pdo->exec("TRUNCATE TABLE `$table`;");
            }

            // Preserve audit_logs and record who executed the master reset
            logAudit($pdo, 'PERMANENT_DELETE', 'Profile & System', "EXECUTED MASTER DATABASE RESET: Permanently wiped all students, attendance records, sessions, warnings, and subjects.");
            
            $success = "System database successfully wiped! All student records, subjects, and logs have been permanently erased for the new academic batch.";
        } catch (Throwable $e) {
            $error = "Failed to clear database: " . $e->getMessage();
        } finally {
            $pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");
        }
    } else {
        logAudit($pdo, 'SECURITY', 'Profile & System', "Failed Master Database Reset attempt due to incorrect authorization password.");
        $error = "Incorrect authorization password! Action blocked for security reasons.";
    }
}

$admin_stmt = $pdo->prepare("SELECT username, name, profile_photo FROM users WHERE id = ?");
$admin_stmt->execute([$admin_id]);
$current_admin = $admin_stmt->fetch(PDO::FETCH_ASSOC);

$admin_name = $current_admin['name'] ?? 'Administrator';
$initials = strtoupper(substr($admin_name, 0, 1));
if (strpos($admin_name, ' ') !== false) {
    $parts = explode(' ', $admin_name);
    $initials = strtoupper(substr($parts[0], 0, 1) . substr(end($parts), 0, 1));
}
?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<style>
    .dashboard-card {
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .dashboard-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 10px 25px rgba(0,0,0,0.08) !important;
    }

    .profile-cover {
        height: 140px;
        background: linear-gradient(135deg, var(--bs-primary) 0%, #6610f2 100%);
        border-radius: 1rem 1rem 0 0;
        position: relative;
    }
    .profile-avatar-wrapper {
        margin-top: -50px;
        position: relative;
        z-index: 2;
    }
    .profile-avatar {
        width: 100px;
        height: 100px;
        font-size: 2.5rem;
        background-color: var(--bs-primary);
        border: 4px solid var(--bg-card);
        box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        object-fit: cover;
    }

    .input-group-text.premium-icon {
        background-color: var(--input-bg);
        border-color: var(--border-light);
        color: var(--text-muted);
        border-right: none;
    }
    .form-control.premium-input-embedded {
        background-color: var(--input-bg) !important; 
        color: var(--text-main) !important; 
        border-color: var(--border-light) !important;
        border-left: none;
    }
    .form-control.premium-input-embedded:focus {
        box-shadow: none !important;
    }
    .input-group:focus-within .premium-icon,
    .input-group:focus-within .premium-input-embedded {
        border-color: var(--bs-primary) !important;
    }
    .input-group:focus-within .premium-icon {
        color: var(--bs-primary);
    }

    .custom-dropzone {
        border: 2px dashed var(--border-light);
        background-color: var(--input-bg);
        border-radius: 12px;
        padding: 1.25rem;
        text-align: center;
        cursor: pointer;
        transition: all 0.2s ease;
        position: relative;
        overflow: hidden;
    }
    .custom-dropzone:hover {
        border-color: var(--bs-primary);
        background-color: rgba(13, 110, 253, 0.03);
    }
    .custom-dropzone input[type="file"] {
        position: absolute;
        top: 0; left: 0; width: 100%; height: 100%;
        opacity: 0;
        cursor: pointer;
    }
    .avatar-preview-container {
        width: 70px;
        height: 70px;
        border-radius: 50%;
        object-fit: cover;
        border: 2px solid var(--bs-primary);
        display: none;
        margin: 0 auto 10px auto;
        box-shadow: 0 4px 10px rgba(0,0,0,0.15);
    }

    .danger-zone-box {
        background: repeating-linear-gradient(
            45deg,
            rgba(220, 53, 69, 0.03),
            rgba(220, 53, 69, 0.03) 10px,
            rgba(220, 53, 69, 0.06) 10px,
            rgba(220, 53, 69, 0.06) 20px
        );
        border: 1px dashed rgba(220, 53, 69, 0.4);
    }

    .info-box {
        background-color: var(--bg-main);
        border: 1px solid var(--border-light);
        border-radius: 12px;
        padding: 1.25rem;
        height: 100%;
    }

    [data-theme="dark"] .swal2-popup {
        background-color: var(--bg-card) !important;
        color: var(--text-main) !important;
    }
    [data-theme="dark"] .swal2-title, [data-theme="dark"] .swal2-content, [data-theme="dark"] .swal2-html-container {
        color: var(--text-main) !important;
    }
</style>

<div class="container-fluid px-4 mb-5 mt-4" style="max-width: 1000px;">
    
    <div class="mb-4 d-flex justify-content-between align-items-center flex-wrap gap-3">
        <div>
            <h2 class="fw-bold text-main mb-1">Executive Dashboard</h2>
            <p class="text-muted small mb-0">Manage your administrative profile and system-wide security settings.</p>
        </div>
    </div>

    <!-- 1. HERO PROFILE BANNER CARD -->
    <div class="card dashboard-card border-0 shadow-sm mb-4 rounded-4 bg-card p-0 overflow-hidden">
        <div class="profile-cover"></div>
        <div class="card-body px-4 px-md-5 pb-4 pt-0 d-flex flex-column flex-sm-row align-items-center text-center text-sm-start gap-4">
            <div class="profile-avatar-wrapper">
                <?php if (!empty($current_admin['profile_photo']) && file_exists($current_admin['profile_photo'])): ?>
                    <img src="<?= htmlspecialchars($current_admin['profile_photo']) ?>" alt="Admin Avatar" class="rounded-circle profile-avatar">
                <?php else: ?>
                    <div class="rounded-circle text-white d-flex align-items-center justify-content-center fw-bold profile-avatar">
                        <?= htmlspecialchars($initials) ?>
                    </div>
                <?php endif; ?>
            </div>
            <div class="mt-2 mt-sm-3 flex-grow-1">
                <h2 class="fw-bold mb-1 text-main"><?= htmlspecialchars($current_admin['name']) ?></h2>
                <div class="d-flex align-items-center justify-content-center justify-content-sm-start gap-2 mt-2">
                    <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 px-3 py-2 rounded-pill fw-bold">
                        <i class="fas fa-shield-alt me-1"></i> Root Administrator
                    </span>
                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-3 py-2 rounded-pill fw-bold">
                        <i class="fas fa-circle me-1" style="font-size: 0.6rem;"></i> Active Session
                    </span>
                </div>
            </div>
            <div class="mt-3 mt-sm-3 align-self-sm-end">
                <button type="button" class="btn btn-outline-primary fw-bold px-4 rounded-pill shadow-sm" data-bs-toggle="modal" data-bs-target="#editProfileModal">
                    <i class="fas fa-pen me-1"></i> Edit Profile
                </button>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <!-- 2. PERSONAL INFORMATION GRID -->
        <div class="col-lg-12">
            <div class="card dashboard-card border-0 shadow-sm rounded-4 bg-card h-100">
                <div class="card-body p-4 p-md-5">
                    <h5 class="fw-bold text-main mb-4"><i class="fas fa-address-card text-secondary me-2"></i> Account Details</h5>
                    
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="info-box">
                                <span class="text-primary small fw-bold d-block mb-1 text-uppercase tracking-wider">Display Name</span>
                                <span class="fw-bold text-main fs-5"><?= htmlspecialchars($current_admin['name']) ?></span>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="info-box">
                                <span class="text-primary small fw-bold d-block mb-1 text-uppercase tracking-wider">Username Handle</span>
                                <span class="fw-bold text-main fs-5">@<?= htmlspecialchars($current_admin['username']) ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. SECURITY & PASSWORD CARD -->
        <div class="col-lg-12">
            <div class="card dashboard-card border-0 shadow-sm rounded-4 bg-card">
                <div class="card-body p-4 p-md-5">
                    <div class="mb-4">
                        <h5 class="fw-bold text-main mb-1"><i class="fas fa-lock text-secondary me-2"></i> Security & Credentials</h5>
                        <p class="text-muted small mb-0">Ensure your account is using a long, random password to stay secure.</p>
                    </div>
                    
                    <form method="POST">
                        <div class="row g-4">
                            <div class="col-md-4">
                                <label class="form-label text-muted small fw-bold">Current Password</label>
                                <div class="input-group shadow-sm rounded-3">
                                    <span class="input-group-text premium-icon"><i class="fas fa-key"></i></span>
                                    <input type="password" name="current_password" class="form-control premium-input-embedded py-2" placeholder="••••••••" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label text-muted small fw-bold">New Password</label>
                                <div class="input-group shadow-sm rounded-3">
                                    <span class="input-group-text premium-icon"><i class="fas fa-lock"></i></span>
                                    <input type="password" name="new_password" class="form-control premium-input-embedded py-2" placeholder="••••••••" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label text-muted small fw-bold">Confirm New Password</label>
                                <div class="input-group shadow-sm rounded-3">
                                    <span class="input-group-text premium-icon"><i class="fas fa-check-circle"></i></span>
                                    <input type="password" name="confirm_password" class="form-control premium-input-embedded py-2" placeholder="••••••••" required>
                                </div>
                            </div>
                        </div>
                        <div class="mt-4 text-end">
                            <button type="submit" name="change_password" class="btn btn-primary fw-bold px-5 py-2 rounded-pill shadow-sm">
                                <i class="fas fa-shield-alt me-1"></i> Update Security Credentials
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- 4. DANGER ZONE CARD (Master Reset) -->
        <div class="col-lg-12">
            <div class="card dashboard-card border-top border-4 border-danger shadow-sm rounded-4 bg-card mt-2">
                <div class="card-body p-4 p-md-5">
                    <h4 class="fw-bold text-danger mb-2"><i class="fas fa-exclamation-triangle me-2"></i> Danger Zone: Master Reset</h4>
                    <p class="text-muted mb-4">
                        Permanently wipe all student profiles, attendance history, subjects, sessions, and warning logs to prepare the system for a <strong>new academic batch</strong>. Your admin login credentials and audit logs will remain safe.
                    </p>
                    
                    <form method="POST" id="dangerZoneForm">
                        <input type="hidden" name="clear_database" value="1">
                        
                        <div class="row align-items-end g-3 p-4 rounded-4 danger-zone-box">
                            <div class="col-md-7">
                                <label class="form-label text-danger fw-bold small">Enter Admin Password to Authorize</label>
                                <div class="input-group shadow-sm rounded-3">
                                    <span class="input-group-text bg-danger bg-opacity-10 border-danger text-danger border-end-0"><i class="fas fa-lock"></i></span>
                                    <input type="password" name="admin_password" id="adminResetPassword" class="form-control border-danger border-start-0 py-2 ps-0 shadow-none" style="background-color: var(--input-bg); color: var(--text-main);" placeholder="Verify your identity..." required>
                                </div>
                            </div>
                            <div class="col-md-5">
                                <button type="submit" class="btn btn-danger fw-bold w-100 py-2 rounded-pill shadow-sm">
                                    <i class="fas fa-skull-crossbones me-1"></i> Permanently Clear Database
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- EDIT PROFILE MODAL -->
<div class="modal fade" id="editProfileModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow-lg border-0 rounded-4 bg-card text-main">
            <form method="POST" enctype="multipart/form-data">
                <div class="modal-header bg-primary text-white border-0 p-4 rounded-top-4">
                    <h5 class="modal-title fw-bold"><i class="fas fa-user-edit me-2"></i> Edit Profile Information</h5>
                    <button type="button" class="btn-close btn-close-white shadow-none" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Full Name</label>
                        <div class="input-group shadow-sm rounded-3">
                            <span class="input-group-text premium-icon"><i class="fas fa-user"></i></span>
                            <input type="text" name="name" class="form-control premium-input-embedded py-2" value="<?= htmlspecialchars($current_admin['name']) ?>" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Username Handle</label>
                        <div class="input-group shadow-sm rounded-3">
                            <span class="input-group-text premium-icon"><i class="fas fa-at"></i></span>
                            <input type="text" name="username" class="form-control premium-input-embedded py-2" value="<?= htmlspecialchars($current_admin['username']) ?>" required>
                        </div>
                    </div>
                    
                    <div class="mb-2">
                        <label class="form-label fw-bold small text-muted">Profile Photo (Optional)</label>
                        <div class="custom-dropzone" id="dropzoneBox">
                            <img id="avatarPreview" class="avatar-preview-container" alt="Preview">
                            <div id="dropzoneText">
                                <i class="fas fa-cloud-upload-alt text-primary fa-2x mb-2"></i>
                                <p class="mb-1 fw-bold text-main small">Click to upload or drag & drop</p>
                                <span class="text-muted" style="font-size: 0.75rem;">JPG, PNG, or WEBP (Square format recommended)</span>
                            </div>
                            <input type="file" name="profile_photo" id="profilePhotoInput" accept=".jpg,.jpeg,.png,.webp">
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top-0 p-4 pt-0 bg-transparent">
                    <button type="button" class="btn border fw-bold px-4 rounded-pill shadow-none" style="background-color: var(--bg-main); color: var(--text-main); border-color: var(--border-light) !important;" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="update_profile" class="btn btn-primary fw-bold px-4 rounded-pill shadow-sm"><i class="fas fa-save me-1"></i> Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    function getSwalTheme() {
        const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
        const rootStyles = getComputedStyle(document.documentElement);
        return {
            bg: rootStyles.getPropertyValue('--bg-card').trim() || (isDark ? '#1e1e1e' : '#ffffff'),
            color: rootStyles.getPropertyValue('--text-main').trim() || (isDark ? '#e0e0e0' : '#212529'),
            cancelBtn: isDark ? '#334155' : '#6c757d'
        };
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

    document.getElementById('profilePhotoInput').addEventListener('change', function() {
        const file = this.files[0];
        if (file) {
            const reader = new FileReader();
            reader.onload = function(event) {
                const previewImg = document.getElementById('avatarPreview');
                const dropzoneText = document.getElementById('dropzoneText');
                previewImg.src = event.target.result;
                previewImg.style.display = 'block';
                dropzoneText.style.display = 'none';
            }
            reader.readAsDataURL(file);
        }
    });

    document.getElementById('dangerZoneForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const form = this;
        const theme = getSwalTheme();
        
        Swal.fire({
            title: 'CRITICAL WARNING',
            html: `You are about to <b class="text-danger">permanently erase ALL records</b>.<br><br>This includes every student profile, all attendance history, subjects, and warning logs.<br><br><b>This action CANNOT be undone!</b>`,
            icon: 'warning',
            background: theme.bg,
            color: theme.color,
            showCancelButton: true,
            confirmButtonColor: '#dc3545',
            cancelButtonColor: theme.cancelBtn,
            confirmButtonText: '<i class="fas fa-skull-crossbones me-1"></i> Yes, wipe the database',
            cancelButtonText: 'Cancel'
        }).then((result) => {
            if (result.isConfirmed) {
                Swal.fire({
                    title: 'Wiping Database...',
                    html: 'Erasing records and resetting tables...',
                    background: theme.bg,
                    color: theme.color,
                    allowOutsideClick: false,
                    showConfirmButton: false,
                    didOpen: () => { Swal.showLoading(); }
                });
                form.submit();
            }
        });
    });
</script>

<?php if($success): ?>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const theme = getSwalTheme();
        if (`<?= addslashes($success) ?>`.includes("wiped")) {
            Swal.fire({
                title: 'Database Cleared!',
                html: `<?= addslashes($success) ?>`,
                icon: 'success',
                background: theme.bg,
                color: theme.color,
                confirmButtonText: 'Understood',
                confirmButtonColor: '#198754'
            });
        } else {
            Toast.fire({ 
                icon: 'success', 
                title: `<?= addslashes(strip_tags($success)) ?>`,
                background: theme.bg,
                color: theme.color
            });
        }
    });
</script>
<?php endif; ?>

<?php if($error): ?>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const theme = getSwalTheme();
        Swal.fire({
            title: 'Action Blocked',
            html: `<?= addslashes($error) ?>`,
            icon: 'error',
            background: theme.bg,
            color: theme.color,
            confirmButtonColor: '#dc3545'
        });
    });
</script>
<?php endif; ?>

<?php ob_end_flush(); include 'footer.php'; ?>