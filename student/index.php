<?php
require '../config/config.php';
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
        s.student_school_id,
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

$coursePlanData = []; // Generated plan, grouped by "Year Level - Semester"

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
            sub.subject_type,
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

    $subjectGradeMap = []; 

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
    }

    // 2. DYNAMIC COURSE PLAN ENGINE
    // Scans the whole curriculum and suggests every subject the student is currently eligible for.
    if ($section === 'plan') {

        // 2a. Prerequisites map: subject_id => [prerequisite_subject_id, ...]
        $stmt = $pdo->prepare("
            SELECT sp.subject_id, sp.prerequisite_subject_id, s.subject_code
            FROM subject_prerequisites sp
            JOIN curriculum_subjects cs ON sp.subject_id = cs.subject_id
            JOIN subjects s ON sp.prerequisite_subject_id = s.subject_id
            WHERE cs.curriculum_id = ?
        ");
        $stmt->execute([$profile['curriculum_id']]);
        $prereqs = $stmt->fetchAll();

        $prereqMap = [];
        foreach ($prereqs as $p) {
            $prereqMap[$p['subject_id']][] = (int)$p['prerequisite_subject_id'];
        }

        // 2b. Advanced rules map: subject_id => ['type' => ..., 'value' => ...]
        $stmt = $pdo->prepare("SELECT subject_id, rule_type, rule_value FROM subject_rules");
        $stmt->execute();
        $rules = $stmt->fetchAll();

        $ruleMap = [];
        foreach ($rules as $r) {
            $ruleMap[$r['subject_id']] = ['type' => $r['rule_type'], 'value' => $r['rule_value']];
        }

        // 2c. Have all major subjects been passed?
        $allMajorsPassed = true;
        foreach ($allCurriculumSubjects as $sub) {
            if ($sub['subject_type'] === 'major') {
                $g = $sub['grade'];
                if ($g === null || (float)$g > 3.00) {
                    $allMajorsPassed = false;
                }
            }
        }

        // 2d. Build the plan
        $yearRank = ['1st Year' => 1, '2nd Year' => 2, '3rd Year' => 3, '4th Year' => 4];
        $currentYearRank = $yearRank[$profile['student_year_level']] ?? 1;

        foreach ($allCurriculumSubjects as $sub) {
            $grade = $sub['grade'];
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
                if (($yearRank[$sub['year_level']] ?? 0) <= $currentYearRank) {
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
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Student Portal</title>
    
    <link href="https://fonts.googleapis.com/css?family=Roboto:300,400,500,700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">
    
    <style>
        :root {
            --bg-color: #f5f7fa;
            --surface-color: #ffffff;
            --primary-color: #2196F3;
            --primary-dark: #1976D2;
            --primary-light: #e3f2fd;
            --text-main: #212121;
            --text-muted: #757575;
            --divider: #e0e0e0;
            --shadow-1: 0 1px 3px rgba(0,0,0,0.12), 0 1px 2px rgba(0,0,0,0.24);
            --shadow-2: 0 3px 6px rgba(0,0,0,0.16), 0 3px 6px rgba(0,0,0,0.23);
            --radius: 4px;
        }

        * { box-sizing: border-box; -webkit-tap-highlight-color: transparent; }
        html, body { height: 100%; margin: 0; padding: 0; font-family: 'Roboto', sans-serif; background-color: var(--bg-color); color: var(--text-main); }
        
        .page-container { display: flex; flex-direction: column; height: 100vh; width: 100%; max-width: 600px; margin: 0 auto; position: relative; }

        /* App Bar */
        .app-bar {
            background-color: var(--primary-color);
            color: white;
            height: 56px;
            padding: 0 16px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: var(--shadow-2);
            z-index: 100;
            position: fixed;
            top: 0;
            width: 100%;
            max-width: 600px;
        }
        .app-bar h1 { margin: 0; font-size: 20px; font-weight: 500; letter-spacing: 0.5px; }
        .btn-signout { 
            background: transparent; 
            color: white; 
            border: 1px solid rgba(255,255,255,0.5); 
            padding: 6px 12px; 
            border-radius: var(--radius); 
            cursor: pointer; 
            font-weight: 500; 
            font-size: 13px; 
            text-transform: uppercase;
        }

        /* Main Content Area */
        .main-content { 
            flex-grow: 1; 
            overflow-y: auto; 
            padding: 76px 16px 140px 16px;
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        /* Unified ID Card */
        .id-card {
            --id-header-height: 80px;
            --id-avatar-size: 90px;
            --id-avatar-border: 4px;

            background: var(--surface-color);
            border-radius: 12px;
            box-shadow: var(--shadow-1);
            overflow: hidden;
            position: relative;
        }

        .id-card-header {
            background-color: var(--primary-color);
            height: var(--id-header-height);
        }

        /* Avatar overlaps the header and body by half its height */
        .id-card-avatar {
            position: absolute;
            top: calc(var(--id-header-height) - (var(--id-avatar-size) / 2));
            left: 50%;
            transform: translateX(-50%);
            width: var(--id-avatar-size);
            height: var(--id-avatar-size);
            border: var(--id-avatar-border) solid var(--surface-color);
            border-radius: 50%;
            background: var(--bg-color);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
            overflow: hidden;
        }

        .id-card-avatar img {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .id-card-body {
            padding: calc(var(--id-avatar-size) / 2 + 10px) 20px 24px;
            text-align: center;
        }

        .id-name {
            margin: 0 0 4px;
            font-size: 22px;
            font-weight: 700;
            text-transform: uppercase;
            overflow-wrap: anywhere;
        }

        .id-number {
            margin: 0 0 20px;
            font-size: 16px;
            font-weight: 500;
            color: var(--primary-color);
            letter-spacing: 1px;
        }

        .id-details {
            display: flex;
            border-top: 1px solid var(--divider);
            padding-top: 20px;
            text-align: left;
        }

        .id-detail-item {
            flex: 1;
            min-width: 0;               /* lets long values wrap instead of overflowing */
            padding: 0 10px;
        }
        .id-detail-item + .id-detail-item {
            border-left: 1px solid var(--divider);
        }

        .id-detail-label {
            margin-bottom: 4px;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--text-muted);
        }

        .id-detail-value {
            font-size: 14px;
            font-weight: 500;
            line-height: 1.2;
            color: var(--text-main);
            overflow-wrap: anywhere;
        }

        /* Action Card */
        .action-card {
            background: var(--surface-color);
            border-radius: var(--radius);
            box-shadow: var(--shadow-1);
            display: flex;
            align-items: center;
            padding: 16px;
            text-decoration: none;
            color: var(--text-main);
        }
        .action-icon {
            width: 40px;
            height: 40px;
            background: var(--primary-light);
            color: var(--primary-color);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 16px;
        }
        .action-text { flex: 1; }
        .action-title { font-size: 15px; font-weight: 500; margin-bottom: 2px; }
        .action-subtitle { font-size: 13px; color: var(--text-muted); }

        /* Grades - Stacked Cards */
        .semester-block { margin-bottom: 16px; }
        .semester-header { 
            background-color: var(--primary-color); 
            color: white; 
            padding: 12px 16px; 
            font-weight: 500; 
            font-size: 15px; 
            border-radius: var(--radius) var(--radius) 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .semester-body { 
            background: var(--surface-color); 
            border-radius: 0 0 var(--radius) var(--radius); 
            box-shadow: var(--shadow-1); 
        }
        
        .grade-row {
            padding: 12px 16px;
            border-bottom: 1px solid var(--divider);
            display: flex;
            flex-direction: column;
            gap: 4px;
        }
        .grade-row:last-child { border-bottom: none; }
        
        .grade-row-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
        }
        .subject-code { font-weight: 500; font-size: 14px; color: var(--primary-dark); }
        .subject-units { font-size: 12px; color: var(--text-muted); }
        
        .grade-row-bottom {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
        }
        .subject-title { font-size: 13px; color: var(--text-main); flex: 1; padding-right: 10px; }
        .grade-badge { 
            padding: 4px 8px; 
            border-radius: var(--radius); 
            font-size: 12px; 
            font-weight: 500; 
            white-space: nowrap;
        }

        .status-passed { background: #C8E6C9; color: #2E7D32; }
        .status-failed { background: #FFCDD2; color: #C62828; }
        .status-inc { background: #B3E5FC; color: #0277BD; }
        .status-ungraded { background: #E0E0E0; color: #424242; }
        
        .row-retake { border-left: 3px solid #C62828; }

        /* Bottom Bar for Total Units */
        .fixed-total { 
            position: fixed;
            bottom: 56px; 
            left: 50%;
            transform: translateX(-50%);
            width: 100%;
            max-width: 600px;
            background: #455A64; 
            color: #fff;
            padding: 10px 16px; 
            text-align: center; 
            font-weight: 500; 
            font-size: 14px; 
            z-index: 99;
            box-shadow: var(--shadow-1);
            letter-spacing: 0.5px;
        }

        /* Bottom Navigation */
        .bottom-nav {
            position: fixed;
            bottom: 0;
            width: 100%;
            max-width: 600px;
            left: 50%;
            transform: translateX(-50%);
            background: var(--surface-color);
            display: flex;
            justify-content: space-around;
            box-shadow: var(--shadow-2);
            z-index: 100;
            height: 56px;
        }
        .nav-item {
            flex: 1;
            text-align: center;
            padding: 8px 0;
            text-decoration: none;
            color: var(--text-muted);
            font-size: 12px;
            font-weight: 500;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 4px;
        }
        .nav-item.active { color: var(--primary-color); }
        .nav-item .material-icons { font-size: 24px; }

        /* Alerts */
        .alert-info { padding: 16px; background-color: #E3F2FD; border-radius: var(--radius); color: #0D47A1; font-size: 14px; box-shadow: var(--shadow-1); margin-bottom: 16px; }
        
        .btn { padding: 12px 16px; border: none; border-radius: var(--radius); cursor: pointer; font-size: 14px; font-weight: 500; text-decoration: none; display: inline-block; text-align: center; width: 100%; text-transform: uppercase; letter-spacing: 0.5px; box-shadow: var(--shadow-1); }
        .btn-primary { background-color: var(--primary-color); color: white; }
    </style>
</head>
<body>

    <div class="page-container">
        
        <header class="app-bar">
            <h1>Student Portal</h1>
            <form method="POST" action="../auth/signout.php" style="margin:0;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                <button type="submit" class="btn-signout">Sign Out</button>
            </form>
        </header>

        <main class="main-content">
            <?php if ($section === 'reset'): ?>
                
                <div class="action-card" style="flex-direction: column; align-items: flex-start; padding: 24px;">
                    <h2 style="margin-top: 0; font-weight: 500; font-size: 20px;">Password Reset</h2>
                    <p style="color: var(--text-muted); font-size: 14px; line-height: 1.5; margin-bottom: 20px;">If you've forgotten your password or would like it reset, submit a request below. An administrator will reset it for you.</p>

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
                        <div class="alert-info" style="width: 100%;">
                            <strong>Notice:</strong> You already have a pending password reset request.
                        </div>
                    <?php else: ?>
                        <form method="POST" action="index.php?section=reset&action=request_reset" style="width: 100%;">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                            <button type="submit" class="btn btn-primary">Request Reset</button>
                        </form>
                    <?php endif; ?>
                </div>

            <?php elseif ($section === 'plan'): ?>
                
                <h2 style="margin: 0; font-size: 20px; font-weight: 500;">Course Plan</h2>
                <p style="color: var(--text-muted); font-size: 14px; margin-top: 4px; margin-bottom: 16px;">Based on your current grades and your standing as a <strong><?= htmlspecialchars($profile['student_year_level'] ?? '') ?></strong>, here is the suggested sequence of subjects for you.</p>

                <?php if (empty($profile['curriculum_id'])): ?>
                    <div class="action-card" style="justify-content: center;">No curriculum assigned.</div>
                <?php elseif (empty($coursePlanData)): ?>
                    <div class="action-card" style="justify-content: center;">No subjects available for enrollment based on current prerequisites and standing.</div>
                <?php else: ?>
                    
                    <?php foreach ($coursePlanData as $semesterName => $planSubjects):
                        $semesterUnits = 0;
                        foreach ($planSubjects as $p) { $semesterUnits += $p['units']; }
                    ?>
                        <div class="semester-block">
                            <div class="semester-header">
                                <span><?= htmlspecialchars($semesterName) ?></span>
                                <span>Units: <?= $semesterUnits ?></span>
                            </div>
                            <div class="semester-body">
                                <?php foreach ($planSubjects as $planSub):
                                    $isRetake = ($planSub['type'] === 'Retake');
                                    $rowClass = $isRetake ? 'row-retake' : '';
                                    $badgeLabel = $isRetake ? 'Retake' : (ucfirst((string)$planSub['subject_type']) ?: 'New');
                                ?>
                                    <div class="grade-row <?= $rowClass ?>">
                                        <div class="grade-row-top">
                                            <span class="subject-code"><?= htmlspecialchars($planSub['code']) ?></span>
                                            <span class="subject-units"><?= (int)$planSub['units'] ?> Units</span>
                                        </div>
                                        <div class="grade-row-bottom">
                                            <span class="subject-title"><?= htmlspecialchars($planSub['title']) ?></span>
                                            <span class="grade-badge <?= $isRetake ? 'status-failed' : 'status-ungraded' ?>">
                                                <?= htmlspecialchars($badgeLabel) ?>
                                            </span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    
                <?php endif; ?>

            <?php elseif ($section === 'grades'): ?>
                
                <h2 style="margin: 0; font-size: 20px; font-weight: 500;">Evaluation of Studies</h2>
                <?php if (empty($profile['curriculum_id'])): ?>
                    <div class="alert-info" style="margin-top: 16px;">
                        <strong>Notice:</strong> You do not have an assigned curriculum yet. Please contact the administration.
                    </div>
                <?php else: ?>
                    <p style="color: var(--text-muted); font-size: 14px; margin-top: 4px; margin-bottom: 16px;">
                        <strong>Curriculum:</strong> <?= htmlspecialchars($profile['curriculum_name']) ?>
                    </p>

                    <?php if (empty($groupedGrades)): ?>
                        <div class="action-card" style="justify-content: center;">No subjects found in your curriculum.</div>
                    <?php else: ?>
                        
                        <?php 
                        foreach ($groupedGrades as $groupName => $groupData): 
                            $subjectsList = $groupData['subjects'];
                        ?>
                            <div class="semester-block">
                                <div class="semester-header">
                                    <span><?= htmlspecialchars($groupName) ?></span>
                                </div>
                                <div class="semester-body">
                                    <?php foreach ($subjectsList as $g): 
                                        $gradeDisplay = $g['grade'] ?? '';
                                        $statusDisplay = 'Ungraded'; $statusClass = 'status-ungraded';
                                        
                                        if ($gradeDisplay !== '') {
                                            if (strtoupper($gradeDisplay) === 'INC') { 
                                                $statusDisplay = 'Incomplete'; $statusClass = 'status-inc'; 
                                            } elseif ((float)$gradeDisplay <= 3.00) { 
                                                $statusDisplay = 'Passed'; $statusClass = 'status-passed'; 
                                            } else { 
                                                $statusDisplay = 'Failed'; $statusClass = 'status-failed'; 
                                            }
                                        }
                                    ?>
                                        <div class="grade-row">
                                            <div class="grade-row-top">
                                                <span class="subject-code"><?= htmlspecialchars($g['subject_code']) ?></span>
                                                <span class="subject-units"><?= htmlspecialchars($g['subject_units']) ?> Units</span>
                                            </div>
                                            <div class="grade-row-bottom">
                                                <span class="subject-title"><?= htmlspecialchars($g['subject_title']) ?></span>
                                                <span class="grade-badge <?= $statusClass ?>">
                                                    <?= $gradeDisplay !== '' ? htmlspecialchars($gradeDisplay) . ' - ' : '' ?><?= $statusDisplay ?>
                                                </span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                <?php endif; ?>

            <?php else: ?>
                <!-- ID CARD DASHBOARD VIEW -->

                <?php
                    // ID card view data
                    $avatarUrl = !empty($profile['student_image'])
                        ? $profile['student_image']
                        : 'https://ui-avatars.com/api/?name=' . urlencode($displayName) . '&background=random&color=fff&size=128';

                    $idDetails = [
                        'Course'     => $profile['student_course']      ?? 'N/A',
                        'Year Level' => $profile['student_year_level']  ?? 'N/A',
                        'Curriculum' => $profile['curriculum_name']     ?? 'None',
                    ];
                ?>
                <div class="id-card">
                    <div class="id-card-header"></div>

                    <div class="id-card-avatar">
                        <img src="<?= htmlspecialchars($avatarUrl) ?>" alt="<?= htmlspecialchars($displayName) ?>" width="128" height="128">
                    </div>

                    <div class="id-card-body">
                        <h2 class="id-name"><?= htmlspecialchars($displayName) ?></h2>
                        <p class="id-number"><?= htmlspecialchars($profile['student_school_id'] ?? 'N/A') ?></p>

                        <div class="id-details">
                            <?php foreach ($idDetails as $label => $value): ?>
                                <div class="id-detail-item">
                                    <div class="id-detail-label"><?= htmlspecialchars($label) ?></div>
                                    <div class="id-detail-value"><?= htmlspecialchars($value) ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <div class="action-card">
                    <div class="action-icon">
                        <span class="material-icons">email</span>
                    </div>
                    <div class="action-text">
                        <div class="action-title">Email Address</div>
                        <div class="action-subtitle"><?= htmlspecialchars($profile['user_email'] ?? 'N/A') ?></div>
                    </div>
                </div>

                <a href="index.php?section=reset" class="action-card">
                    <div class="action-icon">
                        <span class="material-icons" style="color: #F44336; background: #FFEBEE; padding: 8px; border-radius: 50%;">lock_reset</span>
                    </div>
                    <div class="action-text">
                        <div class="action-title">Password Reset</div>
                        <div class="action-subtitle">Request a new password from administration</div>
                    </div>
                    <span class="material-icons" style="color: #b0bec5;">chevron_right</span>
                </a>

            <?php endif; ?>
        </main>

        <!-- Fixed Bottom Bar for Total Units (Only on Grades/Plan) -->
        <?php if ($section === 'grades' || $section === 'plan'): ?>
            <div class="fixed-total">
                Total Units Taken: <?= $globalTakenUnits ?> / <?= $grandTotalUnits ?>
            </div>
        <?php endif; ?>

        <!-- Bottom Navigation -->
        <nav class="bottom-nav">
            <a href="index.php" class="nav-item <?= ($section === 'dashboard' || $section === 'reset') ? 'active' : '' ?>">
                <span class="material-icons">account_circle</span>
                <span>Account</span>
            </a>
            <a href="index.php?section=grades" class="nav-item <?= $section === 'grades' ? 'active' : '' ?>">
                <span class="material-icons">library_books</span>
                <span>Grades</span>
            </a>
            <a href="index.php?section=plan" class="nav-item <?= $section === 'plan' ? 'active' : '' ?>">
                <span class="material-icons">event_note</span>
                <span>Plan</span>
            </a>
        </nav>

    </div>

    <?php if (isset($_SESSION['alert'])): ?>
        <script>alert(<?= json_encode($_SESSION['alert']) ?>);</script>
        <?php unset($_SESSION['alert']); ?>
    <?php endif; ?>
</body>
</html>