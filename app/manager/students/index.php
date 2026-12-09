<?php
require '../../../config/config.php'; // Adjust path if your folder is directly manager/students.php
requireRole('manager');
requireCsrfToken();

$action = $_GET['action'] ?? '';

$stmt = $pdo->query("SELECT * FROM students ORDER BY student_id DESC");
$students = $stmt->fetchAll();

if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $schoolId   = trim($_POST['student_school_id'] ?? '');
    $firstName  = trim($_POST['student_first_name'] ?? '');
    $middleName = trim($_POST['student_middle_name'] ?? '');
    $lastName   = trim($_POST['student_last_name'] ?? '');
    $course     = trim($_POST['student_course'] ?? '');
    $email      = trim($_POST['user_email'] ?? '');
    $username   = trim($_POST['user_username'] ?? '');
    $password   = $_POST['user_password'] ?? '';

    if ($schoolId === '' || $firstName === '' || $lastName === '' || $course === '' || $email === '' || $username === '' || $password === '') {
        $_SESSION['alert'] = 'Please fill in all required fields.';
        header('Location: index.php?action=create');
        exit;
    } else {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("INSERT INTO students (student_school_id, student_first_name, student_middle_name, student_last_name, student_course) VALUES (?, ?, ?, ?, ?)");
            $middleName = $middleName === '' ? null : $middleName;
            $stmt->execute([$schoolId, $firstName, $middleName, $lastName, $course]);
            $studentId = (int) $pdo->lastInsertId();

            $stmt = $pdo->prepare("INSERT INTO users (student_id, user_email, user_username, user_password, user_role, user_verified) VALUES (?, ?, ?, ?, 'user', 0)");
            $stmt->execute([$studentId, $email, $username, password_hash($password, PASSWORD_DEFAULT)]);

            $pdo->commit();
        } catch (PDOException $e) {
            $pdo->rollBack();
            $_SESSION['alert'] = ($e->errorInfo[1] === 1062) ? 'School ID, Email, or Username is already taken.' : 'Could not create student.';
            header('Location: index.php?action=create');
            exit;
        }
        logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'create-student', 'success');
        $_SESSION['alert'] = 'Student and user created successfully.';
        
        // Redirect using the Secure ID
        header("Location: student.php?id=" . generateSecureId($studentId));
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Students</title>
    <style>
        .search-container {
            margin-bottom: 15px;
        }
        .search-container input {
            width: 100%;
            max-width: 400px;
            padding: 10px;
            font-size: 16px;
            border: 1px solid #ccc;
            border-radius: 4px;
        }
    </style>
</head>
<body>
    <h1>Students</h1>
    <nav>
        <a href="../index.php">Dashboard</a> | <a href="../books.php">Books</a> | <a href="../borrow.php">Borrow</a>
    </nav>
    <hr>

    <?php if ($action === 'create'): ?>
        <h2>Add Student</h2>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <h3>Student Details</h3>
            <p><label>School ID</label><br><input type="text" name="student_school_id" placeholder="e.g. 2023-00123" required></p>
            <p><label>First Name</label><br><input type="text" name="student_first_name" required></p>
            <p><label>Middle Name (Optional)</label><br><input type="text" name="student_middle_name"></p>
            <p><label>Last Name</label><br><input type="text" name="student_last_name" required></p>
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
            <p><label>Email</label><br><input type="email" name="user_email" required></p>
            <p><label>Username</label><br><input type="text" name="user_username" required></p>
            <p>
                <label>Password</label><br>
                <input type="password" name="user_password" id="user_password" required><br>
                <label><input type="checkbox" id="toggle_default_password" onclick="toggleDefaultPassword()"> Use default password (password123)</label>
            </p>
            <button type="submit">Save</button>
            <a href="index.php">Cancel</a>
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
            <a href="index.php?action=create">Add Student</a> | 
            <a href="../import-students.php">Import Students via CSV</a>
        </p>

        <!-- Search Bar -->
        <div class="search-container">
            <input type="text" id="studentSearch" placeholder="Search by ID, Name, Course, or Year..." onkeyup="filterStudents()">
        </div>

        <table border="1" cellpadding="8" id="studentsTable">
            <thead>
                <tr>
                    <th>School ID</th><th>Name</th><th>Course</th><th>Year Level</th><th>Status</th><th>Admission</th><th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($students as $student): ?>
                    <tr class="student-row">
                        <td><?= htmlspecialchars($student['student_school_id']) ?></td>
                        <td>
                            <?= htmlspecialchars($student['student_first_name']) ?> 
                            <?= !empty($student['student_middle_name']) ? htmlspecialchars($student['student_middle_name']) . ' ' : '' ?>
                            <?= htmlspecialchars($student['student_last_name']) ?>
                        </td>
                        <td><?= htmlspecialchars($student['student_course']) ?></td>
                        <td><?= htmlspecialchars($student['student_year_level']) ?></td>
                        <td><?= htmlspecialchars(ucfirst($student['student_status'])) ?></td>
                        <td><?= htmlspecialchars(ucwords($student['student_admission_status'])) ?></td>
                        <td>
                            <!-- Secure URL Applied Here -->
                            <a href="student.php?id=<?= generateSecureId($student['student_id']) ?>">View / Edit</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    
    <script>
        function filterStudents() {
            const input = document.getElementById('studentSearch');
            const filter = input.value.toUpperCase();
            const rows = document.querySelectorAll('.student-row');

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

    <?php if (isset($_SESSION['alert'])): ?>
        <script>alert(<?= json_encode($_SESSION['alert']) ?>);</script>
        <?php unset($_SESSION['alert']); ?>
    <?php endif; ?>
</body>
</html>