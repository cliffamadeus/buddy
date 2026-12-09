<?php
require '../../config/config.php';
requireRole('student');
requireCsrfToken();

$section = $_GET['section'] ?? 'dashboard';
$action  = $_GET['action'] ?? '';

//-----------------------------------------------------------
// Password Reset Request
//-----------------------------------------------------------
if ($action === 'request_reset') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $userId = $_SESSION['user_id'] ?? null;

        if ($userId) {
            $stmt = $pdo->prepare("
                SELECT reset_request_id
                FROM password_reset_requests
                WHERE user_id = ? AND reset_request_status = 'pending'
                LIMIT 1
            ");
            $stmt->execute([$userId]);

            if ($stmt->fetch()) {
                $_SESSION['alert'] = 'You already have a pending password reset request. Please wait for an administrator to handle it.';
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO password_reset_requests (user_id, reset_request_status)
                    VALUES (?, 'pending')
                ");
                $stmt->execute([$userId]);

                logActivity($pdo, $userId, $_SESSION['user_email'] ?? null, 'request-password-reset', 'success');
                $_SESSION['alert'] = 'Your password reset request has been submitted. Please wait for an administrator to reset your password.';
            }
        }
        header("Location: index.php?section=reset");
        exit;
    }
}

//-----------------------------------------------------------
// Fetch user's own reset request history
//-----------------------------------------------------------
$myResetRequests = [];
if (isset($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("
        SELECT reset_request_id, reset_request_status, reset_request_created_at, reset_request_resolved_at
        FROM password_reset_requests
        WHERE user_id = ?
        ORDER BY reset_request_id DESC
        LIMIT 10
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $myResetRequests = $stmt->fetchAll();
}

//-----------------------------------------------------------
// Fetch Linked Student Data & Grades
//-----------------------------------------------------------
$userId = $_SESSION['user_id'] ?? 0;

$stmt = $pdo->prepare("
    SELECT 
        u.user_email, 
        u.user_username, 
        u.user_created_at,
        s.student_id,
        s.student_first_name, 
        s.student_last_name, 
        s.student_course,
        s.student_year_level,
        s.curriculum_id,
        c.curriculum_name
    FROM users u
    LEFT JOIN students s ON u.student_id = s.student_id
    LEFT JOIN curriculums c ON s.curriculum_id = c.curriculum_id
    WHERE u.user_id = ?
");
$stmt->execute([$userId]);
$profile = $stmt->fetch();

$displayName = 'Student';
if ($profile && !empty($profile['student_first_name'])) {
    $displayName = $profile['student_first_name'] . ' ' . $profile['student_last_name'];
} elseif ($profile && !empty($profile['user_username'])) {
    $displayName = $profile['user_username'];
}

//-----------------------------------------------------------
// FETCH CURRICULUM SUBJECTS & GRADES
//-----------------------------------------------------------
$groupedGrades = [];
$grandTotalUnits = 0;
$globalTakenUnits = 0;

$nextSemesterName = '';
$nextSemesterMaxUnits = 0;
$subjectsToTake = [];
$totalUnitsToEnroll = 0;

if (($section === 'grades' || $section === 'plan') && $profile && !empty($profile['curriculum_id'])) {
    
    // 1. Fetch all curriculum subjects and student grades
    $stmt = $pdo->prepare("
        SELECT 
            cs.year_level, 
            cs.semester, 
            sub.subject_id,
            sub.subject_code, 
            sub.subject_title, 
            sub.subject_units, 
            sg.grade, 
            sg.status
        FROM curriculum_subjects cs
        JOIN subjects sub ON cs.subject_id = sub.subject_id
        LEFT JOIN student_grades sg ON sg.subject_id = sub.subject_id AND sg.student_id = ?
        WHERE cs.curriculum_id = ?
        ORDER BY cs.year_level, cs.semester, sub.subject_code
    ");
    $stmt->execute([$profile['student_id'], $profile['curriculum_id']]);
    $allCurriculumSubjects = $stmt->fetchAll();

    $semesterTotals = [];
    $subjectGradeMap = []; // Map subject_id to grade

    foreach ($allCurriculumSubjects as $sub) {
        $subjectGradeMap[$sub['subject_id']] = $sub['grade'];
        
        $groupKey = $sub['year_level'] . ' - ' . $sub['semester'];
        if (!isset($groupedGrades[$groupKey])) {
            $groupedGrades[$groupKey] = [
                'total_units' => 0,
                'subjects' => []
            ];
        }
        $groupedGrades[$groupKey]['total_units'] += (int)$sub['subject_units'];
        
        if ($sub['grade'] !== null) {
            $globalTakenUnits += (int)$sub['subject_units'];
        }
        
        $groupedGrades[$groupKey]['subjects'][] = $sub;
        $grandTotalUnits += (int)$sub['subject_units'];

        $block = $sub['year_level'] . '-' . $sub['semester'];
        if (!isset($semesterTotals[$block])) {
            $semesterTotals[$block] = 0;
        }
        $semesterTotals[$block] += (int)$sub['subject_units'];
    }

    // 2. Fetch Prerequisites Map
    $stmt = $pdo->prepare("
        SELECT sp.subject_id, sp.prerequisite_subject_id 
        FROM subject_prerequisites sp
        JOIN curriculum_subjects cs ON sp.subject_id = cs.subject_id
        WHERE cs.curriculum_id = ?
    ");
    $stmt->execute([$profile['curriculum_id']]);
    $prereqs = $stmt->fetchAll();
    
    $prereqMap = [];
    foreach ($prereqs as $p) {
        $prereqMap[$p['subject_id']][] = (int)$p['prerequisite_subject_id'];
    }

    // 3. Logic for "Next Semester" Course Plan
    if ($section === 'plan') {
        // Target the immediate 1st Semester of the student's current year
        $nextYear = $profile['student_year_level'];
        $nextSem = '1st Semester'; 
        
        if ($nextYear === '4th Year') {
            $nextSem = '1st Semester';
        }

        $nextSemesterName = $nextYear . ' - ' . $nextSem;
        $nextBlockKey = $nextYear . '-' . $nextSem;
        $nextSemesterMaxUnits = $semesterTotals[$nextBlockKey] ?? 28;

        // Gather failed subjects (retakes) first
        foreach ($allCurriculumSubjects as $sub) {
            if ($sub['grade'] !== null && (float)$sub['grade'] > 3.00) {
                $subjectsToTake[] = [
                    'code' => $sub['subject_code'],
                    'title' => $sub['subject_title'],
                    'units' => (int)$sub['subject_units'],
                    'type' => 'Retake',
                    'priority' => 'High'
                ];
                $totalUnitsToEnroll += (int)$sub['subject_units'];
            }
        }

        // Gather new subjects for the targeted semester
        foreach ($allCurriculumSubjects as $sub) {
            if ($sub['year_level'] === $nextYear && $sub['semester'] === $nextSem) {
                if ($sub['grade'] === null) {
                    
                    // Check Prerequisites
                    $prereqMet = true;
                    if (isset($prereqMap[$sub['subject_id']])) {
                        foreach ($prereqMap[$sub['subject_id']] as $reqId) {
                            $reqGrade = $subjectGradeMap[$reqId] ?? null;
                            // Prerequisite must be taken AND passed
                            if ($reqGrade === null || (float)$reqGrade > 3.00) {
                                $prereqMet = false;
                                break;
                            }
                        }
                    }

                    // Only add if prerequisites are met and units don't exceed max
                    if ($prereqMet) {
                        if (($totalUnitsToEnroll + (int)$sub['subject_units']) <= $nextSemesterMaxUnits) {
                            $subjectsToTake[] = [
                                'code' => $sub['subject_code'],
                                'title' => $sub['subject_title'],
                                'units' => (int)$sub['subject_units'],
                                'type' => 'New',
                                'priority' => 'Normal'
                            ];
                            $totalUnitsToEnroll += (int)$sub['subject_units'];
                        }
                    }
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Portal</title>
    
    <style>
        html, body { height: 100%; margin: 0; overflow: hidden; font-family: sans-serif; background-color: #f4f6f8; }
        .page-container { display: flex; flex-direction: column; height: 100vh; padding: 20px; box-sizing: border-box; max-width: 1000px; margin: 0 auto; }
        
        /* Header */
        .header-area { flex-shrink: 0; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; }
        h1 { margin: 0; font-size: 24px; color: #333; }
        
        .nav-links a { text-decoration: none; color: #007bff; margin-right: 15px; font-weight: bold; }
        .nav-links a:hover { text-decoration: underline; }
        
        .btn-signout { background: #dc3545; color: white; border: none; padding: 8px 15px; border-radius: 4px; cursor: pointer; font-weight: bold; text-decoration: none; font-size: 14px;}
        .btn-signout:hover { background-color: #c82333; }

        /* Main Content Card */
        .content-card { background: #fff; border: 1px solid #ccc; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.05); flex-grow: 1; display: flex; flex-direction: column; overflow: hidden; position: relative; }
        
        /* Scrollable inner area */
        .scroll-area { padding: 30px; overflow-y: auto; flex-grow: 1; }

        /* ID Card Style Profile */
        .profile-header { border-bottom: 2px solid #8cc63f; padding-bottom: 20px; margin-bottom: 25px; display: flex; align-items: center; gap: 20px; }
        .avatar { width: 90px; height: 90px; border-radius: 50%; background: #e9ecef; display: flex; align-items: center; justify-content: center; font-size: 50px; border: 3px solid #ddd; color: #999; }
        .profile-info h2 { margin: 0 0 5px 0; color: #1a1a1a; font-size: 24px; text-transform: uppercase; letter-spacing: 0.5px;}
        .profile-info p { margin: 0; color: #666; font-size: 14px; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; }
        
        .info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 30px; background: #f8f9fa; padding: 20px; border-radius: 8px; border: 1px solid #eee; }
        .info-group { padding: 10px; border-bottom: 1px solid #e0e0e0; }
        .info-group:nth-last-child(-n+2) { border-bottom: none; }
        .info-label { font-size: 12px; text-transform: uppercase; color: #888; font-weight: bold; margin-bottom: 4px; }
        .info-value { font-size: 16px; color: #333; font-weight: 500; }

        /* Buttons */
        .btn { padding: 10px 15px; border: none; border-radius: 4px; cursor: pointer; font-size: 14px; font-weight: bold; text-decoration: none; display: inline-block; }
        .btn-primary { background-color: #007bff; color: white; }
        .btn-primary:hover { background-color: #0056b3; }
        .btn-secondary { background-color: #6c757d; color: white; }
        .btn-secondary:hover { background-color: #5a6268; }
        
        /* Table Styling */
        .eos-table { width: 100%; border-collapse: collapse; font-size: 14px; margin-bottom: 10px; table-layout: fixed; }
        .eos-table th, .eos-table td { padding: 10px; text-align: left; border: 1px solid #eee; }
        .eos-table th { background-color: #f4f6f8; color: #333; font-weight: bold; }
        
        /* Group Headers */
        .group-header { background-color: #8cc63f; color: white; padding: 10px 15px; font-weight: bold; font-size: 15px; border-radius: 4px; margin-top: 25px; margin-bottom: 10px; display: flex; justify-content: space-between; align-items: center; }
        .group-header:first-child { margin-top: 0; }

        /* Status Colors */
        .status-passed { color: green; font-weight: bold; }
        .status-failed { color: red; font-weight: bold; }
        .status-inc { color: blue; font-weight: bold; }
        .status-ungraded { color: #666; font-style: italic; }
        
        /* Course Plan Highlight */
        .row-retake { background-color: #f8d7da; border-left: 4px solid #dc3545; }
        .row-retake td { color: #721c24; }
        
        .alert-info { padding: 15px; background-color: #e2e3e5; border: 1px solid #d6d8db; border-radius: 4px; color: #383d41; margin-bottom: 20px; }
        
        /* Minimal Footer for Password Reset */
        .footer-action { margin-top: 40px; padding-top: 20px; border-top: 1px solid #eee; text-align: center; }
        .footer-action a { color: #007bff; text-decoration: none; font-size: 14px; }
        .footer-action a:hover { text-decoration: underline; }
        
        /* Fixed Footer for Grand Total */
        .fixed-total { 
            flex-shrink: 0;
            background: #e9ecef; 
            padding: 15px 30px; 
            text-align: right; 
            font-weight: bold; 
            font-size: 16px; 
            border-top: 1px solid #ccc;
            border-bottom-left-radius: 8px;
            border-bottom-right-radius: 8px;
        }
    </style>
</head>
<body>

    <div class="page-container">
        <!-- Header -->
        <div class="header-area">
            <div>
                <h1>Student Portal</h1>
                <div class="nav-links" style="margin-top: 10px;">
                    <a href="index.php">My Account</a>
                    <a href="index.php?section=grades">My Grades</a>
                    <a href="index.php?section=plan">Course Plan</a>
                </div>
            </div>
            
            <form method="POST" action="../../auth/signout.php">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                <button type="submit" class="btn-signout">Sign Out</button>
            </form>
        </div>

        <!-- Main Content Card -->
        <div class="content-card">
            
            <!-- Scrollable Content -->
            <div class="scroll-area">
                <?php if ($section === 'reset'): ?>
                    
                    <h2>Password Reset</h2>
                    <p style="color: #666; margin-bottom: 20px;">If you've forgotten your password or would like it reset, submit a request below. An administrator will reset it for you.</p>

                    <?php
                    $hasPending = false;
                    foreach ($myResetRequests as $r) {
                        if ($r['reset_request_status'] === 'pending') {
                            $hasPending = true;
                            break;
                        }
                    }
                    ?>

                    <?php if ($hasPending): ?>
                        <div class="alert-info">
                            <strong style="color: #856404;">You already have a pending password reset request.</strong>
                        </div>
                    <?php else: ?>
                        <form method="POST" action="index.php?section=reset&action=request_reset" style="margin-bottom: 30px;">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                            <button type="submit" class="btn btn-primary">Request Password Reset</button>
                            <a href="index.php" class="btn btn-secondary" style="margin-left: 10px;">Cancel</a>
                        </form>
                    <?php endif; ?>

                    <h3>Your Recent Requests</h3>
                    <?php if (empty($myResetRequests)): ?>
                        <p style="color: #666;">No reset requests yet.</p>
                    <?php else: ?>
                        <table>
                            <thead>
                                <tr><th>ID</th><th>Status</th><th>Requested At</th><th>Resolved At</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($myResetRequests as $r): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($r['reset_request_id']) ?></td>
                                        <td><?= $r['reset_request_status'] === 'pending' ? '<strong style="color: orange;">Pending</strong>' : '<strong style="color: green;">Done</strong>' ?></td>
                                        <td><?= htmlspecialchars($r['reset_request_created_at']) ?></td>
                                        <td><?= $r['reset_request_resolved_at'] ? htmlspecialchars($r['reset_request_resolved_at']) : '—' ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>

                <?php elseif ($section === 'plan'): ?>
                    <!-- COURSE PLAN VIEW -->
                    <h2>Course Plan</h2>
                    <p style="color: #666; margin-bottom: 20px;">Based on your standing as a <strong><?= htmlspecialchars($profile['student_year_level']) ?></strong>, these are the subjects you should enroll in for <strong><?= htmlspecialchars($nextSemesterName) ?></strong>.</p>

                    <?php if (empty($profile['curriculum_id'])): ?>
                        <p style="text-align: center; color: #666;">No curriculum is assigned.</p>
                    <?php elseif (empty($subjectsToTake)): ?>
                        <p style="text-align: center; color: #666;">No subjects available for the upcoming semester based on your current standing and passed prerequisites.</p>
                    <?php else: ?>
                        
                        <div class="group-header">
                            <span>Subjects to Enroll</span>
                            <span>Total Units: <?= $totalUnitsToEnroll ?> / <?= $nextSemesterMaxUnits ?></span>
                        </div>
                        
                        <table class="eos-table">
                            <thead>
                                <tr>
                                    <th style="width: 15%;">Code</th>
                                    <th style="width: 55%;">Descriptive Title</th>
                                    <th style="width: 15%;">Units</th>
                                    <th style="width: 15%;">Type</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($subjectsToTake as $sub): 
                                    $rowClass = ($sub['type'] === 'Retake') ? 'row-retake' : '';
                                ?>
                                    <tr class="<?= $rowClass ?>">
                                        <td><strong><?= htmlspecialchars($sub['code']) ?></strong></td>
                                        <td><?= htmlspecialchars($sub['title']) ?></td>
                                        <td><?= htmlspecialchars($sub['units']) ?></td>
                                        <td><strong><?= htmlspecialchars($sub['type']) ?></strong></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        
                    <?php endif; ?>

                <?php elseif ($section === 'grades'): ?>
                    <!-- MY GRADES VIEW -->
                    <h2>Evaluation of Studies</h2>
                    <?php if (empty($profile['curriculum_id'])): ?>
                        <div class="alert-info">
                            <strong>Notice:</strong> You do not have an assigned curriculum yet. Please contact the administration.
                        </div>
                    <?php else: ?>
                        <p style="color: #666; margin-bottom: 20px;">
                            <strong>Curriculum:</strong> <?= htmlspecialchars($profile['curriculum_name']) ?>
                        </p>

                        <?php if (empty($groupedGrades)): ?>
                            <p>No subjects found in your curriculum.</p>
                        <?php else: ?>
                            
                            <?php 
                            foreach ($groupedGrades as $groupName => $groupData): 
                                $subjectsList = $groupData['subjects'];
                            ?>
                                <div class="group-header">
                                    <span><?= htmlspecialchars($groupName) ?></span>
                                </div>
                                <table class="eos-table">
                                    <thead>
                                        <tr>
                                            <th style="width: 15%;">Code</th>
                                            <th style="width: 45%;">Descriptive Title</th>
                                            <th style="width: 10%;">Units</th>
                                            <th style="width: 15%;">Grade</th>
                                            <th style="width: 15%;">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($subjectsList as $g): 
                                            $gradeDisplay = $g['grade'] ?? '';
                                            $statusDisplay = 'Ungraded'; $statusClass = 'status-ungraded';
                                            if ($gradeDisplay !== '') {
                                                if (strtoupper($gradeDisplay) === 'INC') { $statusDisplay = 'Incomplete'; $statusClass = 'status-inc'; }
                                                elseif ((float)$gradeDisplay <= 3.00) { $statusDisplay = 'Passed'; $statusClass = 'status-passed'; }
                                                else { $statusDisplay = 'Failed'; $statusClass = 'status-failed'; }
                                            }
                                        ?>
                                            <tr>
                                                <td><strong><?= htmlspecialchars($g['subject_code']) ?></strong></td>
                                                <td><?= htmlspecialchars($g['subject_title']) ?></td>
                                                <td><?= htmlspecialchars($g['subject_units']) ?></td>
                                                <td style="font-weight: bold; font-size: 15px;"><?= htmlspecialchars($gradeDisplay) ?></td>
                                                <td class="<?= $statusClass ?>"><?= $statusDisplay ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    <?php endif; ?>

                <?php else: ?>
                    <!-- ID-STYLE DASHBOARD VIEW -->
                    <div class="profile-header">
                        <div class="avatar">&#128100;</div>
                        <div class="profile-info">
                            <h2><?= htmlspecialchars($displayName) ?></h2>
                            <p>Student Account</p>
                        </div>
                    </div>

                    <div class="info-grid">
                        <div class="info-group">
                            <div class="info-label">Student ID</div>
                            <div class="info-value" style="font-size: 18px; font-weight: bold; color: #007bff;">
                                #<?= htmlspecialchars($profile['student_id'] ?? 'N/A') ?>
                            </div>
                        </div>
                        <div class="info-group">
                            <div class="info-label">Course</div>
                            <div class="info-value"><?= htmlspecialchars($profile['student_course'] ?? 'N/A') ?></div>
                        </div>
                        <div class="info-group">
                            <div class="info-label">Year Level</div>
                            <div class="info-value"><?= htmlspecialchars($profile['student_year_level'] ?? 'N/A') ?></div>
                        </div>
                        <div class="info-group">
                            <div class="info-label">Curriculum</div>
                            <div class="info-value"><?= htmlspecialchars($profile['curriculum_name'] ?? 'None Assigned') ?></div>
                        </div>
                        <div class="info-group">
                            <div class="info-label">Email Address</div>
                            <div class="info-value"><?= htmlspecialchars($profile['user_email'] ?? '') ?></div>
                        </div>
                        <div class="info-group">
                            <div class="info-label">Registered On</div>
                            <div class="info-value"><?= htmlspecialchars(date('F j, Y', strtotime($profile['user_created_at'] ?? 'now'))) ?></div>
                        </div>
                    </div>

                    <div class="footer-action">
                        <a href="index.php?section=reset">Need a new password? Request a Reset</a>
                    </div>

                <?php endif; ?>
            </div>

            <!-- Fixed Bottom Bar for Total Units -->
            <?php if ($section === 'grades' || $section === 'plan'): ?>
                <div class="fixed-total">
                    Total Units Taken: <?= $globalTakenUnits ?> / <?= $grandTotalUnits ?>
                </div>
            <?php endif; ?>

        </div>
    </div>

    <?php if (isset($_SESSION['alert'])): ?>
        <script>alert(<?= json_encode($_SESSION['alert']) ?>);</script>
        <?php unset($_SESSION['alert']); ?>
    <?php endif; ?>
</body>
</html>