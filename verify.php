<?php
require 'config/db.php';

$message = "";
$isSuccess = false;

$token = $_GET['token'] ?? '';

if ($token === '') {
    $message = "Invalid verification link.";
} else {
    $stmt = $conn->prepare("SELECT id FROM users WHERE verification_token = ?");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows === 1) {
        $stmt->bind_result($userId);
        $stmt->fetch();

        $update = $conn->prepare("UPDATE users SET email_verified = 1, verification_token = NULL WHERE id = ?");
        $update->bind_param("i", $userId);
        $update->execute();

        $message = "Your email has been verified! You can now log in.";
        $isSuccess = true;
    } else {
        $message = "This verification link is invalid or has already been used.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Email Verification</title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="container">
    <h1>Email Verification</h1>
    <p style="color: <?= $isSuccess ? 'green' : '#c0392b' ?>;"><?= htmlspecialchars($message) ?></p>
    <p style="margin-top:16px;"><a href="login.php">Go to Login</a></p>
</div>
</body>
</html>
