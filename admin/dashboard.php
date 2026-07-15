<?php
require '../includes/auth.php';
requireRole(['admin']);          // ONLY admins may reach this page
require '../config/db.php';

$adminId = $_SESSION['user_id'];
$message = "";

// ==========================================================
// HANDLE ALL POST ACTIONS
// Every action redirects back to this page afterward
// (Post/Redirect/Get) so refreshing never resubmits a form.
// ==========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ---- Add a new user (admin sets an initial password, but
    // this is the ONLY time admin ever touches a password - there
    // is no "edit password" feature anywhere on this page) ----
    if ($action === 'add_user') {
        $name = trim($_POST['name']);
        $email = trim($_POST['email']);
        $password = $_POST['password'];
        $role = $_POST['role'];
        $allowedRoles = ['admin', 'teacher', 'student', 'parent'];

        if ($name !== '' && $email !== '' && $password !== '' && in_array($role, $allowedRoles)) {
            $check = $conn->prepare("SELECT id FROM users WHERE email = ?");
            $check->bind_param("s", $email);
            $check->execute();
            $check->store_result();

            if ($check->num_rows === 0) {
                $hashed = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("INSERT INTO users (name, email, password, role, email_verified) VALUES (?, ?, ?, ?, 1)");
                $stmt->bind_param("ssss", $name, $email, $hashed, $role);
                $stmt->execute();
                header("Location: dashboard.php?msg=" . urlencode("User added."));
                exit;
            } else {
                header("Location: dashboard.php?msg=" . urlencode("That email is already registered."));
                exit;
            }
        }
    }

    // ---- Update a user's name (never touches password) ----
    if ($action === 'update_user_name') {
        $userId = (int)$_POST['user_id'];
        $newName = trim($_POST['new_name']);

        if ($newName !== '') {
            $stmt = $conn->prepare("UPDATE users SET name = ? WHERE id = ?");
            $stmt->bind_param("si", $newName, $userId);
            $stmt->execute();
            header("Location: dashboard.php?msg=" . urlencode("Name updated."));
            exit;
        } else {
            header("Location: dashboard.php?msg=" . urlencode("Name cannot be empty."));
            exit;
        }
    }

    // ---- Manually mark a user's email as verified (fallback since real
    // email sending is unreliable on free hosting) ----
    if ($action === 'verify_user') {
        $userId = (int)$_POST['user_id'];
        $stmt = $conn->prepare("UPDATE users SET email_verified = 1, verification_token = NULL WHERE id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        header("Location: dashboard.php?msg=" . urlencode("User manually verified."));
        exit;
    }

    // ---- Remove a user ----
    if ($action === 'delete_user') {
        $userId = (int)$_POST['user_id'];

        if ($userId === $adminId) {
            header("Location: dashboard.php?msg=" . urlencode("You cannot delete your own account."));
            exit;
        }

        $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        header("Location: dashboard.php?msg=" . urlencode("User removed."));
        exit;
    }

    // ---- Change a user's role (password is never touched here) ----
    if ($action === 'change_role') {
        $userId = (int)$_POST['user_id'];
        $newRole = $_POST['new_role'];
        $allowedRoles = ['admin', 'teacher', 'student', 'parent'];

        if (in_array($newRole, $allowedRoles)) {
            $stmt = $conn->prepare("UPDATE users SET role = ? WHERE id = ?");
            $stmt->bind_param("si", $newRole, $userId);
            $stmt->execute();
            header("Location: dashboard.php?msg=" . urlencode("Role updated."));
            exit;
        }
    }

    // ---- Add a new class, immediately assigned to a teacher ----
    if ($action === 'add_class') {
        $className = trim($_POST['class_name']);
        $teacherId = (int)$_POST['teacher_id'];

        // Confirm the chosen id actually belongs to a teacher account,
        // so a class can never be handed to a student/parent/admin id.
        $check = $conn->prepare("SELECT id FROM users WHERE id = ? AND role = 'teacher'");
        $check->bind_param("i", $teacherId);
        $check->execute();
        $check->store_result();

        if ($className !== '' && $check->num_rows === 1) {
            $stmt = $conn->prepare("INSERT INTO classes (class_name, teacher_id) VALUES (?, ?)");
            $stmt->bind_param("si", $className, $teacherId);
            $stmt->execute();
            header("Location: dashboard.php?msg=" . urlencode("Class added."));
            exit;
        } else {
            header("Location: dashboard.php?msg=" . urlencode("Invalid class name or teacher."));
            exit;
        }
    }

    // ---- Rename an existing class ----
    if ($action === 'rename_class') {
        $classId = (int)$_POST['class_id'];
        $newName = trim($_POST['class_name']);

        if ($newName !== '') {
            $stmt = $conn->prepare("UPDATE classes SET class_name = ? WHERE id = ?");
            $stmt->bind_param("si", $newName, $classId);
            $stmt->execute();
            header("Location: dashboard.php?msg=" . urlencode("Class renamed."));
            exit;
        } else {
            header("Location: dashboard.php?msg=" . urlencode("Class name cannot be empty."));
            exit;
        }
    }

    // ---- Reassign an existing class to a different teacher ----
    if ($action === 'reassign_teacher') {
        $classId = (int)$_POST['class_id'];
        $teacherId = (int)$_POST['teacher_id'];

        $check = $conn->prepare("SELECT id FROM users WHERE id = ? AND role = 'teacher'");
        $check->bind_param("i", $teacherId);
        $check->execute();
        $check->store_result();

        if ($check->num_rows === 1) {
            $stmt = $conn->prepare("UPDATE classes SET teacher_id = ? WHERE id = ?");
            $stmt->bind_param("ii", $teacherId, $classId);
            $stmt->execute();
            header("Location: dashboard.php?msg=" . urlencode("Teacher reassigned."));
            exit;
        }
    }

    // ---- Enroll a student into a class ----
    if ($action === 'enroll_student') {
        $studentId = (int)$_POST['student_id'];
        $classId = (int)$_POST['class_id'];

        $check = $conn->prepare("SELECT id FROM users WHERE id = ? AND role = 'student'");
        $check->bind_param("i", $studentId);
        $check->execute();
        $check->store_result();

        $dupe = $conn->prepare("SELECT id FROM enrollments WHERE student_id = ? AND class_id = ?");
        $dupe->bind_param("ii", $studentId, $classId);
        $dupe->execute();
        $dupe->store_result();

        if ($check->num_rows === 1 && $dupe->num_rows === 0) {
            $stmt = $conn->prepare("INSERT INTO enrollments (student_id, class_id) VALUES (?, ?)");
            $stmt->bind_param("ii", $studentId, $classId);
            $stmt->execute();
            header("Location: dashboard.php?msg=" . urlencode("Student enrolled."));
            exit;
        } else {
            header("Location: dashboard.php?msg=" . urlencode("Invalid student, or already enrolled in that class."));
            exit;
        }
    }

    // ---- Update an existing enrollment (move a student to a different class) ----
    if ($action === 'update_enrollment') {
        $enrollmentId = (int)$_POST['enrollment_id'];
        $studentId = (int)$_POST['student_id'];
        $classId = (int)$_POST['class_id'];

        $check = $conn->prepare("SELECT id FROM users WHERE id = ? AND role = 'student'");
        $check->bind_param("i", $studentId);
        $check->execute();
        $check->store_result();

        $dupe = $conn->prepare("SELECT id FROM enrollments WHERE student_id = ? AND class_id = ? AND id != ?");
        $dupe->bind_param("iii", $studentId, $classId, $enrollmentId);
        $dupe->execute();
        $dupe->store_result();

        if ($check->num_rows === 1 && $dupe->num_rows === 0) {
            $stmt = $conn->prepare("UPDATE enrollments SET student_id = ?, class_id = ? WHERE id = ?");
            $stmt->bind_param("iii", $studentId, $classId, $enrollmentId);
            $stmt->execute();
            header("Location: dashboard.php?msg=" . urlencode("Enrollment updated."));
            exit;
        } else {
            header("Location: dashboard.php?msg=" . urlencode("Invalid selection, or that enrollment already exists."));
            exit;
        }
    }

    // ---- Remove an enrollment ----
    if ($action === 'delete_enrollment') {
        $enrollmentId = (int)$_POST['enrollment_id'];
        $stmt = $conn->prepare("DELETE FROM enrollments WHERE id = ?");
        $stmt->bind_param("i", $enrollmentId);
        $stmt->execute();
        header("Location: dashboard.php?msg=" . urlencode("Enrollment removed."));
        exit;
    }

    // ---- Link a parent to a student ----
    if ($action === 'link_parent') {
        $parentId = (int)$_POST['parent_id'];
        $studentId = (int)$_POST['student_id'];

        $checkParent = $conn->prepare("SELECT id FROM users WHERE id = ? AND role = 'parent'");
        $checkParent->bind_param("i", $parentId);
        $checkParent->execute();
        $checkParent->store_result();

        $checkStudent = $conn->prepare("SELECT id FROM users WHERE id = ? AND role = 'student'");
        $checkStudent->bind_param("i", $studentId);
        $checkStudent->execute();
        $checkStudent->store_result();

        $dupe = $conn->prepare("SELECT id FROM parent_student WHERE parent_id = ? AND student_id = ?");
        $dupe->bind_param("ii", $parentId, $studentId);
        $dupe->execute();
        $dupe->store_result();

        if ($checkParent->num_rows === 1 && $checkStudent->num_rows === 1 && $dupe->num_rows === 0) {
            $stmt = $conn->prepare("INSERT INTO parent_student (parent_id, student_id) VALUES (?, ?)");
            $stmt->bind_param("ii", $parentId, $studentId);
            $stmt->execute();
            header("Location: dashboard.php?msg=" . urlencode("Parent linked to student."));
            exit;
        } else {
            header("Location: dashboard.php?msg=" . urlencode("Invalid selection, or link already exists."));
            exit;
        }
    }

    // ---- Update an existing parent-student link (change parent and/or student) ----
    if ($action === 'update_parent_link') {
        $linkId = (int)$_POST['link_id'];
        $parentId = (int)$_POST['parent_id'];
        $studentId = (int)$_POST['student_id'];

        $checkParent = $conn->prepare("SELECT id FROM users WHERE id = ? AND role = 'parent'");
        $checkParent->bind_param("i", $parentId);
        $checkParent->execute();
        $checkParent->store_result();

        $checkStudent = $conn->prepare("SELECT id FROM users WHERE id = ? AND role = 'student'");
        $checkStudent->bind_param("i", $studentId);
        $checkStudent->execute();
        $checkStudent->store_result();

        $dupe = $conn->prepare("SELECT id FROM parent_student WHERE parent_id = ? AND student_id = ? AND id != ?");
        $dupe->bind_param("iii", $parentId, $studentId, $linkId);
        $dupe->execute();
        $dupe->store_result();

        if ($checkParent->num_rows === 1 && $checkStudent->num_rows === 1 && $dupe->num_rows === 0) {
            $stmt = $conn->prepare("UPDATE parent_student SET parent_id = ?, student_id = ? WHERE id = ?");
            $stmt->bind_param("iii", $parentId, $studentId, $linkId);
            $stmt->execute();
            header("Location: dashboard.php?msg=" . urlencode("Parent-student link updated."));
            exit;
        } else {
            header("Location: dashboard.php?msg=" . urlencode("Invalid selection, or that link already exists."));
            exit;
        }
    }

    // ---- Remove a parent-student link ----
    if ($action === 'delete_parent_link') {
        $linkId = (int)$_POST['link_id'];
        $stmt = $conn->prepare("DELETE FROM parent_student WHERE id = ?");
        $stmt->bind_param("i", $linkId);
        $stmt->execute();
        header("Location: dashboard.php?msg=" . urlencode("Parent-student link removed."));
        exit;
    }
}

