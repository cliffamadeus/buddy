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
$activeTab = $_GET['tab'] ?? 'details'; 

// 2. FETCH STUDENT DATA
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

$stmt = $pdo->query("SELECT * FROM curriculums ORDER BY curriculum_name");
$allCurriculums = $stmt->fetchAll();

// 3. HANDLE UPDATE PROFILE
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
            $stmt = $pdo->prepare("UPDATE students SET student_school_id = ?, student_first_name = ?, student_middle_name = ?, student_last_name = ?, student_course = ?, student_status = ?, student_admission_status = ?, student_year_level = ?, curriculum_id = ? WHERE student_id = ?");
            $stmt->execute([$schoolId, $firstName, $middleName, $lastName, $course, $status, $admission, $yearLevel, $curriculumId, $studentId]);
            logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'update-student-ID-' . $studentId, 'success');
            $_SESSION['alert'] = 'Student profile updated successfully.';
            header("Location: student.php?id=" . generateSecureId($studentId) . "&tab=details");
            exit;
        } catch (PDOException $e) {
            $_SESSION['alert'] = 'Database Error: ' . $e->getMessage();
            header("Location: student.php?id=" . generateSecureId($studentId) . "&action=update&tab=details");
            exit;
        }
    }
}

// 4. HANDLE DELETE STUDENT
if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_student'])) {
    $password = $_POST['manager_password'] ?? '';
    $stmt = $pdo->prepare("SELECT user_password FROM users WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $manager = $stmt->fetch();

    if (!$manager || !password_verify($password, $manager['user_password'])) {
        $_SESSION['alert'] = 'Incorrect password. Deletion cancelled.';
        header("Location: student.php?id=" . generateSecureId($studentId) . "&action=delete&tab=details");
        exit;
    }

    try {
        $stmt = $pdo->prepare("DELETE FROM students WHERE student_id = ?");
        $stmt->execute([$studentId]);
        logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'delete-student-ID-' . $studentId, 'success');
        $_SESSION['alert'] = 'Student record deleted successfully.';
        header('Location: index.php');
        exit;
    } catch (PDOException $e) {
        $_SESSION['alert'] = 'Error deleting student: ' . $e->getMessage();
        header("Location: student.php?id=" . generateSecureId($studentId) . "&action=delete&tab=details");
        exit;
    }
}

// 5. HANDLE GRADE SUBMISSION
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
        
        header("Location: student.php?id=" . generateSecureId($studentId) . "&tab=grades");
        exit;

    } catch (PDOException $e) {
        $pdo->rollBack();
        $_SESSION['alert'] = 'Error updating grades: ' . $e->getMessage();
    }
}

// 6. FETCH GRADES DATA & DYNAMIC COURSE PLAN
$groupedGrades = [];
$existingGrades = [];
$subjectTypes = [];
$subjectRules = [];
$subjectPreReqs = [];
$coursePlanData = []; // Array to hold the generated plan grouped by semester

