<?php

require '../../../config/config.php';
requireRole('manager');
requireCsrfToken();

// 1. VERIFY THE SECURE URL
$secureId = $_GET['id'] ?? '';
$studentId = verifySecureId($secureId);

if ($studentId === false) {
    $_SESSION['alert'] = 'Invalid or tampered URL. Access denied.';
    header('Location: index.php'); 
    exit;
}

$action = $_GET['action'] ?? '';

// 2. FETCH STUDENT & CURRICULUM
$stmt = $pdo->prepare("
    SELECT s.*, c.curriculum_name 
    FROM students s 
    LEFT JOIN curriculums c ON s.curriculum_id = c.curriculum_id 
    WHERE s.student_id = ?
");
$stmt->execute([$studentId]);
$student = $stmt->fetch();

if (!$student) {
    $_SESSION['alert'] = 'Student not found.';
    header('Location: index.php');
    exit;
}

// Fetch all curriculums for the dropdown (used in Edit Profile)
$stmt = $pdo->query("SELECT * FROM curriculums ORDER BY curriculum_name");
$allCurriculums = $stmt->fetchAll();

// 3. HANDLE PROFILE UPDATE
if ($action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $schoolId     = trim($_POST['student_school_id'] ?? '');
    $firstName    = trim($_POST['student_first_name'] ?? '');
    $middleName   = trim($_POST['student_middle_name'] ?? '');
    $lastName     = trim($_POST['student_last_name'] ?? '');
    $course       = trim($_POST['student_course'] ?? '');
    $status       = $_POST['student_status'] ?? 'regular';
    $admission    = $_POST['student_admission_status'] ?? 'enrolled';
    $yearLevel    = $_POST['student_year_level'] ?? '1st Year';
    $curriculumId = (int)($_POST['curriculum_id'] ?? 0);
    $curriculumId = $curriculumId === 0 ? null : $curriculumId;

    if ($schoolId !== '' && $firstName !== '' && $lastName !== '' && $course !== '') {
        try {
            $middleName = $middleName === '' ? null : $middleName;
            
            $stmt = $pdo->prepare("
                UPDATE students 
                SET student_school_id = ?, student_first_name = ?, student_middle_name = ?, student_last_name = ?, 
                    student_course = ?, student_status = ?, student_admission_status = ?, student_year_level = ?, 
                    curriculum_id = ?
                WHERE student_id = ?
            ");
            $stmt->execute([$schoolId, $firstName, $middleName, $lastName, $course, $status, $admission, $yearLevel, $curriculumId, $studentId]);

            if (isset($_SESSION['user_id'])) {
                logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'update-student-ID-' . $studentId, 'success');
            }

            $_SESSION['alert'] = 'Student profile updated successfully.';
            header("Location: student.php?id=" . generateSecureId($studentId));
            exit;

        } catch (PDOException $e) {
            $_SESSION['alert'] = 'Database Error: ' . $e->getMessage();
            header("Location: student.php?action=update&id=" . generateSecureId($studentId));
            exit;
        }
    }
}

// 4. HANDLE GRADE SUBMISSION
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_grades']) && $student['curriculum_id']) {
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
        
        header("Location: student.php?id=" . generateSecureId($studentId));
        exit;

    } catch (PDOException $e) {
        $pdo->rollBack();
        $_SESSION['alert'] = 'Error updating grades: ' . $e->getMessage();
    }
}

