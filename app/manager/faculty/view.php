<?php

require '../../../config/config.php';

requireRole('manager');
requireCsrfToken();

$facultyId = (int) ($_GET['id'] ?? 0);
$action = $_GET['action'] ?? '';

// Fetch faculty details
$stmt = $pdo->prepare("SELECT * FROM faculty WHERE faculty_id = ?");
$stmt->execute([$facultyId]);
$faculty = $stmt->fetch();

if (!$faculty) {
    $_SESSION['alert'] = 'Faculty not found.';
    header('Location: index.php');
    exit;
}

// Fetch all available specializations
$stmt = $pdo->query("SELECT * FROM specializations ORDER BY specialization_name");
$allSpecializations = $stmt->fetchAll();

// Fetch faculty's current specializations
$stmt = $pdo->prepare("SELECT specialization_id FROM faculty_specializations WHERE faculty_id = ?");
$stmt->execute([$facultyId]);
$currentSpecIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

// HANDLE DELETE
if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['manager_password'] ?? '';
    
    $stmt = $pdo->prepare("SELECT user_password FROM users WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $manager = $stmt->fetch();

    if (!$manager || !password_verify($password, $manager['user_password'])) {
        $_SESSION['alert'] = 'Incorrect password. Deletion cancelled.';
        header("Location: view.php?id=$facultyId&action=delete");
        exit;
    }

    try {
        $stmt = $pdo->prepare("DELETE FROM faculty WHERE faculty_id = ?");
        $stmt->execute([$facultyId]);

        logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'delete-faculty-ID-' . $facultyId, 'success');
        $_SESSION['alert'] = 'Faculty and user records deleted successfully.';
        header('Location: index.php');
        exit;
    } catch (PDOException $e) {
        $_SESSION['alert'] = 'Error deleting faculty: ' . $e->getMessage();
        header("Location: view.php?id=$facultyId&action=delete");
        exit;
    }
}

