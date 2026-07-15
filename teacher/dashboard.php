<?php
require '../includes/auth.php';
requireRole(['admin', 'teacher']);   // admins can also view this, students/parents cannot
require '../config/db.php';

// NOTE: month-wise grading requires a `grade_month` column on the `grades` table.
// Run this migration once if it doesn't exist yet:
//   ALTER TABLE grades ADD COLUMN grade_month VARCHAR(7) NOT NULL DEFAULT DATE_FORMAT(CURDATE(), '%Y-%m');
// (grade_month is stored as 'YYYY-MM', e.g. '2026-07')

$teacherId = $_SESSION['user_id'];
$message = "";

// ==========================================================
// HANDLE ALL POST ACTIONS (Post/Redirect/Get pattern throughout,
// so refreshing the page never resubmits a form)
// ==========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ---- Add grades for one or more students at once, for a given month ----
    if ($action === 'add_grade') {
        $classId = (int)$_POST['class_id'];
        $month = $_POST['grade_month'] ?? '';
        $grades = $_POST['grade'] ?? []; // [student_id => grade], only checked students are included

        // SECURITY CHECK: make sure this class actually belongs to this teacher
        $check = $conn->prepare("SELECT id FROM classes WHERE id = ? AND teacher_id = ?");
        $check->bind_param("ii", $classId, $teacherId);
        $check->execute();
        $check->store_result();

        // Month must look like 'YYYY-MM'
        $validMonth = (bool)preg_match('/^\d{4}-\d{2}$/', $month);

        if ($check->num_rows === 1 && $validMonth && !empty($grades)) {
            $stmt = $conn->prepare("INSERT INTO grades (student_id, class_id, grade, grade_month) VALUES (?, ?, ?, ?)");
            $savedCount = 0;
            foreach ($grades as $studentId => $gradeValue) {
                $studentId = (int)$studentId;
                $gradeValue = trim($gradeValue);
                if ($gradeValue === '') continue; // skip students left blank
                $stmt->bind_param("iiss", $studentId, $classId, $gradeValue, $month);
                $stmt->execute();
                $savedCount++;
            }

            if ($savedCount > 0) {
                header("Location: dashboard.php?msg=" . urlencode("Saved " . $savedCount . " grade(s) for " . date('F Y', strtotime($month . '-01')) . "."));
            } else {
                header("Location: dashboard.php?msg=" . urlencode("No grades entered - nothing was saved."));
            }
            exit;
        } else {
            header("Location: dashboard.php?msg=" . urlencode("You do not have permission to grade that class, or the month/grades were invalid."));
            exit;
        }
    }

    // ---- Edit an existing grade ----
    if ($action === 'edit_grade') {
        $gradeId = (int)$_POST['grade_id'];
        $newGrade = trim($_POST['grade']);
        $newMonth = $_POST['grade_month'] ?? '';
        $validMonth = (bool)preg_match('/^\d{4}-\d{2}$/', $newMonth);

        // Only allow editing a grade that belongs to one of THIS teacher's classes
        $check = $conn->prepare("
            SELECT grades.id FROM grades
            JOIN classes ON grades.class_id = classes.id
            WHERE grades.id = ? AND classes.teacher_id = ?
        ");
        $check->bind_param("ii", $gradeId, $teacherId);
        $check->execute();
        $check->store_result();

        if ($check->num_rows === 1 && $newGrade !== '' && $validMonth) {
            $stmt = $conn->prepare("UPDATE grades SET grade = ?, grade_month = ? WHERE id = ?");
            $stmt->bind_param("ssi", $newGrade, $newMonth, $gradeId);
            $stmt->execute();
            header("Location: dashboard.php?msg=" . urlencode("Grade updated."));
            exit;
        } else {
            header("Location: dashboard.php?msg=" . urlencode("Could not update that grade."));
            exit;
        }
    }

    // ---- Delete a grade ----
    if ($action === 'delete_grade') {
        $gradeId = (int)$_POST['grade_id'];

        $check = $conn->prepare("
            SELECT grades.id FROM grades
            JOIN classes ON grades.class_id = classes.id
            WHERE grades.id = ? AND classes.teacher_id = ?
        ");
        $check->bind_param("ii", $gradeId, $teacherId);
        $check->execute();
        $check->store_result();

        if ($check->num_rows === 1) {
            $stmt = $conn->prepare("DELETE FROM grades WHERE id = ?");
            $stmt->bind_param("i", $gradeId);
            $stmt->execute();
            header("Location: dashboard.php?msg=" . urlencode("Grade removed."));
            exit;
        }
    }

    // ---- Mark attendance for a whole class across one or more dates ----
    if ($action === 'mark_attendance') {
        $classId = (int)$_POST['class_id'];
        $startDate = $_POST['attendance_date_start'] ?? '';
        // If no end date is given, the end date defaults to the start date (single-day submission)
        $endDate = $_POST['attendance_date_end'] ?? $startDate;
        $skipWeekends = isset($_POST['skip_weekends']);
        $statuses = $_POST['status'] ?? []; // [student_id => status], applied to every date in the range

        // Confirm this class belongs to this teacher
        $check = $conn->prepare("SELECT id FROM classes WHERE id = ? AND teacher_id = ?");
        $check->bind_param("ii", $classId, $teacherId);
        $check->execute();
        $check->store_result();

        // Build the list of dates to mark, validating the range along the way
        $dates = [];
        if ($startDate !== '' && $endDate !== '') {
            try {
                $cursor = new DateTime($startDate);
                $end = new DateTime($endDate);
            } catch (Exception $e) {
                $cursor = null;
                $end = null;
            }
            // Cap the range so a mistyped year can't trigger millions of inserts
            $maxDays = 366;
            if ($cursor && $end && $cursor <= $end) {
                $dayCount = 0;
                while ($cursor <= $end && $dayCount < $maxDays) {
                    $dow = (int)$cursor->format('N'); // 1 (Mon) .. 7 (Sun)
                    if (!$skipWeekends || ($dow !== 6 && $dow !== 7)) {
                        $dates[] = $cursor->format('Y-m-d');
                    }
                    $cursor->modify('+1 day');
                    $dayCount++;
                }
            }
        }

        if ($check->num_rows === 1 && !empty($dates)) {
            // INSERT ... ON DUPLICATE KEY UPDATE lets the teacher re-mark
            // the same date without creating duplicate rows, thanks to the
            // UNIQUE(student_id, class_id, attendance_date) constraint.
            $stmt = $conn->prepare("
                INSERT INTO attendance (student_id, class_id, attendance_date, status)
                VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE status = VALUES(status)
            ");
            foreach ($dates as $date) {
                foreach ($statuses as $studentId => $status) {
                    $studentId = (int)$studentId;
                    if (!in_array($status, ['present', 'absent', 'late'])) continue;
                    $stmt->bind_param("iiss", $studentId, $classId, $date, $status);
                    $stmt->execute();
                }
            }

            if (count($dates) === 1) {
                $msg = "Attendance saved for " . $dates[0] . ".";
            } else {
                $msg = "Attendance saved for " . count($dates) . " dates (" . $dates[0] . " to " . end($dates) . ").";
            }
            header("Location: dashboard.php?msg=" . urlencode($msg));
            exit;
        } else {
            header("Location: dashboard.php?msg=" . urlencode("Invalid class or date range."));
            exit;
        }
    }
}

if (isset($_GET['msg'])) {
    $message = $_GET['msg'];
}

// ==========================================================
// DATA FOR DISPLAY
// ==========================================================
$classes = $conn->prepare("SELECT id, class_name FROM classes WHERE teacher_id = ?");
$classes->bind_param("i", $teacherId);
$classes->execute();
$classesRows = $classes->get_result()->fetch_all(MYSQLI_ASSOC);

$students = $conn->prepare("
    SELECT enrollments.student_id, users.name, classes.class_name, classes.id AS class_id
    FROM enrollments
    JOIN users ON enrollments.student_id = users.id
    JOIN classes ON enrollments.class_id = classes.id
    WHERE classes.teacher_id = ?
    ORDER BY classes.class_name, users.name
");
$students->bind_param("i", $teacherId);
$students->execute();
$studentsRows = $students->get_result()->fetch_all(MYSQLI_ASSOC);

$grades = $conn->prepare("
    SELECT grades.id, users.name AS student_name, classes.class_name, grades.grade, grades.grade_month
    FROM grades
    JOIN classes ON grades.class_id = classes.id
    JOIN users ON grades.student_id = users.id
    WHERE classes.teacher_id = ?
    ORDER BY grades.grade_month DESC, classes.class_name, users.name
");
$grades->bind_param("i", $teacherId);
$grades->execute();
$gradesRows = $grades->get_result()->fetch_all(MYSQLI_ASSOC);

// Recent attendance records (last 30) so the teacher can see what's been logged
$attendance = $conn->prepare("
    SELECT attendance.id, users.name AS student_name, classes.class_name,
           classes.id AS class_id, attendance.attendance_date, attendance.status
    FROM attendance
    JOIN classes ON attendance.class_id = classes.id
    JOIN users ON attendance.student_id = users.id
    WHERE classes.teacher_id = ?
    ORDER BY attendance.attendance_date DESC
    LIMIT 30
");
$attendance->bind_param("i", $teacherId);
$attendance->execute();
$attendanceRows = $attendance->get_result()->fetch_all(MYSQLI_ASSOC);

// Full attendance history for the "Student Attendance by Month" browser below.
// Grouped in PHP by student, then by month, so the page can show/hide a
// student's records for a chosen month without extra requests.
$allAttendance = $conn->prepare("
    SELECT attendance.student_id, users.name AS student_name, classes.class_name,
           attendance.attendance_date, attendance.status
    FROM attendance
    JOIN classes ON attendance.class_id = classes.id
    JOIN users ON attendance.student_id = users.id
    WHERE classes.teacher_id = ?
    ORDER BY attendance.attendance_date DESC
");
$allAttendance->bind_param("i", $teacherId);
$allAttendance->execute();
$allAttendanceRows = $allAttendance->get_result()->fetch_all(MYSQLI_ASSOC);

// studentMonthly[studentId] = ['name' => ..., 'months' => ['2026-07' => [ {date, class, status}, ... ]]]
$studentMonthly = [];
foreach ($allAttendanceRows as $row) {
    $sid = $row['student_id'];
    $month = substr($row['attendance_date'], 0, 7); // 'YYYY-MM'
    if (!isset($studentMonthly[$sid])) {
        $studentMonthly[$sid] = ['name' => $row['student_name'], 'months' => []];
    }
    if (!isset($studentMonthly[$sid]['months'][$month])) {
        $studentMonthly[$sid]['months'][$month] = [];
    }
    $studentMonthly[$sid]['months'][$month][] = [
        'date' => $row['attendance_date'],
        'class' => $row['class_name'],
        'status' => $row['status'],
    ];
}
// Sort students alphabetically by name for display
uasort($studentMonthly, function($a, $b) { return strcasecmp($a['name'], $b['name']); });
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Teacher Dashboard</title>
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<div class="dashboard">
    <div class="top-bar">
        <div>
            <h1>Teacher Dashboard</h1>
            <span class="badge">Role: Teacher</span>
        </div>
        <div>
            Welcome, <?= htmlspecialchars($_SESSION['name']) ?> |
            <a href="../change_password.php">Change Password</a> | <a href="../logout.php">Logout</a>
        </div>
    </div>

    <?php if ($message): ?>
        <p><strong><?= htmlspecialchars($message) ?></strong></p>
    <?php endif; ?>

    <h2>My Classes</h2>
    <div class="table-wrap"><table>
        <tr><th>Class ID</th><th>Class Name</th></tr>
        <?php foreach ($classesRows as $row): ?>
        <tr><td><?= $row['id'] ?></td><td><?= htmlspecialchars($row['class_name']) ?></td></tr>
        <?php endforeach; ?>
    </table></div>

    <h2>My Students</h2>
    <input type="text" id="studentSearch" placeholder="Search by student name or ID..." style="margin-bottom:10px;" onkeyup="filterStudents()">
    <div class="table-wrap"><table id="studentsTable">
        <tr><th>Student ID</th><th>Student</th><th>Class</th></tr>
        <?php foreach ($studentsRows as $row): ?>
        <tr>
            <td><?= $row['student_id'] ?></td>
            <td><?= htmlspecialchars($row['name']) ?></td>
            <td><?= htmlspecialchars($row['class_name']) ?></td>
        </tr>
        <?php endforeach; ?>
    </table></div>

    <script>
        function filterStudents() {
            const query = document.getElementById('studentSearch').value.toLowerCase();
            const rows = document.querySelectorAll('#studentsTable tr');
            rows.forEach((row, index) => {
                if (index === 0) return; // skip header row
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(query) ? '' : 'none';
            });
        }
    </script>

    <h2>Grades I've Given</h2>
    <div class="table-wrap"><table>
        <tr><th>Student</th><th>Class</th><th>Month</th><th>Grade</th><th>Edit</th><th>Remove</th></tr>
        <?php if (empty($gradesRows)): ?>
        <tr><td colspan="6">No grades assigned yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($gradesRows as $row): ?>
        <tr>
            <td><?= htmlspecialchars($row['student_name']) ?></td>
            <td><?= htmlspecialchars($row['class_name']) ?></td>
            <td><?= htmlspecialchars(date('F Y', strtotime($row['grade_month'] . '-01'))) ?></td>
            <td><?= htmlspecialchars($row['grade']) ?></td>
            <td>
                <form method="POST" style="margin:0; display:flex; gap:6px; align-items:center;">
                    <input type="hidden" name="action" value="edit_grade">
                    <input type="hidden" name="grade_id" value="<?= $row['id'] ?>">
                    <input type="month" name="grade_month" value="<?= htmlspecialchars($row['grade_month']) ?>" style="margin:0; padding:6px;" required>
                    <input type="text" name="grade" value="<?= htmlspecialchars($row['grade']) ?>" maxlength="5" style="margin:0; padding:6px; width:60px;" required>
                    <button type="submit" style="margin:0; padding:6px 10px;">Save</button>
                </form>
            </td>
            <td>
                <form method="POST" style="margin:0;" onsubmit="return confirm('Remove this grade?');">
                    <input type="hidden" name="action" value="delete_grade">
                    <input type="hidden" name="grade_id" value="<?= $row['id'] ?>">
                    <button type="submit" style="margin:0; padding:6px 10px; background:#c0392b;">Remove</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
    </table></div>

    <h2>Assign Grades</h2>
    <form method="POST" id="gradeForm">
        <input type="hidden" name="action" value="add_grade">

        <label>Class</label>
        <select name="class_id" id="gradeClassSelect" required>
            <option value="">-- Select Class --</option>
            <?php foreach ($classesRows as $row): ?>
                <option value="<?= $row['id'] ?>"><?= htmlspecialchars($row['class_name']) ?></option>
            <?php endforeach; ?>
        </select>

        <label>Month</label>
        <input type="month" name="grade_month" id="gradeMonthInput" value="<?= date('Y-m') ?>" required>

        <div id="gradeStudentList" style="margin-top:16px;">
            <?php foreach ($classesRows as $cls): ?>
            <div class="grade-group" data-class-id="<?= $cls['id'] ?>" style="display:none;">
                <?php
                $classStudentsForGrades = array_filter($studentsRows, function($s) use ($cls) {
                    return $s['class_id'] === $cls['id'];
                });
                if (empty($classStudentsForGrades)):
                ?>
                    <p>No students enrolled in this class yet.</p>
                <?php else: ?>
                    <div style="display:flex; align-items:center; gap:14px; padding:8px 0; border-bottom:2px solid #ddd; flex-wrap:wrap;">
                        <label style="display:inline-flex; align-items:center; gap:6px; font-weight:bold;">
                            <input type="checkbox" class="grade-select-all" checked> Select All
                        </label>
                        <span style="color:#666; font-size:0.85em;">Apply grade to selected:</span>
                        <input type="text" class="bulk-grade-input" maxlength="5" placeholder="e.g. A" style="width:60px; padding:4px;">
                        <button type="button" class="bulk-grade-apply-btn" style="padding:4px 10px;">Apply</button>
                    </div>
                    <?php foreach ($classStudentsForGrades as $s): ?>
                    <div style="display:flex; align-items:center; gap:10px; padding:8px 0; border-bottom:1px solid #eee;">
                        <input type="checkbox" class="grade-student-checkbox" data-student-id="<?= $s['student_id'] ?>" checked>
                        <span style="flex:1;"><?= htmlspecialchars($s['name']) ?></span>
                        <input type="text" name="grade[<?= $s['student_id'] ?>]" maxlength="5" placeholder="Grade" style="width:70px; padding:6px;">
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <p style="margin:8px 0 0; font-size:0.85em; color:#666;">
            Leave a student's grade box blank (or uncheck them) to skip them. Use "Select All" and the bulk apply box to give the same grade to everyone checked at once.
        </p>

        <button type="submit">Save Grades</button>
    </form>

    <script>
        const gradeClassSelect = document.getElementById('gradeClassSelect');
        const gradeGroups = document.querySelectorAll('.grade-group');
        gradeClassSelect.addEventListener('change', function() {
            gradeGroups.forEach(g => {
                g.style.display = (g.dataset.classId === this.value) ? 'block' : 'none';
            });
        });

        // "Select All" toggles every student checkbox within that class group
        document.querySelectorAll('.grade-select-all').forEach(function(selectAll) {
            selectAll.addEventListener('change', function() {
                const group = this.closest('.grade-group');
                group.querySelectorAll('.grade-student-checkbox').forEach(function(cb) {
                    cb.checked = selectAll.checked;
                });
            });
        });

        // Bulk apply fills the grade box for every currently-selected student
        document.querySelectorAll('.bulk-grade-apply-btn').forEach(function(btn) {
            btn.addEventListener('click', function() {
                const group = this.closest('.grade-group');
                const value = group.querySelector('.bulk-grade-input').value.trim();
                if (value === '') return;
                group.querySelectorAll('.grade-student-checkbox:checked').forEach(function(cb) {
                    const studentId = cb.dataset.studentId;
                    const input = group.querySelector('input[name="grade[' + studentId + ']"]');
                    if (input) input.value = value;
                });
            });
        });

        // Only submit grades for students whose checkbox is checked
        document.getElementById('gradeForm').addEventListener('submit', function() {
            document.querySelectorAll('.grade-group').forEach(function(group) {
                group.querySelectorAll('.grade-student-checkbox:not(:checked)').forEach(function(cb) {
                    const studentId = cb.dataset.studentId;
                    const input = group.querySelector('input[name="grade[' + studentId + ']"]');
                    if (input) input.disabled = true; // disabled inputs are excluded from form submission
                });
            });
        });
    </script>

    <!-- ===================== ATTENDANCE ===================== -->
    <h2>Mark Attendance</h2>
    <form method="POST" id="attendanceForm">
        <input type="hidden" name="action" value="mark_attendance">

        <label>Class</label>
        <select name="class_id" id="attendanceClassSelect" required>
            <option value="">-- Select Class --</option>
            <?php foreach ($classesRows as $row): ?>
                <option value="<?= $row['id'] ?>"><?= htmlspecialchars($row['class_name']) ?></option>
            <?php endforeach; ?>
        </select>

        <label>Date(s)</label>
        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
            <input type="date" name="attendance_date_start" id="attendanceDateStart" value="<?= date('Y-m-d') ?>" required>
            <span>to</span>
            <input type="date" name="attendance_date_end" id="attendanceDateEnd" value="<?= date('Y-m-d') ?>" required>
            <label style="display:inline-flex; align-items:center; gap:4px; font-weight:normal;">
                <input type="checkbox" name="skip_weekends" value="1" checked> Skip weekends
            </label>
        </div>
        <p style="margin:4px 0 0; font-size:0.85em; color:#666;">
            Leave both dates the same to mark a single day. Pick a wider range (e.g. a full week) to apply the same statuses below to every day in that range.
        </p>

        <div id="attendanceStudentList" style="margin-top:16px;">
            <?php foreach ($classesRows as $cls): ?>
            <div class="attendance-group" data-class-id="<?= $cls['id'] ?>" style="display:none;">
                <?php
                $classStudents = array_filter($studentsRows, function($s) use ($cls) {
                    return $s['class_id'] === $cls['id'];
                });
                if (empty($classStudents)):
                ?>
                    <p>No students enrolled in this class yet.</p>
                <?php else: ?>
                    <div style="display:flex; align-items:center; gap:14px; padding:8px 0; border-bottom:2px solid #ddd; flex-wrap:wrap;">
                        <label style="display:inline-flex; align-items:center; gap:6px; font-weight:bold;">
                            <input type="checkbox" class="select-all-students" checked> Select All
                        </label>
                        <span style="color:#666; font-size:0.85em;">Set status for selected students:</span>
                        <button type="button" class="bulk-status-btn" data-status="present" style="padding:4px 10px;">All Present</button>
                        <button type="button" class="bulk-status-btn" data-status="late" style="padding:4px 10px;">All Late</button>
                        <button type="button" class="bulk-status-btn" data-status="absent" style="padding:4px 10px;">All Absent</button>
                    </div>
                    <?php foreach ($classStudents as $s): ?>
                    <div style="display:flex; align-items:center; gap:10px; padding:8px 0; border-bottom:1px solid #eee;">
                        <input type="checkbox" class="student-select-checkbox" data-student-id="<?= $s['student_id'] ?>" checked>
                        <span style="flex:1;"><?= htmlspecialchars($s['name']) ?></span>
                        <label style="display:inline; font-weight:normal;"><input type="radio" name="status[<?= $s['student_id'] ?>]" value="present" checked> Present</label>
                        <label style="display:inline; font-weight:normal;"><input type="radio" name="status[<?= $s['student_id'] ?>]" value="late"> Late</label>
                        <label style="display:inline; font-weight:normal;"><input type="radio" name="status[<?= $s['student_id'] ?>]" value="absent"> Absent</label>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <p style="margin:8px 0 0; font-size:0.85em; color:#666;">
            Uncheck a student to leave their attendance untouched for this save (e.g. to only record a few students at once). Use "Select All" / the bulk buttons to quickly set the same status for everyone checked.
        </p>

        <button type="submit">Save Attendance</button>
    </form>

    <script>
        const classSelect = document.getElementById('attendanceClassSelect');
        const groups = document.querySelectorAll('.attendance-group');
        classSelect.addEventListener('change', function() {
            groups.forEach(g => {
                g.style.display = (g.dataset.classId === this.value) ? 'block' : 'none';
            });
        });

        // Keep the end date from ever being set before the start date
        const startDateInput = document.getElementById('attendanceDateStart');
        const endDateInput = document.getElementById('attendanceDateEnd');
        startDateInput.addEventListener('change', function() {
            endDateInput.min = this.value;
            if (endDateInput.value < this.value) {
                endDateInput.value = this.value;
            }
        });

        // "Select All" toggles every student checkbox within that class group
        document.querySelectorAll('.select-all-students').forEach(function(selectAll) {
            selectAll.addEventListener('change', function() {
                const group = this.closest('.attendance-group');
                group.querySelectorAll('.student-select-checkbox').forEach(function(cb) {
                    cb.checked = selectAll.checked;
                });
            });
        });

        // Bulk status buttons set the radio choice for every currently-selected student
        document.querySelectorAll('.bulk-status-btn').forEach(function(btn) {
            btn.addEventListener('click', function() {
                const group = this.closest('.attendance-group');
                const status = this.dataset.status;
                group.querySelectorAll('.student-select-checkbox:checked').forEach(function(cb) {
                    const studentId = cb.dataset.studentId;
                    const radio = group.querySelector('input[name="status[' + studentId + ']"][value="' + status + '"]');
                    if (radio) radio.checked = true;
                });
            });
        });

        // Only submit attendance for students whose checkbox is checked
        document.getElementById('attendanceForm').addEventListener('submit', function() {
            document.querySelectorAll('.attendance-group').forEach(function(group) {
                group.querySelectorAll('.student-select-checkbox:not(:checked)').forEach(function(cb) {
                    const studentId = cb.dataset.studentId;
                    group.querySelectorAll('input[name="status[' + studentId + ']"]').forEach(function(radio) {
                        radio.disabled = true; // disabled inputs are excluded from form submission
                    });
                });
            });
        });
    </script>

    <h2>Recent Attendance Records</h2>

    <!-- Search + class-wise filter controls -->
    <div style="display:flex; gap:10px; flex-wrap:wrap; margin-bottom:10px;">
        <input type="text" id="attendanceSearch" placeholder="Search by student name, class, or status..." style="flex:1; min-width:220px;" onkeyup="filterAttendance()">

        <select id="attendanceClassFilter" onchange="filterAttendance()">
            <option value="">All Classes</option>
            <?php foreach ($classesRows as $row): ?>
                <option value="<?= $row['id'] ?>"><?= htmlspecialchars($row['class_name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="table-wrap"><table id="attendanceTable">
        <tr><th>Date</th><th>Student</th><th>Class</th><th>Status</th></tr>
        <?php if (empty($attendanceRows)): ?>
        <tr><td colspan="4">No attendance recorded yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($attendanceRows as $row): ?>
        <tr data-class-id="<?= $row['class_id'] ?>">
            <td><?= htmlspecialchars($row['attendance_date']) ?></td>
            <td><?= htmlspecialchars($row['student_name']) ?></td>
            <td><?= htmlspecialchars($row['class_name']) ?></td>
            <td><?= htmlspecialchars(ucfirst($row['status'])) ?></td>
        </tr>
        <?php endforeach; ?>
    </table></div>

    <script>
        function filterAttendance() {
            const query = document.getElementById('attendanceSearch').value.toLowerCase();
            const classFilter = document.getElementById('attendanceClassFilter').value;
            const rows = document.querySelectorAll('#attendanceTable tr');
            rows.forEach((row, index) => {
                if (index === 0) return; // skip header row

                // Rows with no data-class-id (e.g. the "no records" placeholder row)
                // are only affected by the text search, never by the class filter.
                const rowClassId = row.dataset.classId || '';

                const text = row.textContent.toLowerCase();
                const matchesSearch = text.includes(query);
                const matchesClass = classFilter === '' || rowClassId === classFilter;

                row.style.display = (matchesSearch && matchesClass) ? '' : 'none';
            });
        }
    </script>

    <!-- ===================== STUDENT ATTENDANCE BY MONTH ===================== -->
    <h2>Student Attendance by Month</h2>
    <p style="font-size:0.9em; color:#666;">Pick a month for a student, then click the arrow to see their day-by-day attendance for that month.</p>
    <div class="table-wrap">
    <table id="studentMonthlyTable">
        <tr><th>Student</th><th>Month</th><th></th></tr>
        <?php if (empty($studentMonthly)): ?>
        <tr><td colspan="3">No attendance recorded yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($studentMonthly as $sid => $data):
            $months = array_keys($data['months']);
            rsort($months); // most recent month first
            $defaultMonth = $months[0];
        ?>
        <tr class="student-monthly-row" data-student-id="<?= $sid ?>">
            <td><?= htmlspecialchars($data['name']) ?></td>
            <td>
                <select class="student-month-select" data-student-id="<?= $sid ?>">
                    <?php foreach ($months as $m): ?>
                        <option value="<?= $m ?>"><?= date('F Y', strtotime($m . '-01')) ?></option>
                    <?php endforeach; ?>
                </select>
            </td>
            <td>
                <button type="button" class="toggle-monthly-btn" data-student-id="<?= $sid ?>" style="padding:4px 10px;">&#9662; View</button>
            </td>
        </tr>
        <tr class="student-monthly-detail" data-student-id="<?= $sid ?>" style="display:none;">
            <td colspan="3">
                <div class="student-monthly-detail-content" style="padding:8px 0;"></div>
            </td>
        </tr>
        <?php endforeach; ?>
    </table>
    </div>

    <script>
        // Full attendance history grouped by student -> month, built server-side so
        // expanding/collapsing and switching months needs no extra page requests.
        const studentMonthlyData = <?= json_encode(array_map(function($d) {
            return ['name' => $d['name'], 'months' => $d['months']];
        }, $studentMonthly), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

        function renderMonthlyDetail(studentId) {
            const detailRow = document.querySelector('.student-monthly-detail[data-student-id="' + studentId + '"]');
            const content = detailRow.querySelector('.student-monthly-detail-content');
            const select = document.querySelector('.student-month-select[data-student-id="' + studentId + '"]');
            const month = select.value;
            const records = (studentMonthlyData[studentId] && studentMonthlyData[studentId].months[month]) || [];

            if (records.length === 0) {
                content.innerHTML = '<p style="margin:0; color:#666;">No attendance recorded for this month.</p>';
                return;
            }

            // Sort by date ascending for readability
            const sorted = records.slice().sort((a, b) => a.date.localeCompare(b.date));

            let html = '<table style="margin:0;"><tr><th>Date</th><th>Class</th><th>Status</th></tr>';
            sorted.forEach(r => {
                const status = r.status.charAt(0).toUpperCase() + r.status.slice(1);
                html += '<tr><td>' + r.date + '</td><td>' + r.class + '</td><td>' + status + '</td></tr>';
            });
            html += '</table>';
            content.innerHTML = html;
        }

        document.querySelectorAll('.toggle-monthly-btn').forEach(function(btn) {
            btn.addEventListener('click', function() {
                const studentId = this.dataset.studentId;
                const detailRow = document.querySelector('.student-monthly-detail[data-student-id="' + studentId + '"]');
                const isOpen = detailRow.style.display !== 'none';
                if (isOpen) {
                    detailRow.style.display = 'none';
                    this.innerHTML = '&#9662; View';
                } else {
                    renderMonthlyDetail(studentId);
                    detailRow.style.display = '';
                    this.innerHTML = '&#9652; Hide';
                }
            });
        });

        document.querySelectorAll('.student-month-select').forEach(function(select) {
            select.addEventListener('change', function() {
                const studentId = this.dataset.studentId;
                const detailRow = document.querySelector('.student-monthly-detail[data-student-id="' + studentId + '"]');
                // If the detail panel is already open, refresh it immediately with the new month
                if (detailRow.style.display !== 'none') {
                    renderMonthlyDetail(studentId);
                }
            });
        });
    </script>
</div>
</body>
</html>