// 5. FETCH GRADES DATA
$subjects = [];
$existingGrades = [];
if ($student['curriculum_id']) {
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
    <title>Student Profile & Grades</title>
    
    <style>
        body { margin-bottom: 100px; }
        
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
            z-index: 1000;
        }
        .fab:hover { background-color: #0056b3; }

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
        .modal-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        .modal-table th, .modal-table td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        .modal-table th { background: #f4f4f4; }
        
        .modal-actions { display: flex; justify-content: flex-end; gap: 10px; }
        .btn { padding: 10px 15px; border: none; border-radius: 4px; cursor: pointer; font-size: 14px; }
        .btn-secondary { background: #ccc; color: #333; }
        .btn-primary { background: #28a745; color: white; }

        .profile-table { width: 50%; min-width: 300px; border-collapse: collapse; margin-bottom: 20px; }
        .profile-table th, .profile-table td { border: 1px solid #ccc; padding: 8px; text-align: left; }
        .profile-table th { background: #f9f9f9; width: 40%; }
    </style>
</head>
<body>
    <h1>Student Profile</h1>
    <nav>
        <a href="../../index.php">Dashboard</a> |
        <a href="index.php">Students List</a> |
    </nav>
    <hr>

    <?php if ($action === 'update'): ?>
        <!-- UPDATE PROFILE FORM -->
        <h2>Update Profile: <?= htmlspecialchars($student['student_first_name'] . ' ' . $student['student_last_name']) ?></h2>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            
            <p><label>School ID</label><br><input type="text" name="student_school_id" value="<?= htmlspecialchars($student['student_school_id']) ?>" required></p>
            <p><label>First Name</label><br><input type="text" name="student_first_name" value="<?= htmlspecialchars($student['student_first_name']) ?>" required></p>
            <p><label>Middle Name (Optional)</label><br><input type="text" name="student_middle_name" value="<?= htmlspecialchars($student['student_middle_name'] ?? '') ?>"></p>
            <p><label>Last Name</label><br><input type="text" name="student_last_name" value="<?= htmlspecialchars($student['student_last_name']) ?>" required></p>
            <p>
                <label>Course</label><br>
                <select name="student_course" required>
                    <option value="BSIT" <?= $student['student_course'] === 'BSIT' ? 'selected' : '' ?>>BSIT</option>
                    <option value="BSA-AGRONOMY" <?= $student['student_course'] === 'BSA-AGRONOMY' ? 'selected' : '' ?>>BSA-AGRONOMY</option>
                    <option value="BSEE" <?= $student['student_course'] === 'BSEE' ? 'selected' : '' ?>>BSEE</option>
                    <option value="BSCE" <?= $student['student_course'] === 'BSCE' ? 'selected' : '' ?>>BSCE</option>
                    <option value="BSME" <?= $student['student_course'] === 'BSME' ? 'selected' : '' ?>>BSME</option>
                    <option value="BSED" <?= $student['student_course'] === 'BSED' ? 'selected' : '' ?>>BSED</option>
                </select>
            </p>
            <p>
                <label>Year Level</label><br>
                <select name="student_year_level" required>
                    <option value="1st Year" <?= $student['student_year_level'] === '1st Year' ? 'selected' : '' ?>>1st Year</option>
                    <option value="2nd Year" <?= $student['student_year_level'] === '2nd Year' ? 'selected' : '' ?>>2nd Year</option>
                    <option value="3rd Year" <?= $student['student_year_level'] === '3rd Year' ? 'selected' : '' ?>>3rd Year</option>
                    <option value="4th Year" <?= $student['student_year_level'] === '4th Year' ? 'selected' : '' ?>>4th Year</option>
                </select>
            </p>
            <p>
                <label>Status</label><br>
                <select name="student_status" required>
                    <option value="regular" <?= $student['student_status'] === 'regular' ? 'selected' : '' ?>>Regular</option>
                    <option value="irregular" <?= $student['student_status'] === 'irregular' ? 'selected' : '' ?>>Irregular</option>
                </select>
            </p>
            <p>
                <label>Admission Status</label><br>
                <select name="student_admission_status" required>
                    <option value="enrolled" <?= $student['student_admission_status'] === 'enrolled' ? 'selected' : '' ?>>Enrolled</option>
                    <option value="not enrolled" <?= $student['student_admission_status'] === 'not enrolled' ? 'selected' : '' ?>>Not Enrolled</option>
                </select>
            </p>
            <p>
                <label>Assigned Curriculum</label><br>
                <select name="curriculum_id">
                    <option value="">-- No Curriculum Assigned --</option>
                    <?php foreach ($allCurriculums as $curr): ?>
                        <option value="<?= $curr['curriculum_id'] ?>" <?= $student['curriculum_id'] == $curr['curriculum_id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($curr['curriculum_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </p>
            <button type="submit" name="update_profile">Update Profile</button>
            <a href="student.php?id=<?= generateSecureId($student['student_id']) ?>">Cancel</a>
        </form>

    <?php else: ?>
        <!-- VIEW PROFILE & GRADES -->
        
        <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 20px;">
            <div>
                <h2><?= htmlspecialchars($student['student_first_name'] . ' ' . (!empty($student['student_middle_name']) ? $student['student_middle_name'] . ' ' : '') . $student['student_last_name']) ?></h2>
                <table class="profile-table">
                    <tr><th>School ID</th><td><?= htmlspecialchars($student['student_school_id']) ?></td></tr>
                    <tr><th>Course</th><td><?= htmlspecialchars($student['student_course']) ?></td></tr>
                    <tr><th>Year Level</th><td><?= htmlspecialchars($student['student_year_level']) ?></td></tr>
                    <tr><th>Status</th><td><?= htmlspecialchars(ucfirst($student['student_status'])) ?></td></tr>
                    <tr><th>Admission</th><td><?= htmlspecialchars(ucwords($student['student_admission_status'])) ?></td></tr>
                    <tr><th>Curriculum</th><td><?= htmlspecialchars($student['curriculum_name'] ?? 'None Assigned') ?></td></tr>
                </table>
                <p>
                    <a href="student.php?action=update&id=<?= generateSecureId($student['student_id']) ?>">Edit Student Details</a>
                </p>
            </div>
        </div>

        <hr>

        <?php if ($student['curriculum_id']): ?>
            <h3>Grade Sheet (<?= htmlspecialchars($student['curriculum_name']) ?>)</h3>
            <p style="color: #666; font-size: 0.9em;">
                <em>Tip: Type a grade and use the Arrow Keys or Enter/Tab to navigate. Press <strong>Ctrl+S</strong> to save.</em>
            </p>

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
            </form>
            <button class="fab" onclick="openModal()">Save All Grades</button>
        <?php else: ?>
            <p style="color: red;">No curriculum assigned. Please edit student details to assign a curriculum before managing grades.</p>
        <?php endif; ?>
    <?php endif; ?>

    <!-- Confirmation Modal -->
    <div class="modal-overlay" id="confirmModal">
        <div class="modal-content">
            <h3>Confirm Grade Submissions</h3>
            <p>Please review the graded subjects below before saving:</p>
            
            <table class="modal-table" id="reviewTable">
                <thead>
                    <tr><th>Code</th><th>Title</th><th>Grade</th><th>Status</th></tr>
                </thead>
                <tbody></tbody>
            </table>

            <div class="modal-actions">
                <button class="btn btn-secondary" onclick="closeModal()">Cancel</button>
                <button class="btn btn-primary" onclick="submitGrades()">Confirm & Save</button>
            </div>
        </div>
    </div>

    <script>
        // --- CTRL+S SHORTCUT (OPEN MODAL) ---
        document.addEventListener('keydown', function(e) {
            if ((e.ctrlKey || e.metaKey) && e.key === 's') {
                if(document.getElementById('confirmModal')) {
                    e.preventDefault(); 
                    openModal();        
                }
            }
        });

        // --- ENTER KEY SHORTCUT (CONFIRM & SAVE IN MODAL) ---
        document.addEventListener('keydown', function(e) {
            const modal = document.getElementById('confirmModal');
            if (modal && modal.style.display === 'flex' && e.key === 'Enter') {
                if (e.target.tagName !== 'INPUT' && e.target.tagName !== 'TEXTAREA') {
                    e.preventDefault();
                    submitGrades();
                }
            }
        });

        // --- SPREADSHEET NAVIGATION LOGIC (ARROW KEYS) ---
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
            reviewTbody.innerHTML = ''; 
            const inputs = document.querySelectorAll('.grade-input');
            let hasGrades = false;

            inputs.forEach(input => {
                const val = input.value.trim();
                if (val !== '') {
                    hasGrades = true;
                    const code = input.getAttribute('data-code');
                    const title = input.getAttribute('data-title');
                    const subjectId = input.getAttribute('data-subject-id');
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

        function submitGrades() {
            // Inject a hidden input to signal the backend to process grades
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
        <script>alert(<?= json_encode($_SESSION['alert']) ?>);</script>
        <?php unset($_SESSION['alert']); ?>
    <?php endif; ?>
</body>
</html>