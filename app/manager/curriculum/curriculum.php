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

// Group assigned subjects by Year and Semester, and compute unit totals
$groupedSubjects = [];
$semesterUnits = [];
foreach ($assignedSubjects as $row) {
    $key = $row['year_level'] . ' - ' . $row['semester'];
    $groupedSubjects[$key][] = $row;
    $semesterUnits[$key] = ($semesterUnits[$key] ?? 0) + (float) $row['subject_units'];
}

$yearLevels = ['1st Year', '2nd Year', '3rd Year', '4th Year'];
$regularSemesters = ['1st Semester', '2nd Semester'];
$summerSemester = 'Summer';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($curriculum['curriculum_name']) ?> - Curriculum</title>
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
            min-width: 0;
        }

        .app-bar h1 span.title {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .app-bar a {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            color: var(--primary);
            text-decoration: none;
            font-size: .875rem;
            flex-shrink: 0;
        }

        .app-bar a:hover { text-decoration: underline; }
        .app-bar a:focus-visible { outline: 2px solid var(--primary); outline-offset: 2px; border-radius: 4px; }

        .app-bar .material-icons { font-size: 20px; }

        main {
            max-width: 1300px;
            margin: 0 auto;
            padding: 24px 20px 48px;
        }

        .layout-wrapper {
            display: grid;
            grid-template-columns: 340px minmax(0, 1fr);
            gap: 20px;
            align-items: flex-start;
        }

        /* Buttons */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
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

        .btn.block { width: 100%; }

        .btn .material-icons { font-size: 18px; }

        .icon-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 28px;
            height: 28px;
            border: none;
            background: transparent;
            border-radius: 50%;
            cursor: pointer;
            color: var(--muted);
            transition: background .15s ease, color .15s ease;
        }

        .icon-btn:hover { background: #fdecea; color: var(--danger); }
        .icon-btn:focus-visible { outline: 2px solid var(--primary); outline-offset: 2px; }

        .icon-btn .material-icons { font-size: 18px; }

        /* Left panel */
        .left-panel {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            padding: 20px;
            position: sticky;
            top: 76px;
        }

        .left-panel h2 {
            font-size: 1rem;
            font-weight: 500;
            margin: 0 0 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .left-panel h2 .material-icons { font-size: 20px; color: var(--primary); }

        .field { margin-bottom: 14px; }

        .field label {
            display: block;
            font-size: .8125rem;
            font-weight: 500;
            color: var(--muted);
            margin-bottom: 6px;
        }

        .field select,
        .field input[type="text"] {
            width: 100%;
            font: inherit;
            font-size: .875rem;
            padding: 8px 12px;
            border: 1px solid var(--border);
            border-radius: var(--radius);
            background: var(--surface);
            color: var(--text);
        }

        .field select:focus,
        .field input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 2px rgba(25,118,210,.2);
        }

        .subject-list-container {
            max-height: 360px;
            overflow-y: auto;
            border: 1px solid var(--border);
            border-radius: var(--radius);
            background: var(--surface);
            margin-bottom: 14px;
        }

        .subject-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 8px 12px;
            border-bottom: 1px solid var(--border);
            cursor: pointer;
            font-size: .8125rem;
            transition: background .1s ease;
        }

        .subject-item:last-child { border-bottom: none; }
        .subject-item:hover { background: var(--bg); }
        .subject-item input { cursor: pointer; flex-shrink: 0; }

        .subject-item .code {
            font-weight: 600;
            color: var(--text);
        }

        .subject-item .title {
            color: var(--muted);
            font-size: .75rem;
        }

        /* Right panel */
        .right-panel {
            display: flex;
            flex-direction: column;
            gap: 20px;
            min-width: 0;
        }

        .year-block {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .year-block h2 {
            font-size: 1rem;
            font-weight: 500;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 8px;
            color: var(--text);
        }

        .year-block h2 .material-icons { font-size: 20px; color: var(--primary); }

        /* Regular semesters: 2-up grid */
        .semester-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 16px;
        }

        /* Summer: full-width row below the two semesters */
        .summer-row {
            margin-top: 4px;
        }

        .summer-row .semester-card {
            border-left: 3px solid #f57c00;
        }

        .summer-row .card-head {
            color: #e65100;
            background: #fff8f0;
        }

        .semester-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            overflow: hidden;
        }

        .semester-card .card-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding: 12px 16px;
            border-bottom: 1px solid var(--border);
            font-size: .8125rem;
            font-weight: 600;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: .04em;
            background: #fafafa;
        }

        .unit-total {
            font-size: .75rem;
            font-weight: 600;
            color: var(--primary);
            background: #e7f1ff;
            padding: 2px 8px;
            border-radius: 999px;
            text-transform: none;
            letter-spacing: 0;
        }

        .summer-row .unit-total {
            color: #e65100;
            background: #fff3e0;
        }

        .eos-table {
            width: 100%;
            border-collapse: collapse;
            font-size: .8125rem;
        }

        .eos-table thead th {
            text-align: left;
            padding: 10px 16px;
            font-weight: 500;
            color: var(--muted);
            border-bottom: 1px solid var(--border);
            white-space: nowrap;
        }

        .eos-table thead th:last-child { text-align: right; }

        .eos-table tbody td {
            padding: 10px 16px;
            border-bottom: 1px solid var(--border);
            vertical-align: middle;
        }

        .eos-table tbody tr:last-child td { border-bottom: none; }

        .eos-table tbody td .code { font-weight: 600; white-space: nowrap; }
        .eos-table tbody td:last-child { text-align: right; }

        .eos-table tfoot td {
            padding: 10px 16px;
            font-size: .8125rem;
            font-weight: 600;
            background: #fafafa;
            border-top: 1px solid var(--border);
        }

        .eos-table tfoot td:last-child { text-align: right; }

        .semester-empty {
            padding: 16px;
            font-size: .8125rem;
            color: var(--muted);
            text-align: center;
            font-style: italic;
        }

        .empty-state {
            background: var(--surface);
            border: 1px dashed var(--border);
            border-radius: var(--radius);
            padding: 48px 24px;
            text-align: center;
            color: var(--muted);
        }

        .empty-state .material-icons {
            font-size: 40px;
            color: #bdbdbd;
            display: block;
            margin: 0 auto 8px;
        }

        @media (max-width: 900px) {
            .layout-wrapper { grid-template-columns: 1fr; }
            .left-panel { position: static; }
        }
    </style>
