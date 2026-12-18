<?php
session_start();
require_once 'db_connect.php';

if (isset($_SESSION['admin_id'])) { header("Location: admin_dashboard.php"); exit(); }
$error = '';
$is_timeout = false;

if (isset($_GET['error']) && $_GET['error'] === 'timeout') {
    $error = "Your session expired due to 30 minutes of inactivity. Please log in again.";
    $is_timeout = true;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['login'])) {
    $username = trim($_POST['username']); 
    $password = $_POST['password'];
    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND deleted_at IS NULL"); 
    $stmt->execute([$username]);
    $user = $stmt->fetch();
    if ($user && password_verify($password, $user['password'])) {
        $_SESSION['admin_id'] = $user['id']; 
        $_SESSION['admin_name'] = $user['name'];
        $_SESSION['last_activity'] = time();

        logAudit($pdo, 'LOGIN', 'Authentication', "Administrator '{$user['name']}' (@{$user['username']}) signed in.", $user['id'], $user['name']);

        header("Location: admin_dashboard.php"); exit();
    } else { 
        $error = "Invalid username or password."; 
        $is_timeout = false;
        logAudit($pdo, 'SECURITY', 'Authentication', "Failed login attempt using username '{$username}'.", null, 'Guest / Unknown');
    }
}
include 'header.php';
?>
<div class="container mt-5">
    <div class="row justify-content-center">
        <div class="col-md-5">
            <div class="card dashboard-card p-4 border-top border-4 border-primary">
                <div class="text-center mb-4"><i class="fas fa-user-shield fa-3x text-primary mb-3"></i><h4>Admin Area</h4><p class="text-muted small">Login to manage the system</p></div>
                
                <?php if($error): ?>
                    <div class="alert <?= $is_timeout ? 'alert-warning' : 'alert-danger' ?> p-2 text-center">
                        <i class="fas <?= $is_timeout ? 'fa-hourglass-end' : 'fa-exclamation-circle' ?> me-1"></i> <?= $error ?>
                    </div>
                <?php endif; ?>

                <form action="admin_login.php" method="POST">
                    <div class="mb-3"><label class="form-label">Username</label><input type="text" name="username" class="form-control" required></div>
                    <div class="mb-3"><label class="form-label">Password</label><input type="password" name="password" class="form-control" required></div>
                    <button type="submit" name="login" class="btn btn-primary w-100 mb-3">Login</button>
                </form>
                
                <div class="alert alert-secondary text-center small mb-0 p-2" role="alert">
                    <i class="fas fa-info-circle me-1"></i> The Admin Login portal is strictly reserved for authorized system administrators. Regular guests and students should use the Student Portal to view attendance records based on current term visibility settings.
                </div>
            </div>
        </div>
    </div>
</div>
<?php include 'footer.php'; ?>