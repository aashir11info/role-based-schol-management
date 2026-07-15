<?php
require 'config/db.php';
$error = "";
$success = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $role = $_POST['role'];
    $childName = trim($_POST['child_name'] ?? '');

    $allowedRoles = ['student', 'parent']; // admin & teacher accounts are NOT self-serve

    if ($role === 'parent' && $childName === '') {
        $error = "Please enter your child's exact registered name.";
    } elseif ($name === '' || $email === '' || $password === '' || !in_array($role, $allowedRoles)) {
        $error = "Please fill all fields correctly.";
    } else {
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows > 0) {
            $error = "That email is already registered.";
        } else {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $token = bin2hex(random_bytes(32)); // 64-char verification token

            $insert = $conn->prepare("INSERT INTO users (name, email, password, role, email_verified, verification_token) VALUES (?, ?, ?, ?, 0, ?)");
            $insert->bind_param("sssss", $name, $email, $hashed, $role, $token);

            if ($insert->execute()) {
                $newUserId = $insert->insert_id;

                // Build the verification link
                $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
                $baseUrl = $protocol . $_SERVER['HTTP_HOST'] . dirname($_SERVER['SCRIPT_NAME']);
                $verifyLink = $baseUrl . '/verify.php?token=' . $token;

                // Try to actually send the email. On many free hosts (and on
                // local XAMPP without SMTP configured) PHP's mail() may fail
                // silently or not be configured at all - so we don't rely on
                // it working, and the @ suppresses a warning if it's unavailable.
                $subject = "Verify your School Management System account";
                $body = "Hi $name,\n\nPlease verify your account by clicking this link:\n$verifyLink\n\nThanks!";
                $mailSent = @mail($email, $subject, $body);

                if ($role === 'parent') {
                    $studentLookup = $conn->prepare("SELECT id FROM users WHERE name = ? AND role = 'student'");
                    $studentLookup->bind_param("s", $childName);
                    $studentLookup->execute();
                    $studentLookup->store_result();

                    if ($studentLookup->num_rows === 1) {
                        $studentLookup->bind_result($studentId);
                        $studentLookup->fetch();
                        $link = $conn->prepare("INSERT INTO parent_student (parent_id, student_id) VALUES (?, ?)");
                        $link->bind_param("ii", $newUserId, $studentId);
                        $link->execute();
                        $success = "Account created and linked to your child's record! ";
                    } elseif ($studentLookup->num_rows > 1) {
                        $success = "Account created, but multiple students share that name - ask the admin to link your account manually. ";
                    } else {
                        $success = "Account created, but no student was found with that exact name - ask the admin to link your account manually. ";
                    }
                } else {
                    $success = "Account created! ";
                }

                $success .= "Please verify your email before logging in.";

                // Fallback: show the verification link directly on screen.
                // Real email delivery from free hosting (XAMPP locally or
                // InfinityFree) is unreliable, so this keeps the flow usable
                // for a class demo even if the actual email never arrives.
                $success .= " <br><br><strong>Verification link:</strong><br><a href='" . htmlspecialchars($verifyLink) . "'>" . htmlspecialchars($verifyLink) . "</a>";
                if (!$mailSent) {
                    $success .= "<br><small>(Email could not be sent automatically on this server - use the link above to verify.)</small>";
                }
            } else {
                $error = "Something went wrong. Try again.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Register - School Management System</title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="container">
    <h1>Create Account</h1>

    <?php if ($error): ?>
        <p class="error"><?= htmlspecialchars($error) ?></p>
    <?php endif; ?>

    <?php if ($success): ?>
        <p style="color:green;"><?= $success /* contains safe pre-escaped HTML built above, not raw user input */ ?></p>
    <?php endif; ?>

    <form method="POST" id="registerForm">
        <label>Full Name</label>
        <input type="text" name="name" required>

        <label>Email</label>
        <input type="email" name="email" required>

        <label>Password</label>
        <input type="password" name="password" required>

        <label>Role</label>
        <select name="role" id="roleSelect" required>
            <option value="">-- Select Role --</option>
            <option value="student">Student</option>
            <option value="parent">Parent</option>
        </select>

        <div id="childNameField" style="display:none;">
            <label>Child's Full Name (must exactly match their registered student account)</label>
            <input type="text" name="child_name" id="childNameInput">
        </div>

        <button type="submit">Register</button>
    </form>

    <script>
        const roleSelect = document.getElementById('roleSelect');
        const childNameField = document.getElementById('childNameField');
        const childNameInput = document.getElementById('childNameInput');

        roleSelect.addEventListener('change', function() {
            if (this.value === 'parent') {
                childNameField.style.display = 'block';
                childNameInput.setAttribute('required', 'required');
            } else {
                childNameField.style.display = 'none';
                childNameInput.removeAttribute('required');
            }
        });
    </script>

    <p style="margin-top:16px; font-size:13px; color:#555;">
        Note: Teacher and Admin accounts can't be self-registered. Ask an existing admin
        to create one for you from the Admin Dashboard.<br>
        For Quick Admin Support contact at <strong>vibesketchgraphics@gmail.com</strong>.
    </p>

    <p style="margin-top:16px;">Already have an account? <a href="login.php">Login here</a></p>
</div>
</body>
</html>
