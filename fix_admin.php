<?php
require_once 'db_connect.php';

$username = 'johnraymart';
$password = 'admin123';
$name = 'John Raymart Dordines';

// Generate a fresh, secure hash using your server's PHP
$hashed_password = password_hash($password, PASSWORD_DEFAULT);

// Check if the account already exists
$check = $pdo->prepare("SELECT id FROM users WHERE username = ?");
$check->execute([$username]);

if ($check->rowCount() > 0) {
    // Account exists, just update the password
    $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE username = ?");
    $stmt->execute([$hashed_password, $username]);
    echo "<h3 style='color: green;'>Success! Password successfully reset for <b>$username</b>.</h3>";
} else {
    // Account doesn't exist, insert it fresh
    $stmt = $pdo->prepare("INSERT INTO users (username, password, name, role) VALUES (?, ?, ?, 'admin')");
    $stmt->execute([$username, $hashed_password, $name]);
    echo "<h3 style='color: green;'>Success! Account for <b>$username</b> was newly created.</h3>";
}

echo "<p>You can now log in with:<br>Username: <b>$username</b><br>Password: <b>$password</b></p>";
echo "<p><a href='admin_login.php'>Click here to go to the Admin Login</a></p>";
echo "<br><p style='color: red;'><b>Important Security Step:</b> Please delete this <code>fix_admin.php</code> file immediately after you successfully log in!</p>";
?>