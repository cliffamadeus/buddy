<?php
require '../../../config/config.php';
requireRole('manager');
requireCsrfToken();

$action = $_GET['action'] ?? '';

$stmt = $pdo->query("SELECT * FROM faculty ORDER BY faculty_id DESC");
$faculties = $stmt->fetchAll();
$stmt = $pdo->query("SELECT * FROM specializations ORDER BY specialization_name");
$specializations = $stmt->fetchAll();

if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $schoolId   = trim($_POST['faculty_school_id'] ?? '');
    $firstName  = trim($_POST['faculty_first_name'] ?? '');
    $lastName   = trim($_POST['faculty_last_name'] ?? '');
    $department = trim($_POST['faculty_department'] ?? '');
    $status     = $_POST['faculty_status'] ?? 'regular';
    $schoolYear = trim($_POST['faculty_school_year'] ?? '');
    $specIds    = $_POST['specializations'] ?? [];
    $email      = trim($_POST['user_email'] ?? '');
    $username   = trim($_POST['user_username'] ?? '');
    $password   = $_POST['user_password'] ?? '';

    if ($schoolId === '' || $firstName === '' || $lastName === '' || $department === '' || $schoolYear === '' || empty($specIds) || $email === '' || $username === '' || $password === '') {
        $_SESSION['alert'] = 'Please fill in all required fields.';
        header('Location: index.php?action=create');
        exit;
    } else {
        $pdo->beginTransaction();
        try {
             // 1. Insert faculty
            $stmt = $pdo->prepare("INSERT INTO faculty (faculty_school_id, faculty_first_name, faculty_last_name, faculty_department, faculty_status, faculty_school_year) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$schoolId, $firstName, $lastName, $department, $status, $schoolYear]);
            $facultyId = (int) $pdo->lastInsertId();

            // 2. Insert specializations
            $stmt = $pdo->prepare("INSERT INTO faculty_specializations (faculty_id, specialization_id) VALUES (?, ?)");
            foreach ($specIds as $specId) { 
                $stmt->execute([$facultyId, (int)$specId]); 
            }

            // 3. Insert user
            $stmt = $pdo->prepare("INSERT INTO users (faculty_id, user_email, user_username, user_password, user_role, user_verified) VALUES (?, ?, ?, ?, 'faculty', 0)");
            $stmt->execute([$facultyId, $email, $username, password_hash($password, PASSWORD_DEFAULT)]);

            $pdo->commit();
        } catch (PDOException $e) {
            $pdo->rollBack();
            
            // Precise Error Handling
            if ($e->errorInfo[1] === 1062) {
                $errorMsg = $e->getMessage();
                if (strpos($errorMsg, 'faculty_school_id') !== false) {
                    $_SESSION['alert'] = 'Error: This School ID is already in use.';
                } elseif (strpos($errorMsg, 'user_email') !== false) {
                    $_SESSION['alert'] = 'Error: This Email is already in use.';
                } elseif (strpos($errorMsg, 'user_username') !== false) {
                    $_SESSION['alert'] = 'Error: This Username is already in use.';
                } else {
                    $_SESSION['alert'] = 'Error: A duplicate entry was detected.';
                }
            } else {
                $_SESSION['alert'] = 'Database Error: ' . $e->getMessage();
            }
            
            header('Location: index.php?action=create');
            exit;
        }
        
        logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'create-faculty-ID-' . $facultyId, 'success');
        $_SESSION['alert'] = 'Faculty and user created successfully.';
        header("Location: view.php?id=$facultyId");
        exit;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Faculty Management</title>
    <style>
        /* Fit to one screen */
        html, body { height: 100%; margin: 0; overflow: hidden; font-family: sans-serif; background-color: #f4f6f8; }
        .page-container { display: flex; flex-direction: column; height: 100vh; padding: 20px; box-sizing: border-box; max-width: 1200px; margin: 0 auto; }
        
        /* Static Header & Top Bar */
        .header-area { flex-shrink: 0; margin-bottom: 15px; }
        h1 { margin: 0 0 10px 0; font-size: 24px; color: #333; }
        nav { margin-bottom: 15px; font-size: 14px; }
        nav a { text-decoration: none; color: #007bff; }
        nav a:hover { text-decoration: underline; }

        .top-actions { display: flex; justify-content: space-between; align-items: center; background: #fff; padding: 10px 15px; border: 1px solid #ccc; border-radius: 6px; }
        
        /* Buttons */
        .btn { padding: 8px 12px; border: none; border-radius: 4px; cursor: pointer; font-size: 14px; font-weight: bold; text-decoration: none; display: inline-block; }
        .btn-primary { background-color: #007bff; color: white; }
        .btn-primary:hover { background-color: #0056b3; }
        .btn-secondary { background-color: #6c757d; color: white; }
        .btn-secondary:hover { background-color: #5a6268; }
        .btn-danger { background-color: #dc3545; color: white; }
        .btn-danger:hover { background-color: #c82333; }

        .search-input { padding: 8px 12px; width: 300px; border: 1px solid #ccc; border-radius: 4px; font-size: 14px; }

        /* Scrollable Table Container */
        .table-container { flex-grow: 1; overflow-y: auto; background: #fff; border: 1px solid #ccc; border-radius: 6px; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th, td { padding: 10px 15px; text-align: left; border-bottom: 1px solid #eee; }
        th { background-color: #8cc63f; color: white; position: sticky; top: 0; z-index: 10; font-weight: bold; }
        tr:hover { background-color: #f9f9f9; }

        /* Avatar Styling */
        .avatar-cell { display: flex; align-items: center; gap: 10px; }
        .avatar { width: 32px; height: 32px; border-radius: 50%; object-fit: cover; border: 1px solid #ddd; background: #eee; }
        .avatar-placeholder { width: 32px; height: 32px; border-radius: 50%; background: #e9ecef; display: flex; align-items: center; justify-content: center; font-size: 16px; color: #999; border: 1px solid #ddd; }

        /* Form Layout */
        .form-card { background: #fff; padding: 20px; border: 1px solid #ccc; border-radius: 6px; overflow-y: auto; flex-grow: 1; }
        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: bold; font-size: 14px; color: #555; }
        .form-control { width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box; font-size: 14px; }
        
        .action-bar { margin-top: 20px; padding-top: 20px; border-top: 1px solid #eee; }
    </style>
</head>
<body>

    <div class="page-container">
        <!-- Header Area -->
        <div class="header-area">
            <h1>Faculty Management</h1>
            <nav><a href="../index.php">&larr; Back to Dashboard</a></nav>

            <?php if ($action === 'create'): ?>
                <h2 style="margin-top: 0;">Add Faculty</h2>
            <?php else: ?>
                <div class="top-actions">
                    <div>
                        <a href="index.php?action=create" class="btn btn-primary">Add Faculty</a>
                        <a href="import-faculty.php" class="btn btn-secondary" style="margin-left: 10px;">Import via CSV</a>
                    </div>
                    <input type="text" id="facultySearch" class="search-input" placeholder="Search ID, Name, or Department..." onkeyup="filterFaculties()">
                </div>
            <?php endif; ?>
        </div>

        <!-- Content Area -->
        <?php if ($action === 'create'): ?>
            
            <div class="form-card">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                    
                    <div class="form-grid">
                        <!-- Left Column -->
                        <div>
                            <h3 style="font-size: 16px; border-bottom: 2px solid #eee; padding-bottom: 5px; margin-bottom: 15px;">Faculty Details</h3>
                            <div class="form-group">
                                <label>School ID</label>
                                <input type="text" class="form-control" name="faculty_school_id" placeholder="e.g. FAC-2023-001" required>
                            </div>
                            <div class="form-group">
                                <label>First Name</label>
                                <input type="text" class="form-control" name="faculty_first_name" required>
                            </div>
                            <div class="form-group">
                                <label>Last Name</label>
                                <input type="text" class="form-control" name="faculty_last_name" required>
                            </div>
                            <div class="form-group">
                                <label>Department</label>
                                <input type="text" class="form-control" name="faculty_department" required>
                            </div>
                            <div class="form-group">
                                <label>Status</label>
                                <select name="faculty_status" class="form-control" required>
                                    <option value="regular" selected>Regular</option>
                                    <option value="contract of service">Contract of Service</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>School Year</label>
                                <input type="text" class="form-control" name="faculty_school_year" value="2026-2027" required>
                            </div>
                            <div class="form-group">
                                <label>Specializations (Hold Ctrl/Cmd to select multiple)</label>
                                <select name="specializations[]" multiple size="5" class="form-control" required>
                                    <?php foreach ($specializations as $spec): ?>
                                        <option value="<?= $spec['specialization_id'] ?>"><?= htmlspecialchars($spec['specialization_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <!-- Right Column -->
                        <div>
                            <h3 style="font-size: 16px; border-bottom: 2px solid #eee; padding-bottom: 5px; margin-bottom: 15px;">Login Account</h3>
                            <div class="form-group">
                                <label>Email</label>
                                <input type="email" class="form-control" name="user_email" required>
                            </div>
                            <div class="form-group">
                                <label>Username</label>
                                <input type="text" class="form-control" name="user_username" required>
                            </div>
                            <div class="form-group">
                                <label>Password</label>
                                <input type="password" class="form-control" name="user_password" id="user_password" required>
                                <label style="margin-top: 8px; font-weight: normal; font-size: 13px;">
                                    <input type="checkbox" id="toggle_default_password" onclick="toggleDefaultPassword()"> 
                                    Use default password (password123)
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="action-bar">
                        <button type="submit" class="btn btn-primary">Save Faculty</button>
                        <a href="index.php" class="btn btn-secondary" style="margin-left: 10px;">Cancel</a>
                    </div>
                </form>
            </div>

            <script>
                function toggleDefaultPassword() {
                    const p = document.getElementById('user_password');
                    const t = document.getElementById('toggle_default_password');
                    if (t.checked) { p.value = 'password123'; p.readOnly = true; } 
                    else { p.value = ''; p.readOnly = false; }
                }
            </script>

        <?php else: ?>
            
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>School ID</th>
                            <th>Name</th>
                            <th>Department</th>
                            <th>Status</th>
                            <th>School Year</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($faculties as $faculty): ?>
                            <tr class="faculty-row">
                                <td><strong><?= htmlspecialchars($faculty['faculty_school_id']) ?></strong></td>
                                <td>
                                    <div class="avatar-cell">
                                        <?php if (!empty($faculty['faculty_image'])): ?>
                                            <img src="<?= htmlspecialchars($faculty['faculty_image']) ?>" alt="Avatar" class="avatar">
                                        <?php else: ?>
                                            <div class="avatar-placeholder">&#128100;</div>
                                        <?php endif; ?>
                                        <span><?= htmlspecialchars($faculty['faculty_first_name'] . ' ' . $faculty['faculty_last_name']) ?></span>
                                    </div>
                                </td>
                                <td><?= htmlspecialchars($faculty['faculty_department']) ?></td>
                                <td><?= htmlspecialchars(ucwords($faculty['faculty_status'])) ?></td>
                                <td><?= htmlspecialchars($faculty['faculty_school_year']) ?></td>
                                <td style="white-space: nowrap;">
                                    <a href="view.php?id=<?= $faculty['faculty_id'] ?>" class="btn btn-secondary" style="padding: 4px 8px; font-size: 12px;">View / Edit</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <script>
                function filterFaculties() {
                    const input = document.getElementById('facultySearch');
                    const filter = input.value.toUpperCase();
                    const rows = document.querySelectorAll('.faculty-row');

                    rows.forEach(row => {
                        const text = row.textContent || row.innerText;
                        if (text.toUpperCase().indexOf(filter) > -1) {
                            row.style.display = ''; 
                        } else {
                            row.style.display = 'none'; 
                        }
                    });
                }
            </script>
        <?php endif; ?>
    </div>

    <?php if (isset($_SESSION['alert'])): ?>
        <script>alert(<?= json_encode($_SESSION['alert']) ?>);</script>
        <?php unset($_SESSION['alert']); ?>
    <?php endif; ?>
</body>
</html>