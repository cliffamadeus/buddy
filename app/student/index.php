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

// Fetch Grades and group them by Year/Sem if viewing the grades section
$groupedGrades = [];
if ($section === 'grades' && $profile && !empty($profile['curriculum_id'])) {
    $stmt = $pdo->prepare("
        SELECT 
            cs.year_level, 
            cs.semester, 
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
    $grades = $stmt->fetchAll();

    // Group the results
    foreach ($grades as $g) {
        $groupKey = $g['year_level'] . ' - ' . $g['semester'];
        if (!isset($groupedGrades[$groupKey])) {
            $groupedGrades[$groupKey] = [];
        }
        $groupedGrades[$groupKey][] = $g;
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
        .content-card { background: #fff; border: 1px solid #ccc; border-radius: 8px; padding: 30px; box-shadow: 0 2px 4px rgba(0,0,0,0.05); flex-grow: 1; overflow-y: auto; }
        
        /* Profile Section */
        .profile-header { border-bottom: 2px solid #8cc63f; padding-bottom: 20px; margin-bottom: 25px; display: flex; align-items: center; gap: 20px; }
        .avatar { width: 80px; height: 80px; border-radius: 50%; background: #e9ecef; display: flex; align-items: center; justify-content: center; font-size: 40px; border: 2px solid #ddd; color: #999; }
        .profile-info h2 { margin: 0 0 5px 0; color: #1a1a1a; font-size: 22px; }
        .profile-info p { margin: 0; color: #666; font-size: 14px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.5px; }
        
        /* Info Grid */
        .info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 30px; }
        .info-group { padding: 15px; background: #f8f9fa; border: 1px solid #eee; border-radius: 6px; }
        .info-label { font-size: 12px; text-transform: uppercase; color: #888; font-weight: bold; margin-bottom: 4px; }
        .info-value { font-size: 15px; color: #333; font-weight: 500; }

        /* Buttons */
        .btn { padding: 10px 15px; border: none; border-radius: 4px; cursor: pointer; font-size: 14px; font-weight: bold; text-decoration: none; display: inline-block; }
        .btn-primary { background-color: #007bff; color: white; }
        .btn-primary:hover { background-color: #0056b3; }
        .btn-secondary { background-color: #6c757d; color: white; }
        .btn-secondary:hover { background-color: #5a6268; }
        
        /* Table Styling */
        .eos-table { width: 100%; border-collapse: collapse; font-size: 14px; margin-bottom: 30px; }
        .eos-table th, .eos-table td { padding: 10px; text-align: left; border: 1px solid #eee; }
        .eos-table th { background-color: #f4f6f8; color: #333; font-weight: bold; }
        
        /* Group Headers */
        .group-header { background-color: #8cc63f; color: white; padding: 10px 15px; font-weight: bold; font-size: 15px; border-radius: 4px; margin-top: 25px; margin-bottom: 10px; }
        .group-header:first-child { margin-top: 0; }

        /* Status Colors */
        .status-passed { color: green; font-weight: bold; }
        .status-failed { color: red; font-weight: bold; }
        .status-inc { color: blue; font-weight: bold; }
        .status-ungraded { color: #666; font-style: italic; }
        
        .alert-info { padding: 15px; background-color: #e2e3e5; border: 1px solid #d6d8db; border-radius: 4px; color: #383d41; margin-bottom: 20px; }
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
                    <a href="index.php?section=reset">Password Reset</a>
                </div>
            </div>
            
            <form method="POST" action="../../auth/signout.php">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                <button type="submit" class="btn-signout">Sign Out</button>
            </form>
        </div>

        <!-- Content -->
        <div class="content-card">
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
                            <tr>
                                <th>ID</th>
                                <th>Status</th>
                                <th>Requested At</th>
                                <th>Resolved At</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($myResetRequests as $r): ?>
                                <tr>
                                    <td><?= htmlspecialchars($r['reset_request_id']) ?></td>
                                    <td>
                                        <?php if ($r['reset_request_status'] === 'pending'): ?>
                                            <strong style="color: orange;">Pending</strong>
                                        <?php else: ?>
                                            <strong style="color: green;">Done</strong>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars($r['reset_request_created_at']) ?></td>
                                    <td><?= $r['reset_request_resolved_at'] ? htmlspecialchars($r['reset_request_resolved_at']) : '—' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>

            <?php elseif ($section === 'grades'): ?>
                <!-- GRADES VIEW -->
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
                        
                        <?php foreach ($groupedGrades as $groupName => $subjectsList): ?>
                            
                            <div class="group-header"><?= htmlspecialchars($groupName) ?></div>
                            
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
                                        $statusDisplay = 'Ungraded';
                                        $statusClass = 'status-ungraded';
                                        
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
                <!-- DASHBOARD VIEW -->
                <div class="profile-header">
                    <div class="avatar">&#128100;</div>
                    <div class="profile-info">
                        <h2><?= htmlspecialchars($displayName) ?></h2>
                        <p>Student Account</p>
                    </div>
                </div>

                <div class="info-grid">
                    <div class="info-group">
                        <div class="info-label">Email Address</div>
                        <div class="info-value"><?= htmlspecialchars($profile['user_email'] ?? '') ?></div>
                    </div>
                    <div class="info-group">
                        <div class="info-label">Username</div>
                        <div class="info-value"><?= htmlspecialchars($profile['user_username'] ?? '') ?></div>
                    </div>
                    
                    <?php if ($profile && !empty($profile['student_id'])): ?>
                        <div class="info-group">
                            <div class="info-label">Course</div>
                            <div class="info-value"><?= htmlspecialchars($profile['student_course']) ?></div>
                        </div>
                        <div class="info-group">
                            <div class="info-label">Student ID</div>
                            <div class="info-value">#<?= htmlspecialchars($profile['student_id']) ?></div>
                        </div>
                    <?php endif; ?>

                    <div class="info-group">
                        <div class="info-label">Account Type</div>
                        <div class="info-value">Student</div>
                    </div>
                    <div class="info-group">
                        <div class="info-label">Registered On</div>
                        <div class="info-value"><?= htmlspecialchars(date('F j, Y', strtotime($profile['user_created_at'] ?? 'now'))) ?></div>
                    </div>
                </div>

                <div style="margin-top: 20px; text-align: center; padding: 20px; background: #f8f9fa; border-radius: 8px; border: 1px solid #eee;">
                    <p style="margin: 0 0 15px 0; color: #666;">Need a new password?</p>
                    <a href="index.php?section=reset" class="btn btn-primary">Request a Password Reset</a>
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