if (isset($_GET['msg'])) {
    $message = $_GET['msg'];
}

// ==========================================================
// DATA FOR DISPLAY
// ==========================================================

// Pagination for the All Users table (20 per page)
$usersPerPage = 20;
$currentPage = isset($_GET['user_page']) ? max(1, (int)$_GET['user_page']) : 1;
$totalUsersResult = $conn->query("SELECT COUNT(*) AS total FROM users")->fetch_assoc();
$totalUsers = $totalUsersResult['total'];
$totalPages = max(1, ceil($totalUsers / $usersPerPage));
$currentPage = min($currentPage, $totalPages);
$offset = ($currentPage - 1) * $usersPerPage;

$allUsersStmt = $conn->prepare("SELECT id, name, email, role, email_verified FROM users ORDER BY role, name LIMIT ? OFFSET ?");
$allUsersStmt->bind_param("ii", $usersPerPage, $offset);
$allUsersStmt->execute();
$allUsers = $allUsersStmt->get_result()->fetch_all(MYSQLI_ASSOC);

$teachers = $conn->query("SELECT id, name FROM users WHERE role = 'teacher' ORDER BY name")->fetch_all(MYSQLI_ASSOC);
$students = $conn->query("SELECT id, name FROM users WHERE role = 'student' ORDER BY name")->fetch_all(MYSQLI_ASSOC);
$parents = $conn->query("SELECT id, name FROM users WHERE role = 'parent' ORDER BY name")->fetch_all(MYSQLI_ASSOC);

