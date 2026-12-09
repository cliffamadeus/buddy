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

// ADD Multiple Subjects to Curriculum
if ($action === 'add_bulk' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $subjectIds = $_POST['subject_ids'] ?? [];
    $yearLevel  = $_POST['year_level'] ?? '1st Year';
    $semester   = $_POST['semester'] ?? '1st Semester';

    if (!empty($subjectIds)) {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("INSERT INTO curriculum_subjects (curriculum_id, subject_id, year_level, semester) VALUES (?, ?, ?, ?)");
            $successCount = 0;
            
            foreach ($subjectIds as $subjectId) {
                try {
                    $stmt->execute([$curriculumId, (int)$subjectId, $yearLevel, $semester]);
                    $successCount++;
                } catch (PDOException $e) {
                    if ($e->errorInfo[1] !== 1062) throw $e; // Ignore duplicates
                }
            }
            
            $pdo->commit();
            logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, "add-bulk-subjects-to-curriculum-ID-{$curriculumId}", 'success');
            $_SESSION['alert'] = "$successCount subject(s) added to curriculum.";
        } catch (PDOException $e) {
            $pdo->rollBack();
            $_SESSION['alert'] = 'Error adding subjects: ' . $e->getMessage();
        }
        header("Location: curriculum.php?id=$curriculumId");
        exit;
    } else {
        $_SESSION['alert'] = 'Please select at least one subject.';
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

// Group assigned subjects by Year and Semester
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
        .layout-wrapper { display: flex; gap: 20px; align-items: flex-start; }
        .left-panel { flex: 0 0 350px; background: #f9f9f9; padding: 15px; border: 1px solid #ccc; position: sticky; top: 20px; }
        .right-panel { flex: 1; overflow-x: auto; }
        
        .eos-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        .eos-table th, .eos-table td { border: 1px solid #000; padding: 8px; text-align: left; font-size: 0.9em; }
        .eos-header { background-color: #8cc63f; text-align: center; font-weight: bold; }
        
        /* Multi-select styling */
        .subject-search { width: 100%; padding: 8px; margin-bottom: 10px; box-sizing: border-box; }
        .subject-list-container { max-height: 400px; overflow-y: auto; border: 1px solid #ccc; background: #fff; margin-bottom: 15px; }
        .subject-item { display: flex; align-items: center; padding: 6px 10px; border-bottom: 1px solid #eee; cursor: pointer; font-size: 0.9em; }
        .subject-item:hover { background: #f0f0f0; }
        .subject-item input { margin-right: 10px; cursor: pointer; }
        
        .semester-container { display: flex; gap: 15px; margin-bottom: 20px; }
        .semester-col { flex: 1; min-width: 250px; }
    </style>
</head>
<body>
    <h1>Curriculum: <?= htmlspecialchars($curriculum['curriculum_name']) ?></h1>
    <nav>
        <a href="../../index.php">Dashboard</a> |
        <a href="index.php">Back to Curriculums</a>
    </nav>
    <hr>

    <div class="layout-wrapper">
        
        <!-- LEFT PANEL: Selection Form -->
        <div class="left-panel">
            <h3>Add Subjects</h3>
            <form method="POST" action="curriculum.php?id=<?= $curriculumId ?>&action=add_bulk">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                
                <label><strong>Year Level:</strong></label><br>
                <select name="year_level" required style="width: 100%; margin-bottom: 10px; padding: 5px;">
                    <?php foreach ($yearLevels as $year): ?>
                        <option value="<?= $year ?>"><?= $year ?></option>
                    <?php endforeach; ?>
                </select>

                <label><strong>Semester:</strong></label><br>
                <select name="semester" required style="width: 100%; margin-bottom: 15px; padding: 5px;">
                    <?php foreach ($semesters as $sem): ?>
                        <option value="<?= $sem ?>"><?= $sem ?></option>
                    <?php endforeach; ?>
                </select>

                <label><strong>Select Subjects:</strong></label>
                <!-- Search Filter for Subjects -->
                <input type="text" id="subjectSearch" class="subject-search" placeholder="Search subject code or title..." onkeyup="filterSubjects()">
                
                <div class="subject-list-container">
                    <?php foreach ($allSubjects as $sub): ?>
                        <label class="subject-item">
                            <input type="checkbox" name="subject_ids[]" value="<?= $sub['subject_id'] ?>">
                            <?= htmlspecialchars($sub['subject_code'] . ' - ' . $sub['subject_title']) ?>
                        </label>
                    <?php endforeach; ?>
                </div>

                <button type="submit" style="width: 100%; padding: 10px;">Add Selected Subjects</button>
            </form>
        </div>

        <!-- RIGHT PANEL: EOS Output -->
        <div class="right-panel">
            <?php if (empty($groupedSubjects)): ?>
                <p>No subjects assigned to this curriculum yet.</p>
            <?php else: ?>
                
                <?php foreach ($yearLevels as $year): ?>
                    <!-- Check if there are any subjects for this year to avoid empty headings -->
                    <?php 
                        $hasSubjects = false;
                        foreach ($semesters as $sem) {
                            if (!empty($groupedSubjects[$year . ' - ' . $sem])) {
                                $hasSubjects = true; break;
                            }
                        }
                        if (!$hasSubjects) continue;
                    ?>

                    <h2><?= $year ?></h2>
                    <div class="semester-container">
                        
                        <!-- Loop through Semester Columns -->
                        <?php foreach ($semesters as $sem): 
                            $groupKey = $year . ' - ' . $sem;
                            $subjectsList = $groupedSubjects[$groupKey] ?? [];
                            
                            if (empty($subjectsList)) continue; 
                        ?>
                            <div class="semester-col">
                                <table class="eos-table">
                                    <thead>
                                        <tr>
                                            <th colspan="4" class="eos-header"><?= $sem ?></th>
                                        </tr>
                                        <tr>
                                            <th>Code</th>
                                            <th>Title</th>
                                            <th>Units</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($subjectsList as $sub): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($sub['subject_code']) ?></td>
                                                <td><?= htmlspecialchars($sub['subject_title']) ?></td>
                                                <td><?= htmlspecialchars($sub['subject_units']) ?></td>
                                                <td>
                                                    <a href="curriculum.php?id=<?= $curriculumId ?>&action=remove&subject_id=<?= $sub['subject_id'] ?>" onclick="return confirm('Remove subject?');" style="color: red; text-decoration: none;">&times;</a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endforeach; ?>
                        
                    </div>
                <?php endforeach; ?>
                
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Simple JS to filter the checkbox list
        function filterSubjects() {
            const input = document.getElementById('subjectSearch');
            const filter = input.value.toUpperCase();
            const items = document.querySelectorAll('.subject-item');

            items.forEach(item => {
                const text = item.textContent || item.innerText;
                if (text.toUpperCase().indexOf(filter) > -1) {
                    item.style.display = "flex";
                } else {
                    item.style.display = "none";
                }
            });
        }
    </script>

    <?php if (isset($_SESSION['alert'])): ?>
        <script>alert(<?= json_encode($_SESSION['alert']) ?>);</script>
        <?php unset($_SESSION['alert']); ?>
    <?php endif; ?>
</body>
</html>