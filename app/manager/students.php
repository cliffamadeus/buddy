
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

    if ($firstName === '' || $lastName === '' || $course === '' || $email === '' || $username === '' || $password === '') {
        $_SESSION['alert'] = 'Please fill in all fields.';
    } else {
        $pdo->beginTransaction();
        try {
            // 1. Insert student
            $stmt = $pdo->prepare("INSERT INTO students (student_first_name, student_last_name, student_course) VALUES (?, ?, ?)");
            $stmt->execute([$firstName, $lastName, $course]);
            $studentId = (int) $pdo->lastInsertId();

            // 2. Insert user linked to student
            $stmt = $pdo->prepare("INSERT INTO users (student_id, user_email, user_username, user_password, user_role, user_verified) VALUES (?, ?, ?, ?, 'user', 1)");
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
        header('Location: students.php');
        exit;
    }
}

// Update Student
if ($action === 'update') {
    $studentId = (int) ($_GET['id'] ?? 0);

    $stmt = $pdo->prepare("SELECT * FROM students WHERE student_id = ?");
    $stmt->execute([$studentId]);
    $student = $stmt->fetch();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $firstName = trim($_POST['student_first_name'] ?? '');
        $lastName  = trim($_POST['student_last_name'] ?? '');
        $course    = trim($_POST['student_course'] ?? '');

        if ($firstName !== '' && $lastName !== '' && $course !== '') {
            if (isset($_SESSION['user_id'])) {
                logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'update-student', 'success');
            }

            $stmt = $pdo->prepare("UPDATE students SET student_first_name = ?, student_last_name = ?, student_course = ? WHERE student_id = ?");
            $stmt->execute([$firstName, $lastName, $course, $studentId]);

            $_SESSION['alert'] = 'Student updated successfully.';
            header('Location: students.php');
            exit;
        }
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
                <input type="text" name="student_course" required>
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
                <input type="password" name="user_password" required>
            </p>

            <button type="submit">Save</button>
            <a href="students.php">Cancel</a>
        </form>

    <?php elseif ($action === 'update'): ?>
        <h2>Update Student</h2>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <p>
                <label>First Name</label><br>
                <input type="text" name="student_first_name" value="<?= htmlspecialchars($student['student_first_name']) ?>" required>
            </p>
            <p>
                <label>Last Name</label><br>
                <input type="text" name="student_last_name" value="<?= htmlspecialchars($student['student_last_name']) ?>" required>
            </p>
            <p>
                <label>Course</label><br>
                <input type="text" name="student_course" value="<?= htmlspecialchars($student['student_course']) ?>" required>
            </p>
            <button type="submit">Update</button>
            <a href="students.php">Cancel</a>
        </form>

    <?php else: ?>
        <p><a href="students.php?action=create">Add Student</a></p>
        <table border="1" cellpadding="8">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>First Name</th>
                    <th>Last Name</th>
                    <th>Course</th>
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
                        <td><?= htmlspecialchars($student['student_created_at']) ?></td>
                        <td>
                            <a href="students.php?action=update&id=<?= $student['student_id'] ?>">Edit</a>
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