$classes = $conn->query("
    SELECT classes.id, classes.class_name, users.id AS teacher_id, users.name AS teacher_name
    FROM classes
    JOIN users ON classes.teacher_id = users.id
    ORDER BY classes.class_name
")->fetch_all(MYSQLI_ASSOC);

$enrollments = $conn->query("
    SELECT enrollments.id, enrollments.student_id, enrollments.class_id,
           su.name AS student_name, c.class_name
    FROM enrollments
    JOIN users su ON enrollments.student_id = su.id
    JOIN classes c ON enrollments.class_id = c.id
    ORDER BY su.name
")->fetch_all(MYSQLI_ASSOC);

$parentLinks = $conn->query("
    SELECT parent_student.id, parent_student.parent_id, parent_student.student_id,
           pu.name AS parent_name, su.name AS student_name
    FROM parent_student
    JOIN users pu ON parent_student.parent_id = pu.id
    JOIN users su ON parent_student.student_id = su.id
    ORDER BY su.name
")->fetch_all(MYSQLI_ASSOC);

// Full relationship overview: student -> class -> teacher -> parent(s) -> grade
$overview = $conn->query("
    SELECT
        su.id AS student_id, su.name AS student_name,
        c.class_name,
        tu.name AS teacher_name,
        GROUP_CONCAT(DISTINCT pu.name SEPARATOR ', ') AS parent_names,
        g.grade
    FROM enrollments e
    JOIN users su ON e.student_id = su.id
    JOIN classes c ON e.class_id = c.id
    JOIN users tu ON c.teacher_id = tu.id
    LEFT JOIN parent_student ps ON ps.student_id = e.student_id
    LEFT JOIN users pu ON ps.parent_id = pu.id
    LEFT JOIN grades g ON g.student_id = e.student_id AND g.class_id = e.class_id
    GROUP BY e.student_id, c.id
    ORDER BY su.name, c.class_name
")->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin Dashboard</title>
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<div class="dashboard">
    <div class="top-bar">
        <div>
            <h1>Admin Dashboard</h1>
            <span class="badge">Role: Admin</span>
        </div>
        <div>
            Welcome, <?= htmlspecialchars($_SESSION['name']) ?> |
            <a href="../change_password.php">Change Password</a> | <a href="../logout.php">Logout</a>
        </div>
    </div>

    <?php if ($message): ?>
        <p><strong><?= htmlspecialchars($message) ?></strong></p>
    <?php endif; ?>

    <!-- ===================== USERS ===================== -->
    <h2>All Users</h2>
    <input type="text" id="userSearch" placeholder="Search by name, email, or role..." style="margin-bottom:10px;" onkeyup="filterUsers()">
    <div class="table-wrap"><table id="usersTable">
        <tr><th>ID</th><th>Name</th><th>Email</th><th>Role</th><th>Verified</th><th>Change Role</th><th>Remove</th></tr>
        <?php foreach ($allUsers as $u): ?>
        <tr>
            <td><?= $u['id'] ?></td>
            <td>
                <form method="POST" style="margin:0; display:flex; gap:6px;">
                    <input type="hidden" name="action" value="update_user_name">
                    <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                    <input type="text" name="new_name" value="<?= htmlspecialchars($u['name']) ?>" style="margin:0; padding:6px; width:130px;" required>
                    <button type="submit" style="margin:0; padding:6px 10px;">Save</button>
                </form>
            </td>
            <td><?= htmlspecialchars($u['email']) ?></td>
            <td><?= htmlspecialchars($u['role']) ?></td>
            <td>
                <?php if ((int)$u['email_verified'] === 1): ?>
                    <span style="color:green;">&#10003; Verified</span>
                <?php else: ?>
                    <form method="POST" style="margin:0;">
                        <input type="hidden" name="action" value="verify_user">
                        <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                        <button type="submit" style="margin:0; padding:6px 10px;">Verify Now</button>
                    </form>
                <?php endif; ?>
            </td>
            <td>
                <form method="POST" style="margin:0; display:flex; gap:6px;">
                    <input type="hidden" name="action" value="change_role">
                    <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                    <select name="new_role" style="margin:0; padding:6px;">
                        <?php foreach (['admin','teacher','student','parent'] as $r): ?>
                            <option value="<?= $r ?>" <?= $r === $u['role'] ? 'selected' : '' ?>><?= ucfirst($r) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" style="margin:0; padding:6px 10px;">Update</button>
                </form>
            </td>
            <td>
                <?php if ($u['id'] !== $adminId): ?>
                <form method="POST" style="margin:0;" onsubmit="return confirm('Remove <?= htmlspecialchars($u['name']) ?>? This cannot be undone.');">
                    <input type="hidden" name="action" value="delete_user">
                    <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                    <button type="submit" style="margin:0; padding:6px 10px; background:#c0392b;">Remove</button>
                </form>
                <?php else: ?>
                    <em>(you)</em>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
    </table></div>

    <div style="margin-top:10px; display:flex; gap:8px; align-items:center;">
        <?php if ($currentPage > 1): ?>
            <a class="btn" href="?user_page=<?= $currentPage - 1 ?>">&laquo; Previous</a>
        <?php endif; ?>
        <span>Page <?= $currentPage ?> of <?= $totalPages ?> (<?= $totalUsers ?> users)</span>
        <?php if ($currentPage < $totalPages): ?>
            <a class="btn" href="?user_page=<?= $currentPage + 1 ?>">Next &raquo;</a>
        <?php endif; ?>
    </div>

    <script>
        // Client-side live search - filters the currently loaded page of
        // users by name, email, or role. Since pagination limits each page
        // to 20 rows, this stays fast without needing a server round-trip.
        function filterUsers() {
            const query = document.getElementById('userSearch').value.toLowerCase();
            const rows = document.querySelectorAll('#usersTable tr');
            rows.forEach((row, index) => {
                if (index === 0) return; // skip header row
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(query) ? '' : 'none';
            });
        }
    </script>

    <h2>Add a New User</h2>
    <form method="POST">
        <input type="hidden" name="action" value="add_user">
        <label>Full Name</label>
        <input type="text" name="name" required>

        <label>Email</label>
        <input type="email" name="email" required>

        <label>Initial Password</label>
        <input type="password" name="password" required>

        <label>Role</label>
        <select name="role" required>
            <option value="admin">Admin</option>
            <option value="teacher">Teacher</option>
            <option value="student">Student</option>
            <option value="parent">Parent</option>
        </select>

        <button type="submit">Add User</button>
    </form>

    <!-- ===================== CLASSES ===================== -->
    <h2>All Classes</h2>
    <table>
        <tr><th>ID</th><th>Rename Class</th><th>Teacher</th><th>Reassign Teacher</th></tr>
        <?php foreach ($classes as $c): ?>
        <tr>
            <td><?= $c['id'] ?></td>
            <td>
                <form method="POST" style="margin:0; display:flex; gap:6px;">
                    <input type="hidden" name="action" value="rename_class">
                    <input type="hidden" name="class_id" value="<?= $c['id'] ?>">
                    <input type="text" name="class_name" value="<?= htmlspecialchars($c['class_name']) ?>" style="margin:0; padding:6px;" required>
                    <button type="submit" style="margin:0; padding:6px 10px;">Save</button>
                </form>
            </td>
            <td><?= htmlspecialchars($c['teacher_name']) ?></td>
            <td>
                <form method="POST" style="margin:0; display:flex; gap:6px;">
                    <input type="hidden" name="action" value="reassign_teacher">
                    <input type="hidden" name="class_id" value="<?= $c['id'] ?>">
                    <select name="teacher_id" style="margin:0; padding:6px;">
                        <?php foreach ($teachers as $t): ?>
                            <option value="<?= $t['id'] ?>" <?= $t['id'] === $c['teacher_id'] ? 'selected' : '' ?>><?= htmlspecialchars($t['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" style="margin:0; padding:6px 10px;">Update</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
    </table>

    <h2>Add a New Class</h2>
    <form method="POST">
        <input type="hidden" name="action" value="add_class">
        <label>Class Name</label>
        <input type="text" name="class_name" required>

        <label>Assign Teacher</label>
        <select name="teacher_id" required>
            <option value="">-- Select Teacher --</option>
            <?php foreach ($teachers as $t): ?>
                <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['name']) ?></option>
            <?php endforeach; ?>
        </select>

        <button type="submit">Add Class</button>
    </form>

    <!-- ===================== ENROLLMENT ===================== -->
    <h2>Enroll a Student in a Class</h2>
    <form method="POST">
        <input type="hidden" name="action" value="enroll_student">
        <label>Student</label>
        <select name="student_id" required>
            <option value="">-- Select Student --</option>
            <?php foreach ($students as $s): ?>
                <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
            <?php endforeach; ?>
        </select>

        <label>Class</label>
        <select name="class_id" required>
            <option value="">-- Select Class --</option>
            <?php foreach ($classes as $c): ?>
                <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['class_name']) ?></option>
            <?php endforeach; ?>
        </select>

        <button type="submit">Enroll Student</button>
    </form>

    <h2>All Enrollments</h2>
    <table>
        <tr><th>Student</th><th>Class</th><th>Update Enrollment</th><th>Remove</th></tr>
        <?php if (empty($enrollments)): ?>
        <tr><td colspan="4">No enrollments yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($enrollments as $en): ?>
        <tr>
            <td><?= htmlspecialchars($en['student_name']) ?></td>
            <td><?= htmlspecialchars($en['class_name']) ?></td>
            <td>
                <form method="POST" style="margin:0; display:flex; gap:6px; flex-wrap:wrap;">
                    <input type="hidden" name="action" value="update_enrollment">
                    <input type="hidden" name="enrollment_id" value="<?= $en['id'] ?>">
                    <select name="student_id" style="margin:0; padding:6px;">
                        <?php foreach ($students as $s): ?>
                            <option value="<?= $s['id'] ?>" <?= $s['id'] === $en['student_id'] ? 'selected' : '' ?>><?= htmlspecialchars($s['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select name="class_id" style="margin:0; padding:6px;">
                        <?php foreach ($classes as $c): ?>
                            <option value="<?= $c['id'] ?>" <?= $c['id'] === $en['class_id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['class_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" style="margin:0; padding:6px 10px;">Update</button>
                </form>
            </td>
            <td>
                <form method="POST" style="margin:0;" onsubmit="return confirm('Remove this enrollment?');">
                    <input type="hidden" name="action" value="delete_enrollment">
                    <input type="hidden" name="enrollment_id" value="<?= $en['id'] ?>">
                    <button type="submit" style="margin:0; padding:6px 10px; background:#c0392b;">Remove</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
    </table>

    <!-- ===================== PARENT LINKING ===================== -->
    <h2>Link a Parent to a Student</h2>
    <form method="POST">
        <input type="hidden" name="action" value="link_parent">
        <label>Parent</label>
        <select name="parent_id" required>
            <option value="">-- Select Parent --</option>
            <?php foreach ($parents as $p): ?>
                <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['name']) ?></option>
            <?php endforeach; ?>
        </select>

        <label>Student</label>
        <select name="student_id" required>
            <option value="">-- Select Student --</option>
            <?php foreach ($students as $s): ?>
                <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
            <?php endforeach; ?>
        </select>

        <button type="submit">Link Parent</button>
    </form>

    <h2>All Parent-Student Links</h2>
    <table>
        <tr><th>Student</th><th>Parent</th><th>Update Link</th><th>Remove</th></tr>
        <?php if (empty($parentLinks)): ?>
        <tr><td colspan="4">No links yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($parentLinks as $link): ?>
        <tr>
            <td><?= htmlspecialchars($link['student_name']) ?></td>
            <td><?= htmlspecialchars($link['parent_name']) ?></td>
            <td>
                <form method="POST" style="margin:0; display:flex; gap:6px; flex-wrap:wrap;">
                    <input type="hidden" name="action" value="update_parent_link">
                    <input type="hidden" name="link_id" value="<?= $link['id'] ?>">
                    <select name="parent_id" style="margin:0; padding:6px;">
                        <?php foreach ($parents as $p): ?>
                            <option value="<?= $p['id'] ?>" <?= $p['id'] === $link['parent_id'] ? 'selected' : '' ?>><?= htmlspecialchars($p['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select name="student_id" style="margin:0; padding:6px;">
                        <?php foreach ($students as $s): ?>
                            <option value="<?= $s['id'] ?>" <?= $s['id'] === $link['student_id'] ? 'selected' : '' ?>><?= htmlspecialchars($s['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" style="margin:0; padding:6px 10px;">Update</button>
                </form>
            </td>
            <td>
                <form method="POST" style="margin:0;" onsubmit="return confirm('Remove this link?');">
                    <input type="hidden" name="action" value="delete_parent_link">
                    <input type="hidden" name="link_id" value="<?= $link['id'] ?>">
                    <button type="submit" style="margin:0; padding:6px 10px; background:#c0392b;">Remove</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
    </table>

    <!-- ===================== FULL RELATIONSHIP OVERVIEW ===================== -->
    <h2>Full Overview: Student → Class → Teacher → Parent(s) → Grade</h2>
    <div class="table-wrap"><table>
        <tr><th>Student</th><th>Class</th><th>Teacher</th><th>Parent(s)</th><th>Grade</th></tr>
        <?php if (empty($overview)): ?>
        <tr><td colspan="5">No enrollments yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($overview as $row): ?>
        <tr>
            <td><?= htmlspecialchars($row['student_name']) ?></td>
            <td><?= htmlspecialchars($row['class_name']) ?></td>
            <td><?= htmlspecialchars($row['teacher_name']) ?></td>
            <td><?= $row['parent_names'] ? htmlspecialchars($row['parent_names']) : '—' ?></td>
            <td><?= $row['grade'] ? htmlspecialchars($row['grade']) : '—' ?></td>
        </tr>
        <?php endforeach; ?>
    </table></div>
</div>
</body>
</html>
