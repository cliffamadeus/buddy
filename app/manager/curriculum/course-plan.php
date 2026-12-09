<?php
require '../../../config/config.php';
requireRole('manager');
requireCsrfToken();

// 1. Fetch Curriculums
$stmt = $pdo->query("SELECT * FROM curriculums ORDER BY curriculum_name");
$curriculums = $stmt->fetchAll();

$selectedCurriculumId = (int) ($_GET['curriculum_id'] ?? 0);
if ($selectedCurriculumId === 0 && !empty($curriculums)) {
    $selectedCurriculumId = $curriculums[0]['curriculum_id'];
}

$curriculumName = '';
$curriculumSubjects = [];
$subjectRules = [];
$prereqMap = [];
$subjectTypes = [];
$semesterTotals = [];

if ($selectedCurriculumId > 0) {
    // Fetch Curriculum Name
    $stmt = $pdo->prepare("SELECT curriculum_name FROM curriculums WHERE curriculum_id = ?");
    $stmt->execute([$selectedCurriculumId]);
    $curr = $stmt->fetch();
    if ($curr) $curriculumName = $curr['curriculum_name'];

    // Fetch Subjects
    $stmt = $pdo->prepare("
        SELECT 
            cs.year_level, 
            cs.semester, 
            sub.subject_id, 
            sub.subject_code, 
            sub.subject_title, 
            sub.subject_units, 
            sub.subject_type
        FROM curriculum_subjects cs
        JOIN subjects sub ON cs.subject_id = sub.subject_id
        WHERE cs.curriculum_id = ?
        ORDER BY cs.year_level, cs.semester, sub.subject_code
    ");
    $stmt->execute([$selectedCurriculumId]);
    $subjects = $stmt->fetchAll();

    // Organize
    foreach ($subjects as $sub) {
        $groupKey = $sub['year_level'] . ' - ' . $sub['semester'];
        if (!isset($curriculumSubjects[$groupKey])) {
            $curriculumSubjects[$groupKey] = [];
        }
        $curriculumSubjects[$groupKey][] = $sub;
        
        $subjectTypes[$sub['subject_id']] = $sub['subject_type'];

        $block = $sub['year_level'] . '-' . $sub['semester'];
        if (!isset($semesterTotals[$block])) $semesterTotals[$block] = 0;
        $semesterTotals[$block] += (int)$sub['subject_units'];
    }

    // Fetch Prerequisites
    $stmt = $pdo->prepare("
        SELECT sp.subject_id, sp.prerequisite_subject_id, s.subject_code
        FROM subject_prerequisites sp
        JOIN curriculum_subjects cs ON sp.subject_id = cs.subject_id
        JOIN subjects s ON sp.prerequisite_subject_id = s.subject_id
        WHERE cs.curriculum_id = ?
    ");
    $stmt->execute([$selectedCurriculumId]);
    $prereqs = $stmt->fetchAll();
    
    foreach ($prereqs as $p) {
        if (!isset($prereqMap[$p['subject_id']])) $prereqMap[$p['subject_id']] = [];
        $prereqMap[$p['subject_id']][] = [
            'id' => $p['prerequisite_subject_id'],
            'code' => $p['subject_code']
        ];
    }

    // Fetch Advanced Rules
    $stmt = $pdo->prepare("SELECT subject_id, rule_type, rule_value FROM subject_rules");
    $stmt->execute();
    $rules = $stmt->fetchAll();
    foreach ($rules as $r) {
        $subjectRules[$r['subject_id']] = ['type' => $r['rule_type'], 'value' => $r['rule_value']];
    }
}

$jsData = [
    'subjects' => $subjects ?? [],
    'prereqMap' => $prereqMap,
    'subjectRules' => $subjectRules,
    'semesterTotals' => $semesterTotals
];

$totalSubjectCount = count($subjects ?? []);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Course Plan Simulator</title>
    <style>
        :root {
            --primary: #2196F3;
            --primary-dark: #1976D2;
            --bg: #f5f7fa;
            --surface: #ffffff;
            --text: #212121;
            --text-muted: #757575;
            --border: #e0e0e0;
            --passed-bg: #e8f5e9;
            --passed-text: #2e7d32;
            --eligible-bg: #e3f2fd;
            --ineligible-bg: #fafafa;
            --error: #d32f2f;
        }

        * { box-sizing: border-box; }

        /* ONE-SCREEN LAYOUT: the page never scrolls; each column scrolls inside itself */
        html, body { height: 100%; }
        body {
            font-family: 'Roboto', sans-serif;
            background: var(--bg);
            color: var(--text);
            margin: 0;
            padding: 16px 20px;
            height: 100vh;
            height: 100dvh;
            overflow: hidden;
            display: flex;
            flex-direction: column;
        }

        .page-header {
            flex-shrink: 0;
            width: 100%;
            max-width: 1400px;
            margin: 0 auto 12px auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .controls { display: flex; gap: 10px; margin: 0; }
        select { padding: 8px 12px; font-size: 14px; border: 1px solid var(--border); border-radius: 4px; }

        .layout {
            flex: 1;
            min-height: 0;
            width: 100%;
            max-width: 1400px;
            margin: 0 auto;
            display: flex;
            gap: 16px;
        }

        .column {
            flex: 1;
            min-width: 0;
            min-height: 0;
            display: flex;
            flex-direction: column;
            background: var(--surface);
            border-radius: 8px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            padding: 16px;
        }

        .column-head { flex-shrink: 0; }
        .column-head h3 { margin: 0 0 6px 0; }
        .column-body { flex: 1; min-height: 0; overflow-y: auto; padding-right: 4px; }

        /* Toolbar (left column) */
        .toolbar {
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 10px 0 12px 0;
            flex-wrap: wrap;
        }
        .toolbar .hint { font-size: 12px; color: var(--text-muted); flex: 1; min-width: 140px; }
        .btn {
            padding: 7px 12px;
            border: 1px solid var(--primary);
            background: var(--surface);
            color: var(--primary);
            border-radius: 4px;
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
        }
        .btn:hover { background: var(--eligible-bg); }
        .btn-solid { background: var(--primary); color: #fff; }
        .btn-solid:hover { background: var(--primary-dark); }

        .stats-bar { display: flex; gap: 20px; background: #e3f2fd; padding: 10px 14px; border-radius: 4px; margin: 6px 0 12px 0; flex-wrap: wrap; }
        .stat { font-size: 14px; font-weight: 500; }
        .stat span { font-weight: bold; font-size: 16px; }

        .semester-block { margin-bottom: 14px; }
        .semester-title {
            font-size: 14px;
            font-weight: bold;
            background: #eeeeee;
            padding: 6px 12px;
            border-radius: 4px 4px 0 0;
            border: 1px solid var(--border);
            border-bottom: none;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
        }
        .semester-tools { display: flex; align-items: center; gap: 12px; font-size: 12px; font-weight: 500; }
        .group-count { color: var(--text-muted); }
        .group-toggle-label { display: flex; align-items: center; gap: 6px; cursor: pointer; color: var(--primary-dark); user-select: none; }
        .group-toggle, .passed-checkbox { width: 16px; height: 16px; cursor: pointer; accent-color: var(--primary); }

        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th, td { padding: 7px 10px; text-align: left; border: 1px solid var(--border); }
        th { background: #f9f9f9; font-weight: 500; }
        
        tr.passed { background-color: var(--passed-bg); color: var(--passed-text); }
        tr.passed td { text-decoration: line-through; opacity: 0.7; }
        
        .eligible-section { margin-bottom: 18px; }
        .eligible-title { font-size: 15px; font-weight: bold; color: var(--primary); margin-bottom: 10px; border-bottom: 2px solid var(--primary); padding-bottom: 5px; }
        
        .subject-card { background: var(--eligible-bg); padding: 10px 12px; border-radius: 4px; margin-bottom: 8px; border-left: 4px solid var(--primary); }
        .subject-card.retake { background: #fff3cd; border-left-color: #ffc107; }
        
        .subject-header { display: flex; justify-content: space-between; font-weight: bold; font-size: 14px; margin-bottom: 4px; }
        .subject-desc { font-size: 12px; color: var(--text-muted); }
        
        .badge { display: inline-block; padding: 2px 6px; border-radius: 4px; font-size: 10px; font-weight: bold; text-transform: uppercase; }
        .badge-core { background: #ffecb3; color: #ff8f00; }
        .badge-major { background: #bbdefb; color: #1565c0; }
        .badge-gen { background: #e0e0e0; color: #616161; }

        .ineligible-list { margin-top: 16px; font-size: 12px; }
        .ineligible-item { padding: 8px; border-bottom: 1px solid #eee; color: #666; display: flex; justify-content: space-between; }
        .reason { color: var(--error); font-style: italic; }
        
        .empty-state { text-align: center; padding: 40px; color: var(--text-muted); font-style: italic; }

        /* Phones / narrow screens: stack the columns, still one screen */
        @media (max-width: 900px) {
            body { padding: 10px; }
            .layout { flex-direction: column; gap: 10px; }
            .column { padding: 12px; }
            .page-header { flex-wrap: wrap; gap: 8px; }
        }
    </style>
</head>
<body>

    <div class="page-header">
        <div>
            <h2 style="margin: 0 0 5px 0;">Course Plan Simulator</h2>
            <a href="index.php" style="color: var(--primary); text-decoration: none; font-size: 14px;">&larr; Back to Students</a>
        </div>
        <form method="GET" class="controls">
            <select name="curriculum_id" onchange="this.form.submit()">
                <?php foreach ($curriculums as $c): ?>
                    <option value="<?= $c['curriculum_id'] ?>" <?= $c['curriculum_id'] == $selectedCurriculumId ? 'selected' : '' ?>>
                        <?= htmlspecialchars($c['curriculum_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>

    <div class="layout">
        <!-- LEFT COLUMN: Curriculum Checklist -->
        <div class="column">
            <div class="column-head">
                <h3>Curriculum Checklist</h3>
                <div class="toolbar">
                    <span class="hint">Tick subjects as passed, or use <strong>All</strong> on a semester. The right side updates instantly.</span>
                    <button type="button" class="btn btn-solid" id="mark-all">Mark all</button>
                    <button type="button" class="btn" id="clear-all">Clear all</button>
                </div>
            </div>

            <div class="column-body">
                <?php foreach ($curriculumSubjects as $groupName => $subs): ?>
                    <div class="semester-block">
                        <div class="semester-title">
                            <span><?= htmlspecialchars($groupName) ?></span>
                            <span class="semester-tools">
                                <span class="group-count">0/<?= count($subs) ?></span>
                                <label class="group-toggle-label" title="Mark or clear every subject in this semester">
                                    <input type="checkbox" class="group-toggle">
                                    All
                                </label>
                            </span>
                        </div>
                        <table>
                            <thead>
                                <tr>
                                    <th style="width: 40px; text-align: center;">Pass</th>
                                    <th>Code</th>
                                    <th>Title</th>
                                    <th>Units</th>
                                    <th>Type</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($subs as $sub): 
                                    $typeLabel = ucfirst($sub['subject_type']);
                                    $typeClass = 'badge-' . $sub['subject_type'];
                                ?>
                                    <tr id="row-<?= $sub['subject_id'] ?>">
                                        <td style="text-align: center;">
                                            <input type="checkbox" class="passed-checkbox" 
                                                   data-id="<?= $sub['subject_id'] ?>" 
                                                   data-year="<?= $sub['year_level'] ?>">
                                        </td>
                                        <td><strong><?= htmlspecialchars($sub['subject_code']) ?></strong></td>
                                        <td><?= htmlspecialchars($sub['subject_title']) ?></td>
                                        <td><?= htmlspecialchars($sub['subject_units']) ?></td>
                                        <td><span class="badge <?= $typeClass ?>"><?= $typeLabel ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- RIGHT COLUMN: Dynamic Engine Output -->
        <div class="column">
            <div class="column-head">
                <h3>Eligible Subjects</h3>
                <div class="stats-bar">
                    <div class="stat">Passed: <span id="stat-passed">0</span> / <?= $totalSubjectCount ?></div>
                    <div class="stat">Eligible: <span id="stat-eligible">0</span></div>
                    <div class="stat">Ineligible: <span id="stat-ineligible">0</span></div>
                </div>
            </div>

            <div class="column-body">
                <div id="eligible-container"></div>
                <div class="ineligible-list" id="ineligible-container"></div>
            </div>
        </div>
    </div>

    <script>
        const dbData = <?= json_encode($jsData) ?>;

        // Visual state of one subject row
        function setRowState(cb) {
            const row = cb.closest('tr');
            if (cb.checked) {
                row.classList.add('passed');
            } else {
                row.classList.remove('passed');
            }
        }

        // Keeps a semester's "All" checkbox + counter in sync with its subjects
        function syncGroup(block) {
            const boxes = block.querySelectorAll('.passed-checkbox');
            const toggle = block.querySelector('.group-toggle');
            const count = block.querySelector('.group-count');
            let checked = 0;
            boxes.forEach(b => { if (b.checked) checked++; });

            toggle.checked = boxes.length > 0 && checked === boxes.length;
            toggle.indeterminate = checked > 0 && checked < boxes.length;
            count.textContent = `${checked}/${boxes.length}`;
        }

        function setAll(value) {
            document.querySelectorAll('.passed-checkbox').forEach(cb => {
                cb.checked = value;
                setRowState(cb);
            });
            document.querySelectorAll('.semester-block').forEach(syncGroup);
            evaluateCoursePlan();
        }

        document.addEventListener('DOMContentLoaded', () => {
            // Individual subject
            document.querySelectorAll('.passed-checkbox').forEach(cb => {
                cb.addEventListener('change', () => {
                    setRowState(cb);
                    syncGroup(cb.closest('.semester-block'));
                    evaluateCoursePlan();
                });
                setRowState(cb); // covers browser-restored checked state
            });

            // Whole semester
            document.querySelectorAll('.group-toggle').forEach(toggle => {
                toggle.addEventListener('change', () => {
                    const block = toggle.closest('.semester-block');
                    block.querySelectorAll('.passed-checkbox').forEach(cb => {
                        cb.checked = toggle.checked;
                        setRowState(cb);
                    });
                    syncGroup(block);
                    evaluateCoursePlan();
                });
            });

            // Everything
            document.getElementById('mark-all').addEventListener('click', () => setAll(true));
            document.getElementById('clear-all').addEventListener('click', () => setAll(false));

            document.querySelectorAll('.semester-block').forEach(syncGroup);
            evaluateCoursePlan();
        });

        function evaluateCoursePlan() {
            // 1. Gather State
            const passedIds = new Set();
            const passedYearRanks = new Set();
            
            document.querySelectorAll('.passed-checkbox:checked').forEach(cb => {
                passedIds.add(parseInt(cb.dataset.id));
                passedYearRanks.add(cb.dataset.year);
            });

            const yearRank = {'1st Year': 1, '2nd Year': 2, '3rd Year': 3, '4th Year': 4};
            let maxYearRankPassed = 0;
            passedYearRanks.forEach(y => {
                if (yearRank[y] > maxYearRankPassed) maxYearRankPassed = yearRank[y];
            });
            
            // Assume 1st Year if nothing passed yet
            const currentStandingRank = maxYearRankPassed > 0 ? maxYearRankPassed : 1;

            // Check if ALL majors are passed
            let allMajorsPassed = true;
            dbData.subjects.forEach(sub => {
                if (sub.subject_type === 'major' && !passedIds.has(parseInt(sub.subject_id))) {
                    allMajorsPassed = false;
                }
            });

            const eligibleList = [];
            const ineligibleList = [];

            // 2. Evaluate every subject
            dbData.subjects.forEach(sub => {
                const subId = parseInt(sub.subject_id);
                const yearRankValue = yearRank[sub.year_level];

                // Skip if already passed
                if (passedIds.has(subId)) return;

                let isEligible = true;
                let reason = '';

                // A. Prerequisite Check
                if (dbData.prereqMap[subId]) {
                    for (let req of dbData.prereqMap[subId]) {
                        if (!passedIds.has(req.id)) {
                            isEligible = false;
                            reason = `Missing prereq: ${req.code}`;
                            break;
                        }
                    }
                }

                // B. Advanced Rule Check
                if (isEligible && dbData.subjectRules[subId]) {
                    const rule = dbData.subjectRules[subId];
                    if (rule.type === 'year_standing') {
                        if (rule.value === '3rd year standing' && currentStandingRank < 3) {
                            isEligible = false; reason = 'Requires 3rd Year Standing';
                        }
                        if (rule.value === '4th year standing' && currentStandingRank < 4) {
                            isEligible = false; reason = 'Requires 4th Year Standing';
                        }
                    } else if (rule.type === 'major_requirement') {
                        if (!allMajorsPassed) {
                            isEligible = false; reason = 'Requires all Majors Passed';
                        }
                    }
                }

                if (isEligible) {
                    eligibleList.push(sub);
                } else {
                    ineligibleList.push({ ...sub, reason });
                }
            });

            // 3. Render UI
            renderEligible(eligibleList);
            renderIneligible(ineligibleList);

            // 4. Update Stats
            document.getElementById('stat-passed').textContent = passedIds.size;
            document.getElementById('stat-eligible').textContent = eligibleList.length;
            document.getElementById('stat-ineligible').textContent = ineligibleList.length;
        }

        function renderEligible(subjects) {
            const container = document.getElementById('eligible-container');
            container.innerHTML = '';

            if (subjects.length === 0) {
                container.innerHTML = '<div class="empty-state">No eligible subjects found.</div>';
                return;
            }

            // Group by Year and Sem
            const grouped = {};
            subjects.forEach(sub => {
                const key = sub.year_level + ' - ' + sub.semester;
                if (!grouped[key]) grouped[key] = [];
                grouped[key].push(sub);
            });

            for (const [groupName, subs] of Object.entries(grouped)) {
                const blockKey = groupName.replace(' - ', '-');
                const maxUnits = dbData.semesterTotals[blockKey] || 28;

                const section = document.createElement('div');
                section.className = 'eligible-section';
                
                section.innerHTML = `
                    <div class="eligible-title">${groupName} <span style="float: right; font-size: 12px; color: #666;">Max Units: ${maxUnits}</span></div>
                `;

                subs.forEach(sub => {
                    const typeClass = 'badge-' + sub.subject_type;
                    const card = document.createElement('div');
                    card.className = 'subject-card';
                    card.innerHTML = `
                        <div class="subject-header">
                            <span>${sub.subject_code} <span class="badge ${typeClass}">${sub.subject_type}</span></span>
                            <span>${sub.subject_units} Units</span>
                        </div>
                        <div class="subject-desc">${sub.subject_title}</div>
                    `;
                    section.appendChild(card);
                });

                container.appendChild(section);
            }
        }

        function renderIneligible(subjects) {
            const container = document.getElementById('ineligible-container');
            container.innerHTML = '';

            if (subjects.length === 0) return;

            const title = document.createElement('div');
            title.style = 'font-weight: bold; margin-bottom: 10px; color: #666; font-size: 13px;';
            title.textContent = 'Locked / Ineligible Subjects:';
            container.appendChild(title);

            subjects.forEach(sub => {
                const item = document.createElement('div');
                item.className = 'ineligible-item';
                item.innerHTML = `
                    <span><strong>${sub.subject_code}</strong></span>
                    <span class="reason">${sub.reason}</span>
                `;
                container.appendChild(item);
            });
        }
    </script>
</body>
</html>