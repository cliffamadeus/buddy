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

// REMOVE Subject from Curriculum (AJAX Endpoint)
if ($action === 'remove_ajax') {
    $subjectId = (int) ($_GET['subject_id'] ?? 0);
    $stmt = $pdo->prepare("DELETE FROM curriculum_subjects WHERE curriculum_id = ? AND subject_id = ?");
    $stmt->execute([$curriculumId, $subjectId]);
    
    logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, "remove-subject-from-curriculum-ID-{$curriculumId}", 'success');
    
    echo json_encode(['status' => 'success']);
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

// Extract assigned IDs to hide them from the left panel on initial load
$assignedIds = array_column($assignedSubjects, 'subject_id');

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
        
        .subject-search { width: 100%; padding: 8px; margin-bottom: 10px; box-sizing: border-box; }
        .subject-list-container { max-height: 400px; overflow-y: auto; border: 1px solid #ccc; background: #fff; margin-bottom: 15px; }
        .subject-item { display: flex; align-items: center; padding: 6px 10px; border-bottom: 1px solid #eee; cursor: pointer; font-size: 0.9em; }
        .subject-item:hover { background: #f0f0f0; }
        .subject-item input { margin-right: 10px; cursor: pointer; }
        
        .semester-container { display: flex; gap: 15px; margin-bottom: 20px; }
        .semester-col { flex: 1; min-width: 250px; }
        .btn-remove { background: none; border: none; color: red; font-size: 1.2em; cursor: pointer; font-weight: bold; text-decoration: none; }
        .btn-remove:hover { color: darkred; }
    </style>
</head>
<body>
    <h1>Curriculum: <?= htmlspecialchars($curriculum['curriculum_name']) ?></h1>
    <nav>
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
                <input type="text" id="subjectSearch" class="subject-search" placeholder="Search subject code or title..." onkeyup="debounceFilter()">
                
                <div class="subject-list-container" id="availableSubjects">
                    <?php foreach ($allSubjects as $sub): 
                        // Hide subjects that are already in the curriculum
                        $isAssigned = in_array($sub['subject_id'], $assignedIds);
                        $displayStyle = $isAssigned ? 'display: none;' : 'display: flex;';
                    ?>
                        <!-- Added data-assigned attribute for JS logic -->
                        <label class="subject-item" id="subject-item-<?= $sub['subject_id'] ?>" data-assigned="<?= $isAssigned ? 'true' : 'false' ?>" style="<?= $displayStyle ?>">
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
                                            <tr id="row-<?= $sub['subject_id'] ?>">
                                                <td><?= htmlspecialchars($sub['subject_code']) ?></td>
                                                <td><?= htmlspecialchars($sub['subject_title']) ?></td>
                                                <td><?= htmlspecialchars($sub['subject_units']) ?></td>
                                                <td>
                                                    <button class="btn-remove" onclick="removeSubject(<?= $sub['subject_id'] ?>)">&times;</button>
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
        // --- DEBOUNCE FUNCTION ---
        let debounceTimer;
        function debounceFilter() {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(() => {
                filterSubjects();
            }, 300);
        }

        // --- ACTUAL FILTER LOGIC ---
        function filterSubjects() {
            const input = document.getElementById('subjectSearch');
            const filter = input.value.toUpperCase().trim();
            const items = document.querySelectorAll('.subject-item');

            items.forEach(item => {
                // Skip items without checkboxes (just in case)
                const checkbox = item.querySelector('input[type="checkbox"]');
                if (!checkbox) return;

                // Check if this subject is already assigned using the data attribute
                const isAssigned = item.getAttribute('data-assigned') === 'true';

                if (isAssigned) {
                    item.style.display = 'none'; // Assigned items remain hidden
                    return;
                }

                const text = item.textContent || item.innerText;

                // If the search bar is empty, show all unassigned items
                if (filter === '') {
                    item.style.display = 'flex';
                } 
                // Otherwise, filter based on the search query
                else if (text.toUpperCase().indexOf(filter) > -1) {
                    item.style.display = 'flex';
                } 
                else {
                    item.style.display = 'none';
                }
            });
        }

        // --- AJAX REMOVE LOGIC ---
        function removeSubject(subjectId) {
            if (!confirm('Remove this subject from the curriculum?')) return;

            const curriculumId = <?= $curriculumId ?>;
            
            fetch(`curriculum.php?id=${curriculumId}&action=remove_ajax&subject_id=${subjectId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.status === 'success') {
                        // 1. Remove the row from the right-side table
                        const row = document.getElementById(`row-${subjectId}`);
                        if (row) row.remove();

                        // 2. Add the subject back to the left-side list
                        const subjectItem = document.getElementById(`subject-item-${subjectId}`);
                        if (subjectItem) {
                            // Mark as unassigned
                            subjectItem.setAttribute('data-assigned', 'false');
                            
                            // Reset the search bar so the item is visible
                            document.getElementById('subjectSearch').value = '';
                            
                            // Force the item to display and uncheck it
                            subjectItem.style.display = 'flex';
                            subjectItem.querySelector('input[type="checkbox"]').checked = false;
                        }
                    } else {
                        alert('Failed to remove subject.');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('An error occurred while removing the subject.');
                });
        }
    </script>

    <?php if (isset($_SESSION['alert'])): ?>
        <script>alert(<?= json_encode($_SESSION['alert']) ?>);</script>
        <?php unset($_SESSION['alert']); ?>
    <?php endif; ?>
</body>
</html>