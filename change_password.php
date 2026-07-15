<?php
require 'includes/auth.php';
requireLogin();   // any role can use this - it only ever touches their OWN account
require 'config/db.php';

$error = "";
$success = "";
$userId = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $currentPassword = $_POST['current_password'];
    $newPassword = $_POST['new_password'];
    $confirmPassword = $_POST['confirm_password'];

    // Look up the user's current hashed password to verify they really are who they say
    $stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();

    if (!$user || !password_verify($currentPassword, $user['password'])) {
        $error = "Current password is incorrect.";
    } elseif (strlen($newPassword) < 6) {
        $error = "New password must be at least 6 characters.";
    } elseif ($newPassword !== $confirmPassword) {
        $error = "New password and confirmation do not match.";
    } else {
        $newHashed = password_hash($newPassword, PASSWORD_DEFAULT);
        // WHERE id = ? scopes this to the logged-in user's own row only -
        // there is no way to pass in a different user's id from this form.
        $update = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
        $update->bind_param("si", $newHashed, $userId);
        $update->execute();
        $success = "Password updated successfully.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Change Password</title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="container">
    <h1>Change Password</h1>

    <p style="background:#eef4ff; border-left:4px solid #1a3c6e; padding:10px 14px; font-size:14px; margin-top:10px;">
        Note: If  your account was created by the admin then
         the default initial password for your account is <strong>12345</strong> Please use it below as your
        "Current Password" and set your own new password.
    </p>

    <?php if ($error): ?>
        <p class="error"><?= htmlspecialchars($error) ?></p>
    <?php endif; ?>

    <?php if ($success): ?>
        <p style="color:green;"><?= htmlspecialchars($success) ?></p>
    <?php endif; ?>

    <form method="POST">
        <label>Current Password</label>
        <input type="password" name="current_password" required>

        <label>New Password</label>
        <input type="password" name="new_password" required>

        <label>Confirm New Password</label>
        <input type="password" name="confirm_password" required>

        <button type="submit">Update Password</button>
    </form>

    <p style="margin-top:16px;"><a href="<?= htmlspecialchars($_SESSION['role']) ?>/dashboard.php">Back to Dashboard</a></p>
</div>
</body>
</html>