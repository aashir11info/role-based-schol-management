<?php
require '../includes/auth.php';
requireRole(['parent']);   // ONLY parents
require '../config/db.php';

// NOTE: month-wise grading requires a `grade_month` column on the `grades` table.
// Run this migration once if it doesn't exist yet:
//   ALTER TABLE grades ADD COLUMN grade_month VARCHAR(7) NOT NULL DEFAULT DATE_FORMAT(CURDATE(), '%Y-%m');
// (grade_month is stored as 'YYYY-MM', e.g. '2026-07')

$parentId = $_SESSION['user_id'];

// Only pull children that are actually linked to THIS parent in
// the parent_student table - a parent can never see a child that
// isn't linked to their own account.
$children = $conn->prepare("
    SELECT users.id, users.name
    FROM parent_student
    JOIN users ON parent_student.student_id = users.id
    WHERE parent_student.parent_id = ?
");
$children->bind_param("i", $parentId);
$children->execute();
$childrenResult = $children->get_result();
$childRows = $childrenResult->fetch_all(MYSQLI_ASSOC);
$childIds = array_column($childRows, 'id');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Parent Dashboard</title>
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<div class="dashboard">
    <div class="top-bar">
        <div>
            <h1>Parent Dashboard</h1>
            <span class="badge">Role: Parent</span>
        </div>
        <div>
            Welcome, <?= htmlspecialchars($_SESSION['name']) ?> |
            <a href="../change_password.php">Change Password</a> | <a href="../logout.php">Logout</a>
        </div>
    </div>

    <?php if (empty($childRows)): ?>
        <p>No children are linked to your account yet. Ask the admin to link one.</p>
    <?php endif; ?>

    <?php if (count($childRows) > 1): ?>
        <!-- Quick-jump links, handy once a parent has more than one child linked -->
        <div style="margin-bottom:16px;">
            <strong>Jump to:</strong>
            <?php foreach ($childRows as $child): ?>
                <a href="#child-<?= $child['id'] ?>" style="margin-right:12px;"><?= htmlspecialchars($child['name']) ?></a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php foreach ($childRows as $child):
        $cid = $child['id'];

        $classStmt = $conn->prepare("
            SELECT classes.class_name, users.name AS teacher_name
            FROM enrollments
            JOIN classes ON enrollments.class_id = classes.id
            JOIN users ON classes.teacher_id = users.id
            WHERE enrollments.student_id = ?
        ");
        $classStmt->bind_param("i", $cid);
        $classStmt->execute();
        $classRows = $classStmt->get_result()->fetch_all(MYSQLI_ASSOC);

        $gradeStmt = $conn->prepare("
            SELECT classes.class_name, grades.grade, grades.grade_month, users.name AS teacher_name
            FROM grades
            JOIN classes ON grades.class_id = classes.id
            JOIN users ON classes.teacher_id = users.id
            WHERE grades.student_id = ?
            ORDER BY grades.grade_month DESC, classes.class_name
        ");
        $gradeStmt->bind_param("i", $cid);
        $gradeStmt->execute();
        $gradeRows = $gradeStmt->get_result()->fetch_all(MYSQLI_ASSOC);

        $attStmt = $conn->prepare("
            SELECT classes.class_name, attendance.attendance_date, attendance.status
            FROM attendance
            JOIN classes ON attendance.class_id = classes.id
            WHERE attendance.student_id = ?
            ORDER BY attendance.attendance_date DESC
        ");
        $attStmt->bind_param("i", $cid);
        $attStmt->execute();
        $attRows = $attStmt->get_result()->fetch_all(MYSQLI_ASSOC);

        // Distinct months for this child's filter dropdowns, newest first
        $gradeMonths = array_values(array_unique(array_column($gradeRows, 'grade_month')));
        rsort($gradeMonths);
        $attendanceMonths = array_values(array_unique(array_map(function ($r) {
            return substr($r['attendance_date'], 0, 7);
        }, $attRows)));
        rsort($attendanceMonths);
    ?>
    <div class="child-block" id="child-<?= $cid ?>" data-child-id="<?= $cid ?>" style="margin-bottom:32px; padding-bottom:16px; border-bottom:2px solid #ddd;">

        <h2><?= htmlspecialchars($child['name']) ?>'s Classes</h2>
        <input type="text" id="classesSearch_<?= $cid ?>" placeholder="Search by class or teacher..." style="margin-bottom:10px;" onkeyup="filterRecords('classesTable_<?= $cid ?>', null, 'classesSearch_<?= $cid ?>', null)">
        <div class="table-wrap"><table id="classesTable_<?= $cid ?>">
            <tr><th>Class</th><th>Teacher</th></tr>
            <?php if (empty($classRows)): ?>
            <tr><td colspan="2">Not enrolled in any classes yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($classRows as $row): ?>
            <tr>
                <td><?= htmlspecialchars($row['class_name']) ?></td>
                <td><?= htmlspecialchars($row['teacher_name']) ?></td>
            </tr>
            <?php endforeach; ?>
        </table></div>

        <h2><?= htmlspecialchars($child['name']) ?>'s Grades</h2>
        <div style="display:flex; gap:10px; flex-wrap:wrap; margin-bottom:10px;">
            <input type="text" id="gradeSearch_<?= $cid ?>" placeholder="Search by class or teacher..." style="flex:1; min-width:220px;" onkeyup="filterRecords('gradesTable_<?= $cid ?>', 'gradeMonthFilter_<?= $cid ?>', 'gradeSearch_<?= $cid ?>', null)">
            <select id="gradeMonthFilter_<?= $cid ?>" onchange="filterRecords('gradesTable_<?= $cid ?>', 'gradeMonthFilter_<?= $cid ?>', 'gradeSearch_<?= $cid ?>', null)">
                <option value="">All Months</option>
                <?php foreach ($gradeMonths as $m): ?>
                    <option value="<?= $m ?>"><?= date('F Y', strtotime($m . '-01')) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="table-wrap"><table id="gradesTable_<?= $cid ?>">
            <tr><th>Class</th><th>Teacher</th><th>Month</th><th>Grade</th></tr>
            <?php if (empty($gradeRows)): ?>
            <tr><td colspan="4">No grades recorded yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($gradeRows as $row): ?>
            <tr data-month="<?= htmlspecialchars($row['grade_month']) ?>">
                <td><?= htmlspecialchars($row['class_name']) ?></td>
                <td><?= htmlspecialchars($row['teacher_name']) ?></td>
                <td><?= htmlspecialchars(date('F Y', strtotime($row['grade_month'] . '-01'))) ?></td>
                <td><?= htmlspecialchars($row['grade']) ?></td>
            </tr>
            <?php endforeach; ?>
        </table></div>

        <h2><?= htmlspecialchars($child['name']) ?>'s Attendance</h2>
        <div style="display:flex; gap:10px; flex-wrap:wrap; margin-bottom:10px;">
            <input type="text" id="attendanceSearch_<?= $cid ?>" placeholder="Search by class or status..." style="flex:1; min-width:220px;" onkeyup="filterRecords('attendanceTable_<?= $cid ?>', 'attendanceMonthFilter_<?= $cid ?>', 'attendanceSearch_<?= $cid ?>', 'attendanceSummary_<?= $cid ?>')">
            <select id="attendanceMonthFilter_<?= $cid ?>" onchange="filterRecords('attendanceTable_<?= $cid ?>', 'attendanceMonthFilter_<?= $cid ?>', 'attendanceSearch_<?= $cid ?>', 'attendanceSummary_<?= $cid ?>')">
                <option value="">All Months</option>
                <?php foreach ($attendanceMonths as $m): ?>
                    <option value="<?= $m ?>"><?= date('F Y', strtotime($m . '-01')) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <p id="attendanceSummary_<?= $cid ?>" style="font-weight:bold;"></p>
        <div class="table-wrap"><table id="attendanceTable_<?= $cid ?>">
            <tr><th>Date</th><th>Class</th><th>Status</th></tr>
            <?php if (empty($attRows)): ?>
            <tr><td colspan="3">No attendance recorded yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($attRows as $row): ?>
            <tr data-month="<?= substr($row['attendance_date'], 0, 7) ?>">
                <td><?= htmlspecialchars($row['attendance_date']) ?></td>
                <td><?= htmlspecialchars($row['class_name']) ?></td>
                <td><?= htmlspecialchars(ucfirst($row['status'])) ?></td>
            </tr>
            <?php endforeach; ?>
        </table></div>

    </div>
    <?php endforeach; ?>

    <script>
        // Generic filter: matches each row against an optional month dropdown
        // and an optional text search box, then (optionally) refreshes a
        // present/late/absent summary line for whatever rows remain visible.
        // Shared across all children's tables on this page - each child's
        // elements have a unique "_<childId>" suffix so they never collide.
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

        // Run once per child on page load so each summary line reflects the
        // full, unfiltered attendance list before the parent touches anything.
        document.querySelectorAll('.child-block').forEach(function(block) {
            const cid = block.dataset.childId;
            updateAttendanceSummary('attendanceTable_' + cid, 'attendanceSummary_' + cid);
        });
    </script>
</div>
</body>
</html>