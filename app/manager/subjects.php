<?php

require '../../config/config.php';

requireRole('manager');
requireCsrfToken();

$action = $_GET['action'] ?? '';
$subjectId = (int) ($_GET['id'] ?? 0);

// Fetch all subjects
$stmt = $pdo->query("SELECT * FROM subjects ORDER BY subject_code ASC");
$subjects = $stmt->fetchAll();

// Fetch all subjects for the prerequisites dropdown
$allSubjects = $subjects; 

// CREATE Subject
if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $code  = trim($_POST['subject_code'] ?? '');
    $title = trim($_POST['subject_title'] ?? '');
    $lec   = (float) ($_POST['subject_lec_hours'] ?? 0);
    $lab   = (float) ($_POST['subject_lab_hours'] ?? 0);
    $units = (float) ($_POST['subject_units'] ?? 0);
    $preReqs = $_POST['pre_reqs'] ?? [];

    if ($code !== '' && $title !== '') {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("INSERT INTO subjects (subject_code, subject_title, subject_lec_hours, subject_lab_hours, subject_units) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$code, $title, $lec, $lab, $units]);
            $newSubjectId = (int) $pdo->lastInsertId();

            if (!empty($preReqs)) {
                $stmt = $pdo->prepare("INSERT INTO subject_prerequisites (subject_id, prerequisite_subject_id) VALUES (?, ?)");
                foreach ($preReqs as $preReqId) {
                    $stmt->execute([$newSubjectId, (int)$preReqId]);
                }
            }
            $pdo->commit();
            logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'create-subject-ID-' . $newSubjectId, 'success');
            $_SESSION['alert'] = 'Subject created successfully.';
            header('Location: subjects.php');
            exit;
        } catch (PDOException $e) {
            $pdo->rollBack();
            $_SESSION['alert'] = ($e->errorInfo[1] === 1062) ? 'Subject code already exists.' : 'Error creating subject.';
            header('Location: subjects.php?action=create');
            exit;
        }
    }
}

// UPDATE Subject
if ($action === 'update' && $subjectId > 0) {
    $stmt = $pdo->prepare("SELECT * FROM subjects WHERE subject_id = ?");
    $stmt->execute([$subjectId]);
    $editSubject = $stmt->fetch();

    $stmt = $pdo->prepare("SELECT prerequisite_subject_id FROM subject_prerequisites WHERE subject_id = ?");
    $stmt->execute([$subjectId]);
    $currentPreReqs = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $code  = trim($_POST['subject_code'] ?? '');
        $title = trim($_POST['subject_title'] ?? '');
        $lec   = (float) ($_POST['subject_lec_hours'] ?? 0);
        $lab   = (float) ($_POST['subject_lab_hours'] ?? 0);
        $units = (float) ($_POST['subject_units'] ?? 0);
        $preReqs = $_POST['pre_reqs'] ?? [];

        if ($code !== '' && $title !== '') {
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare("UPDATE subjects SET subject_code = ?, subject_title = ?, subject_lec_hours = ?, subject_lab_hours = ?, subject_units = ? WHERE subject_id = ?");
                $stmt->execute([$code, $title, $lec, $lab, $units, $subjectId]);

                $stmt = $pdo->prepare("DELETE FROM subject_prerequisites WHERE subject_id = ?");
                $stmt->execute([$subjectId]);

                if (!empty($preReqs)) {
                    $stmt = $pdo->prepare("INSERT INTO subject_prerequisites (subject_id, prerequisite_subject_id) VALUES (?, ?)");
                    foreach ($preReqs as $preReqId) {
                        $stmt->execute([$subjectId, (int)$preReqId]);
                    }
                }
                $pdo->commit();
                logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'update-subject-ID-' . $subjectId, 'success');
                $_SESSION['alert'] = 'Subject updated successfully.';
                header('Location: subjects.php');
                exit;
            } catch (PDOException $e) {
                $pdo->rollBack();
                $_SESSION['alert'] = 'Error updating subject.';
                header("Location: subjects.php?action=update&id=$subjectId");
                exit;
            }
        }
    }
}

