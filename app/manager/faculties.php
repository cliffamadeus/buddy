<?php
require '../../config/config.php';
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
        header('Location: faculties.php?action=create');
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
            $stmt = $pdo->prepare("INSERT INTO users (faculty_id, user_email, user_username, user_password, user_role, user_verified) VALUES (?, ?, ?, ?, 'user', 0)");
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
            
            header('Location: faculties.php?action=create');
            exit;
        }
        
        logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'create-faculty-ID-' . $facultyId, 'success');
        $_SESSION['alert'] = 'Faculty and user created successfully.';
        header("Location: faculty.php?id=$facultyId");
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><title>Faculties</title></head>
<body>
    <h1>Faculties</h1>
    <nav><a href="index.php">Dashboard</a> | <a href="students.php">Students</a> | <a href="faculties.php">Faculties</a> | <a href="books.php">Books</a> | <a href="borrow.php">Borrow</a></nav>
    <hr>
    <?php if ($action === 'create'): ?>
        <h2>Add Faculty</h2>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <h3>Faculty Details</h3>
            <p><label>School ID</label><br><input type="text" name="faculty_school_id" placeholder="e.g. FAC-2023-001" required></p>
            <p><label>First Name</label><br><input type="text" name="faculty_first_name" required></p>
            <p><label>Last Name</label><br><input type="text" name="faculty_last_name" required></p>
            <p><label>Department</label><br><input type="text" name="faculty_department" required></p>
            <p>
                <label>Status</label><br>
                <select name="faculty_status" required>
                    <option value="regular" selected>Regular</option>
                    <option value="contract of service">Contract of Service</option>
                </select>
            </p>
            <p><label>School Year</label><br><input type="text" name="faculty_school_year" value="2026-2027" required></p>
            <p>
                <label>Specializations</label><br>
                <select name="specializations[]" multiple size="5" required>
                    <?php foreach ($specializations as $spec): ?>
                        <option value="<?= $spec['specialization_id'] ?>"><?= htmlspecialchars($spec['specialization_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </p>
            <h3>Login Account</h3>
            <p><label>Email</label><br><input type="email" name="user_email" required></p>
            <p><label>Username</label><br><input type="text" name="user_username" required></p>
            <p>
                <label>Password</label><br>
                <input type="password" name="user_password" id="user_password" required><br>
                <label><input type="checkbox" id="toggle_default_password" onclick="toggleDefaultPassword()"> Use default password</label>
            </p>
            <button type="submit">Save</button>
            <a href="faculties.php">Cancel</a>
        </form>
        <script>
            function toggleDefaultPassword() {
                const p = document.getElementById('user_password');
                const t = document.getElementById('toggle_default_password');
                if (t.checked) { p.value = 'password123'; p.readOnly = true; } 
                else { p.value = ''; p.readOnly = false; }
            }
        </script>
    <?php else: ?>
        <p>
            <a href="faculties.php?action=create">Add Faculty</a> | 
            <a href="import-faculties.php">Import Faculties via CSV</a>
        </p>
        <table border="1" cellpadding="8">
            <thead>
                <tr>
                    <th>School ID</th><th>Name</th><th>Department</th><th>Status</th><th>School Year</th><th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($faculties as $faculty): ?>
                    <tr>
                        <td><?= htmlspecialchars($faculty['faculty_school_id']) ?></td>
                        <td><?= htmlspecialchars($faculty['faculty_first_name'] . ' ' . $faculty['faculty_last_name']) ?></td>
                        <td><?= htmlspecialchars($faculty['faculty_department']) ?></td>
                        <td><?= htmlspecialchars(ucwords($faculty['faculty_status'])) ?></td>
                        <td><?= htmlspecialchars($faculty['faculty_school_year']) ?></td>
                        <td><a href="faculty.php?id=<?= $faculty['faculty_id'] ?>">View / Edit</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    <?php if (isset($_SESSION['alert'])): ?><script>alert(<?= json_encode($_SESSION['alert']) ?>);</script><?php unset($_SESSION['alert']); ?><?php endif; ?>
</body>
</html>