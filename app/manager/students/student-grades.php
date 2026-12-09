<?php
require '../../../config/config.php';
requireRole('manager');
requireCsrfToken();

$studentId = (int) ($_GET['id'] ?? 0);

// Fetch student and curriculum
$stmt = $pdo->prepare("
    SELECT s.*, c.curriculum_name 
    FROM students s 
    LEFT JOIN curriculums c ON s.curriculum_id = c.curriculum_id 
    WHERE s.student_id = ?
");
$stmt->execute([$studentId]);
$student = $stmt->fetch();

if (!$student || !$student['curriculum_id']) {
    $_SESSION['alert'] = 'Student not found or has no assigned curriculum.';
    header('Location: students.php');
    exit;
}

// Handle Grade Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
        header("Location: student-grades.php?id=$studentId");
        exit;

    } catch (PDOException $e) {
        $pdo->rollBack();
        $_SESSION['alert'] = 'Error updating grades: ' . $e->getMessage();
    }
}

// Fetch Curriculum Subjects
$stmt = $pdo->prepare("
    SELECT cs.year_level, cs.semester, sub.subject_id, sub.subject_code, sub.subject_title, sub.subject_units
    FROM curriculum_subjects cs
    JOIN subjects sub ON cs.subject_id = sub.subject_id
    WHERE cs.curriculum_id = ?
    ORDER BY cs.year_level, cs.semester, sub.subject_code
");
$stmt->execute([$student['curriculum_id']]);
$subjects = $stmt->fetchAll();

// Fetch existing grades
$stmt = $pdo->prepare("SELECT subject_id, grade FROM student_grades WHERE student_id = ?");
$stmt->execute([$studentId]);
$existingGrades = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Student Grades - Spreadsheet</title>
    
    <style>
        body { margin-bottom: 100px; /* Space for FAB */ }
        
        .eos-table { 
            width: 100%; 
            border-collapse: collapse; 
            margin-bottom: 30px; 
            font-size: 14px; 
            table-layout: fixed;
        }
        .eos-table th, .eos-table td { 
            border: 1px solid #ccc; 
            padding: 8px; 
            text-align: center; 
        }
        .eos-table th {
            background-color: #8cc63f; 
            color: white; 
            font-weight: bold;
        }
        
        .grade-input { 
            width: 90%; 
            padding: 8px; 
            font-size: 16px; 
            text-align: center; 
            border: 2px solid #007bff; 
            border-radius: 4px;
            font-weight: bold;
            box-sizing: border-box;
        }
        .grade-input:focus { outline: none; border-color: #0056b3; background-color: #eef7ff; }

        .status-passed { color: green; font-weight: bold; }
        .status-failed { color: red; font-weight: bold; }
        .status-inc { color: blue; font-weight: bold; }
        .status-ungraded { color: #666; font-style: italic; }

        .search-wrapper { margin-bottom: 15px; }
        .search-wrapper input {
            width: 100%;
            max-width: 400px;
            padding: 10px;
            font-size: 16px;
            border: 1px solid #ccc;
            border-radius: 4px;
        }

        /* FAB Button */
        .fab {
            position: fixed;
            bottom: 30px;
            right: 30px;
            background-color: #007bff;
            color: white;
            border: none;
            border-radius: 50px;
            padding: 15px 30px;
            font-size: 18px;
            font-weight: bold;
            cursor: pointer;
            box-shadow: 0 4px 10px rgba(0,0,0,0.3);
            transition: background-color 0.2s;
            z-index: 1000;
        }
        .fab:hover { background-color: #0056b3; }

        /* Modal Styling */
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.5);
            z-index: 2000;
            justify-content: center;
            align-items: center;
        }
        .modal-content {
            background: white;
            padding: 20px;
            border-radius: 8px;
            width: 90%;
            max-width: 600px;
            max-height: 80vh;
            overflow-y: auto;
            box-shadow: 0 5px 15px rgba(0,0,0,0.3);
        }
        .modal-content h3 { margin-top: 0; }
        .modal-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        .modal-table th, .modal-table td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        .modal-table th { background: #f4f4f4; }
        
        .modal-actions { display: flex; justify-content: flex-end; gap: 10px; }
        .btn { padding: 10px 15px; border: none; border-radius: 4px; cursor: pointer; font-size: 14px; }
        .btn-secondary { background: #ccc; color: #333; }
        .btn-primary { background: #28a745; color: white; }
    </style>
</head>
<body>
    <h1>Manage Grades</h1>
    <nav>
        <a href="index.php">Students List</a>
    </nav>
    <hr>

    <h2>Student: <?= htmlspecialchars($student['student_first_name'] . ' ' . $student['student_last_name']) ?></h2>
    <p><strong>Curriculum:</strong> <?= htmlspecialchars($student['curriculum_name']) ?></p>
    
    <p style="color: #666; font-size: 0.9em;">
        <em>Tip: Type a grade and use the Arrow Keys or Enter/Tab to navigate. Press <strong>Ctrl+S</strong> (or Cmd+S) to save. Press <strong>Enter</strong> while the modal is open to confirm.</em>
    </p>

    <div class="search-wrapper">
        <input type="text" id="tableSearch" placeholder="Search subject code or title..." onkeyup="filterTable()">
    </div>

    <form method="POST" id="gradeForm">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
        
        <?php if (empty($subjects)): ?>
            <p>No subjects found in this curriculum.</p>
        <?php else: ?>
            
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
                                $statusDisplay = 'Incomplete';
                                $statusClass = 'status-inc';
                            } elseif ((float)$currentGrade <= 3.00) {
                                $statusDisplay = 'Passed';
                                $statusClass = 'status-passed';
                            } else {
                                $statusDisplay = 'Failed';
                                $statusClass = 'status-failed';
                            }
                        }
                    ?>
                        <tr class="subject-row">
                            <td class="sub-code"><?= htmlspecialchars($sub['subject_code']) ?></td>
                            <td class="sub-title" style="text-align: left;"><?= htmlspecialchars($sub['subject_title']) ?></td>
                            <td><?= htmlspecialchars($sub['year_level'] . ' / ' . $sub['semester']) ?></td>
                            <td><?= htmlspecialchars($sub['subject_units']) ?></td>
                            <td>
                                <input type="text" 
                                       class="grade-input" 
                                       name="grades[<?= $sub['subject_id'] ?>]" 
                                       value="<?= htmlspecialchars($currentGrade) ?>" 
                                       placeholder="1.0 - 5.0"
                                       data-subject-id="<?= $sub['subject_id'] ?>"
                                       data-code="<?= htmlspecialchars($sub['subject_code']) ?>"
                                       data-title="<?= htmlspecialchars($sub['subject_title']) ?>">
                            </td>
                            <td class="status-cell <?= $statusClass ?>" id="status-<?= $sub['subject_id'] ?>">
                                <?= $statusDisplay ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </form>

    <!-- Floating Action Button -->
    <button class="fab" onclick="openModal()">Save All Grades</button>

    <!-- Confirmation Modal -->
    <div class="modal-overlay" id="confirmModal">
        <div class="modal-content">
            <h3>Confirm Grade Submissions</h3>
            <p>Please review the graded subjects below before saving:</p>
            
            <table class="modal-table" id="reviewTable">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Title</th>
                        <th>Grade</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <!-- Populated by JS -->
                </tbody>
            </table>

            <div class="modal-actions">
                <button class="btn btn-secondary" onclick="closeModal()">Cancel</button>
                <button class="btn btn-primary" onclick="submitForm()">Confirm & Save</button>
            </div>
        </div>
    </div>

    <script>
        // --- CTRL+S / CMD+S SHORTCUT (OPEN MODAL) ---
        document.addEventListener('keydown', function(e) {
            if ((e.ctrlKey || e.metaKey) && e.key === 's') {
                e.preventDefault(); // Prevent browser "Save Page"
                openModal();        
            }
        });

        // --- ENTER KEY SHORTCUT (CONFIRM & SAVE IN MODAL) ---
        document.addEventListener('keydown', function(e) {
            const modal = document.getElementById('confirmModal');
            
            // Check if modal is currently open
            if (modal.style.display === 'flex' && e.key === 'Enter') {
                // Prevent trigger if user is somehow still focused inside a text input
                if (e.target.tagName !== 'INPUT' && e.target.tagName !== 'TEXTAREA') {
                    e.preventDefault();
                    submitForm();
                }
            }
        });

        // --- CUSTOM SEARCH FILTER ---
        function filterTable() {
            const input = document.getElementById('tableSearch');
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

        // --- SPREADSHEET NAVIGATION LOGIC (ARROW KEYS) ---
        document.addEventListener('keydown', function(e) {
            if (e.target.classList.contains('grade-input')) {
                let currentInput = e.target;
                let allInputs = Array.from(document.querySelectorAll('.grade-input')).filter(input => {
                    return input.closest('tr').style.display !== 'none';
                });
                
                let currentIndex = allInputs.indexOf(currentInput);
                let nextIndex = null;

                if (e.key === 'ArrowDown' || e.key === 'Enter') {
                    e.preventDefault(); 
                    nextIndex = currentIndex + 1;
                } 
                else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    nextIndex = currentIndex - 1;
                }
                else if (e.key === 'ArrowRight' || e.key === 'Tab') {
                    e.preventDefault();
                    nextIndex = currentIndex + 1;
                }
                else if (e.key === 'ArrowLeft') {
                    e.preventDefault();
                    nextIndex = currentIndex - 1;
                }

                if (nextIndex !== null && nextIndex >= 0 && nextIndex < allInputs.length) {
                    allInputs[nextIndex].focus();
                    allInputs[nextIndex].select(); 
                }
            }
        });

        // --- LIVE STATUS CALCULATION ---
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

        // --- MODAL LOGIC ---
        function openModal() {
            const reviewTbody = document.querySelector('#reviewTable tbody');
            reviewTbody.innerHTML = ''; // Clear previous list

            const inputs = document.querySelectorAll('.grade-input');
            let hasGrades = false;

            inputs.forEach(input => {
                const val = input.value.trim();
                if (val !== '') {
                    hasGrades = true;
                    const code = input.getAttribute('data-code');
                    const title = input.getAttribute('data-title');
                    const subjectId = input.getAttribute('data-subject-id');
                    
                    // Get the live status text from the main table
                    const statusText = document.getElementById(`status-${subjectId}`).textContent.trim();
                    const statusClass = document.getElementById(`status-${subjectId}`).className.replace('status-cell', '').trim();

                    const tr = document.createElement('tr');
                    tr.innerHTML = `
                        <td><strong>${code}</strong></td>
                        <td>${title}</td>
                        <td style="text-align: center; font-weight: bold;">${val}</td>
                        <td class="${statusClass}">${statusText}</td>
                    `;
                    reviewTbody.appendChild(tr);
                }
            });

            if (!hasGrades) {
                reviewTbody.innerHTML = '<tr><td colspan="4" style="text-align: center; color: #888;">No grades entered yet.</td></tr>';
            }

            document.getElementById('confirmModal').style.display = 'flex';
        }

        function closeModal() {
            document.getElementById('confirmModal').style.display = 'none';
        }

        function submitForm() {
            // Submits the main form
            document.getElementById('gradeForm').submit();
        }
    </script>

    <?php if (isset($_SESSION['alert'])): ?>
        <script>alert(<?= json_encode($_SESSION['alert']) ?>);</script>
        <?php unset($_SESSION['alert']); ?>
    <?php endif; ?>
</body>
</html>