</head>
<body>

    <header class="app-bar">
        <h1>
            <span class="material-icons" aria-hidden="true">account_tree</span>
            <span class="title"><?= htmlspecialchars($curriculum['curriculum_name']) ?></span>
        </h1>
        <a href="index.php">
            <span class="material-icons" aria-hidden="true">arrow_back</span>
            Back to Curriculums
        </a>
    </header>

    <main>
        <div class="layout-wrapper">

            <!-- LEFT PANEL: Selection Form -->
            <aside class="left-panel">
                <h2>
                    <span class="material-icons" aria-hidden="true">playlist_add</span>
                    Add Subjects
                </h2>

                <form method="POST" action="curriculum.php?id=<?= $curriculumId ?>&action=add_bulk">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">

                    <div class="field">
                        <label for="year_level">Year Level</label>
                        <select id="year_level" name="year_level" required>
                            <?php foreach ($yearLevels as $year): ?>
                                <option value="<?= $year ?>"><?= $year ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field">
                        <label for="semester">Semester</label>
                        <select id="semester" name="semester" required>
                            <?php foreach ($regularSemesters as $sem): ?>
                                <option value="<?= $sem ?>"><?= $sem ?></option>
                            <?php endforeach; ?>
                            <option value="<?= $summerSemester ?>"><?= $summerSemester ?></option>
                        </select>
                    </div>

                    <div class="field">
                        <label for="subjectSearch">Select Subjects</label>
                        <input type="text" id="subjectSearch" placeholder="Search code or title..." onkeyup="debounceFilter()">
                    </div>

                    <div class="subject-list-container" id="availableSubjects">
                        <?php foreach ($allSubjects as $sub): 
                            $isAssigned = in_array($sub['subject_id'], $assignedIds);
                            $displayStyle = $isAssigned ? 'display: none;' : 'display: flex;';
                        ?>
                            <label class="subject-item" id="subject-item-<?= $sub['subject_id'] ?>" data-assigned="<?= $isAssigned ? 'true' : 'false' ?>" style="<?= $displayStyle ?>">
                                <input type="checkbox" name="subject_ids[]" value="<?= $sub['subject_id'] ?>">
                                <span>
                                    <span class="code"><?= htmlspecialchars($sub['subject_code']) ?></span><br>
                                    <span class="title"><?= htmlspecialchars($sub['subject_title']) ?></span>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <button type="submit" class="btn block">
                        <span class="material-icons" aria-hidden="true">add</span>
                        Add Selected Subjects
                    </button>
                </form>
            </aside>

            <!-- RIGHT PANEL: EOS Output -->
            <section class="right-panel">
                <?php if (empty($groupedSubjects)): ?>
                    <div class="empty-state">
                        <span class="material-icons" aria-hidden="true">list_alt</span>
                        No subjects assigned to this curriculum yet.<br>
                        Use the panel on the left to add subjects.
                    </div>
                <?php else: ?>
                    <?php foreach ($yearLevels as $year): ?>
                        <?php 
                            $hasSubjects = false;
                            foreach (array_merge($regularSemesters, [$summerSemester]) as $sem) {
                                if (!empty($groupedSubjects[$year . ' - ' . $sem])) {
                                    $hasSubjects = true; break;
                                }
                            }
                            if (!$hasSubjects) continue;

                            $summerKey = $year . ' - ' . $summerSemester;
                            $summerList = $groupedSubjects[$summerKey] ?? [];
                        ?>

                        <div class="year-block">
                            <h2>
                                <span class="material-icons" aria-hidden="true">calendar_month</span>
                                <?= $year ?>
                            </h2>

                            <!-- Regular semesters side-by-side -->
                            <div class="semester-grid">
                                <?php foreach ($regularSemesters as $sem): 
                                    $groupKey = $year . ' - ' . $sem;
                                    $subjectsList = $groupedSubjects[$groupKey] ?? [];
                                    if (empty($subjectsList)) continue; 
                                    $units = $semesterUnits[$groupKey] ?? 0;
                                ?>
                                    <div class="semester-card">
                                        <div class="card-head">
                                            <span><?= $sem ?></span>
                                            <span class="unit-total" id="units-<?= htmlspecialchars($year . '-' . $sem) ?>">
                                                <?= rtrim(rtrim(number_format($units, 1), '0'), '.') ?> units
                                            </span>
                                        </div>
                                        <table class="eos-table">
                                            <thead>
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
                                                        <td class="code"><?= htmlspecialchars($sub['subject_code']) ?></td>
                                                        <td><?= htmlspecialchars($sub['subject_title']) ?></td>
                                                        <td><?= htmlspecialchars($sub['subject_units']) ?></td>
                                                        <td>
                                                            <button type="button" class="icon-btn" aria-label="Remove subject"
                                                                    onclick="removeSubject(<?= $sub['subject_id'] ?>)">
                                                                <span class="material-icons" aria-hidden="true">close</span>
                                                            </button>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                            <tfoot>
                                                <tr>
                                                    <td colspan="2">Total Units</td>
                                                    <td colspan="2"><?= rtrim(rtrim(number_format($units, 1), '0'), '.') ?></td>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <!-- Summer: full width below the two semesters -->
                            <?php if (!empty($summerList)): 
                                $units = $semesterUnits[$summerKey] ?? 0;
                            ?>
                                <div class="summer-row">
                                    <div class="semester-card">
                                        <div class="card-head">
                                            <span><?= $summerSemester ?></span>
                                            <span class="unit-total">
                                                <?= rtrim(rtrim(number_format($units, 1), '0'), '.') ?> units
                                            </span>
                                        </div>
                                        <table class="eos-table">
                                            <thead>
                                                <tr>
                                                    <th>Code</th>
                                                    <th>Title</th>
                                                    <th>Units</th>
                                                    <th>Action</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($summerList as $sub): ?>
                                                    <tr id="row-<?= $sub['subject_id'] ?>">
                                                        <td class="code"><?= htmlspecialchars($sub['subject_code']) ?></td>
                                                        <td><?= htmlspecialchars($sub['subject_title']) ?></td>
                                                        <td><?= htmlspecialchars($sub['subject_units']) ?></td>
                                                        <td>
                                                            <button type="button" class="icon-btn" aria-label="Remove subject"
                                                                    onclick="removeSubject(<?= $sub['subject_id'] ?>)">
                                                                <span class="material-icons" aria-hidden="true">close</span>
                                                            </button>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                            <tfoot>
                                                <tr>
                                                    <td colspan="2">Total Units</td>
                                                    <td colspan="2"><?= rtrim(rtrim(number_format($units, 1), '0'), '.') ?></td>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>
        </div>

        <?php if (isset($_SESSION['alert'])): ?>
            <script>alert(<?= json_encode($_SESSION['alert']) ?>);</script>
            <?php unset($_SESSION['alert']); ?>
        <?php endif; ?>
    </main>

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
                const checkbox = item.querySelector('input[type="checkbox"]');
                if (!checkbox) return;

                const isAssigned = item.getAttribute('data-assigned') === 'true';
                if (isAssigned) {
                    item.style.display = 'none';
                    return;
                }

                const text = item.textContent || item.innerText;
                item.style.display = (filter === '' || text.toUpperCase().indexOf(filter) > -1) ? 'flex' : 'none';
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
                        const row = document.getElementById(`row-${subjectId}`);
                        let unitsToRemove = 0;
                        if (row) {
                            unitsToRemove = parseFloat(row.children[2].textContent) || 0;

                            const card = row.closest('.semester-card');
                            row.remove();

                            // Update the card's unit total (header chip + footer row)
                            if (card) {
                                const chip = card.querySelector('.unit-total');
                                const footCell = card.querySelector('tfoot td:last-child');
                                const currentUnits = parseFloat((chip ? chip.textContent : '0').replace(/[^\d.]/g, '')) || 0;
                                const newUnits = Math.max(0, currentUnits - unitsToRemove);
                                const formatted = newUnits.toFixed(1).replace(/\.0$/, '');

                                if (chip) chip.textContent = formatted + ' units';
                                if (footCell) footCell.textContent = formatted;
                            }

                            if (card && !card.querySelector('tbody tr')) {
                                const tb = card.querySelector('tbody');
                                if (tb) {
                                    const tr = document.createElement('tr');
                                    tr.innerHTML = '<td colspan="4" class="semester-empty">No subjects</td>';
                                    tb.appendChild(tr);
                                }
                            }
                        }

                        const subjectItem = document.getElementById(`subject-item-${subjectId}`);
                        if (subjectItem) {
                            subjectItem.setAttribute('data-assigned', 'false');
                            document.getElementById('subjectSearch').value = '';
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
</body>
</html>