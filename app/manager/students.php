<?php

require '../../config/config.php';

requireRole('manager');
requireCsrfToken();

$action = $_GET['action'] ?? '';

// Fetch students
$stmt = $pdo->query("SELECT * FROM students ORDER BY student_id DESC");
$students = $stmt->fetchAll();

// Create Student + User
if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $firstName = trim($_POST['student_first_name'] ?? '');
    $lastName  = trim($_POST['student_last_name'] ?? '');
    $course    = trim($_POST['student_course'] ?? '');
    
    // User fields
    $email     = trim($_POST['user_email'] ?? '');
    $username  = trim($_POST['user_username'] ?? '');
    $password  = $_POST['user_password'] ?? '';

    // Verify all fields are filled
    if (
        $firstName === '' || 
        $lastName === '' || 
        $course === '' || 
        $email === '' || 
        $username === '' || 
        $password === ''
    ) {
        $_SESSION['alert'] = 'Please fill in all fields.';
        header('Location: students.php?action=create');
        exit;
    } else {
        $pdo->beginTransaction();
        try {
            // 1. Insert student (status, admission, and year level use DB defaults)
            $stmt = $pdo->prepare("INSERT INTO students (student_first_name, student_last_name, student_course) VALUES (?, ?, ?)");
            $stmt->execute([$firstName, $lastName, $course]);
            $studentId = (int) $pdo->lastInsertId();

            // 2. Insert user linked to student
            $stmt = $pdo->prepare("INSERT INTO users (student_id, user_email, user_username, user_password, user_role, user_verified) VALUES (?, ?, ?, ?, 'user', 0)");
            $stmt->execute([$studentId, $email, $username, password_hash($password, PASSWORD_DEFAULT)]);

            $pdo->commit();
        } catch (PDOException $e) {
            $pdo->rollBack();
            $_SESSION['alert'] = ($e->errorInfo[1] === 1062) ? 'Email or username is already taken.' : 'Could not create student.';
            header('Location: students.php?action=create');
            exit;
        }

        if (isset($_SESSION['user_id'])) {
            logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'create-student', 'success');
        }

        $_SESSION['alert'] = 'Student and user created successfully.';
        header("Location: student.php?id=$studentId");
        exit;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Students - Library System</title>
</head>
<body>
    <h1>Students</h1>
    <nav>
        <a href="index.php">Dashboard</a> |
        <a href="books.php">Books</a> |
        <a href="borrow.php">Borrow</a>
    </nav>
    <hr>

    <?php if ($action === 'create'): ?>
        <h2>Add Student</h2>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            
            <h3>Student Details</h3>
            <p>
                <label>First Name</label><br>
                <input type="text" name="student_first_name" required>
            </p>
            <p>
                <label>Last Name</label><br>
                <input type="text" name="student_last_name" required>
            </p>
            <p>
                <label>Course</label><br>
                <select name="student_course" required>
                    <option value="BSIT" selected>BSIT</option>
                    <option value="BSA-AGRONOMY">BSA-AGRONOMY</option>
                    <option value="BSEE">BSEE</option>
                    <option value="BSCE">BSCE</option>
                    <option value="BSME">BSME</option>
                    <option value="BSED">BSED</option>
                </select>
            </p>

            <h3>Login Account</h3>
            <p>
                <label>Email</label><br>
                <input type="email" name="user_email" required>
            </p>
            <p>
                <label>Username</label><br>
                <input type="text" name="user_username" required>
            </p>
            <p>
                <label>Password</label><br>
                <input type="password" name="user_password" id="user_password" required>
                <br>
                <label>
                    <input type="checkbox" id="toggle_default_password" onclick="toggleDefaultPassword()">
                    Use default password (password123)
                </label>
            </p>

            <button type="submit">Save</button>
            <a href="students.php">Cancel</a>
        </form>

        <script>
            function toggleDefaultPassword() {
                const passwordInput = document.getElementById('user_password');
                const toggle = document.getElementById('toggle_default_password');
                
                if (toggle.checked) {
                    passwordInput.value = 'password123';
                    passwordInput.readOnly = true;
                } else {
                    passwordInput.value = '';
                    passwordInput.readOnly = false;
                }
            }
        </script>

    <?php else: ?>
        <p><a href="students.php?action=create">Add Student</a></p>
        <table border="1" cellpadding="8">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>First Name</th>
                    <th>Last Name</th>
                    <th>Course</th>
                    <th>Year Level</th>
                    <th>Status</th>
                    <th>Admission Status</th>
                    <th>Created At</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($students as $student): ?>
                    <tr>
                        <td><?= htmlspecialchars($student['student_id']) ?></td>
                        <td><?= htmlspecialchars($student['student_first_name']) ?></td>
                        <td><?= htmlspecialchars($student['student_last_name']) ?></td>
                        <td><?= htmlspecialchars($student['student_course']) ?></td>
                        <td><?= htmlspecialchars($student['student_year_level']) ?></td>
                        <td><?= htmlspecialchars(ucfirst($student['student_status'])) ?></td>
                        <td><?= htmlspecialchars(ucwords($student['student_admission_status'])) ?></td>
                        <td><?= htmlspecialchars($student['student_created_at']) ?></td>
                        <td>
                            <a href="student.php?id=<?= $student['student_id'] ?>">View / Edit</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <?php if (isset($_SESSION['alert'])): ?>
        <script>alert(<?= json_encode($_SESSION['alert']) ?>);</script>
        <?php unset($_SESSION['alert']); ?>
    <?php endif; ?>
</body>
</html>