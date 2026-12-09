<?php

require '../../../config/config.php';

requireRole('manager');
requireCsrfToken();

$studentId = (int) ($_GET['id'] ?? 0);
$action = $_GET['action'] ?? '';

$stmt = $pdo->prepare("SELECT * FROM students WHERE student_id = ?");
$stmt->execute([$studentId]);
$student = $stmt->fetch();

if (!$student) {
    $_SESSION['alert'] = 'Student not found.';
    header('Location: students.php');
    exit;
}

// Fetch all curriculums for the dropdown
$stmt = $pdo->query("SELECT * FROM curriculums ORDER BY curriculum_name");
$allCurriculums = $stmt->fetchAll();

// Update Student
if ($action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $schoolId     = trim($_POST['student_school_id'] ?? '');
    $firstName    = trim($_POST['student_first_name'] ?? '');
    $middleName   = trim($_POST['student_middle_name'] ?? '');
    $lastName     = trim($_POST['student_last_name'] ?? '');
    $course       = trim($_POST['student_course'] ?? '');
    $status       = $_POST['student_status'] ?? 'regular';
    $admission    = $_POST['student_admission_status'] ?? 'enrolled';
    $yearLevel    = $_POST['student_year_level'] ?? '1st Year';
    $curriculumId = (int)($_POST['curriculum_id'] ?? 0);
    $curriculumId = $curriculumId === 0 ? null : $curriculumId;

    if ($schoolId !== '' && $firstName !== '' && $lastName !== '' && $course !== '') {
        try {
            $middleName = $middleName === '' ? null : $middleName;
            
            $stmt = $pdo->prepare("
                UPDATE students 
                SET student_school_id = ?, student_first_name = ?, student_middle_name = ?, student_last_name = ?, 
                    student_course = ?, student_status = ?, student_admission_status = ?, student_year_level = ?, 
                    curriculum_id = ?
                WHERE student_id = ?
            ");
            $stmt->execute([$schoolId, $firstName, $middleName, $lastName, $course, $status, $admission, $yearLevel, $curriculumId, $studentId]);

            if (isset($_SESSION['user_id'])) {
                logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'update-student-ID-' . $studentId, 'success');
            }

            $_SESSION['alert'] = 'Student updated successfully.';
            header("Location: student.php?id=$studentId");
            exit;

        } catch (PDOException $e) {
            if (isset($_SESSION['user_id'])) {
                logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'update-student-ID-' . $studentId, 'failed');
            }
            $_SESSION['alert'] = 'Database Error: ' . $e->getMessage();
            header("Location: student.php?action=update&id=$studentId");
            exit;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Student Profile - Library System</title>
</head>
<body>
    <h1>Student Profile</h1>
    <nav>
        <a href="index.php">Dashboard</a> |
        <a href="students.php">Students List</a> |
        <a href="books.php">Books</a> |
        <a href="borrow.php">Borrow</a>
    </nav>
    <hr>

    <?php if ($action === 'update'): ?>
        <h2>Update Student</h2>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <p><label>School ID</label><br><input type="text" name="student_school_id" value="<?= htmlspecialchars($student['student_school_id']) ?>" required></p>
            <p><label>First Name</label><br><input type="text" name="student_first_name" value="<?= htmlspecialchars($student['student_first_name']) ?>" required></p>
            <p><label>Middle Name (Optional)</label><br><input type="text" name="student_middle_name" value="<?= htmlspecialchars($student['student_middle_name'] ?? '') ?>"></p>
            <p><label>Last Name</label><br><input type="text" name="student_last_name" value="<?= htmlspecialchars($student['student_last_name']) ?>" required></p>
            <p>
                <label>Course</label><br>
                <select name="student_course" required>
                    <option value="BSIT" <?= $student['student_course'] === 'BSIT' ? 'selected' : '' ?>>BSIT</option>
                    <option value="BSA-AGRONOMY" <?= $student['student_course'] === 'BSA-AGRONOMY' ? 'selected' : '' ?>>BSA-AGRONOMY</option>
                    <option value="BSEE" <?= $student['student_course'] === 'BSEE' ? 'selected' : '' ?>>BSEE</option>
                    <option value="BSCE" <?= $student['student_course'] === 'BSCE' ? 'selected' : '' ?>>BSCE</option>
                    <option value="BSME" <?= $student['student_course'] === 'BSME' ? 'selected' : '' ?>>BSME</option>
                    <option value="BSED" <?= $student['student_course'] === 'BSED' ? 'selected' : '' ?>>BSED</option>
                </select>
            </p>
            <p>
                <label>Year Level</label><br>
                <select name="student_year_level" required>
                    <option value="1st Year" <?= $student['student_year_level'] === '1st Year' ? 'selected' : '' ?>>1st Year</option>
                    <option value="2nd Year" <?= $student['student_year_level'] === '2nd Year' ? 'selected' : '' ?>>2nd Year</option>
                    <option value="3rd Year" <?= $student['student_year_level'] === '3rd Year' ? 'selected' : '' ?>>3rd Year</option>
                    <option value="4th Year" <?= $student['student_year_level'] === '4th Year' ? 'selected' : '' ?>>4th Year</option>
                </select>
            </p>
            <p>
                <label>Status</label><br>
                <select name="student_status" required>
                    <option value="regular" <?= $student['student_status'] === 'regular' ? 'selected' : '' ?>>Regular</option>
                    <option value="irregular" <?= $student['student_status'] === 'irregular' ? 'selected' : '' ?>>Irregular</option>
                </select>
            </p>
            <p>
                <label>Admission Status</label><br>
                <select name="student_admission_status" required>
                    <option value="enrolled" <?= $student['student_admission_status'] === 'enrolled' ? 'selected' : '' ?>>Enrolled</option>
                    <option value="not enrolled" <?= $student['student_admission_status'] === 'not enrolled' ? 'selected' : '' ?>>Not Enrolled</option>
                </select>
            </p>
            <p>
                <label>Assigned Curriculum</label><br>
                <select name="curriculum_id">
                    <option value="">-- No Curriculum Assigned --</option>
                    <?php foreach ($allCurriculums as $curr): ?>
                        <option value="<?= $curr['curriculum_id'] ?>" <?= $student['curriculum_id'] == $curr['curriculum_id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($curr['curriculum_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </p>
            <button type="submit">Update</button>
            <a href="student.php?id=<?= $student['student_id'] ?>">Cancel</a>
        </form>

    <?php else: ?>
        <h2>
            <?= htmlspecialchars($student['student_first_name']) ?> 
            <?= !empty($student['student_middle_name']) ? htmlspecialchars($student['student_middle_name']) . ' ' : '' ?>
            <?= htmlspecialchars($student['student_last_name']) ?>
        </h2>

        <table border="1" cellpadding="8">
            <tbody>
                <tr><th>School ID</th><td><?= htmlspecialchars($student['student_school_id']) ?></td></tr>
                <tr><th>Course</th><td><?= htmlspecialchars($student['student_course']) ?></td></tr>
                <tr><th>Year Level</th><td><?= htmlspecialchars($student['student_year_level']) ?></td></tr>
                <tr><th>Status</th><td><?= htmlspecialchars(ucfirst($student['student_status'])) ?></td></tr>
                <tr><th>Admission Status</th><td><?= htmlspecialchars(ucwords($student['student_admission_status'])) ?></td></tr>
                <tr><th>Registered On</th><td><?= htmlspecialchars($student['student_created_at']) ?></td></tr>
                <tr>
                    <th>Curriculum</th>
                    <td>
                        <?php 
                        if ($student['curriculum_id']) {
                            foreach ($allCurriculums as $c) {
                                if ($c['curriculum_id'] == $student['curriculum_id']) {
                                    echo htmlspecialchars($c['curriculum_name']);
                                    break;
                                }
                            }
                        } else {
                            echo "None Assigned";
                        }
                        ?>
                    </td>
                </tr>
            </tbody>
        </table>

        <br>
        <p>
            <a href="student.php?action=update&id=<?= $student['student_id'] ?>">Edit Student Details</a>
            <?php if (!empty($student['curriculum_id'])): ?>
                | <a href="student-grades.php?id=<?= $student['student_id'] ?>" style="font-weight: bold; color: green;">Manage Student Grades</a>
            <?php endif; ?>
        </p>
    <?php endif; ?>

    <?php if (isset($_SESSION['alert'])): ?>
        <script>alert(<?= json_encode($_SESSION['alert']) ?>);</script>
        <?php unset($_SESSION['alert']); ?>
    <?php endif; ?>
</body>
</html>