if ($student['curriculum_id']) {
    // Fetch Subjects
    $stmt = $pdo->prepare("
        SELECT cs.year_level, cs.semester, sub.subject_id, sub.subject_code, sub.subject_title, sub.subject_units, sub.subject_type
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

    $semesterTotals = [];
    $subjectGradeMap = [];
    $allMajorsPassed = true;

    foreach ($subjects as $sub) {
        $subjectGradeMap[$sub['subject_id']] = $existingGrades[$sub['subject_id']] ?? null;
        $subjectTypes[$sub['subject_id']] = $sub['subject_type'];
        
        if ($sub['subject_type'] === 'major') {
            $g = $existingGrades[$sub['subject_id']] ?? null;
            if ($g === null || (float)$g > 3.00) {
                $allMajorsPassed = false;
            }
        }

        $key = $sub['year_level'] . ' - ' . $sub['semester'];
        if (!isset($groupedGrades[$key])) {
            $groupedGrades[$key] = [];
        }
        $groupedGrades[$key][] = $sub;

        $block = $sub['year_level'] . '-' . $sub['semester'];
        if (!isset($semesterTotals[$block])) {
            $semesterTotals[$block] = 0;
        }
        $semesterTotals[$block] += (int)$sub['subject_units'];
    }

    // Fetch Prerequisites & Rules
    $stmt = $pdo->prepare("
        SELECT sp.subject_id, sp.prerequisite_subject_id, s.subject_code
        FROM subject_prerequisites sp
        JOIN curriculum_subjects cs ON sp.subject_id = cs.subject_id
        JOIN subjects s ON sp.prerequisite_subject_id = s.subject_id
        WHERE cs.curriculum_id = ?
    ");
    $stmt->execute([$student['curriculum_id']]);
    $prereqs = $stmt->fetchAll();
    
    $prereqMap = [];
    foreach ($prereqs as $p) {
        $prereqMap[$p['subject_id']][] = (int)$p['prerequisite_subject_id'];
        $subjectPreReqs[$p['subject_id']][] = $p['subject_code'];
    }

    $stmt = $pdo->prepare("SELECT subject_id, rule_type, rule_value FROM subject_rules");
    $stmt->execute();
    $rules = $stmt->fetchAll();
    
    $ruleMap = [];
    foreach ($rules as $r) {
        $ruleMap[$r['subject_id']] = ['type' => $r['rule_type'], 'value' => $r['rule_value']];
        $label = $r['rule_type'] === 'year_standing' ? ucwords($r['rule_value']) : 'All Majors Passed';
        $subjectRules[$r['subject_id']] = $label;
    }

    // --- DYNAMIC COURSE PLAN GENERATION ---
    // We will scan the whole curriculum and suggest available subjects block by block.
    $yearRank = ['1st Year' => 1, '2nd Year' => 2, '3rd Year' => 3, '4th Year' => 4];
    $currentYearRank = $yearRank[$student['student_year_level']] ?? 1;

    foreach ($subjects as $sub) {
        $grade = $existingGrades[$sub['subject_id']] ?? null;
        $subId = $sub['subject_id'];
        $isEligible = false;
        $type = 'New';

        // 1. If it's failed, it's a priority retake
        if ($grade !== null && (float)$grade > 3.00) {
            $isEligible = true;
            $type = 'Retake';
        } 
        // 2. If it's not taken yet, check rules
        elseif ($grade === null) {
            
            // Rule A: Year Level restriction (don't suggest 4th year to 1st year)
            if ($yearRank[$sub['year_level']] <= $currentYearRank) {
                $prereqMet = true;

                // Rule B: Specific Prereqs
                if (isset($prereqMap[$subId])) {
                    foreach ($prereqMap[$subId] as $reqId) {
                        $reqGrade = $subjectGradeMap[$reqId] ?? null;
                        if ($reqGrade === null || (float)$reqGrade > 3.00) {
                            $prereqMet = false;
                            break;
                        }
                    }
                }

                // Rule C: Advanced Rules
                if ($prereqMet && isset($ruleMap[$subId])) {
                    $rule = $ruleMap[$subId];
                    if ($rule['type'] === 'year_standing') {
                        if ($rule['value'] === '3rd year standing' && $currentYearRank < 3) $prereqMet = false;
                        if ($rule['value'] === '4th year standing' && $currentYearRank < 4) $prereqMet = false;
                    } elseif ($rule['type'] === 'major_requirement' && !$allMajorsPassed) {
                        $prereqMet = false;
                    }
                }

                if ($prereqMet) {
                    $isEligible = true;
                }
            }
        }

        // If eligible, add to the plan grouped by its Year/Sem
        if ($isEligible) {
            $planKey = $sub['year_level'] . ' - ' . $sub['semester'];
            if (!isset($coursePlanData[$planKey])) {
                $coursePlanData[$planKey] = [];
            }
            $coursePlanData[$planKey][] = [
                'code' => $sub['subject_code'],
                'title' => $sub['subject_title'],
                'units' => (int)$sub['subject_units'],
                'type' => $type,
                'subject_type' => $sub['subject_type']
            ];
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Student Profile & Grades</title>
    
    <style>
        html, body { height: 100%; margin: 0; overflow: hidden; font-family: sans-serif; background-color: #f4f6f8; }
        .page-container { display: flex; flex-direction: column; height: 100vh; padding: 20px; box-sizing: border-box; max-width: 1100px; margin: 0 auto; }
        
        .header-area { flex-shrink: 0; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; }
        h1 { margin: 0; font-size: 24px; color: #333; }
        .nav-links a { text-decoration: none; color: #007bff; margin-right: 15px; font-weight: bold; }
        .nav-links a:hover { text-decoration: underline; }

        .content-card { background: #fff; border: 1px solid #ccc; border-radius: 8px; padding: 30px; box-shadow: 0 2px 4px rgba(0,0,0,0.05); flex-grow: 1; overflow-y: auto; position: relative; display: flex; flex-direction: column; }
        
        .tabs { display: flex; border-bottom: 2px solid #eee; margin-bottom: 25px; }
        .tab-btn { padding: 10px 20px; background: none; border: none; font-size: 16px; font-weight: bold; color: #666; cursor: pointer; border-bottom: 2px solid transparent; margin-bottom: -2px; }
        .tab-btn:hover { color: #333; }
        .tab-btn.active { color: #8cc63f; border-bottom-color: #8cc63f; }

        .tab-content { display: none; flex-grow: 1; overflow-y: auto; }
        .tab-content.active { display: block; }

        /* Profile Header */
        .profile-header { border-bottom: 2px solid #8cc63f; padding-bottom: 20px; margin-bottom: 25px; display: flex; align-items: center; justify-content: space-between; }
        .profile-info-wrapper { display: flex; align-items: center; gap: 20px; }
        .avatar { width: 80px; height: 80px; border-radius: 50%; background: #e9ecef; display: flex; align-items: center; justify-content: center; font-size: 40px; border: 2px solid #ddd; color: #999; }
        .profile-info h2 { margin: 0 0 5px 0; color: #1a1a1a; font-size: 22px; }
        .profile-info p { margin: 0; color: #666; font-size: 14px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.5px; }
        
        .info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 30px; }
        .info-group { padding: 15px; background: #f8f9fa; border: 1px solid #eee; border-radius: 6px; }
        .info-label { font-size: 12px; text-transform: uppercase; color: #888; font-weight: bold; margin-bottom: 4px; }
        .info-value { font-size: 15px; color: #333; font-weight: 500; }

        /* Buttons */
        .btn { padding: 8px 12px; border: none; border-radius: 4px; cursor: pointer; font-size: 14px; font-weight: bold; text-decoration: none; display: inline-block; }
        .btn-primary { background-color: #007bff; color: white; }
        .btn-primary:hover { background-color: #0056b3; }
        .btn-secondary { background-color: #6c757d; color: white; }
        .btn-secondary:hover { background-color: #5a6268; }
        .btn-danger { background-color: #dc3545; color: white; }
        .btn-danger:hover { background-color: #c82333; }
        .btn-warning { background-color: #ffc107; color: #212529; }
        .btn-warning:hover { background-color: #e0a800; }
        
        /* Forms */
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; font-size: 14px; color: #555; }
        .form-control { width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box; font-size: 14px; }
        .form-row { display: flex; gap: 15px; }
        .form-row .form-group { flex: 1; }
        .action-bar { margin-top: 20px; padding-top: 20px; border-top: 1px solid #eee; display: flex; gap: 10px; }

        /* Unified Table Styling */
        .group-header { background-color: #8cc63f; color: white; padding: 10px 15px; font-weight: bold; font-size: 15px; border-radius: 4px; margin-top: 25px; margin-bottom: 10px; display: flex; justify-content: space-between; align-items: center; }
        .group-header:first-child { margin-top: 0; }
        
        .eos-table { width: 100%; border-collapse: collapse; font-size: 14px; margin-bottom: 20px; table-layout: fixed; }
        .eos-table th, .eos-table td { border: 1px solid #eee; padding: 10px; text-align: center; vertical-align: middle; }
        .eos-table th { background-color: #f4f6f8; color: #333; font-weight: bold; }
        
        .grade-input { width: 70px; padding: 6px; font-size: 15px; text-align: center; border: 2px solid #007bff; border-radius: 4px; font-weight: bold; }
        .grade-input:disabled { background-color: #f8f9fa; border-color: #ddd; color: #666; cursor: not-allowed; }
        .grade-input:focus { outline: none; border-color: #0056b3; background-color: #eef7ff; }

        .status-passed { color: green; font-weight: bold; }
        .status-failed { color: red; font-weight: bold; }
        .status-inc { color: blue; font-weight: bold; }
        .status-ungraded { color: #666; font-style: italic; }
        
        .row-retake { background-color: #f8d7da; border-left: 4px solid #dc3545; }
        .row-retake td { color: #721c24; }

        /* Badges */
        .badge { display: inline-block; padding: 3px 6px; border-radius: 4px; font-size: 11px; font-weight: bold; border: 1px solid transparent; }
        .badge-core { background: #fff3cd; color: #856404; border-color: #ffeeba; }
        .badge-major { background: #e3f2fd; color: #0056b3; border-color: #b8daff; }
        .badge-gen { background: #f0f0f0; color: #666; border-color: #ddd; }
        .badge-rule { background: #f8d7da; color: #721c24; border-color: #f5c6cb; margin-top: 4px; display: block; width: fit-content;}
        
        .prereq-text { font-size: 11px; color: #666; margin-top: 4px; line-height: 1.2; }

        /* FAB */
        .fab { position: fixed; bottom: 30px; right: 30px; background-color: #007bff; color: white; border: none; border-radius: 50px; padding: 15px 30px; font-size: 18px; font-weight: bold; cursor: pointer; box-shadow: 0 4px 10px rgba(0,0,0,0.3); z-index: 1000; }
        .fab:hover { background-color: #0056b3; }
        .fab.fab-disabled { background-color: #ccc; cursor: not-allowed; box-shadow: none; }

        /* Modal */
        .modal-overlay { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 2000; justify-content: center; align-items: center; }
        .modal-content { background: white; padding: 20px; border-radius: 8px; width: 90%; max-width: 400px; box-shadow: 0 5px 15px rgba(0,0,0,0.3); text-align: center;}
        .modal-actions { display: flex; justify-content: center; gap: 10px; margin-top: 20px;}
        .modal-actions .btn { padding: 10px 20px; }
    </style>
</head>
<body>

    <div class="page-container">
        <div class="header-area">
            <div>
                <h1>Student Profile & Grades</h1>
                <div class="nav-links" style="margin-top: 10px;">
                    <a href="index.php">&larr; Back to Students List</a>
                </div>
            </div>
        </div>

        <div class="content-card">
            
            <div class="tabs">
                <button class="tab-btn <?= ($activeTab === 'details' && $action !== 'update' && $action !== 'delete') ? 'active' : '' ?>" onclick="window.location.href='student.php?id=<?= $secureId ?>&tab=details'">Student Details</button>
                <button class="tab-btn <?= ($activeTab === 'grades') ? 'active' : '' ?>" onclick="window.location.href='student.php?id=<?= $secureId ?>&tab=grades'">Grades</button>
                <button class="tab-btn <?= ($activeTab === 'plan') ? 'active' : '' ?>" onclick="window.location.href='student.php?id=<?= $secureId ?>&tab=plan'">Course Plan</button>
            </div>

            <!-- TAB 1: DETAILS -->
            <div class="tab-content <?= ($activeTab === 'details' && $action !== 'update' && $action !== 'delete') ? 'active' : '' ?>">
                
                <div class="profile-header">
                    <div class="profile-info-wrapper">
                        <div class="avatar">&#128100;</div>
                        <div class="profile-info">
                            <h2>
                                <?= htmlspecialchars($student['student_first_name']) ?> 
                                <?= !empty($student['student_middle_name']) ? htmlspecialchars($student['student_middle_name']) . ' ' : '' ?>
                                <?= htmlspecialchars($student['student_last_name']) ?>
                            </h2>
                            <p><?= htmlspecialchars($student['student_school_id']) ?></p>
                        </div>
                    </div>
                </div>

                <div class="info-grid">
                    <div class="info-group">
                        <div class="info-label">Course</div>
                        <div class="info-value"><?= htmlspecialchars($student['student_course']) ?></div>
                    </div>
                    <div class="info-group">
                        <div class="info-label">Year Level</div>
                        <div class="info-value"><?= htmlspecialchars($student['student_year_level']) ?></div>
                    </div>
                    <div class="info-group">
                        <div class="info-label">Curriculum</div>
                        <div class="info-value"><?= htmlspecialchars($student['curriculum_name'] ?? 'None Assigned') ?></div>
                    </div>
                    <div class="info-group">
                        <div class="info-label">Status</div>
                        <div class="info-value"><?= htmlspecialchars(ucfirst($student['student_status'])) ?> / <?= htmlspecialchars(ucwords($student['student_admission_status'])) ?></div>
                    </div>
                    <div class="info-group">
                        <div class="info-label">Registered On</div>
                        <div class="info-value"><?= htmlspecialchars(date('F j, Y', strtotime($student['student_created_at']))) ?></div>
                    </div>
                </div>

                <div class="action-bar">
                    <a href="student.php?id=<?= $secureId ?>&action=update&tab=details" class="btn btn-primary">Edit Student Details</a>
                    <a href="student.php?id=<?= $secureId ?>&action=delete&tab=details" class="btn btn-danger">Delete Student</a>
                </div>
            </div>

            <!-- TAB 1.5: UPDATE FORM -->
            <?php if ($action === 'update'): ?>
            <div class="tab-content active">
                <div class="profile-header">
                    <div class="profile-info-wrapper">
                        <div class="avatar">&#128100;</div>
                        <div class="profile-info">
                            <h2>Edit Student Details</h2>
                            <p>Update Information</p>
                        </div>
                    </div>
                </div>
                
                <form method="POST" action="student.php?id=<?= $secureId ?>&action=update&tab=details">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>School ID</label>
                            <input type="text" class="form-control" name="student_school_id" value="<?= htmlspecialchars($student['student_school_id']) ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Course</label>
                            <select name="student_course" class="form-control" required>
                                <option value="BSIT" <?= $student['student_course'] === 'BSIT' ? 'selected' : '' ?>>BSIT</option>
                                <option value="BSA-AGRONOMY" <?= $student['student_course'] === 'BSA-AGRONOMY' ? 'selected' : '' ?>>BSA-AGRONOMY</option>
                                <option value="BSEE" <?= $student['student_course'] === 'BSEE' ? 'selected' : '' ?>>BSEE</option>
                                <option value="BSCE" <?= $student['student_course'] === 'BSCE' ? 'selected' : '' ?>>BSCE</option>
                                <option value="BSME" <?= $student['student_course'] === 'BSME' ? 'selected' : '' ?>>BSME</option>
                                <option value="BSED" <?= $student['student_course'] === 'BSED' ? 'selected' : '' ?>>BSED</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>First Name</label>
                            <input type="text" class="form-control" name="student_first_name" value="<?= htmlspecialchars($student['student_first_name']) ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Middle Name (Optional)</label>
                            <input type="text" class="form-control" name="student_middle_name" value="<?= htmlspecialchars($student['student_middle_name'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label>Last Name</label>
                            <input type="text" class="form-control" name="student_last_name" value="<?= htmlspecialchars($student['student_last_name']) ?>" required>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Year Level</label>
                            <select name="student_year_level" class="form-control" required>
                                <option value="1st Year" <?= $student['student_year_level'] === '1st Year' ? 'selected' : '' ?>>1st Year</option>
                                <option value="2nd Year" <?= $student['student_year_level'] === '2nd Year' ? 'selected' : '' ?>>2nd Year</option>
                                <option value="3rd Year" <?= $student['student_year_level'] === '3rd Year' ? 'selected' : '' ?>>3rd Year</option>
                                <option value="4th Year" <?= $student['student_year_level'] === '4th Year' ? 'selected' : '' ?>>4th Year</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Status</label>
                            <select name="student_status" class="form-control" required>
                                <option value="regular" <?= $student['student_status'] === 'regular' ? 'selected' : '' ?>>Regular</option>
                                <option value="irregular" <?= $student['student_status'] === 'irregular' ? 'selected' : '' ?>>Irregular</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Admission Status</label>
                            <select name="student_admission_status" class="form-control" required>
                                <option value="enrolled" <?= $student['student_admission_status'] === 'enrolled' ? 'selected' : '' ?>>Enrolled</option>
                                <option value="not enrolled" <?= $student['student_admission_status'] === 'not enrolled' ? 'selected' : '' ?>>Not Enrolled</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Assigned Curriculum</label>
                        <select name="curriculum_id" class="form-control">
                            <option value="">-- No Curriculum Assigned --</option>
                            <?php foreach ($allCurriculums as $curr): ?>
                                <option value="<?= $curr['curriculum_id'] ?>" <?= $student['curriculum_id'] == $curr['curriculum_id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($curr['curriculum_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="action-bar">
                        <button type="submit" name="update_profile" class="btn btn-primary">Save Changes</button>
                        <a href="student.php?id=<?= $secureId ?>&tab=details" class="btn btn-secondary">Cancel</a>
                    </div>
                </form>
            </div>
            <?php endif; ?>

            <!-- TAB 1.6: DELETE FORM -->
            <?php if ($action === 'delete'): ?>
            <div class="tab-content active">
                <div class="profile-header">
                    <div class="profile-info-wrapper">
                        <div class="avatar" style="background:#f8d7da; color:#721c24;">&#9888;</div>
                        <div class="profile-info">
                            <h2 style="color:#721c24;">Delete Student</h2>
                            <p>Confirmation Required</p>
                        </div>
                    </div>
                </div>
                
                <div class="alert-info" style="background-color: #f8d7da; border-color: #f5c6cb; color: #721c24; padding: 15px; border-radius: 4px; margin-bottom: 20px;">
                    Warning: This will permanently delete the student (<strong><?= htmlspecialchars($student['student_first_name'] . ' ' . $student['student_last_name']) ?></strong>) and their linked user account.
                </div>

                <form method="POST" action="student.php?id=<?= $secureId ?>&action=delete&tab=details">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                    <div class="form-group">
                        <label>Enter Manager Password to Confirm:</label>
                        <input type="password" class="form-control" name="manager_password" required>
                    </div>
                    <div class="action-bar">
                        <button type="submit" name="delete_student" class="btn btn-danger" onclick="return confirm('Are you absolutely sure you want to delete this student?');">Confirm Delete</button>
                        <a href="student.php?id=<?= $secureId ?>&tab=details" class="btn btn-secondary">Cancel</a>
                    </div>
                </form>
            </div>
            <?php endif; ?>

            <!-- TAB 2: GRADES -->
            <div class="tab-content <?= ($activeTab === 'grades') ? 'active' : '' ?>">
                
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                    <h3 style="margin: 0; font-size: 18px; color: #333;">Evaluation of Studies</h3>
                    <div style="display: flex; gap: 10px;">
                        <button type="button" id="clearBtn" class="btn btn-warning" style="display: none;" onclick="clearGrades()">Clear All</button>
                        <button type="button" id="editBtn" class="btn btn-primary" onclick="toggleEditMode()">Edit Grades</button>
                    </div>
                </div>

                <?php if (!$student['curriculum_id']): ?>
                    <p style="color: red; text-align: center; padding: 20px;">No curriculum assigned. Please edit student details to assign a curriculum before managing grades.</p>
                <?php else: ?>
                    
                    <form method="POST" id="gradeForm" action="student.php?id=<?= $secureId ?>&tab=grades" autocomplete="off">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                        
                        <?php if (empty($groupedGrades)): ?>
                            <p>No subjects found in this curriculum.</p>
                        <?php else: ?>
                            <?php foreach ($groupedGrades as $groupName => $subjectsList): ?>
                                <div class="group-header"><?= htmlspecialchars($groupName) ?></div>
                                <table class="eos-table">
                                    <thead>
                                        <tr>
                                            <th style="width: 12%;">Code</th>
                                            <th style="width: 28%;">Title</th>
                                            <th style="width: 8%;">Units</th>
                                            <th style="width: 10%;">Type</th>
                                            <th style="width: 22%;">Prerequisites & Rules</th>
                                            <th style="width: 10%;">Grade</th>
                                            <th style="width: 10%;">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($subjectsList as $sub): 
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

                                            $typeLabel = 'GEN';
                                            $typeClass = 'badge-gen';
                                            if ($sub['subject_type'] === 'core') { $typeLabel = 'CORE'; $typeClass = 'badge-core'; }
                                            if ($sub['subject_type'] === 'major') { $typeLabel = 'MAJOR'; $typeClass = 'badge-major'; }
                                        ?>
                                            <tr>
                                                <td><strong><?= htmlspecialchars($sub['subject_code']) ?></strong></td>
                                                <td style="text-align: left;"><?= htmlspecialchars($sub['subject_title']) ?></td>
                                                <td><?= htmlspecialchars($sub['subject_units']) ?></td>
                                                <td><span class="badge <?= $typeClass ?>"><?= $typeLabel ?></span></td>
                                                <td style="text-align: left;">
                                                    <?php if (isset($subjectPreReqs[$sub['subject_id']])): ?>
                                                        <div class="prereq-text">
                                                            <strong>Req:</strong> <?= implode(', ', $subjectPreReqs[$sub['subject_id']]) ?>
                                                        </div>
                                                    <?php endif; ?>
                                                    <?php if (isset($subjectRules[$sub['subject_id']])): ?>
                                                        <span class="badge badge-rule">
                                                            <?= htmlspecialchars($subjectRules[$sub['subject_id']]) ?>
                                                        </span>
                                                    <?php endif; ?>
                                                    <?php if (!isset($subjectPreReqs[$sub['subject_id']]) && !isset($subjectRules[$sub['subject_id']])): ?>
                                                        <span style="color: #999; font-style: italic; font-size: 12px;">None</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <input type="text" 
                                                           class="grade-input" 
                                                           name="grades[<?= $sub['subject_id'] ?>]" 
                                                           value="<?= htmlspecialchars($currentGrade) ?>" 
                                                           placeholder="1.0 - 5.0"
                                                           autocomplete="off"
                                                           autocorrect="off"
                                                           autocapitalize="characters"
                                                           spellcheck="false"
                                                           maxlength="4"
                                                           data-subject-id="<?= $sub['subject_id'] ?>"
                                                           data-original-value="<?= htmlspecialchars($currentGrade) ?>"
                                                           disabled>
                                                </td>
                                                <td class="status-cell <?= $statusClass ?>" id="status-<?= $sub['subject_id'] ?>">
                                                    <?= $statusDisplay ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </form>
                    
                    <button class="fab fab-disabled" id="saveFab" onclick="openModal()" disabled>Save Grades</button>
                <?php endif; ?>
            </div>

            <!-- TAB 3: COURSE PLAN -->
            <div class="tab-content <?= ($activeTab === 'plan') ? 'active' : '' ?>">
                <h3 style="margin: 0 0 10px 0; font-size: 18px; color: #333;">Course Plan</h3>
                <p style="color: #666; margin-bottom: 20px;">Based on the current grades, here is the suggested sequence of subjects for the student.</p>

                <?php if (!$student['curriculum_id']): ?>
                    <p style="text-align: center; color: #666;">No curriculum assigned.</p>
                <?php elseif (empty($coursePlanData)): ?>
                    <p style="text-align: center; color: #666;">No subjects available for enrollment based on current prerequisites and standing.</p>
                <?php else: ?>
                    
                    <?php foreach ($coursePlanData as $semesterName => $planSubjects): 
                        $totalUnits = 0;
                        foreach ($planSubjects as $p) { $totalUnits += $p['units']; }
                    ?>
                        <div class="group-header">
                            <span><?= htmlspecialchars($semesterName) ?></span>
                            <span>Total Units: <?= $totalUnits ?></span>
                        </div>
                        
                        <table class="eos-table">
                            <thead>
                                <tr>
                                    <th style="width: 15%;">Code</th>
                                    <th style="width: 50%;">Descriptive Title</th>
                                    <th style="width: 15%;">Units</th>
                                    <th style="width: 20%;">Type</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($planSubjects as $sub): 
                                    $rowClass = ($sub['type'] === 'Retake') ? 'row-retake' : '';
                                    $typeLabel = ucfirst($sub['subject_type']);
                                    $typeClass = 'badge-' . $sub['subject_type'];
                                ?>
                                    <tr class="<?= $rowClass ?>">
                                        <td><strong><?= htmlspecialchars($sub['code']) ?></strong></td>
                                        <td style="text-align: left;"><?= htmlspecialchars($sub['title']) ?></td>
                                        <td><?= htmlspecialchars($sub['units']) ?></td>
                                        <td>
                                            <?php if ($sub['type'] === 'Retake'): ?>
                                                <span style="color: #721c24; font-weight: bold;">Retake</span>
                                            <?php else: ?>
                                                <span class="badge <?= $typeClass ?>"><?= $typeLabel ?></span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endforeach; ?>
                    
                <?php endif; ?>
            </div>

        </div>
    </div>

    <!-- Confirmation Modal -->
    <div class="modal-overlay" id="confirmModal">
        <div class="modal-content">
            <h3>Confirm Grade Submissions</h3>
            <p id="modalMessage" style="font-size: 16px; margin: 20px 0;">You have modified 0 grades. Proceed to save?</p>
            
            <div class="modal-actions">
                <button class="btn btn-secondary" onclick="closeModal()">Cancel</button>
                <button class="btn btn-primary" onclick="submitGrades()">Confirm & Save</button>
            </div>
        </div>
    </div>

    <script>
        let isEditMode = false;

        // Grade input filter: only 1-5 as the first digit, a single ".", up to 2 decimals,
        // or the letters of "INC" (Incomplete). Everything else is dropped as the user types.
        function sanitizeGrade(raw) {
            let v = raw.toUpperCase().replace(/\s/g, '');

            // Partial or full "INC"
            if (v !== '' && /^[INC]+$/.test(v) && 'INC'.startsWith(v)) {
                return v;
            }

            // Numeric: keep digits and dots only
            v = v.replace(/[^0-9.]/g, '');

            // First character must be 1-5
            if (v !== '' && !/^[1-5]/.test(v)) {
                v = v.replace(/^[^1-5]+/, '');
            }

            // Only one decimal point
            const firstDot = v.indexOf('.');
            if (firstDot !== -1) {
                v = v.slice(0, firstDot + 1) + v.slice(firstDot + 1).replace(/\./g, '');
                // Max 2 decimal places
                v = v.slice(0, firstDot + 3);
            }

            return v;
        }

        function toggleEditMode() {
            isEditMode = !isEditMode;
            const inputs = document.querySelectorAll('.grade-input');
            const editBtn = document.getElementById('editBtn');
            const clearBtn = document.getElementById('clearBtn');
            const saveFab = document.getElementById('saveFab');

            inputs.forEach(input => {
                input.disabled = !isEditMode;
            });

            if (isEditMode) {
                editBtn.textContent = 'Cancel Edit';
                editBtn.className = 'btn btn-secondary';
                clearBtn.style.display = 'inline-block';
                saveFab.classList.remove('fab-disabled');
                saveFab.disabled = false;
            } else {
                editBtn.textContent = 'Edit Grades';
                editBtn.className = 'btn btn-primary';
                clearBtn.style.display = 'none';
                saveFab.classList.add('fab-disabled');
                saveFab.disabled = true;
                
                inputs.forEach(input => {
                    input.value = input.getAttribute('data-original-value') || '';
                    input.dispatchEvent(new Event('input')); 
                });
            }
        }

        function clearGrades() {
            if (confirm("Are you sure you want to clear all grade inputs? This will not save until you click 'Save Grades'.")) {
                const inputs = document.querySelectorAll('.grade-input');
                inputs.forEach(input => {
                    input.value = '';
                    input.dispatchEvent(new Event('input')); 
                });
            }
        }

        document.addEventListener('keydown', function(e) {
            if (isEditMode && (e.ctrlKey || e.metaKey) && e.key === 's') {
                if (document.getElementById('confirmModal')) {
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
                    submitGrades();
                }
            }
        });

        document.addEventListener('keydown', function(e) {
            if (isEditMode && e.target.classList.contains('grade-input')) {
                let currentInput = e.target;
                let allInputs = Array.from(document.querySelectorAll('.grade-input')).filter(inp => !inp.disabled);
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
            input.addEventListener('input', function(e) {
                // Filter what the user types or pastes (programmatic resets are left untouched)
                if (e.isTrusted) {
                    const clean = sanitizeGrade(this.value);
                    if (clean !== this.value) {
                        this.value = clean;
                    }
                }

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
            if (!isEditMode) return;

            const inputs = document.querySelectorAll('.grade-input');
            let modifiedCount = 0;

            inputs.forEach(input => {
                const currentVal = input.value.trim();
                const originalVal = (input.getAttribute('data-original-value') || '').trim();
                
                if (currentVal !== originalVal) {
                    modifiedCount++;
                }
            });

            const messageElement = document.getElementById('modalMessage');
            if (modifiedCount === 0) {
                messageElement.textContent = "You have not made any changes to the grades. Proceed anyway?";
            } else {
                messageElement.textContent = `You have modified ${modifiedCount} subject grade(s). Proceed to save?`;
            }

            document.getElementById('confirmModal').style.display = 'flex';
        }

        function closeModal() {
            document.getElementById('confirmModal').style.display = 'none';
        }

        function submitGrades() {
            alert("Processing and saving grades... Please wait.");
            
            document.querySelectorAll('.grade-input').forEach(input => {
                input.disabled = false;
            });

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