<?php
require '../../../config/config.php';
requireRole('manager');
requireCsrfToken();

// 1. HANDLE END SESSION
if (isset($_GET['action']) && $_GET['action'] === 'end_session') {
    if (isset($_SESSION['active_grade_session_id'])) {
        $sessionDbId = $_SESSION['active_grade_session_id'];
        
        // Calculate time spent and save to DB
        $stmt = $pdo->prepare("
            UPDATE grade_sessions 
            SET session_end = CURRENT_TIMESTAMP, 
                time_spent = CONCAT(TIMESTAMPDIFF(MINUTE, session_start, CURRENT_TIMESTAMP), ' mins')
            WHERE session_id = ?
        ");
        $stmt->execute([$sessionDbId]);
    }
    
    // Clear active session variables
    unset($_SESSION['active_grade_session_id']);
    unset($_SESSION['active_grade_student_id']);
    
    // Redirect to the students list
    header('Location: index.php');
    exit;
}

// 2. FETCH DATA
$stmt = $pdo->query("SELECT * FROM curriculums ORDER BY curriculum_name");
$curriculums = $stmt->fetchAll();

$selectedCurriculumId = (int) ($_GET['curriculum_id'] ?? 0);

$allStudents = [];
if ($selectedCurriculumId > 0) {
    $stmt = $pdo->prepare("
        SELECT s.student_id, s.student_first_name, s.student_middle_name, s.student_last_name, s.student_school_id 
        FROM students s 
        INNER JOIN curriculums c ON s.curriculum_id = c.curriculum_id
        WHERE s.curriculum_id = ?
        ORDER BY s.student_last_name, s.student_first_name
    ");
    $stmt->execute([$selectedCurriculumId]);
    $allStudents = $stmt->fetchAll();
}

$secureId = $_GET['id'] ?? '';
$studentId = 0;
$student = null;

if ($secureId !== '') {
    $studentId = verifySecureId($secureId);
    if ($studentId === false) {
        $_SESSION['alert'] = 'Invalid or tampered URL. Access denied.';
        header('Location: grades.php'); 
        exit;
    }

    $stmt = $pdo->prepare("
        SELECT s.*, c.curriculum_name 
        FROM students s 
        LEFT JOIN curriculums c ON s.curriculum_id = c.curriculum_id 
        WHERE s.student_id = ?
    ");
    $stmt->execute([$studentId]);
    $student = $stmt->fetch();
}

// 3. AUTO-START SESSION LOG
if ($student && $student['curriculum_id']) {
    if (!isset($_SESSION['active_grade_session_id']) || !isset($_SESSION['active_grade_student_id']) || $_SESSION['active_grade_student_id'] != $studentId) {
        
        // Close previous session if active
        if (isset($_SESSION['active_grade_session_id'])) {
            $oldSessionId = $_SESSION['active_grade_session_id'];
            $stmt = $pdo->prepare("UPDATE grade_sessions SET session_end = CURRENT_TIMESTAMP, time_spent = CONCAT(TIMESTAMPDIFF(MINUTE, session_start, CURRENT_TIMESTAMP), ' mins') WHERE session_id = ?");
            $stmt->execute([$oldSessionId]);
        }

        // Start new session
        $stmt = $pdo->prepare("INSERT INTO grade_sessions (manager_id, student_id, session_start) VALUES (?, ?, CURRENT_TIMESTAMP)");
        $stmt->execute([$_SESSION['user_id'], $studentId]);
        $_SESSION['active_grade_session_id'] = (int)$pdo->lastInsertId();
        $_SESSION['active_grade_student_id'] = $studentId;
    }
}

// 4. HANDLE GRADE SUBMISSION
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_grades']) && $student && $student['curriculum_id']) {
    $grades = $_POST['grades'] ?? [];
    
    try {
        $pdo->beginTransaction();
        
        $stmt = $pdo->prepare("
            INSERT INTO student_grades (student_id, curriculum_id, subject_id, grade, status) 
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE grade = VALUES(grade), status = VALUES(status)
        ");

        foreach ($grades as $subjectId => $gradeValue) {
            $gradeValue = trim($gradeValue);
            $status = 'ungraded';
            $gradeDbValue = null;

            if ($gradeValue !== '') {
                if (strtoupper($gradeValue) === 'INC') {
                    $gradeDbValue = null; 
                    $status = 'enrolled'; 
                } else {
                    $gradeDbValue = (float)$gradeValue;
                    $status = ($gradeDbValue <= 3.00) ? 'passed' : 'failed';
                }
            }

            $stmt->execute([$studentId, $student['curriculum_id'], $subjectId, $gradeDbValue, $status]);
        }

        $pdo->commit();
        
        logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'update-grades-student-ID-' . $studentId, 'success');
        $_SESSION['alert'] = 'Grades updated successfully.';
        
        header("Location: grades.php?curriculum_id=$selectedCurriculumId&id=" . generateSecureId($studentId));
        exit;

    } catch (PDOException $e) {
        $pdo->rollBack();
        $_SESSION['alert'] = 'Error updating grades: ' . $e->getMessage();
    }
}

// 5. FETCH SUBJECTS
$subjects = [];
$existingGrades = [];
if ($student && $student['curriculum_id']) {
    $stmt = $pdo->prepare("
        SELECT cs.year_level, cs.semester, sub.subject_id, sub.subject_code, sub.subject_title, sub.subject_units
        FROM curriculum_subjects cs
        JOIN subjects sub ON cs.subject_id = sub.subject_id
        WHERE cs.curriculum_id = ?
        ORDER BY cs.year_level, cs.semester, sub.subject_code
    ");
    $stmt->execute([$student['curriculum_id']]);
    $subjects = $stmt->fetchAll();

    $stmt = $pdo->prepare("SELECT subject_id, grade FROM student_grades WHERE student_id = ?");
    $stmt->execute([$studentId]);
    $existingGrades = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Grades Management</title>
    
    <style>
        body { margin-bottom: 100px; font-family: sans-serif; }
        
        .top-bar { 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            margin-bottom: 15px; 
            background: #f8f9fa; 
            padding: 15px; 
            border: 1px solid #ddd; 
            border-radius: 6px; 
            gap: 20px;
        }

        .btn-back {
            background-color: #6c757d;
            color: white;
            text-decoration: none;
            padding: 8px 15px;
            border-radius: 4px;
            font-size: 14px;
            font-weight: bold;
            white-space: nowrap;
        }
        .btn-back:hover { background-color: #5a6268; }

        .curriculum-selector { display: flex; align-items: center; gap: 10px; flex-grow: 1; }
        .curriculum-selector select { padding: 8px 12px; font-size: 14px; border: 1px solid #ccc; border-radius: 4px; max-width: 300px; }
        
        .student-search-container { display: flex; align-items: center; gap: 10px; }
        .student-search-container input { padding: 8px 12px; font-size: 14px; border: 1px solid #ccc; border-radius: 4px; width: 250px; }
        .student-search-container button { padding: 8px 12px; font-size: 14px; cursor: pointer; background: #007bff; color: white; border: none; border-radius: 4px; }
        
        .eos-table { width: 100%; border-collapse: collapse; margin-bottom: 30px; font-size: 14px; table-layout: fixed; }
        .eos-table th, .eos-table td { border: 1px solid #ccc; padding: 8px; text-align: center; }
        .eos-table th { background-color: #8cc63f; color: white; font-weight: bold; }
        .grade-input { width: 90%; padding: 8px; font-size: 16px; text-align: center; border: 2px solid #007bff; border-radius: 4px; font-weight: bold; box-sizing: border-box; }
        .grade-input:focus { outline: none; border-color: #0056b3; background-color: #eef7ff; }
        .status-passed { color: green; font-weight: bold; }
        .status-failed { color: red; font-weight: bold; }
        .status-inc { color: blue; font-weight: bold; }
        .status-ungraded { color: #666; font-style: italic; }
        .fab { position: fixed; bottom: 30px; right: 30px; background-color: #007bff; color: white; border: none; border-radius: 50px; padding: 15px 30px; font-size: 18px; font-weight: bold; cursor: pointer; box-shadow: 0 4px 10px rgba(0,0,0,0.3); z-index: 1000; }
        .fab:hover { background-color: #0056b3; }
        .modal-overlay { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 2000; justify-content: center; align-items: center; }
        .modal-content { background: white; padding: 20px; border-radius: 8px; width: 90%; max-width: 400px; box-shadow: 0 5px 15px rgba(0,0,0,0.3); text-align: center; }
        .modal-content h3 { margin-top: 0; }
        .modal-actions { display: flex; justify-content: center; gap: 10px; margin-top: 20px; }
        .btn { padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer; font-size: 14px; font-weight: bold; }
        .btn-secondary { background: #ccc; color: #333; }
        .btn-primary { background: #28a745; color: white; }
        .blank-state { text-align: center; padding: 50px; color: #666; font-size: 18px; }
    </style>
</head>
<body>

    <div class="top-bar">
        <!-- SIMPLE ANCHOR TAG -->
        <a href="grades.php?action=end_session" class="btn-back">Back to Students</a>

        <div class="curriculum-selector">
            <label><strong>Curriculum:</strong></label>
            <select onchange="window.location.href = 'grades.php?curriculum_id=' + this.value">
                <option value="0">-- Select a Curriculum --</option>
                <?php foreach ($curriculums as $curr): ?>
                    <option value="<?= $curr['curriculum_id'] ?>" <?= $curr['curriculum_id'] == $selectedCurriculumId ? 'selected' : '' ?>>
                        <?= htmlspecialchars($curr['curriculum_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        
        <?php if ($selectedCurriculumId > 0 && !empty($allStudents)): ?>
            <div class="student-search-container">
                <input type="search" list="studentList" id="studentSearchInput" placeholder="Search student by ID or Name..." onchange="goToStudent(this.value)">
                <datalist id="studentList">
                    <?php foreach ($allStudents as $s): ?>
                        <option value="<?= htmlspecialchars($s['student_school_id'] . ' - ' . $s['student_last_name'] . ', ' . $s['student_first_name']) ?>" data-url="grades.php?curriculum_id=<?= $selectedCurriculumId ?>&id=<?= generateSecureId($s['student_id']) ?>"></option>
                    <?php endforeach; ?>
                </datalist>
                <button onclick="goToSelectedStudent()">Go</button>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($selectedCurriculumId === 0): ?>
        <div class="blank-state">
            <h2>Welcome to Grades Management</h2>
            <p>Please select a Curriculum from the dropdown above to begin managing student grades.</p>
        </div>
        
    <?php elseif ($selectedCurriculumId > 0 && $studentId === 0): ?>
        <div class="blank-state">
            <h2>Curriculum Selected</h2>
            <p>Please select a student using the search bar in the top right to load their grade sheet.</p>
        </div>

    <?php elseif ($student && $student['curriculum_id']): ?>
        <div style="display: flex; align-items: center; gap: 20px; flex-wrap: wrap; margin-bottom: 15px;">
            <h2 style="margin: 0;">Student: <?= htmlspecialchars($student['student_first_name'] . ' ' . $student['student_last_name']) ?></h2>
            <p style="margin: 0;"><strong>Curriculum:</strong> <?= htmlspecialchars($student['curriculum_name']) ?></p>
            <p style="margin: 0; color: #666; font-size: 0.9em;"><em>Tip: Type a grade and use Arrow Keys to navigate. Press <strong>Ctrl+S</strong> to save.</em></p>
        </div>

        <form method="POST" id="gradeForm">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <table class="eos-table" id="gradesTable">
                <thead>
                    <tr>
                        <th style="width: 15%;">Code</th>
                        <th style="width: 35%;">Descriptive Title</th>
                        <th style="width: 10%;">Year/Sem</th>
                        <th style="width: 10%;">Units</th>
                        <th style="width: 15%;">Grade</th>
                        <th style="width: 15%;">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($subjects as $sub): 
                        $currentGrade = $existingGrades[$sub['subject_id']] ?? '';
                        $statusDisplay = 'Ungraded';
                        $statusClass = 'status-ungraded';
                        
                        if ($currentGrade !== '') {
                            if (strtoupper($currentGrade) === 'INC') {
                                $statusDisplay = 'Incomplete'; $statusClass = 'status-inc';
                            } elseif ((float)$currentGrade <= 3.00) {
                                $statusDisplay = 'Passed'; $statusClass = 'status-passed';
                            } else {
                                $statusDisplay = 'Failed'; $statusClass = 'status-failed';
                            }
                        }
                    ?>
                        <tr class="subject-row">
                            <td class="sub-code"><?= htmlspecialchars($sub['subject_code']) ?></td>
                            <td class="sub-title" style="text-align: left;"><?= htmlspecialchars($sub['subject_title']) ?></td>
                            <td><?= htmlspecialchars($sub['year_level'] . ' / ' . $sub['semester']) ?></td>
                            <td><?= htmlspecialchars($sub['subject_units']) ?></td>
                            <td>
                                <input type="text" class="grade-input" name="grades[<?= $sub['subject_id'] ?>]" value="<?= htmlspecialchars($currentGrade) ?>" placeholder="1.0 - 5.0" data-subject-id="<?= $sub['subject_id'] ?>">
                            </td>
                            <td class="status-cell <?= $statusClass ?>" id="status-<?= $sub['subject_id'] ?>"><?= $statusDisplay ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </form>

        <button class="fab" onclick="openModal()">Save All Grades</button>
    <?php else: ?>
        <p style="color: red;">No students found in this curriculum.</p>
    <?php endif; ?>

    <!-- Confirmation Modal -->
    <div class="modal-overlay" id="confirmModal">
        <div class="modal-content">
            <h3>Confirm Grade Submissions</h3>
            <p id="modalMessage" style="font-size: 16px; margin: 20px 0;">You have entered grades for 0 subjects. Proceed?</p>
            
            <div class="modal-actions">
                <button class="btn btn-secondary" onclick="closeModal()">Cancel</button>
                <button class="btn btn-primary" onclick="submitForm()">Confirm & Save</button>
            </div>
        </div>
    </div>

    <script>
        function goToStudent(val) {
            const options = document.getElementById('studentList').options;
            for (let i = 0; i < options.length; i++) {
                if (options[i].value === val) {
                    window.location.href = options[i].getAttribute('data-url');
                    return;
                }
            }
        }

        function goToSelectedStudent() {
            const val = document.getElementById('studentSearchInput').value;
            goToStudent(val);
        }

        document.addEventListener('keydown', function(e) {
            if ((e.ctrlKey || e.metaKey) && e.key === 's') {
                if(document.getElementById('confirmModal')) {
                    e.preventDefault(); 
                    openModal();        
                }
            }
        });

        document.addEventListener('keydown', function(e) {
            const modal = document.getElementById('confirmModal');
            if (modal && modal.style.display === 'flex' && e.key === 'Enter') {
                if (e.target.tagName !== 'INPUT' && e.target.tagName !== 'TEXTAREA') {
                    e.preventDefault();
                    submitForm();
                }
            }
        });

        document.addEventListener('keydown', function(e) {
            if (e.target.classList.contains('grade-input')) {
                let currentInput = e.target;
                let allInputs = Array.from(document.querySelectorAll('.grade-input'));
                let currentIndex = allInputs.indexOf(currentInput);
                let nextIndex = null;

                if (e.key === 'ArrowDown' || e.key === 'Enter') { e.preventDefault(); nextIndex = currentIndex + 1; } 
                else if (e.key === 'ArrowUp') { e.preventDefault(); nextIndex = currentIndex - 1; }
                else if (e.key === 'ArrowRight' || e.key === 'Tab') { e.preventDefault(); nextIndex = currentIndex + 1; }
                else if (e.key === 'ArrowLeft') { e.preventDefault(); nextIndex = currentIndex - 1; }

                if (nextIndex !== null && nextIndex >= 0 && nextIndex < allInputs.length) {
                    allInputs[nextIndex].focus();
                    allInputs[nextIndex].select(); 
                }
            }
        });

        document.querySelectorAll('.grade-input').forEach(input => {
            input.addEventListener('input', function() {
                const val = this.value.toUpperCase().trim();
                const subjectId = this.getAttribute('data-subject-id');
                const statusCell = document.getElementById(`status-${subjectId}`);

                if (val === '') {
                    statusCell.textContent = 'Ungraded';
                    statusCell.className = 'status-cell status-ungraded';
                } else if (val === 'INC') {
                    statusCell.textContent = 'Incomplete';
                    statusCell.className = 'status-cell status-inc';
                } else {
                    const num = parseFloat(val);
                    if (!isNaN(num)) {
                        if (num <= 3.00) {
                            statusCell.textContent = 'Passed';
                            statusCell.className = 'status-cell status-passed';
                        } else {
                            statusCell.textContent = 'Failed';
                            statusCell.className = 'status-cell status-failed';
                        }
                    }
                }
            });
        });

        function openModal() {
            const inputs = document.querySelectorAll('.grade-input');
            let count = 0;

            inputs.forEach(input => {
                if (input.value.trim() !== '') {
                    count++;
                }
            });

            const messageElement = document.getElementById('modalMessage');
            if (count === 0) {
                messageElement.textContent = "You have not entered any grades yet. Proceed anyway?";
            } else {
                messageElement.textContent = `You have entered grades for ${count} subject(s). Proceed to save?`;
            }

            document.getElementById('confirmModal').style.display = 'flex';
        }

        function closeModal() {
            document.getElementById('confirmModal').style.display = 'none';
        }

        function submitForm() {
            alert("Processing and saving grades... Please wait.");
            
            const form = document.getElementById('gradeForm');
            const hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = 'save_grades';
            hidden.value = '1';
            form.appendChild(hidden);
            form.submit();
        }
    </script>

    <?php if (isset($_SESSION['alert'])): ?>
        <script>
            alert(<?= json_encode($_SESSION['alert']) ?>);
            <?php if ($_SESSION['alert'] === 'Grades updated successfully.'): ?>
                window.history.replaceState(null, null, window.location.pathname + "?curriculum_id=<?= $selectedCurriculumId ?>");
            <?php endif; ?>
        </script>
        <?php unset($_SESSION['alert']); ?>
    <?php endif; ?>
</body>
</html>