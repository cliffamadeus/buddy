<?php

require '../../../config/config.php';

requireRole('manager');
requireCsrfToken();

$action = $_GET['action'] ?? '';
$curriculumId = (int) ($_GET['id'] ?? 0);

// Fetch all curriculums
$stmt = $pdo->query("SELECT * FROM curriculums ORDER BY curriculum_name ASC");
$curriculums = $stmt->fetchAll();

// CREATE Curriculum
if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['curriculum_name'] ?? '');
    if ($name !== '') {
        $stmt = $pdo->prepare("INSERT INTO curriculums (curriculum_name) VALUES (?)");
        $stmt->execute([$name]);
        $newId = (int) $pdo->lastInsertId();
        
        logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'create-curriculum-ID-' . $newId, 'success');
        $_SESSION['alert'] = 'Curriculum created successfully.';
        // Redirect straight to the curriculum view to add subjects
        header("Location: curriculum.php?id=$newId");
        exit;
    }
}

// DELETE Curriculum
if ($action === 'delete' && $curriculumId > 0) {
    $stmt = $pdo->prepare("DELETE FROM curriculums WHERE curriculum_id = ?");
    $stmt->execute([$curriculumId]);
    logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'delete-curriculum-ID-' . $curriculumId, 'success');
    $_SESSION['alert'] = 'Curriculum deleted successfully.';
    header('Location: index.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Curriculums</title>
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

        .app-bar .links {
            display: flex;
            align-items: center;
            gap: 16px;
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
            max-width: 960px;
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
            background: var(--surface);
            color: var(--danger);
            border: 1px solid var(--border);
            box-shadow: var(--shadow);
        }

        .btn.danger:hover {
            background: #fdecea;
            border-color: #f5c6cb;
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
            vertical-align: middle;
        }

        tbody tr:last-child td { border-bottom: none; }
        tbody tr:hover { background: #fafafa; }

        .cell-id { color: var(--muted); font-variant-numeric: tabular-nums; }

        .cell-name { font-weight: 500; }

        .actions-cell {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            justify-content: flex-end;
        }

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
            max-width: 560px;
        }

        .form-card h2 {
            font-size: 1.125rem;
            font-weight: 500;
            margin: 0 0 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .field { margin-bottom: 16px; }

        .field label {
            display: block;
            font-size: .875rem;
            font-weight: 500;
            margin-bottom: 6px;
        }

        .field input[type="text"] {
            width: 100%;
            font: inherit;
            font-size: .875rem;
            padding: 9px 12px;
            border: 1px solid var(--border);
            border-radius: var(--radius);
            background: var(--surface);
            color: var(--text);
        }

        .field input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 2px rgba(25,118,210,.2);
        }

        .field .hint {
            font-size: .8125rem;
            color: var(--muted);
            margin-top: 4px;
        }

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
    </style>
</head>
<body>

    <header class="app-bar">
        <h1>
            <span class="material-icons" aria-hidden="true">account_tree</span>
            <?= $action === 'create' ? 'Add Curriculum' : 'Curriculums' ?>
        </h1>
        <div class="links">
            <a href="course-plan.php">
                <span class="material-icons" aria-hidden="true">map</span>
                Course Plan
            </a>
            <a href="../index.php">
                <span class="material-icons" aria-hidden="true">arrow_back</span>
                Manager Dashboard
            </a>
        </div>
    </header>

    <main>
        <?php if ($action === 'create'): ?>
            <div class="form-card">
                <h2>
                    <span class="material-icons" aria-hidden="true">add</span>
                    Add Curriculum
                </h2>

                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                    <div class="field">
                        <label for="curriculum_name">Curriculum Name</label>
                        <input type="text" id="curriculum_name" name="curriculum_name" placeholder="e.g., BSIT 2026-2027" required>
                        <p class="hint">Use a clear, unique name that identifies the program and school year.</p>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn">
                            <span class="material-icons" aria-hidden="true">save</span>
                            Create
                        </button>
                        <a href="index.php">Cancel</a>
                    </div>
                </form>
            </div>

        <?php else: ?>
            <div class="toolbar">
                <a class="btn" href="index.php?action=create">
                    <span class="material-icons" aria-hidden="true">add</span>
                    Add Curriculum
                </a>
            </div>

            <p class="results-count">
                <?= count($curriculums) ?> curriculum<?= count($curriculums) === 1 ? '' : 's' ?>
            </p>

            <div class="card">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Curriculum Name</th>
                            <th style="text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($curriculums)): ?>
                            <tr class="empty-row">
                                <td colspan="3">No curriculums yet. Add one to get started.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($curriculums as $curr): ?>
                                <tr>
                                    <td class="cell-id"><?= htmlspecialchars($curr['curriculum_id']) ?></td>
                                    <td class="cell-name"><?= htmlspecialchars($curr['curriculum_name']) ?></td>
                                    <td>
                                        <div class="actions-cell">
                                            <a href="curriculum.php?id=<?= $curr['curriculum_id'] ?>" class="btn secondary small">
                                                <span class="material-icons" aria-hidden="true">list_alt</span>
                                                Manage Subjects
                                            </a>
                                            <a href="curriculums.php?action=delete&id=<?= $curr['curriculum_id'] ?>" class="btn danger small"
                                               onclick="return confirm('Delete this curriculum?');">
                                                <span class="material-icons" aria-hidden="true">delete</span>
                                                Delete
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php if (isset($_SESSION['alert'])): ?>
            <script>alert(<?= json_encode($_SESSION['alert']) ?>);</script>
            <?php unset($_SESSION['alert']); ?>
        <?php endif; ?>
    </main>
</body>
</html>