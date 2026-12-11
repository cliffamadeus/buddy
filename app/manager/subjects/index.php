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
$prereqsBySubject = [];
$ruleBySubject = [];
$maxVisiblePrereqs = 3;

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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Subjects Management</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/icon?family=Material+Icons">
    <style>
        :root {
            --bg: #f5f5f5;
            --surface: #ffffff;
            --text: #212121;
            --muted: #757575;
            --primary: #1976d2;
            --danger: #d32f2f;
            --border: #e0e0e0;
            --shadow: 0 1px 3px rgba(0,0,0,.12), 0 1px 2px rgba(0,0,0,.08);
            --radius: 8px;
        }

        * { box-sizing: border-box; }

        html, body { height: 100%; }

        body {
            margin: 0;
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            background: var(--bg);
            color: var(--text);
            line-height: 1.5;
        }

        .app-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 12px 20px;
            background: var(--surface);
            box-shadow: var(--shadow);
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .app-bar h1 {
            font-size: 1.125rem;
            font-weight: 500;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .app-bar a {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            color: var(--primary);
            text-decoration: none;
            font-size: .875rem;
        }

        .app-bar a:hover { text-decoration: underline; }
        .app-bar a:focus-visible { outline: 2px solid var(--primary); outline-offset: 2px; border-radius: 4px; }

        .app-bar .material-icons { font-size: 20px; }

        main {
            max-width: 1200px;
            margin: 0 auto;
            padding: 24px 20px 48px;
        }

        /* Buttons */
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font: inherit;
            font-size: .875rem;
            cursor: pointer;
            border: none;
            border-radius: var(--radius);
            padding: 8px 16px;
            background: var(--primary);
            color: #fff;
            text-decoration: none;
            transition: opacity .15s ease;
        }

        .btn:hover { opacity: .9; }
        .btn:focus-visible { outline: 2px solid var(--primary); outline-offset: 2px; }

        .btn.secondary {
            background: var(--surface);
            color: var(--text);
            border: 1px solid var(--border);
            box-shadow: var(--shadow);
        }

        .btn.danger {
            background: var(--danger);
            color: #fff;
        }

        .btn.small {
            padding: 5px 10px;
            font-size: .8125rem;
        }

        .btn .material-icons { font-size: 18px; }

        /* Toolbar */
        .toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 12px;
            margin-bottom: 16px;
        }

        .toolbar .spacer { flex: 1; }

        .search-wrap {
            position: relative;
            flex: 1 1 260px;
            max-width: 360px;
        }

        .search-wrap .material-icons {
            position: absolute;
            left: 10px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 20px;
            color: var(--muted);
            pointer-events: none;
        }

        .search-wrap input {
            width: 100%;
            font: inherit;
            font-size: .875rem;
            padding: 9px 12px 9px 38px;
            border: 1px solid var(--border);
            border-radius: var(--radius);
            background: var(--surface);
            color: var(--text);
        }

        .search-wrap input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 2px rgba(25,118,210,.2);
        }

        /* Filters */
        .filters {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            gap: 12px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            padding: 16px;
            margin-bottom: 16px;
        }

        .filters .field {
            display: flex;
            flex-direction: column;
            gap: 6px;
            min-width: 150px;
        }

        .filters label {
            font-size: .8125rem;
            font-weight: 500;
            color: var(--muted);
        }

        .filters select {
            font: inherit;
            font-size: .875rem;
            padding: 8px 12px;
            border: 1px solid var(--border);
            border-radius: var(--radius);
            background: var(--surface);
            color: var(--text);
        }

        .filters select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 2px rgba(25,118,210,.2);
        }

        .filters select.active {
            border-color: var(--primary);
            background: #eef5ff;
        }

        .filters .filter-actions {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-left: auto;
        }

        .results-count {
            font-size: .875rem;
            color: var(--muted);
            margin: 0 0 12px;
        }

        /* Table card */
        .card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: .875rem;
        }

        thead th {
            text-align: left;
            padding: 12px 16px;
            font-weight: 500;
            color: var(--muted);
            border-bottom: 1px solid var(--border);
            white-space: nowrap;
        }

        tbody td {
            padding: 12px 16px;
            border-bottom: 1px solid var(--border);
            vertical-align: top;
        }

        tbody tr:last-child td { border-bottom: none; }
        tbody tr:hover { background: #fafafa; }

        .cell-code { font-weight: 600; white-space: nowrap; }

        .type-badge {
            display: inline-block;
            font-size: .6875rem;
            font-weight: 600;
            letter-spacing: .03em;
            padding: 2px 8px;
            border-radius: 999px;
            white-space: nowrap;
        }

        .type-core  { background: #fff3cd; color: #856404; }
        .type-major { background: #e3f2fd; color: #0056b3; }
        .type-gen   { background: #f0f0f0; color: #616161; }

        /* Prereqs + rules */
        .req-cell { display: flex; flex-direction: column; gap: 8px; min-width: 240px; }
        .req-row { display: flex; align-items: flex-start; gap: 10px; }
        .req-label {
            flex: 0 0 56px;
            padding-top: 3px;
            font-size: .6875rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: .04em;
            color: var(--muted);
        }
        .req-chips { display: flex; flex-wrap: wrap; gap: 4px; align-items: center; }
        .req-none { padding-top: 2px; font-size: .8125rem; color: #bdbdbd; font-style: italic; }

        .chip-code {
            background: #e7f1ff;
            color: #0056b3;
            border-radius: 4px;
            padding: 2px 7px;
            font-size: .75rem;
            font-weight: 600;
            cursor: help;
            white-space: nowrap;
        }

        .chip-more {
            background: transparent;
            color: var(--primary);
            border: 1px dashed var(--primary);
            border-radius: 4px;
            padding: 2px 7px;
            font: inherit;
            font-size: .75rem;
            font-weight: 600;
            cursor: pointer;
            white-space: nowrap;
        }

        .chip-more:hover { background: #eef5ff; }

        .chip-extra { display: none; }
        .req-chips.expanded .chip-extra { display: inline-block; }

        .chip-rule {
            display: inline-block;
            border-radius: 4px;
            padding: 2px 7px;
            font-size: .75rem;
            font-weight: 600;
            background: #fff3e0;
            color: #e65100;
            white-space: nowrap;
        }

        .chip-rule.majors { background: #fdecea; color: #b71c1c; }

        .empty-row td {
            text-align: center;
            padding: 40px 16px;
            color: var(--muted);
        }

        /* Form */
        .form-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            padding: 24px;
            max-width: 960px;
        }

        .form-card h2 {
            font-size: 1.125rem;
            font-weight: 500;
            margin: 0 0 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .form-card h3 {
            font-size: .8125rem;
            font-weight: 600;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: .04em;
            margin: 24px 0 8px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 24px;
        }

        .field { margin-bottom: 16px; }

        .field label {
            display: block;
            font-size: .875rem;
            font-weight: 500;
            margin-bottom: 6px;
        }

        .field input[type="text"],
        .field input[type="number"],
        .field input[type="email"],
        .field input[type="password"],
        .field select {
            width: 100%;
            font: inherit;
            font-size: .875rem;
            padding: 9px 12px;
            border: 1px solid var(--border);
            border-radius: var(--radius);
            background: var(--surface);
            color: var(--text);
        }

        .field input:focus,
        .field select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 2px rgba(25,118,210,.2);
        }

        .field-row {
            display: flex;
            gap: 12px;
        }

        .field-row .field { flex: 1; margin-bottom: 16px; }

        .form-actions {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-top: 24px;
            padding-top: 16px;
            border-top: 1px solid var(--border);
        }

        .form-actions a {
            color: var(--muted);
            text-decoration: none;
            font-size: .875rem;
        }

        .form-actions a:hover { text-decoration: underline; }

        /* Searchable multi-select */
        .searchable-select { position: relative; }

        .searchable-select-input {
            width: 100%;
            font: inherit;
            font-size: .875rem;
            padding: 9px 12px;
            border: 1px solid var(--border);
            border-radius: var(--radius);
            background: var(--surface);
            color: var(--text);
        }

        .searchable-select-input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 2px rgba(25,118,210,.2);
        }

        .searchable-select-dropdown {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            margin-top: 4px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            max-height: 180px;
            overflow-y: auto;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 10px rgba(0,0,0,.12);
        }

        .searchable-select-dropdown div {
            padding: 9px 12px;
            cursor: pointer;
            font-size: .875rem;
            border-bottom: 1px solid var(--border);
        }

        .searchable-select-dropdown div:last-child { border-bottom: none; }
        .searchable-select-dropdown div:hover { background: var(--bg); }

        .selected-chips {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-bottom: 8px;
        }

        .chip {
            display: inline-flex;
            align-items: center;
            background: #e7f1ff;
            color: #0056b3;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: .75rem;
            font-weight: 500;
        }

        .chip span {
            margin-left: 6px;
            cursor: pointer;
            font-weight: 700;
            color: var(--danger);
        }

        @media (max-width: 640px) {
            .filters .field { min-width: 100%; }
            .filters .filter-actions { margin-left: 0; width: 100%; }
        }
    </style>
</head>
<body>

    <header class="app-bar">
        <h1>
            <span class="material-icons" aria-hidden="true">menu_book</span>
            <?= ($action === 'create') ? 'Add Subject' : (($action === 'update') ? 'Update Subject' : 'Subjects') ?>
        </h1>
        <a href="../index.php">
            <span class="material-icons" aria-hidden="true">arrow_back</span>
            Manager Dashboard
        </a>
    </header>

    <main>
        <?php if ($action === 'create' || $action === 'update'): ?>
            <div class="form-card">
                <h2>
                    <span class="material-icons" aria-hidden="true"><?= $action === 'create' ? 'add' : 'edit' ?></span>
                    <?= $action === 'create' ? 'Add New Subject' : 'Update Subject' ?>
                </h2>

                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">

                    <div class="form-grid">
                        <div>
                            <h3>Subject Details</h3>
                            <div class="field">
                                <label for="subject_code">Subject Code</label>
                                <input type="text" id="subject_code" name="subject_code" value="<?= $action === 'update' ? htmlspecialchars($editSubject['subject_code']) : '' ?>" required>
                            </div>
                            <div class="field">
                                <label for="subject_title">Descriptive Title</label>
                                <input type="text" id="subject_title" name="subject_title" value="<?= $action === 'update' ? htmlspecialchars($editSubject['subject_title']) : '' ?>" required>
                            </div>
                            <div class="field-row">
                                <div class="field">
                                    <label for="subject_lec_hours">Lec Hours</label>
                                    <input type="number" step="0.1" id="subject_lec_hours" name="subject_lec_hours" value="<?= $action === 'update' ? htmlspecialchars($editSubject['subject_lec_hours']) : '0.0' ?>" required>
                                </div>
                                <div class="field">
                                    <label for="subject_lab_hours">Lab Hours</label>
                                    <input type="number" step="0.1" id="subject_lab_hours" name="subject_lab_hours" value="<?= $action === 'update' ? htmlspecialchars($editSubject['subject_lab_hours']) : '0.0' ?>" required>
                                </div>
                                <div class="field">
                                    <label for="subject_units">Units</label>
                                    <input type="number" step="0.1" id="subject_units" name="subject_units" value="<?= $action === 'update' ? htmlspecialchars($editSubject['subject_units']) : '3.0' ?>" required>
                                </div>
                            </div>
                            <div class="field">
                                <label for="subject_type">Subject Type</label>
                                <select id="subject_type" name="subject_type">
                                    <option value="core" <?= ($action === 'update' && $editSubject['subject_type'] === 'core') ? 'selected' : '' ?>>Core Subject (Priority)</option>
                                    <option value="major" <?= ($action === 'update' && $editSubject['subject_type'] === 'major') ? 'selected' : '' ?>>Major Subject</option>
                                    <option value="general" <?= ($action === 'update' && $editSubject['subject_type'] === 'general') ? 'selected' : '' ?>>General / Elective</option>
                                </select>
                            </div>
                        </div>

                        <div>
                            <h3>Prerequisites &amp; Rules</h3>
                            <div class="field">
                                <label for="preReqSearch">Specific Subject Prerequisites</label>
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

                            <div class="field">
                                <label for="ruleTypeSelect">Advanced Prerequisite Rule</label>
                                <select name="rule_type" id="ruleTypeSelect">
                                    <option value="none" <?= ($action === 'update' && (!isset($currentRule['rule_type']) || $currentRule['rule_type'] === 'none')) ? 'selected' : '' ?>>None (Rely on specific subjects)</option>
                                    <option value="year_standing" <?= ($action === 'update' && isset($currentRule['rule_type']) && $currentRule['rule_type'] === 'year_standing') ? 'selected' : '' ?>>Year Standing</option>
                                    <option value="major_requirement" <?= ($action === 'update' && isset($currentRule['rule_type']) && $currentRule['rule_type'] === 'major_requirement') ? 'selected' : '' ?>>Every Major Subject Passed</option>
                                </select>
                            </div>

                            <div class="field" id="ruleValueContainer" style="display: none;">
                                <label for="ruleValue">Select Year Required</label>
                                <select name="rule_value" id="ruleValue">
                                    <option value="3rd year standing" <?= ($action === 'update' && isset($currentRule['rule_value']) && $currentRule['rule_value'] === '3rd year standing') ? 'selected' : '' ?>>3rd Year Standing</option>
                                    <option value="4th year standing" <?= ($action === 'update' && isset($currentRule['rule_value']) && $currentRule['rule_value'] === '4th year standing') ? 'selected' : '' ?>>4th Year Standing</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn">
                            <span class="material-icons" aria-hidden="true">save</span>
                            Save Subject
                        </button>
                        <a href="index.php">Cancel</a>
                    </div>
                </form>
            </div>

            <script>
                document.addEventListener('DOMContentLoaded', function() {
                    const ruleTypeSelect = document.getElementById('ruleTypeSelect');
                    const ruleValueContainer = document.getElementById('ruleValueContainer');

                    function toggleRuleValue() {
                        ruleValueContainer.style.display = (ruleTypeSelect.value === 'year_standing') ? 'block' : 'none';
                    }
                    ruleTypeSelect.addEventListener('change', toggleRuleValue);
                    toggleRuleValue();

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
                            opt.style.display = (text.includes(filter) && !isSelected) ? 'block' : 'none';
                        });
                    });

                    dropdown.addEventListener('click', function(e) {
                        const div = e.target.closest('div[data-id]');
                        if (div) {
                            selectedItems[div.dataset.id] = div.dataset.label;
                            renderChips();
                            searchInput.value = '';
                            searchInput.dispatchEvent(new Event('input'));
                            searchInput.focus();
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
            <div class="toolbar">
                <a class="btn" href="index.php?action=create">
                    <span class="material-icons" aria-hidden="true">add</span>
                    Add Subject
                </a>
                <a class="btn secondary" href="import-subjects.php">
                    <span class="material-icons" aria-hidden="true">upload_file</span>
                    Import CSV
                </a>
                <div class="spacer"></div>
                <div class="search-wrap">
                    <span class="material-icons" aria-hidden="true">search</span>
                    <input type="text" id="subjectSearch" placeholder="Search code, title, or pre-req..." autocomplete="off" oninput="applyView()">
                </div>
            </div>

            <div class="filters">
                <div class="field">
                    <label for="sortBy">Sort by</label>
                    <select id="sortBy" onchange="applyView()">
                        <option value="it-first" selected>IT subjects first</option>
                        <option value="code-asc">Code (A to Z)</option>
                        <option value="code-desc">Code (Z to A)</option>
                        <option value="title-asc">Title (A to Z)</option>
                        <option value="units-asc">Units (low to high)</option>
                        <option value="units-desc">Units (high to low)</option>
                    </select>
                </div>
                <div class="field">
                    <label for="filterGroup">Subjects</label>
                    <select id="filterGroup" onchange="applyView()">
                        <option value="all">All subjects</option>
                        <option value="it">IT subjects only</option>
                        <option value="other">Non-IT subjects</option>
                    </select>
                </div>
                <div class="field">
                    <label for="filterType">Type</label>
                    <select id="filterType" onchange="applyView()">
                        <option value="all">All types</option>
                        <option value="core">Core</option>
                        <option value="major">Major</option>
                        <option value="general">General</option>
                    </select>
                </div>
                <div class="field">
                    <label for="filterPrereq">Prerequisites</label>
                    <select id="filterPrereq" onchange="applyView()">
                        <option value="all">Any</option>
                        <option value="has">Has prerequisites</option>
                        <option value="none">No prerequisites</option>
                    </select>
                </div>
                <div class="field">
                    <label for="filterRule">Rule</label>
                    <select id="filterRule" onchange="applyView()">
                        <option value="all">Any</option>
                        <option value="none">No rule</option>
                        <option value="3rd year standing">3rd Year Standing</option>
                        <option value="4th year standing">4th Year Standing</option>
                        <option value="major_requirement">All Majors Passed</option>
                    </select>
                </div>
                <div class="filter-actions">
                    <button type="button" class="btn secondary" onclick="resetView()">
                        <span class="material-icons" aria-hidden="true">restart_alt</span>
                        Reset
                    </button>
                </div>
            </div>

            <p class="results-count" id="resultCount"></p>

            <div class="card">
                <table>
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Descriptive Title</th>
                            <th>Lec</th>
                            <th>Lab</th>
                            <th>Units</th>
                            <th>Type</th>
                            <th>Prerequisites &amp; Rules</th>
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
                                <td class="cell-code"><?= htmlspecialchars($code) ?></td>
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
                                    <a href="index.php?action=update&id=<?= $subject['subject_id'] ?>" class="btn secondary small">
                                        <span class="material-icons" aria-hidden="true">edit</span>
                                        Edit
                                    </a>
                                    <a href="index.php?action=delete&id=<?= $subject['subject_id'] ?>" class="btn danger small"
                                       onclick="return confirm('Delete this subject?');">
                                        <span class="material-icons" aria-hidden="true">delete</span>
                                        Delete
                                    </a>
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

                    [controls.group, controls.type, controls.prereq, controls.rule].forEach(sel => {
                        sel.classList.toggle('active', sel.value !== 'all');
                    });

                    let shown = 0;

                    allRows.sort(sorters[controls.sort.value]).forEach(row => {
                        tbody.appendChild(row);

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

                    tbody.appendChild(emptyRow);
                    emptyRow.style.display = shown === 0 ? '' : 'none';
                    document.getElementById('resultCount').textContent = `Showing ${shown} of ${allRows.length} subjects`;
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

                function toggleChips(btn) {
                    const chips = btn.closest('.req-chips');
                    const expanded = chips.classList.toggle('expanded');
                    btn.textContent = expanded ? 'show less' : btn.dataset.more;
                }

                applyView();
            </script>
        <?php endif; ?>

        <?php if (isset($_SESSION['alert'])): ?>
            <script>alert(<?= json_encode($_SESSION['alert']) ?>);</script>
            <?php unset($_SESSION['alert']); ?>
        <?php endif; ?>
    </main>
</body>
</html>