<?php
require '../includes/auth.php';
requireRole(['student']);   // ONLY students - not even admin, by design, to prove the block works
require '../config/db.php';

// NOTE: month-wise grading requires a `grade_month` column on the `grades` table.
// Run this migration once if it doesn't exist yet:
//   ALTER TABLE grades ADD COLUMN grade_month VARCHAR(7) NOT NULL DEFAULT DATE_FORMAT(CURDATE(), '%Y-%m');
// (grade_month is stored as 'YYYY-MM', e.g. '2026-07')

$studentId = $_SESSION['user_id'];

// A student can ONLY ever see rows tied to their own user id.
// This WHERE clause is what stops Student A from seeing Student B's grades,
// even if they know Student B's ID.
$grades = $conn->prepare("
    SELECT classes.class_name, grades.grade, grades.grade_month
    FROM grades
    JOIN classes ON grades.class_id = classes.id
    WHERE grades.student_id = ?
    ORDER BY grades.grade_month DESC, classes.class_name
");
$grades->bind_param("i", $studentId);
$grades->execute();
$gradesRows = $grades->get_result()->fetch_all(MYSQLI_ASSOC);

$classes = $conn->prepare("
    SELECT classes.class_name, users.name AS teacher_name
    FROM enrollments
    JOIN classes ON enrollments.class_id = classes.id
    JOIN users ON classes.teacher_id = users.id
    WHERE enrollments.student_id = ?
");
$classes->bind_param("i", $studentId);
$classes->execute();
$classesRows = $classes->get_result()->fetch_all(MYSQLI_ASSOC);

// Attendance record - scoped to this student's own id only
$attendance = $conn->prepare("
    SELECT classes.class_name, attendance.attendance_date, attendance.status
    FROM attendance
    JOIN classes ON attendance.class_id = classes.id
    WHERE attendance.student_id = ?
    ORDER BY attendance.attendance_date DESC
");
$attendance->bind_param("i", $studentId);
$attendance->execute();
$attendanceRows = $attendance->get_result()->fetch_all(MYSQLI_ASSOC);

// Distinct months present in each dataset, newest first, used to populate the
// "Month" filter dropdowns below. Filtering itself happens client-side in JS
// so switching months doesn't need a page reload.
$gradeMonths = array_values(array_unique(array_column($gradesRows, 'grade_month')));
rsort($gradeMonths);

$attendanceMonths = array_values(array_unique(array_map(function ($r) {
    return substr($r['attendance_date'], 0, 7); // 'YYYY-MM'
}, $attendanceRows)));
rsort($attendanceMonths);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Student Dashboard</title>
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<div class="dashboard">
    <div class="top-bar">
        <div>
            <h1>Student Dashboard</h1>
            <span class="badge">Role: Student</span>
        </div>
        <div>
            Welcome, <?= htmlspecialchars($_SESSION['name']) ?> |
            <a href="../change_password.php">Change Password</a> | <a href="../logout.php">Logout</a>
        </div>
    </div>

    <h2>My Classes</h2>
    <input type="text" id="classesSearch" placeholder="Search by class or teacher..." style="margin-bottom:10px;" onkeyup="filterRecords('classesTable', null, 'classesSearch', null)">
    <div class="table-wrap"><table id="classesTable">
        <tr><th>Class</th><th>Teacher</th></tr>
        <?php if (empty($classesRows)): ?>
        <tr><td colspan="2">You are not enrolled in any classes yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($classesRows as $row): ?>
        <tr>
            <td><?= htmlspecialchars($row['class_name']) ?></td>
            <td><?= htmlspecialchars($row['teacher_name']) ?></td>
        </tr>
        <?php endforeach; ?>
    </table></div>

    <h2>My Grades</h2>
    <div style="display:flex; gap:10px; flex-wrap:wrap; margin-bottom:10px;">
        <input type="text" id="gradeSearch" placeholder="Search by class..." style="flex:1; min-width:220px;" onkeyup="filterRecords('gradesTable', 'gradeMonthFilter', 'gradeSearch', null)">
        <select id="gradeMonthFilter" onchange="filterRecords('gradesTable', 'gradeMonthFilter', 'gradeSearch', null)">
            <option value="">All Months</option>
            <?php foreach ($gradeMonths as $m): ?>
                <option value="<?= $m ?>"><?= date('F Y', strtotime($m . '-01')) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="table-wrap"><table id="gradesTable">
        <tr><th>Class</th><th>Month</th><th>Grade</th></tr>
        <?php if (empty($gradesRows)): ?>
        <tr><td colspan="3">No grades recorded yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($gradesRows as $row): ?>
        <tr data-month="<?= htmlspecialchars($row['grade_month']) ?>">
            <td><?= htmlspecialchars($row['class_name']) ?></td>
            <td><?= htmlspecialchars(date('F Y', strtotime($row['grade_month'] . '-01'))) ?></td>
            <td><?= htmlspecialchars($row['grade']) ?></td>
        </tr>
        <?php endforeach; ?>
    </table></div>

    <h2>My Attendance</h2>
    <div style="display:flex; gap:10px; flex-wrap:wrap; margin-bottom:10px;">
        <input type="text" id="attendanceSearch" placeholder="Search by class or status..." style="flex:1; min-width:220px;" onkeyup="filterRecords('attendanceTable', 'attendanceMonthFilter', 'attendanceSearch', 'attendanceSummary')">
        <select id="attendanceMonthFilter" onchange="filterRecords('attendanceTable', 'attendanceMonthFilter', 'attendanceSearch', 'attendanceSummary')">
            <option value="">All Months</option>
            <?php foreach ($attendanceMonths as $m): ?>
                <option value="<?= $m ?>"><?= date('F Y', strtotime($m . '-01')) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <p id="attendanceSummary" style="font-weight:bold;"></p>
    <div class="table-wrap"><table id="attendanceTable">
        <tr><th>Date</th><th>Class</th><th>Status</th></tr>
        <?php if (empty($attendanceRows)): ?>
        <tr><td colspan="3">No attendance recorded yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($attendanceRows as $row): ?>
        <tr data-month="<?= substr($row['attendance_date'], 0, 7) ?>">
            <td><?= htmlspecialchars($row['attendance_date']) ?></td>
            <td><?= htmlspecialchars($row['class_name']) ?></td>
            <td><?= htmlspecialchars(ucfirst($row['status'])) ?></td>
        </tr>
        <?php endforeach; ?>
    </table></div>

    <script>
        // Generic filter: matches each row against an optional month dropdown
        // and an optional text search box, then (optionally) refreshes a
        // present/late/absent summary line for whatever rows remain visible.
        function filterRecords(tableId, monthSelectId, searchInputId, summaryId) {
            const table = document.getElementById(tableId);
            if (!table) return;
            const monthVal = monthSelectId ? (document.getElementById(monthSelectId)?.value || '') : '';
            const query = searchInputId ? (document.getElementById(searchInputId)?.value || '').toLowerCase() : '';

            const rows = table.querySelectorAll('tr');
            rows.forEach((row, index) => {
                if (index === 0) return; // skip header row

                const rowMonth = row.dataset.month || '';
                const text = row.textContent.toLowerCase();
                const matchesMonth = monthVal === '' || rowMonth === monthVal;
                const matchesSearch = query === '' || text.includes(query);

                row.style.display = (matchesMonth && matchesSearch) ? '' : 'none';
            });

            if (summaryId) updateAttendanceSummary(tableId, summaryId);
        }

        function updateAttendanceSummary(tableId, summaryId) {
            const table = document.getElementById(tableId);
            const summary = document.getElementById(summaryId);
            if (!table || !summary) return;

            const counts = { present: 0, late: 0, absent: 0 };
            const rows = table.querySelectorAll('tr');
            rows.forEach((row, index) => {
                if (index === 0) return; // header
                if (row.style.display === 'none') return; // filtered out

                const cells = row.querySelectorAll('td');
                if (cells.length < 3) return; // the "no records" placeholder row

                const status = cells[2].textContent.trim().toLowerCase();
                if (counts.hasOwnProperty(status)) counts[status]++;
            });

            const total = counts.present + counts.late + counts.absent;
            summary.textContent = total === 0
                ? ''
                : 'Present: ' + counts.present + '  |  Late: ' + counts.late + '  |  Absent: ' + counts.absent;
        }

        // Run once on page load so the summary line reflects the full,
        // unfiltered attendance list before the student touches anything.
        updateAttendanceSummary('attendanceTable', 'attendanceSummary');
    </script>
</div>
</body>
</html>