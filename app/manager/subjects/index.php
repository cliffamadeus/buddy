<?php

require '../../../config/config.php';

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
    $subjectType = $_POST['subject_type'] ?? 'general';
    $preReqs = $_POST['pre_reqs'] ?? [];
    
    // Advanced Rule
    $ruleType = $_POST['rule_type'] ?? 'none';
    $ruleValue = $_POST['rule_value'] ?? null;

    if ($code !== '' && $title !== '') {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("INSERT INTO subjects (subject_code, subject_title, subject_lec_hours, subject_lab_hours, subject_units, subject_type) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$code, $title, $lec, $lab, $units, $subjectType]);
            $newSubjectId = (int) $pdo->lastInsertId();

            if (!empty($preReqs)) {
                $stmt = $pdo->prepare("INSERT INTO subject_prerequisites (subject_id, prerequisite_subject_id) VALUES (?, ?)");
                foreach ($preReqs as $preReqId) {
                    $stmt->execute([$newSubjectId, (int)$preReqId]);
                }
            }

            // Insert Advanced Rule if not 'none'
            if ($ruleType !== 'none') {
                $stmt = $pdo->prepare("INSERT INTO subject_rules (subject_id, rule_type, rule_value) VALUES (?, ?, ?)");
                $stmt->execute([$newSubjectId, $ruleType, $ruleValue]);
            }

            $pdo->commit();
            logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'create-subject-ID-' . $newSubjectId, 'success');
            $_SESSION['alert'] = 'Subject created successfully.';
            header('Location: index.php');
            exit;
        } catch (PDOException $e) {
            $pdo->rollBack();
            $_SESSION['alert'] = ($e->errorInfo[1] === 1062) ? 'Subject code already exists.' : 'Error creating subject.';
            header('Location: index.php?action=create');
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

    // Fetch current advanced rule
    $stmt = $pdo->prepare("SELECT rule_type, rule_value FROM subject_rules WHERE subject_id = ?");
    $stmt->execute([$subjectId]);
    $currentRule = $stmt->fetch();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $code  = trim($_POST['subject_code'] ?? '');
        $title = trim($_POST['subject_title'] ?? '');
        $lec   = (float) ($_POST['subject_lec_hours'] ?? 0);
        $lab   = (float) ($_POST['subject_lab_hours'] ?? 0);
        $units = (float) ($_POST['subject_units'] ?? 0);
        $subjectType = $_POST['subject_type'] ?? 'general';
        $preReqs = $_POST['pre_reqs'] ?? [];
        
        $ruleType = $_POST['rule_type'] ?? 'none';
        $ruleValue = $_POST['rule_value'] ?? null;

        if ($code !== '' && $title !== '') {
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare("UPDATE subjects SET subject_code = ?, subject_title = ?, subject_lec_hours = ?, subject_lab_hours = ?, subject_units = ?, subject_type = ? WHERE subject_id = ?");
                $stmt->execute([$code, $title, $lec, $lab, $units, $subjectType, $subjectId]);

                // Update Subject Pre-reqs
                $stmt = $pdo->prepare("DELETE FROM subject_prerequisites WHERE subject_id = ?");
                $stmt->execute([$subjectId]);

                if (!empty($preReqs)) {
                    $stmt = $pdo->prepare("INSERT INTO subject_prerequisites (subject_id, prerequisite_subject_id) VALUES (?, ?)");
                    foreach ($preReqs as $preReqId) {
                        $stmt->execute([$subjectId, (int)$preReqId]);
                    }
                }

                // Update Advanced Rules
                $stmt = $pdo->prepare("DELETE FROM subject_rules WHERE subject_id = ?");
                $stmt->execute([$subjectId]);

                if ($ruleType !== 'none') {
                    $stmt = $pdo->prepare("INSERT INTO subject_rules (subject_id, rule_type, rule_value) VALUES (?, ?, ?)");
                    $stmt->execute([$subjectId, $ruleType, $ruleValue]);
                }

                $pdo->commit();
                logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'update-subject-ID-' . $subjectId, 'success');
                $_SESSION['alert'] = 'Subject updated successfully.';
                header('Location: index.php');
                exit;
            } catch (PDOException $e) {
                $pdo->rollBack();
                $_SESSION['alert'] = 'Error updating subject.';
                header("Location: index.php?action=update&id=$subjectId");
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
    header('Location: index.php');
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Subjects Management</title>
    <style>
        html, body { height: 100%; margin: 0; overflow: hidden; font-family: sans-serif; background-color: #f4f6f8; }
        .page-container { display: flex; flex-direction: column; height: 100vh; padding: 20px; box-sizing: border-box; }
        
        .header-area { flex-shrink: 0; margin-bottom: 15px; }
        h1 { margin: 0 0 10px 0; font-size: 24px; color: #333; }
        nav { margin-bottom: 15px; font-size: 14px; }
        nav a { text-decoration: none; color: #007bff; }
        nav a:hover { text-decoration: underline; }

        .top-actions { display: flex; justify-content: space-between; align-items: center; background: #fff; padding: 10px 15px; border: 1px solid #ccc; border-radius: 6px; }
        
        .btn { padding: 8px 12px; border: none; border-radius: 4px; cursor: pointer; font-size: 14px; font-weight: bold; text-decoration: none; display: inline-block; }
        .btn-primary { background-color: #007bff; color: white; }
        .btn-primary:hover { background-color: #0056b3; }
        .btn-secondary { background-color: #6c757d; color: white; }
        .btn-secondary:hover { background-color: #5a6268; }
        .btn-danger { background-color: #dc3545; color: white; }
        .btn-danger:hover { background-color: #c82333; }

        .search-input { padding: 8px 12px; width: 300px; border: 1px solid #ccc; border-radius: 4px; font-size: 14px; }

        .table-container { flex-grow: 1; overflow-y: auto; background: #fff; border: 1px solid #ccc; border-radius: 6px; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th, td { padding: 10px 15px; text-align: left; border-bottom: 1px solid #eee; }
        th { background-color: #8cc63f; color: white; position: sticky; top: 0; z-index: 10; font-weight: bold; }
        tr:hover { background-color: #f9f9f9; }

        .prereq-list { margin: 0; padding-left: 15px; font-size: 12px; line-height: 1.4; }
        .prereq-title { color: #666; display: block; }
        .rule-badge { display: inline-block; background: #f8d7da; color: #721c24; padding: 2px 6px; border-radius: 4px; font-size: 11px; font-weight: bold; margin-top: 4px; border: 1px solid #f5c6cb; }

        .form-card { background: #fff; padding: 20px; border: 1px solid #ccc; border-radius: 6px; overflow-y: auto; flex-grow: 1; }
        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: bold; font-size: 14px; }
        .form-control { width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box; }
        
        .searchable-select { position: relative; width: 100%; }
        .searchable-select-input { width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box; }
        .searchable-select-dropdown { position: absolute; top: 100%; left: 0; right: 0; background: white; border: 1px solid #ccc; max-height: 150px; overflow-y: auto; z-index: 1000; display: none; box-shadow: 0 4px 6px rgba(0,0,0,0.1); }
        .searchable-select-dropdown div { padding: 8px; cursor: pointer; font-size: 14px; border-bottom: 1px solid #eee; }
        .searchable-select-dropdown div:hover { background-color: #f0f0f0; }
        .selected-chips { display: flex; flex-wrap: wrap; gap: 5px; margin-bottom: 5px; }
        .chip { background: #e7f1ff; color: #0056b3; padding: 4px 8px; border-radius: 4px; font-size: 12px; display: inline-flex; align-items: center; border: 1px solid #b8daff; }
        .chip span { margin-left: 6px; cursor: pointer; font-weight: bold; color: #dc3545; }
    </style>
</head>
<body>

    <div class="page-container">
        <div class="header-area">
            <h1>Subjects Management</h1>
            <nav><a href="../index.php">&larr; Back to Dashboard</a></nav>

            <?php if ($action === 'create' || $action === 'update'): ?>
                <h2 style="margin-top: 0;"><?= $action === 'create' ? 'Add New Subject' : 'Update Subject' ?></h2>
            <?php else: ?>
                <div class="top-actions">
                    <div>
                        <a href="index.php?action=create" class="btn btn-primary">Add Subject</a>
                        <a href="import-subjects.php" class="btn btn-secondary" style="margin-left: 10px;">Import via CSV</a>
                    </div>
                    <input type="text" id="subjectSearch" class="search-input" placeholder="Search code, title, or pre-req..." onkeyup="filterSubjects()">
                </div>
            <?php endif; ?>
        </div>

        <?php if ($action === 'create' || $action === 'update'): ?>
            
            <div class="form-card">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                    
                    <div class="form-grid">
                        <div>
                            <div class="form-group">
                                <label>Subject Code</label>
                                <input type="text" class="form-control" name="subject_code" value="<?= $action === 'update' ? htmlspecialchars($editSubject['subject_code']) : '' ?>" required>
                            </div>
                            <div class="form-group">
                                <label>Descriptive Title</label>
                                <input type="text" class="form-control" name="subject_title" value="<?= $action === 'update' ? htmlspecialchars($editSubject['subject_title']) : '' ?>" required>
                            </div>
                            <div style="display: flex; gap: 10px;">
                                <div class="form-group" style="flex: 1;">
                                    <label>Lec Hours</label>
                                    <input type="number" step="0.1" class="form-control" name="subject_lec_hours" value="<?= $action === 'update' ? htmlspecialchars($editSubject['subject_lec_hours']) : '0.0' ?>" required>
                                </div>
                                <div class="form-group" style="flex: 1;">
                                    <label>Lab Hours</label>
                                    <input type="number" step="0.1" class="form-control" name="subject_lab_hours" value="<?= $action === 'update' ? htmlspecialchars($editSubject['subject_lab_hours']) : '0.0' ?>" required>
                                </div>
                                <div class="form-group" style="flex: 1;">
                                    <label>Units</label>
                                    <input type="number" step="0.1" class="form-control" name="subject_units" value="<?= $action === 'update' ? htmlspecialchars($editSubject['subject_units']) : '3.0' ?>" required>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label>Subject Type</label>
                                <select name="subject_type" class="form-control">
                                    <option value="core" <?= ($action === 'update' && $editSubject['subject_type'] === 'core') ? 'selected' : '' ?>>Core Subject (Priority)</option>
                                    <option value="major" <?= ($action === 'update' && $editSubject['subject_type'] === 'major') ? 'selected' : '' ?>>Major Subject</option>
                                    <option value="general" <?= ($action === 'update' && $editSubject['subject_type'] === 'general') ? 'selected' : '' ?>>General / Elective</option>
                                </select>
                            </div>
                        </div>
                        <div>
                            <div class="form-group">
                                <label>Specific Subject Prerequisites</label>
                                <div class="searchable-select" id="preReqContainer">
                                    <div class="selected-chips" id="selected-chips"></div>
                                    <input type="text" class="searchable-select-input" id="preReqSearch" placeholder="Type to search subjects..." autocomplete="off">
                                    <div class="searchable-select-dropdown" id="preReqDropdown">
                                        <?php foreach ($allSubjects as $sub): 
                                            if ($action === 'update' && $sub['subject_id'] == $subjectId) continue;
                                        ?>
                                            <div data-id="<?= $sub['subject_id'] ?>" data-label="<?= htmlspecialchars($sub['subject_code'] . ' - ' . $sub['subject_title']) ?>">
                                                <strong><?= htmlspecialchars($sub['subject_code']) ?></strong> - <?= htmlspecialchars($sub['subject_title']) ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <div id="hidden-inputs"></div>
                                </div>
                            </div>

                            <div class="form-group" style="margin-top: 20px; padding-top: 20px; border-top: 1px dashed #ccc;">
                                <label>Advanced Prerequisite Rule</label>
                                <select name="rule_type" class="form-control" id="ruleTypeSelect">
                                    <option value="none" <?= ($action === 'update' && (!isset($currentRule['rule_type']) || $currentRule['rule_type'] === 'none')) ? 'selected' : '' ?>>None (Rely on specific subjects)</option>
                                    <option value="year_standing" <?= ($action === 'update' && isset($currentRule['rule_type']) && $currentRule['rule_type'] === 'year_standing') ? 'selected' : '' ?>>Year Standing</option>
                                    <option value="major_requirement" <?= ($action === 'update' && isset($currentRule['rule_type']) && $currentRule['rule_type'] === 'major_requirement') ? 'selected' : '' ?>>Every Major Subject Passed</option>
                                </select>
                                <div id="ruleValueContainer" style="margin-top: 10px; display: none;">
                                    <label>Select Year Required:</label>
                                    <select name="rule_value" class="form-control">
                                        <option value="3rd year standing" <?= ($action === 'update' && isset($currentRule['rule_value']) && $currentRule['rule_value'] === '3rd year standing') ? 'selected' : '' ?>>3rd Year Standing</option>
                                        <option value="4th year standing" <?= ($action === 'update' && isset($currentRule['rule_value']) && $currentRule['rule_value'] === '4th year standing') ? 'selected' : '' ?>>4th Year Standing</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div style="margin-top: 15px; padding-top: 15px; border-top: 1px solid #eee;">
                        <button type="submit" class="btn btn-primary">Save Subject</button>
                        <a href="index.php" class="btn btn-secondary" style="margin-left: 10px;">Cancel</a>
                    </div>
                </form>
            </div>

            <script>
                document.addEventListener('DOMContentLoaded', function() {
                    // Handle Advanced Rule Dropdown UI
                    const ruleTypeSelect = document.getElementById('ruleTypeSelect');
                    const ruleValueContainer = document.getElementById('ruleValueContainer');

                    function toggleRuleValue() {
                        if (ruleTypeSelect.value === 'year_standing') {
                            ruleValueContainer.style.display = 'block';
                        } else {
                            ruleValueContainer.style.display = 'none';
                        }
                    }
                    ruleTypeSelect.addEventListener('change', toggleRuleValue);
                    toggleRuleValue(); // Initial call

                    // Handle Searchable Prereqs
                    const container = document.getElementById('preReqContainer');
                    const searchInput = document.getElementById('preReqSearch');
                    const dropdown = document.getElementById('preReqDropdown');
                    const chipsContainer = document.getElementById('selected-chips');
                    const hiddenContainer = document.getElementById('hidden-inputs');
                    
                    let selectedItems = {}; 

                    <?php if ($action === 'update' && !empty($currentPreReqs)): ?>
                        <?php foreach ($currentPreReqs as $reqId): 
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
                            const chip = document.createElement('div');
                            chip.className = 'chip';
                            chip.innerHTML = `${label} <span onclick="removeItem('${id}')">&times;</span>`;
                            chipsContainer.appendChild(chip);

                            const hiddenInput = document.createElement('input');
                            hiddenInput.type = 'hidden';
                            hiddenInput.name = 'pre_reqs[]';
                            hiddenInput.value = id;
                            hiddenContainer.appendChild(hiddenInput);
                        }
                    }

                    window.removeItem = function(id) {
                        delete selectedItems[id];
                        renderChips();
                    };

                    searchInput.addEventListener('focus', () => dropdown.style.display = 'block');
                    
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

                    dropdown.addEventListener('click', function(e) {
                        if (e.target.tagName === 'DIV' || e.target.tagName === 'STRONG') {
                            const div = e.target.closest('div');
                            if (div && div.dataset.id) {
                                const id = div.dataset.id;
                                const label = div.dataset.label;
                                
                                selectedItems[id] = label;
                                renderChips();
                                
                                searchInput.value = '';
                                searchInput.dispatchEvent(new Event('input'));
                                searchInput.focus();
                            }
                        }
                    });

                    document.addEventListener('click', function(e) {
                        if (!container.contains(e.target)) {
                        dropdown.style.display = 'none';
                        }
                    });

                    renderChips();
                    searchInput.dispatchEvent(new Event('input')); 
                });
            </script>

        <?php else: ?>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Descriptive Title</th>
                            <th>Lec</th>
                            <th>Lab</th>
                            <th>Units</th>
                            <th>Type</th>
                            <th>Prerequisites & Rules</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($subjects as $subject): ?>
                            <tr class="subject-row">
                                <td><strong><?= htmlspecialchars($subject['subject_code']) ?></strong></td>
                                <td><?= htmlspecialchars($subject['subject_title']) ?></td>
                                <td><?= htmlspecialchars($subject['subject_lec_hours']) ?></td>
                                <td><?= htmlspecialchars($subject['subject_lab_hours']) ?></td>
                                <td><?= htmlspecialchars($subject['subject_units']) ?></td>
                                <td>
                                    <?php if ($subject['subject_type'] === 'core'): ?>
                                        <span style="display: inline-block; background: #fff3cd; color: #856404; font-size: 11px; font-weight: bold; padding: 2px 6px; border-radius: 3px; border: 1px solid #ffeeba;">CORE</span>
                                    <?php elseif ($subject['subject_type'] === 'major'): ?>
                                        <span style="display: inline-block; background: #e3f2fd; color: #0056b3; font-size: 11px; font-weight: bold; padding: 2px 6px; border-radius: 3px; border: 1px solid #b8daff;">MAJOR</span>
                                    <?php else: ?>
                                        <span style="display: inline-block; background: #f0f0f0; color: #666; font-size: 11px; font-weight: bold; padding: 2px 6px; border-radius: 3px; border: 1px solid #ddd;">GEN</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php
                                    // 1. Specific Subjects
                                    $stmtReq = $pdo->prepare("
                                        SELECT s.subject_code, s.subject_title 
                                        FROM subject_prerequisites sp
                                        JOIN subjects s ON sp.prerequisite_subject_id = s.subject_id
                                        WHERE sp.subject_id = ?
                                    ");
                                    $stmtReq->execute([$subject['subject_id']]);
                                    $reqs = $stmtReq->fetchAll(PDO::FETCH_ASSOC);
                                    
                                    if (empty($reqs)) {
                                        echo '<span style="color: #999; font-style: italic; font-size: 12px;">No specific subjects</span>';
                                    } else {
                                        echo '<ul class="prereq-list">';
                                        foreach ($reqs as $req) {
                                            echo '<li>';
                                            echo '<strong>' . htmlspecialchars($req['subject_code']) . '</strong>';
                                            echo '<span class="prereq-title">' . htmlspecialchars($req['subject_title']) . '</span>';
                                            echo '</li>';
                                        }
                                        echo '</ul>';
                                    }

                                    // 2. Advanced Rule
                                    $stmtRule = $pdo->prepare("SELECT rule_type, rule_value FROM subject_rules WHERE subject_id = ?");
                                    $stmtRule->execute([$subject['subject_id']]);
                                    $rule = $stmtRule->fetch();
                                    
                                    if ($rule && $rule['rule_type'] !== 'none') {
                                        $label = $rule['rule_type'] === 'year_standing' ? ucwords($rule['rule_value']) : 'All Majors Passed';
                                        echo '<div class="rule-badge">Requires: ' . htmlspecialchars($label) . '</div>';
                                    }
                                    ?>
                                </td>
                                <td style="white-space: nowrap;">
                                    <a href="index.php?action=update&id=<?= $subject['subject_id'] ?>" class="btn btn-secondary" style="padding: 4px 8px; font-size: 12px;">Edit</a>
                                    <a href="index.php?action=delete&id=<?= $subject['subject_id'] ?>" class="btn btn-danger" style="padding: 4px 8px; font-size: 12px;" onclick="return confirm('Delete this subject?');">Delete</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <script>
                function filterSubjects() {
                    const input = document.getElementById('subjectSearch');
                    const filter = input.value.toUpperCase();
                    const rows = document.querySelectorAll('.subject-row');

                    rows.forEach(row => {
                        const text = row.textContent || row.innerText;
                        if (text.toUpperCase().indexOf(filter) > -1) {
                            row.style.display = ''; 
                        } else {
                            row.style.display = 'none'; 
                        }
                    });
                }
            </script>
        <?php endif; ?>
    </div>

    <?php if (isset($_SESSION['alert'])): ?>
        <script>alert(<?= json_encode($_SESSION['alert']) ?>);</script>
        <?php unset($_SESSION['alert']); ?>
    <?php endif; ?>
</body>
</html>