// DELETE Subject
if ($action === 'delete' && $subjectId > 0) {
    $stmt = $pdo->prepare("DELETE FROM subjects WHERE subject_id = ?");
    $stmt->execute([$subjectId]);
    logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'delete-subject-ID-' . $subjectId, 'success');
    $_SESSION['alert'] = 'Subject deleted successfully.';
    header('Location: subjects.php');
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Subjects - Library System</title>
    <style>
        /* Styling for the custom searchable multi-select */
        .searchable-select { position: relative; width: 100%; max-width: 400px; }
        .searchable-select-input {
            width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box;
        }
        .searchable-select-dropdown {
            position: absolute; top: 100%; left: 0; right: 0; background: white;
            border: 1px solid #ccc; max-height: 200px; overflow-y: auto; z-index: 1000;
            display: none; box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        .searchable-select-dropdown div {
            padding: 8px; cursor: pointer;
        }
        .searchable-select-dropdown div:hover { background-color: #f0f0f0; }
        .selected-chips { display: flex; flex-wrap: wrap; gap: 5px; margin-bottom: 5px; }
        .chip {
            background: #007bff; color: white; padding: 4px 8px; border-radius: 12px;
            font-size: 0.9em; display: inline-flex; align-items: center;
        }
        .chip span { margin-left: 8px; cursor: pointer; font-weight: bold; }
    </style>
</head>
<body>
    <h1>Subjects</h1>
    <nav>
        <a href="index.php">Dashboard</a> |
        <a href="students.php">Students</a> |
        <a href="faculties.php">Faculties</a> |
        <a href="books.php">Books</a> |
        <a href="borrow.php">Borrow</a> |
        <a href="subjects.php">Subjects</a> |
        <a href="curriculums.php">Curriculums</a>
    </nav>
    <hr>

    <?php if ($action === 'create' || $action === 'update'): ?>
        <h2><?= $action === 'create' ? 'Add Subject' : 'Update Subject' ?></h2>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <p>
                <label>Subject Code</label><br>
                <input type="text" name="subject_code" value="<?= $action === 'update' ? htmlspecialchars($editSubject['subject_code']) : '' ?>" required>
            </p>
            <p>
                <label>Descriptive Title</label><br>
                <input type="text" name="subject_title" value="<?= $action === 'update' ? htmlspecialchars($editSubject['subject_title']) : '' ?>" required>
            </p>
            <p>
                <label>Lec Hours</label><br>
                <input type="number" step="0.1" name="subject_lec_hours" value="<?= $action === 'update' ? htmlspecialchars($editSubject['subject_lec_hours']) : '0.0' ?>" required>
            </p>
            <p>
                <label>Lab Hours</label><br>
                <input type="number" step="0.1" name="subject_lab_hours" value="<?= $action === 'update' ? htmlspecialchars($editSubject['subject_lab_hours']) : '0.0' ?>" required>
            </p>
            <p>
                <label>Units</label><br>
                <input type="number" step="0.1" name="subject_units" value="<?= $action === 'update' ? htmlspecialchars($editSubject['subject_units']) : '3.0' ?>" required>
            </p>
            
            <p>
                <label>Pre-Requisites</label><br>
                <div class="searchable-select" id="preReqContainer">
                    <div class="selected-chips" id="selected-chips"></div>
                    <input type="text" class="searchable-select-input" id="preReqSearch" placeholder="Type to search subjects..." autocomplete="off">
                    <div class="searchable-select-dropdown" id="preReqDropdown">
                        <?php foreach ($allSubjects as $sub): 
                            // Skip current subject in update mode
                            if ($action === 'update' && $sub['subject_id'] == $subjectId) continue;
                        ?>
                            <div data-id="<?= $sub['subject_id'] ?>" data-label="<?= htmlspecialchars($sub['subject_code'] . ' - ' . $sub['subject_title']) ?>">
                                <?= htmlspecialchars($sub['subject_code'] . ' - ' . $sub['subject_title']) ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <!-- Hidden inputs will be injected here via JS -->
                    <div id="hidden-inputs"></div>
                </div>
            </p>

            <button type="submit">Save</button>
            <a href="subjects.php">Cancel</a>
        </form>

        <script>
            document.addEventListener('DOMContentLoaded', function() {
                const container = document.getElementById('preReqContainer');
                const searchInput = document.getElementById('preReqSearch');
                const dropdown = document.getElementById('preReqDropdown');
                const chipsContainer = document.getElementById('selected-chips');
                const hiddenContainer = document.getElementById('hidden-inputs');
                
                // Array of currently selected IDs and Labels
                let selectedItems = {}; 

                // Populate existing selections (for Update mode)
                <?php if ($action === 'update' && !empty($currentPreReqs)): ?>
                    <?php foreach ($currentPreReqs as $reqId): 
                        // Find the label for this ID
                        $label = 'Unknown';
                        foreach ($allSubjects as $s) {
                            if ($s['subject_id'] == $reqId) {
                                $label = $s['subject_code'] . ' - ' . $s['subject_title'];
                                break;
                            }
                        }
                    ?>
                        selectedItems[<?= $reqId ?>] = "<?= addslashes($label) ?>";
                    <?php endforeach; ?>
                <?php endif; ?>

                function renderChips() {
                    chipsContainer.innerHTML = '';
                    hiddenContainer.innerHTML = '';
                    
                    for (const [id, label] of Object.entries(selectedItems)) {
                        // Create Chip
                        const chip = document.createElement('div');
                        chip.className = 'chip';
                        chip.innerHTML = `${label} <span onclick="removeItem('${id}')">&times;</span>`;
                        chipsContainer.appendChild(chip);

                        // Create Hidden Input for Form Submission
                        const hiddenInput = document.createElement('input');
                        hiddenInput.type = 'hidden';
                        hiddenInput.name = 'pre_reqs[]';
                        hiddenInput.value = id;
                        hiddenContainer.appendChild(hiddenInput);
                    }
                }

                // Expose remove function to window so onclick works
                window.removeItem = function(id) {
                    delete selectedItems[id];
                    renderChips();
                };

                // Show dropdown on focus/typing
                searchInput.addEventListener('focus', () => dropdown.style.display = 'block');
                
                // Filter dropdown items
                searchInput.addEventListener('input', function() {
                    const filter = this.value.toLowerCase();
                    const options = dropdown.querySelectorAll('div');
                    
                    options.forEach(opt => {
                        const text = opt.textContent.toLowerCase();
                        const isSelected = selectedItems[opt.dataset.id] !== undefined;
                        
                        if (text.includes(filter) && !isSelected) {
                            opt.style.display = 'block';
                        } else {
                            opt.style.display = 'none';
                        }
                    });
                });

                // Handle selection
                dropdown.addEventListener('click', function(e) {
                    if (e.target.tagName === 'DIV' && e.target.dataset.id) {
                        const id = e.target.dataset.id;
                        const label = e.target.dataset.label;
                        
                        selectedItems[id] = label;
                        renderChips();
                        
                        // Reset search
                        searchInput.value = '';
                        searchInput.dispatchEvent(new Event('input')); // trigger filter to hide selected
                        searchInput.focus();
                    }
                });

                // Hide dropdown when clicking outside
                document.addEventListener('click', function(e) {
                    if (!container.contains(e.target)) {
                        dropdown.style.display = 'none';
                    }
                });

                // Initial render
                renderChips();
                searchInput.dispatchEvent(new Event('input')); 
            });
        </script>

    <?php else: ?>
        <p>
            <a href="subjects.php?action=create">Add Subject</a> | 
            <a href="import-subjects.php">Import Subjects via CSV</a>
        </p>
        <table border="1" cellpadding="8">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Descriptive Title</th>
                    <th>Lec</th>
                    <th>Lab</th>
                    <th>Units</th>
                    <th>Pre-Req</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($subjects as $subject): ?>
                    <tr>
                        <td><?= htmlspecialchars($subject['subject_code']) ?></td>
                        <td><?= htmlspecialchars($subject['subject_title']) ?></td>
                        <td><?= htmlspecialchars($subject['subject_lec_hours']) ?></td>
                        <td><?= htmlspecialchars($subject['subject_lab_hours']) ?></td>
                        <td><?= htmlspecialchars($subject['subject_units']) ?></td>
                        <td>
                            <?php
                            // Fetch pre-reqs for this subject
                            $stmtReq = $pdo->prepare("
                                SELECT s.subject_code 
                                FROM subject_prerequisites sp
                                JOIN subjects s ON sp.prerequisite_subject_id = s.subject_id
                                WHERE sp.subject_id = ?
                            ");
                            $stmtReq->execute([$subject['subject_id']]);
                            $reqs = $stmtReq->fetchAll(PDO::FETCH_COLUMN);
                            echo htmlspecialchars(implode(', ', $reqs) ?: 'None');
                            ?>
                        </td>
                        <td>
                            <a href="subjects.php?action=update&id=<?= $subject['subject_id'] ?>">Edit</a> |
                            <a href="subjects.php?action=delete&id=<?= $subject['subject_id'] ?>" onclick="return confirm('Delete this subject?');">Delete</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <?php if (isset($_SESSION['alert'])): ?>
        <script>alert(<?= json_encode($_SESSION['alert']) ?>);</script>
        <?php unset($_SESSION['alert']); ?>
    <?php endif; ?>
</body>
</html>