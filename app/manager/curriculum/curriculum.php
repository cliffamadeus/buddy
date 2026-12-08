<?php

require '../../../config/config.php';

requireRole('manager');
requireCsrfToken();

$curriculumId = (int) ($_GET['id'] ?? 0);
$action = $_GET['action'] ?? '';

// Fetch Curriculum
$stmt = $pdo->prepare("SELECT * FROM curriculums WHERE curriculum_id = ?");
$stmt->execute([$curriculumId]);
$curriculum = $stmt->fetch();

if (!$curriculum) {
    $_SESSION['alert'] = 'Curriculum not found.';
    header('Location: curriculums.php');
    exit;
}

// Fetch all available subjects
$stmt = $pdo->query("SELECT * FROM subjects ORDER BY subject_code ASC");
$allSubjects = $stmt->fetchAll();

// ADD Subject to Curriculum
if ($action === 'add' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $subjectId = (int) ($_POST['subject_id'] ?? 0);
    $yearLevel = $_POST['year_level'] ?? '1st Year';
    $semester  = $_POST['semester'] ?? '1st Semester';

    if ($subjectId > 0) {
        try {
            $stmt = $pdo->prepare("INSERT INTO curriculum_subjects (curriculum_id, subject_id, year_level, semester) VALUES (?, ?, ?, ?)");
            $stmt->execute([$curriculumId, $subjectId, $yearLevel, $semester]);
            
            logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, "add-subject-to-curriculum-ID-{$curriculumId}", 'success');
            $_SESSION['alert'] = 'Subject added to curriculum.';
        } catch (PDOException $e) {
            $_SESSION['alert'] = 'Subject is already in this curriculum.';
        }
        header("Location: curriculum.php?id=$curriculumId");
        exit;
    }
}

// REMOVE Subject from Curriculum
if ($action === 'remove') {
    $subjectId = (int) ($_GET['subject_id'] ?? 0);
    $stmt = $pdo->prepare("DELETE FROM curriculum_subjects WHERE curriculum_id = ? AND subject_id = ?");
    $stmt->execute([$curriculumId, $subjectId]);
    $_SESSION['alert'] = 'Subject removed from curriculum.';
    header("Location: curriculum.php?id=$curriculumId");
    exit;
}

// Fetch currently assigned subjects
$stmt = $pdo->prepare("
    SELECT cs.year_level, cs.semester, s.* 
    FROM curriculum_subjects cs
    JOIN subjects s ON cs.subject_id = s.subject_id
    WHERE cs.curriculum_id = ?
    ORDER BY cs.year_level, cs.semester, s.subject_code
");
$stmt->execute([$curriculumId]);
$assignedSubjects = $stmt->fetchAll();

// Group assigned subjects by Year and Semester for the EOS view
$groupedSubjects = [];
foreach ($assignedSubjects as $row) {
    $key = $row['year_level'] . ' - ' . $row['semester'];
    $groupedSubjects[$key][] = $row;
}

$yearLevels = ['1st Year', '2nd Year', '3rd Year', '4th Year'];
$semesters = ['1st Semester', '2nd Semester', 'Summer'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?= htmlspecialchars($curriculum['curriculum_name']) ?> - Curriculum</title>
    <style>
        .eos-table { width: 100%; border-collapse: collapse; margin-bottom: 30px; }
        .eos-table th, .eos-table td { border: 1px solid #000; padding: 8px; text-align: left; }
        .eos-header { background-color: #8cc63f; text-align: center; font-weight: bold; font-size: 1.2em; }
        .sub-header { text-align: center; }
    </style>
</head>
<body>
    <h1>Curriculum: <?= htmlspecialchars($curriculum['curriculum_name']) ?></h1>
    <nav>
        <a href="../index.php">Dashboard</a> |
        <a href="index.php">Back to Curriculums</a>
    </nav>
    <hr>

    <!-- Form to Add Subject -->
    <h3>Add Subject to Curriculum</h3>
    <form method="POST" action="curriculum.php?id=<?= $curriculumId ?>&action=add">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
        
        <label>Subject:</label>
        <select name="subject_id" required>
            <option value="">-- Select Subject --</option>
            <?php foreach ($allSubjects as $sub): ?>
                <option value="<?= $sub['subject_id'] ?>"><?= htmlspecialchars($sub['subject_code'] . ' - ' . $sub['subject_title']) ?></option>
            <?php endforeach; ?>
        </select>

        <label>Year Level:</label>
        <select name="year_level" required>
            <?php foreach ($yearLevels as $year): ?>
                <option value="<?= $year ?>"><?= $year ?></option>
            <?php endforeach; ?>
        </select>

        <label>Semester:</label>
        <select name="semester" required>
            <?php foreach ($semesters as $sem): ?>
                <option value="<?= $sem ?>"><?= $sem ?></option>
            <?php endforeach; ?>
        </select>

        <button type="submit">Add</button>
    </form>

    <hr>

    <!-- EOS View -->
    <?php if (empty($groupedSubjects)): ?>
        <p>No subjects assigned to this curriculum yet.</p>
    <?php else: ?>
        <?php foreach ($groupedSubjects as $groupName => $subjectsList): ?>
            
            <table class="eos-table">
                <thead>
                    <tr>
                        <th colspan="6" class="eos-header"><?= htmlspecialchars($groupName) ?></th>
                    </tr>
                    <tr class="sub-header">
                        <th rowspan="2">Code</th>
                        <th rowspan="2">Descriptive Title</th>
                        <th colspan="2">Hours</th>
                        <th rowspan="2">Units</th>
                        <th rowspan="2">Pre-Req</th>
                        <th rowspan="2">Action</th>
                    </tr>
                    <tr class="sub-header">
                        <th>Lec</th>
                        <th>Lab</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($subjectsList as $sub): ?>
                        <tr>
                            <td><?= htmlspecialchars($sub['subject_code']) ?></td>
                            <td><?= htmlspecialchars($sub['subject_title']) ?></td>
                            <td><?= htmlspecialchars($sub['subject_lec_hours']) ?></td>
                            <td><?= htmlspecialchars($sub['subject_lab_hours']) ?></td>
                            <td><?= htmlspecialchars($sub['subject_units']) ?></td>
                            <td>
                                <?php
                                $stmtReq = $pdo->prepare("
                                    SELECT s.subject_code 
                                    FROM subject_prerequisites sp
                                    JOIN subjects s ON sp.prerequisite_subject_id = s.subject_id
                                    WHERE sp.subject_id = ?
                                ");
                                $stmtReq->execute([$sub['subject_id']]);
                                $reqs = $stmtReq->fetchAll(PDO::FETCH_COLUMN);
                                echo htmlspecialchars(implode(', ', $reqs) ?: 'None');
                                ?>
                            </td>
                            <td>
                                <a href="curriculum.php?id=<?= $curriculumId ?>&action=remove&subject_id=<?= $sub['subject_id'] ?>" onclick="return confirm('Remove subject from curriculum?');">Remove</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

        <?php endforeach; ?>
    <?php endif; ?>

    <?php if (isset($_SESSION['alert'])): ?>
        <script>alert(<?= json_encode($_SESSION['alert']) ?>);</script>
        <?php unset($_SESSION['alert']); ?>
    <?php endif; ?>
</body>
</html>