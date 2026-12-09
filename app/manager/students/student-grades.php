<?php
require '../../../config/config.php';
requireRole('manager');
requireCsrfToken();

$studentId = (int) ($_GET['id'] ?? 0);

// Fetch student and curriculum
$stmt = $pdo->prepare("
    SELECT s.*, c.curriculum_name 
    FROM students s 
    LEFT JOIN curriculums c ON s.curriculum_id = c.curriculum_id 
    WHERE s.student_id = ?
");
$stmt->execute([$studentId]);
$student = $stmt->fetch();

if (!$student || !$student['curriculum_id']) {
    $_SESSION['alert'] = 'Student not found or has no assigned curriculum.';
    header('Location: students.php');
    exit;
}

// Handle Grade Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $grades = $_POST['grades'] ?? [];
    
    try {
        $pdo->beginTransaction();
        
        $stmt = $pdo->prepare("
            INSERT INTO student_grades (student_id, curriculum_id, subject_id, grade, status) 
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE grade = VALUES(grade), status = VALUES(status)
        ");

        foreach ($grades as $subjectId => $gradeValue) {
            $gradeValue = trim($gradeValue);
            
            $status = 'ungraded';
            $gradeDbValue = null;

            if ($gradeValue !== '') {
                if (strtoupper($gradeValue) === 'INC') {
                    $gradeDbValue = null; 
                    $status = 'enrolled'; // Or 'incomplete' if you add it to the enum
                } else {
                    $gradeDbValue = (float)$gradeValue;
                    // Standard logic: 1.00 to 3.00 is passing
                    $status = ($gradeDbValue <= 3.00) ? 'passed' : 'failed';
                }
            }

            $stmt->execute([$studentId, $student['curriculum_id'], $subjectId, $gradeDbValue, $status]);
        }

        $pdo->commit();
        logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'update-grades-student-ID-' . $studentId, 'success');
        $_SESSION['alert'] = 'Grades updated successfully.';
        header("Location: student-grades.php?id=$studentId");
        exit;

    } catch (PDOException $e) {
        $pdo->rollBack();
        $_SESSION['alert'] = 'Error updating grades: ' . $e->getMessage();
    }
}

// Fetch Curriculum Subjects
$stmt = $pdo->prepare("
    SELECT cs.year_level, cs.semester, sub.subject_id, sub.subject_code, sub.subject_title, sub.subject_units
    FROM curriculum_subjects cs
    JOIN subjects sub ON cs.subject_id = sub.subject_id
    WHERE cs.curriculum_id = ?
    ORDER BY cs.year_level, cs.semester, sub.subject_code
");
$stmt->execute([$student['curriculum_id']]);
$subjects = $stmt->fetchAll();

// Fetch existing grades
$stmt = $pdo->prepare("SELECT subject_id, grade FROM student_grades WHERE student_id = ?");
$stmt->execute([$studentId]);
$existingGrades = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

// Group subjects by Year and Semester
$groupedSubjects = [];
foreach ($subjects as $sub) {
    $key = $sub['year_level'] . ' - ' . $sub['semester'];
    $groupedSubjects[$key][] = $sub;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Student Grades</title>
    <style>
        .eos-table { width: 100%; border-collapse: collapse; margin-bottom: 30px; }
        .eos-table th, .eos-table td { border: 1px solid #000; padding: 8px; text-align: left; }
        .eos-header { background-color: #8cc63f; text-align: center; font-weight: bold; }
        .grade-input { width: 80px; padding: 4px; }
    </style>
</head>
<body>
    <h1>Manage Grades</h1>
    <nav>
        <a href="index.php">Dashboard</a> | 
        <a href="students.php">Students List</a>
    </nav>
    <hr>

    <h2>Student: <?= htmlspecialchars($student['student_first_name'] . ' ' . $student['student_last_name']) ?></h2>
    <p><strong>Curriculum:</strong> <?= htmlspecialchars($student['curriculum_name']) ?></p>

    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
        
        <?php if (empty($groupedSubjects)): ?>
            <p>No subjects found in this curriculum.</p>
        <?php else: ?>
            <?php foreach ($groupedSubjects as $groupName => $subList): ?>
                <table class="eos-table">
                    <thead>
                        <tr>
                            <th colspan="5" class="eos-header"><?= htmlspecialchars($groupName) ?></th>
                        </tr>
                        <tr>
                            <th>Code</th>
                            <th>Descriptive Title</th>
                            <th>Units</th>
                            <th>Grade (1.00 - 5.00 or INC)</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($subList as $sub): 
                            $currentGrade = $existingGrades[$sub['subject_id']] ?? '';
                            
                            $statusDisplay = 'Ungraded';
                            if ($currentGrade !== '') {
                                if (strtoupper($currentGrade) === 'INC') {
                                    $statusDisplay = 'Incomplete';
                                } elseif ((float)$currentGrade <= 3.00) {
                                    $statusDisplay = 'Passed';
                                } else {
                                    $statusDisplay = 'Failed';
                                }
                            }
                        ?>
                            <tr>
                                <td><?= htmlspecialchars($sub['subject_code']) ?></td>
                                <td><?= htmlspecialchars($sub['subject_title']) ?></td>
                                <td><?= htmlspecialchars($sub['subject_units']) ?></td>
                                <td>
                                    <input type="text" class="grade-input" name="grades[<?= $sub['subject_id'] ?>]" value="<?= htmlspecialchars($currentGrade) ?>" placeholder="e.g. 1.50">
                                </td>
                                <td><?= $statusDisplay ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endforeach; ?>
            
            <button type="submit">Save Grades</button>
        <?php endif; ?>
    </form>

    <?php if (isset($_SESSION['alert'])): ?>
        <script>alert(<?= json_encode($_SESSION['alert']) ?>);</script>
        <?php unset($_SESSION['alert']); ?>
    <?php endif; ?>
</body>
</html>