// HANDLE UPDATE
if ($action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $schoolId   = trim($_POST['faculty_school_id'] ?? '');
    $firstName  = trim($_POST['faculty_first_name'] ?? '');
    $lastName   = trim($_POST['faculty_last_name'] ?? '');
    $department = trim($_POST['faculty_department'] ?? '');
    $status     = $_POST['faculty_status'] ?? 'regular';
    $schoolYear = trim($_POST['faculty_school_year'] ?? '');
    $specIds    = $_POST['specializations'] ?? [];
    $imageUrl   = trim($_POST['faculty_image_url'] ?? '');

    if ($schoolId !== '' && $firstName !== '' && $lastName !== '' && $department !== '' && $schoolYear !== '') {
        $pdo->beginTransaction();
        try {
            // Update faculty details (including the image URL)
            $stmt = $pdo->prepare("
                UPDATE faculty 
                SET faculty_school_id = ?, faculty_first_name = ?, faculty_last_name = ?, faculty_department = ?, faculty_status = ?, faculty_school_year = ?, faculty_image = ? 
                WHERE faculty_id = ?
            ");
            $stmt->execute([$schoolId, $firstName, $lastName, $department, $status, $schoolYear, $imageUrl, $facultyId]);

            // Update specializations
            $stmt = $pdo->prepare("DELETE FROM faculty_specializations WHERE faculty_id = ?");
            $stmt->execute([$facultyId]);

            if (!empty($specIds)) {
                $stmt = $pdo->prepare("INSERT INTO faculty_specializations (faculty_id, specialization_id) VALUES (?, ?)");
                foreach ($specIds as $specId) {
                    $stmt->execute([$facultyId, (int)$specId]);
                }
            }

            $pdo->commit();
            logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'update-faculty-ID-' . $facultyId, 'success');
            $_SESSION['alert'] = 'Faculty updated successfully.';
            header("Location: view.php?id=$facultyId");
            exit;

        } catch (PDOException $e) {
            $pdo->rollBack();
            $_SESSION['alert'] = 'Error updating faculty: ' . $e->getMessage();
            header("Location: view.php?action=update&id=$facultyId");
            exit;
        }
    } else {
        $_SESSION['alert'] = 'Please fill in all required fields.';
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Faculty Profile</title>
    <style>
        html, body { height: 100%; margin: 0; overflow: hidden; font-family: sans-serif; background-color: #f4f6f8; }
        .page-container { display: flex; flex-direction: column; height: 100vh; padding: 20px; box-sizing: border-box; max-width: 1000px; margin: 0 auto; }
        
        .header-area { flex-shrink: 0; margin-bottom: 20px; }
        h1 { margin: 0 0 10px 0; font-size: 24px; color: #333; }
        nav { margin-bottom: 15px; font-size: 14px; }
        nav a { text-decoration: none; color: #007bff; }
        nav a:hover { text-decoration: underline; }

        .profile-card { 
            background: #fff; 
            border: 1px solid #ccc; 
            border-radius: 8px; 
            padding: 30px; 
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
            overflow-y: auto;
        }
        
        .profile-header { 
            display: flex;
            align-items: center;
            gap: 20px;
            border-bottom: 2px solid #8cc63f; 
            padding-bottom: 20px; 
            margin-bottom: 25px; 
        }
        
        /* Profile Image Styles */
        .profile-image-container {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            overflow: hidden;
            border: 3px solid #eee;
            flex-shrink: 0;
            background-color: #f0f0f0;
        }
        .profile-image-container img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .profile-image-placeholder {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 40px;
            color: #ccc;
            background: #e9ecef;
        }

        .profile-header-text h2 { margin: 0; font-size: 24px; color: #1a1a1a; }
        .profile-header-text p { margin: 5px 0 0 0; color: #666; font-size: 15px; font-weight: bold; }

        .details-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 30px; }
        .detail-group { margin-bottom: 15px; }
        .detail-label { font-size: 12px; text-transform: uppercase; color: #888; font-weight: bold; margin-bottom: 4px; letter-spacing: 0.5px; }
        .detail-value { font-size: 15px; color: #333; }

        .badge-container { display: flex; flex-wrap: wrap; gap: 8px; }
        .badge { background: #e7f1ff; color: #0056b3; padding: 5px 10px; border-radius: 4px; font-size: 13px; font-weight: bold; border: 1px solid #b8daff; }

        .btn { padding: 8px 15px; border: none; border-radius: 4px; cursor: pointer; font-size: 14px; font-weight: bold; text-decoration: none; display: inline-block; }
        .btn-primary { background-color: #007bff; color: white; }
        .btn-primary:hover { background-color: #0056b3; }
        .btn-secondary { background-color: #6c757d; color: white; }
        .btn-secondary:hover { background-color: #5a6268; }
        .btn-danger { background-color: #dc3545; color: white; }
        .btn-danger:hover { background-color: #c82333; }
        
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 5px; font-size: 14px; color: #555; }
        .form-control { width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box; font-size: 14px; }
        .form-row { display: flex; gap: 15px; }
        .form-row .form-group { flex: 1; }
        
        .action-bar { margin-top: 20px; padding-top: 20px; border-top: 1px solid #eee; display: flex; gap: 10px; }
        
        .alert-warning { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; padding: 15px; border-radius: 4px; margin-bottom: 20px; font-weight: bold; }
    </style>
</head>
<body>

    <div class="page-container">
        <div class="header-area">
            <h1>Faculty Profile</h1>
            <nav>
                <a href="index.php">&larr; Back to Faculty List</a>
            </nav>
        </div>

        <?php if ($action === 'delete'): ?>
            <div class="profile-card" style="max-width: 500px; margin: 0 auto; text-align: center;">
                <h2 style="color: #dc3545; margin-top: 0;">Delete Faculty</h2>
                <div class="alert-warning">
                    Warning: This will permanently delete the faculty member <br>
                    (<strong><?= htmlspecialchars($faculty['faculty_first_name'] . ' ' . $faculty['faculty_last_name']) ?></strong>) 
                    and their linked user account.
                </div>
                
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                    <div class="form-group" style="text-align: left;">
                        <label>Enter Manager Password to Confirm:</label>
                        <input type="password" class="form-control" name="manager_password" required>
                    </div>
                    <div class="action-bar" style="justify-content: center;">
                        <button type="submit" class="btn btn-danger" onclick="return confirm('Are you absolutely sure you want to delete this faculty?');">Confirm Delete</button>
                        <a href="view.php?id=<?= $facultyId ?>" class="btn btn-secondary">Cancel</a>
                    </div>
                </form>
            </div>

        <?php elseif ($action === 'update'): ?>
            <div class="profile-card">
                <div class="profile-header">
                    <div class="profile-image-container">
                        <?php if (!empty($faculty['faculty_image'])): ?>
                            <img src="<?= htmlspecialchars($faculty['faculty_image']) ?>" alt="Profile">
                        <?php else: ?>
                            <div class="profile-image-placeholder">&#128100;</div>
                        <?php endif; ?>
                    </div>
                    <div class="profile-header-text">
                        <h2>Update Faculty Details</h2>
                    </div>
                </div>
                
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                    
                    <div class="form-group">
                        <label>Profile Picture URL (Optional)</label>
                        <input type="url" name="faculty_image_url" class="form-control" value="<?= htmlspecialchars($faculty['faculty_image'] ?? '') ?>" placeholder="https://example.com/image.jpg">
                        <small style="color: #888; display: block; margin-top: 5px;">Paste a direct link to an image (JPG, PNG).</small>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>School ID</label>
                            <input type="text" class="form-control" name="faculty_school_id" value="<?= htmlspecialchars($faculty['faculty_school_id']) ?>" required>
                        </div>
                        <div class="form-group">
                            <label>School Year</label>
                            <input type="text" class="form-control" name="faculty_school_year" value="<?= htmlspecialchars($faculty['faculty_school_year']) ?>" required>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>First Name</label>
                            <input type="text" class="form-control" name="faculty_first_name" value="<?= htmlspecialchars($faculty['faculty_first_name']) ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Last Name</label>
                            <input type="text" class="form-control" name="faculty_last_name" value="<?= htmlspecialchars($faculty['faculty_last_name']) ?>" required>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Department</label>
                            <input type="text" class="form-control" name="faculty_department" value="<?= htmlspecialchars($faculty['faculty_department']) ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Status</label>
                            <select name="faculty_status" class="form-control" required>
                                <option value="regular" <?= $faculty['faculty_status'] === 'regular' ? 'selected' : '' ?>>Regular</option>
                                <option value="contract of service" <?= $faculty['faculty_status'] === 'contract of service' ? 'selected' : '' ?>>Contract of Service</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Specializations (Hold Ctrl/Cmd to select multiple)</label>
                        <select name="specializations[]" multiple size="5" class="form-control">
                            <?php foreach ($allSpecializations as $spec): ?>
                                <option value="<?= $spec['specialization_id'] ?>" <?= in_array($spec['specialization_id'], $currentSpecIds) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($spec['specialization_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="action-bar">
                        <button type="submit" class="btn btn-primary">Save Changes</button>
                        <a href="view.php?id=<?= $facultyId ?>" class="btn btn-secondary">Cancel</a>
                    </div>
                </form>
            </div>

        <?php else: ?>
            <div class="profile-card">
                <div class="profile-header">
                    <div class="profile-image-container">
                        <?php if (!empty($faculty['faculty_image'])): ?>
                            <img src="<?= htmlspecialchars($faculty['faculty_image']) ?>" alt="Profile">
                        <?php else: ?>
                            <div class="profile-image-placeholder">&#128100;</div>
                        <?php endif; ?>
                    </div>
                    <div class="profile-header-text">
                        <h2><?= htmlspecialchars($faculty['faculty_first_name'] . ' ' . $faculty['faculty_last_name']) ?></h2>
                        <p><?= htmlspecialchars($faculty['faculty_department']) ?></p>
                    </div>
                </div>

                <div class="details-grid">
                    <div>
                        <div class="detail-group">
                            <div class="detail-label">School ID</div>
                            <div class="detail-value"><strong><?= htmlspecialchars($faculty['faculty_school_id']) ?></strong></div>
                        </div>
                        <div class="detail-group">
                            <div class="detail-label">Employment Status</div>
                            <div class="detail-value"><?= htmlspecialchars(ucwords($faculty['faculty_status'])) ?></div>
                        </div>
                    </div>
                    <div>
                        <div class="detail-group">
                            <div class="detail-label">School Year</div>
                            <div class="detail-value"><?= htmlspecialchars($faculty['faculty_school_year']) ?></div>
                        </div>
                        <div class="detail-group">
                            <div class="detail-label">Registered On</div>
                            <div class="detail-value"><?= htmlspecialchars(date('F j, Y', strtotime($faculty['faculty_created_at']))) ?></div>
                        </div>
                    </div>
                </div>

                <div class="detail-group" style="margin-bottom: 30px;">
                    <div class="detail-label">Specializations</div>
                    <div class="badge-container">
                        <?php 
                        if (empty($currentSpecIds)) {
                            echo '<span style="color: #999; font-style: italic;">None assigned</span>';
                        } else {
                            $placeholders = implode(',', array_fill(0, count($currentSpecIds), '?'));
                            $stmt = $pdo->prepare("SELECT specialization_name FROM specializations WHERE specialization_id IN ($placeholders)");
                            $stmt->execute($currentSpecIds);
                            $assignedSpecs = $stmt->fetchAll(PDO::FETCH_COLUMN);
                            
                            foreach ($assignedSpecs as $specName) {
                                echo '<span class="badge">' . htmlspecialchars($specName) . '</span>';
                            }
                        }
                        ?>
                    </div>
                </div>

                <div class="action-bar">
                    <a href="view.php?action=update&id=<?= $facultyId ?>" class="btn btn-primary">Edit Details</a>
                    <a href="view.php?action=delete&id=<?= $facultyId ?>" class="btn btn-danger">Delete Faculty</a>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <?php if (isset($_SESSION['alert'])): ?>
        <script>alert(<?= json_encode($_SESSION['alert']) ?>);</script>
        <?php unset($_SESSION['alert']); ?>
    <?php endif; ?>
</body>
</html>