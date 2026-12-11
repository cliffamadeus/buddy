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

// LIST VIEW DATA
// Prerequisites and rules are loaded once (instead of two queries per row),
// and subjects get their default order: IT subjects first, then by code.
$prereqsBySubject = [];
$ruleBySubject = [];
$maxVisiblePrereqs = 3; // chips shown before "+N more"

if ($action !== 'create' && $action !== 'update') {
    $stmt = $pdo->query("
        SELECT sp.subject_id, s.subject_code, s.subject_title
        FROM subject_prerequisites sp
        JOIN subjects s ON sp.prerequisite_subject_id = s.subject_id
        ORDER BY s.subject_code ASC
    ");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $prereqsBySubject[$row['subject_id']][] = $row;
    }

    $stmt = $pdo->query("SELECT subject_id, rule_type, rule_value FROM subject_rules");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (!isset($ruleBySubject[$row['subject_id']])) {
            $ruleBySubject[$row['subject_id']] = $row;
        }
    }

    usort($subjects, function ($a, $b) {
        $aIt = preg_match('/^IT/i', trim($a['subject_code'])) ? 1 : 0;
        $bIt = preg_match('/^IT/i', trim($b['subject_code'])) ? 1 : 0;
        return ($bIt <=> $aIt) ?: strnatcasecmp($a['subject_code'], $b['subject_code']);
    });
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
        .btn-outline { background: #fff; color: #555; border: 1px solid #ccc; font-weight: 500; }
        .btn-outline:hover { background: #f4f6f8; }

        .search-input { padding: 8px 12px; width: 300px; border: 1px solid #ccc; border-radius: 4px; font-size: 14px; }

        /* Sort + filter bar */
        .filter-bar { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 12px; background: #fff; border: 1px solid #ccc; border-radius: 6px; padding: 10px 15px; margin-top: 10px; }
        .filter-field label { display: block; font-size: 11px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.4px; color: #777; margin-bottom: 3px; }
        .filter-select { padding: 7px 10px; border: 1px solid #ccc; border-radius: 4px; font-size: 13px; background: #fff; min-width: 130px; }
        .filter-select.active { border-color: #007bff; background: #eef5ff; }
        .filter-meta { margin-left: auto; display: flex; align-items: center; gap: 12px; font-size: 13px; color: #666; }

        .table-container { flex-grow: 1; overflow-y: auto; background: #fff; border: 1px solid #ccc; border-radius: 6px; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th, td { padding: 10px 15px; text-align: left; border-bottom: 1px solid #eee; vertical-align: top; }
        th { background-color: #8cc63f; color: white; position: sticky; top: 0; z-index: 10; font-weight: bold; }
        tr:hover { background-color: #f9f9f9; }

        /* Subject type badges */
        .type-badge { display: inline-block; font-size: 11px; font-weight: bold; padding: 2px 6px; border-radius: 3px; border: 1px solid transparent; }
        .type-core  { background: #fff3cd; color: #856404; border-color: #ffeeba; }
        .type-major { background: #e3f2fd; color: #0056b3; border-color: #b8daff; }
        .type-gen   { background: #f0f0f0; color: #666; border-color: #ddd; }

        /* Prerequisites & Rules: same two-row layout for every subject */
        .req-cell { display: flex; flex-direction: column; gap: 8px; min-width: 260px; }
        .req-row { display: flex; align-items: flex-start; gap: 10px; }
        .req-label { flex: 0 0 62px; padding-top: 3px; font-size: 10px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.5px; color: #888; }
        .req-chips { display: flex; flex-wrap: wrap; gap: 4px; align-items: center; }
        .req-none { padding-top: 2px; font-size: 12px; color: #aaa; font-style: italic; }

        .chip-code { background: #e7f1ff; color: #0056b3; border: 1px solid #b8daff; border-radius: 4px; padding: 2px 7px; font-size: 12px; font-weight: bold; cursor: help; white-space: nowrap; }
        .chip-more { background: #fff; color: #007bff; border: 1px dashed #007bff; border-radius: 4px; padding: 2px 7px; font-size: 12px; font-weight: bold; cursor: pointer; white-space: nowrap; }
        .chip-more:hover { background: #eef5ff; }
        .chip-extra { display: none; }
        .req-chips.expanded .chip-extra { display: inline-block; }

        .chip-rule { display: inline-block; border-radius: 4px; padding: 2px 7px; font-size: 12px; font-weight: bold; background: #fff3e0; color: #e65100; border: 1px solid #ffcc80; white-space: nowrap; }
        .chip-rule.majors { background: #f8d7da; color: #721c24; border-color: #f5c6cb; }

        .empty-row td { text-align: center; padding: 40px; color: #888; font-style: italic; }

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
                    <input type="text" id="subjectSearch" class="search-input" placeholder="Search code, title, or pre-req..." autocomplete="off" oninput="applyView()">
                </div>

                <div class="filter-bar">
                    <div class="filter-field">
                        <label for="sortBy">Sort by</label>
                        <select id="sortBy" class="filter-select" onchange="applyView()">
                            <option value="it-first" selected>IT subjects first</option>
                            <option value="code-asc">Code (A to Z)</option>
                            <option value="code-desc">Code (Z to A)</option>
                            <option value="title-asc">Title (A to Z)</option>
                            <option value="units-asc">Units (low to high)</option>
                            <option value="units-desc">Units (high to low)</option>
                        </select>
                    </div>
                    <div class="filter-field">
                        <label for="filterGroup">Subjects</label>
                        <select id="filterGroup" class="filter-select" onchange="applyView()">
                            <option value="all">All subjects</option>
                            <option value="it">IT subjects only</option>
                            <option value="other">Non-IT subjects</option>
                        </select>
                    </div>
                    <div class="filter-field">
                        <label for="filterType">Type</label>
                        <select id="filterType" class="filter-select" onchange="applyView()">
                            <option value="all">All types</option>
                            <option value="core">Core</option>
                            <option value="major">Major</option>
                            <option value="general">General</option>
                        </select>
                    </div>
                    <div class="filter-field">
                        <label for="filterPrereq">Prerequisites</label>
                        <select id="filterPrereq" class="filter-select" onchange="applyView()">
                            <option value="all">Any</option>
                            <option value="has">Has prerequisites</option>
                            <option value="none">No prerequisites</option>
                        </select>
                    </div>
                    <div class="filter-field">
                        <label for="filterRule">Rule</label>
                        <select id="filterRule" class="filter-select" onchange="applyView()">
                            <option value="all">Any</option>
                            <option value="none">No rule</option>
                            <option value="3rd year standing">3rd Year Standing</option>
                            <option value="4th year standing">4th Year Standing</option>
                            <option value="major_requirement">All Majors Passed</option>
                        </select>
                    </div>
                    <div class="filter-meta">
                        <span id="resultCount"></span>
                        <button type="button" class="btn btn-outline" style="padding: 6px 10px; font-size: 13px;" onclick="resetView()">Reset</button>
                    </div>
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
                    <tbody id="subjectsBody">
                        <?php foreach ($subjects as $subject):
                            $code  = $subject['subject_code'];
                            $isIt  = preg_match('/^IT/i', trim($code)) ? 1 : 0;
                            $type  = $subject['subject_type'];
                            $reqs  = $prereqsBySubject[$subject['subject_id']] ?? [];
                            $rule  = $ruleBySubject[$subject['subject_id']] ?? null;

                            // Rule label + filter key
                            $ruleKey = 'none';
                            $ruleLabel = '';
                            if ($rule && $rule['rule_type'] !== 'none') {
                                if ($rule['rule_type'] === 'year_standing') {
                                    $ruleLabel = ucwords((string) $rule['rule_value']);
                                    $ruleKey = strtolower((string) $rule['rule_value']);
                                } else {
                                    $ruleLabel = 'All Majors Passed';
                                    $ruleKey = 'major_requirement';
                                }
                            }

                            // Text used by the search box
                            $searchParts = [$code, $subject['subject_title'], $type, $ruleLabel];
                            foreach ($reqs as $r) {
                                $searchParts[] = $r['subject_code'];
                                $searchParts[] = $r['subject_title'];
                            }
                            $searchText = mb_strtolower(implode(' ', $searchParts));
                        ?>
                            <tr class="subject-row"
                                data-code="<?= htmlspecialchars($code) ?>"
                                data-title="<?= htmlspecialchars($subject['subject_title']) ?>"
                                data-units="<?= (float) $subject['subject_units'] ?>"
                                data-type="<?= htmlspecialchars($type) ?>"
                                data-it="<?= $isIt ?>"
                                data-prereq-count="<?= count($reqs) ?>"
                                data-rule="<?= htmlspecialchars($ruleKey) ?>"
                                data-search="<?= htmlspecialchars($searchText) ?>">
                                <td><strong><?= htmlspecialchars($code) ?></strong></td>
                                <td><?= htmlspecialchars($subject['subject_title']) ?></td>
                                <td><?= htmlspecialchars($subject['subject_lec_hours']) ?></td>
                                <td><?= htmlspecialchars($subject['subject_lab_hours']) ?></td>
                                <td><?= htmlspecialchars($subject['subject_units']) ?></td>
                                <td>
                                    <?php if ($type === 'core'): ?>
                                        <span class="type-badge type-core">CORE</span>
                                    <?php elseif ($type === 'major'): ?>
                                        <span class="type-badge type-major">MAJOR</span>
                                    <?php else: ?>
                                        <span class="type-badge type-gen">GEN</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="req-cell">

                                        <!-- Prerequisites: course codes as chips, title on hover -->
                                        <div class="req-row">
                                            <span class="req-label">Prereq</span>
                                            <?php if (empty($reqs)): ?>
                                                <span class="req-none">None</span>
                                            <?php else: ?>
                                                <div class="req-chips">
                                                    <?php foreach ($reqs as $i => $req): ?>
                                                        <span class="chip-code<?= $i >= $maxVisiblePrereqs ? ' chip-extra' : '' ?>"
                                                              title="<?= htmlspecialchars($req['subject_code'] . ' - ' . $req['subject_title']) ?>">
                                                            <?= htmlspecialchars($req['subject_code']) ?>
                                                        </span>
                                                    <?php endforeach; ?>
                                                    <?php if (count($reqs) > $maxVisiblePrereqs): ?>
                                                        <button type="button" class="chip-more" onclick="toggleChips(this)"
                                                                data-more="+<?= count($reqs) - $maxVisiblePrereqs ?> more">+<?= count($reqs) - $maxVisiblePrereqs ?> more</button>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>

                                        <!-- Rule -->
                                        <div class="req-row">
                                            <span class="req-label">Rule</span>
                                            <?php if ($ruleKey === 'none'): ?>
                                                <span class="req-none">None</span>
                                            <?php else: ?>
                                                <span class="chip-rule<?= $ruleKey === 'major_requirement' ? ' majors' : '' ?>"><?= htmlspecialchars($ruleLabel) ?></span>
                                            <?php endif; ?>
                                        </div>

                                    </div>
                                </td>
                                <td style="white-space: nowrap;">
                                    <a href="index.php?action=update&id=<?= $subject['subject_id'] ?>" class="btn btn-secondary" style="padding: 4px 8px; font-size: 12px;">Edit</a>
                                    <a href="index.php?action=delete&id=<?= $subject['subject_id'] ?>" class="btn btn-danger" style="padding: 4px 8px; font-size: 12px;" onclick="return confirm('Delete this subject?');">Delete</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="empty-row" id="emptyRow" style="display: none;">
                            <td colspan="8">No subjects match the current search and filters.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <script>
                const tbody = document.getElementById('subjectsBody');
                const emptyRow = document.getElementById('emptyRow');
                const allRows = Array.from(tbody.querySelectorAll('.subject-row'));

                const controls = {
                    search: document.getElementById('subjectSearch'),
                    sort:   document.getElementById('sortBy'),
                    group:  document.getElementById('filterGroup'),
                    type:   document.getElementById('filterType'),
                    prereq: document.getElementById('filterPrereq'),
                    rule:   document.getElementById('filterRule')
                };

                function compareCode(a, b) {
                    return a.dataset.code.localeCompare(b.dataset.code, undefined, { numeric: true, sensitivity: 'base' });
                }

                const sorters = {
                    'it-first':   (a, b) => (Number(b.dataset.it) - Number(a.dataset.it)) || compareCode(a, b),
                    'code-asc':   (a, b) => compareCode(a, b),
                    'code-desc':  (a, b) => compareCode(b, a),
                    'title-asc':  (a, b) => a.dataset.title.localeCompare(b.dataset.title, undefined, { sensitivity: 'base' }),
                    'units-asc':  (a, b) => (Number(a.dataset.units) - Number(b.dataset.units)) || compareCode(a, b),
                    'units-desc': (a, b) => (Number(b.dataset.units) - Number(a.dataset.units)) || compareCode(a, b)
                };

                function applyView() {
                    const q      = controls.search.value.trim().toLowerCase();
                    const group  = controls.group.value;
                    const type   = controls.type.value;
                    const prereq = controls.prereq.value;
                    const rule   = controls.rule.value;

                    // Highlight active filters
                    [controls.group, controls.type, controls.prereq, controls.rule].forEach(sel => {
                        sel.classList.toggle('active', sel.value !== 'all');
                    });

                    let shown = 0;

                    allRows.sort(sorters[controls.sort.value]).forEach(row => {
                        tbody.appendChild(row); // re-append in sorted order

                        const d = row.dataset;
                        const matches =
                            (q === '' || d.search.includes(q)) &&
                            (group === 'all' || (group === 'it' ? d.it === '1' : d.it === '0')) &&
                            (type === 'all' || d.type === type) &&
                            (prereq === 'all' || (prereq === 'none' ? d.prereqCount === '0' : d.prereqCount !== '0')) &&
                            (rule === 'all' || d.rule === rule);

                        row.style.display = matches ? '' : 'none';
                        if (matches) shown++;
                    });

                    tbody.appendChild(emptyRow); // keep the empty message last
                    emptyRow.style.display = shown === 0 ? '' : 'none';
                    document.getElementById('resultCount').textContent = `Showing ${shown} of ${allRows.length}`;
                }

                function resetView() {
                    controls.search.value = '';
                    controls.sort.value = 'it-first';
                    controls.group.value = 'all';
                    controls.type.value = 'all';
                    controls.prereq.value = 'all';
                    controls.rule.value = 'all';
                    applyView();
                }

                // "+N more" chip: expand / collapse the full prerequisite list
                function toggleChips(btn) {
                    const chips = btn.closest('.req-chips');
                    const expanded = chips.classList.toggle('expanded');
                    btn.textContent = expanded ? 'show less' : btn.dataset.more;
                }

                applyView();
            </script>
        <?php endif; ?>
    </div>

    <?php if (isset($_SESSION['alert'])): ?>
        <script>alert(<?= json_encode($_SESSION['alert']) ?>);</script>
        <?php unset($_SESSION['alert']); ?>
    <?php endif; ?>
</body>
</html>