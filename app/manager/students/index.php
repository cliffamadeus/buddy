<?php
require '../../../config/config.php'; 
requireRole('manager');
requireCsrfToken();

$action = $_GET['action'] ?? '';

$filterCourse = trim($_GET['filter_course'] ?? '');
$filterYear   = trim($_GET['filter_year'] ?? '');
$filterStatus = trim($_GET['filter_status'] ?? '');
$search       = trim($_GET['search'] ?? '');

$sql = "SELECT * FROM students WHERE 1=1";
$params = [];

if ($filterCourse !== '') {
    $sql .= " AND student_course = ?";
    $params[] = $filterCourse;
}
if ($filterYear !== '') {
    $sql .= " AND student_year_level = ?";
    $params[] = $filterYear;
}
if ($filterStatus !== '') {
    $sql .= " AND student_status = ?";
    $params[] = $filterStatus;
}
if ($search !== '') {
    $sql .= " AND (student_school_id LIKE ? OR student_first_name LIKE ? OR student_last_name LIKE ?)";
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
$sql .= " ORDER BY student_id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$students = $stmt->fetchAll();

$hasFilters = $filterCourse !== '' || $filterYear !== '' || $filterStatus !== '' || $search !== '';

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

            $stmt = $pdo->prepare("INSERT INTO users (student_id, user_email, user_username, user_password, user_role, user_verified) VALUES (?, ?, ?, ?, 'student', 0)");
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
        
        header("Location: student.php?id=" . generateSecureId($studentId));
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Students</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/icon?family=Material+Icons">
    <style>
        :root {
            --bg: #f5f5f5;
            --surface: #ffffff;
            --text: #212121;
            --muted: #757575;
            --primary: #1976d2;
            --border: #e0e0e0;
            --shadow: 0 1px 3px rgba(0,0,0,.12), 0 1px 2px rgba(0,0,0,.08);
            --radius: 8px;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            background: var(--bg);
            color: var(--text);
            line-height: 1.5;
        }

        .app-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 12px 20px;
            background: var(--surface);
            box-shadow: var(--shadow);
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .app-bar h1 {
            font-size: 1.125rem;
            font-weight: 500;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .app-bar a {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            color: var(--primary);
            text-decoration: none;
            font-size: .875rem;
        }

        .app-bar a:hover { text-decoration: underline; }
        .app-bar a:focus-visible { outline: 2px solid var(--primary); outline-offset: 2px; border-radius: 4px; }

        .app-bar .material-icons { font-size: 20px; }

        main {
            max-width: 1100px;
            margin: 0 auto;
            padding: 24px 20px 48px;
        }

        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 20px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font: inherit;
            cursor: pointer;
            border: none;
            border-radius: var(--radius);
            padding: 8px 16px;
            background: var(--primary);
            color: #fff;
            text-decoration: none;
            transition: opacity .15s ease;
        }

        .btn:hover { opacity: .9; }
        .btn:focus-visible { outline: 2px solid var(--primary); outline-offset: 2px; }

        .btn.secondary {
            background: var(--surface);
            color: var(--text);
            border: 1px solid var(--border);
            box-shadow: var(--shadow);
        }

        .btn .material-icons { font-size: 18px; }

        /* Filter bar */
        .filters {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            gap: 12px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            padding: 16px;
            margin-bottom: 20px;
        }

        .filters .field {
            display: flex;
            flex-direction: column;
            gap: 6px;
            min-width: 160px;
        }

        .filters .field.search {
            flex: 1 1 220px;
        }

        .filters label {
            font-size: .8125rem;
            font-weight: 500;
            color: var(--muted);
        }

        .filters input,
        .filters select {
            font: inherit;
            padding: 8px 12px;
            border: 1px solid var(--border);
            border-radius: var(--radius);
            background: var(--surface);
            color: var(--text);
        }

        .filters input:focus,
        .filters select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 2px rgba(25,118,210,.2);
        }

        .filters .filter-actions {
            display: flex;
            gap: 8px;
        }

        .filters .clear {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            font-size: .875rem;
            color: var(--muted);
            text-decoration: none;
            padding: 8px;
            border-radius: var(--radius);
        }

        .filters .clear:hover { background: var(--bg); }
        .filters .clear .material-icons { font-size: 18px; }

        .results-count {
            font-size: .875rem;
            color: var(--muted);
            margin: 0 0 12px;
        }

        .card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: .875rem;
        }

        thead th {
            text-align: left;
            padding: 12px 16px;
            font-weight: 500;
            color: var(--muted);
            border-bottom: 1px solid var(--border);
            white-space: nowrap;
        }

        tbody td {
            padding: 12px 16px;
            border-bottom: 1px solid var(--border);
            vertical-align: middle;
        }

        tbody tr:last-child td { border-bottom: none; }
        tbody tr:hover { background: #fafafa; }

        tbody td a {
            color: var(--primary);
            text-decoration: none;
        }

        tbody td a:hover { text-decoration: underline; }

        .empty {
            padding: 32px 16px;
            text-align: center;
            color: var(--muted);
        }

        /* Form */
        .form-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            padding: 24px;
            max-width: 640px;
        }

        .form-card h2 {
            font-size: 1.125rem;
            font-weight: 500;
            margin: 0 0 8px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .form-card h3 {
            font-size: .875rem;
            font-weight: 500;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: .04em;
            margin: 24px 0 8px;
        }

        .field {
            margin-bottom: 16px;
        }

        .field label {
            display: block;
            font-size: .875rem;
            font-weight: 500;
            margin-bottom: 6px;
        }

        .field input[type="text"],
        .field input[type="email"],
        .field input[type="password"],
        .field select {
            width: 100%;
            font: inherit;
            padding: 10px 12px;
            border: 1px solid var(--border);
            border-radius: var(--radius);
            background: var(--surface);
            color: var(--text);
        }

        .field input:focus,
        .field select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 2px rgba(25,118,210,.2);
        }

        .field .hint {
            font-size: .8125rem;
            color: var(--muted);
            margin-top: 4px;
        }

        .checkbox {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: .875rem;
            margin-top: 8px;
        }

        .form-actions {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-top: 24px;
            padding-top: 16px;
            border-top: 1px solid var(--border);
        }

        .form-actions a {
            color: var(--muted);
            text-decoration: none;
            font-size: .875rem;
        }

        .form-actions a:hover { text-decoration: underline; }
    </style>
</head>
<body>
    <header class="app-bar">
        <h1>
            <span class="material-icons" aria-hidden="true">school</span>
            Students
        </h1>
        <a href="../index.php">
            <span class="material-icons" aria-hidden="true">arrow_back</span>
            Manager Dashboard
        </a>
    </header>

    <main>
        <?php if ($action === 'create'): ?>
            <div class="form-card">
                <h2>
                    <span class="material-icons" aria-hidden="true">person_add</span>
                    Add Student
                </h2>

                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">

                    <h3>Student Details</h3>
                    <div class="field">
                        <label for="student_school_id">School ID</label>
                        <input type="text" id="student_school_id" name="student_school_id" placeholder="e.g. 2023-00123" required>
                    </div>
                    <div class="field">
                        <label for="student_first_name">First Name</label>
                        <input type="text" id="student_first_name" name="student_first_name" required>
                    </div>
                    <div class="field">
                        <label for="student_middle_name">Middle Name (Optional)</label>
                        <input type="text" id="student_middle_name" name="student_middle_name">
                    </div>
                    <div class="field">
                        <label for="student_last_name">Last Name</label>
                        <input type="text" id="student_last_name" name="student_last_name" required>
                    </div>
                    <div class="field">
                        <label for="student_course">Course</label>
                        <select id="student_course" name="student_course" required>
                            <option value="BSIT" selected>BSIT</option>
                            <option value="BSA-AGRONOMY">BSA-AGRONOMY</option>
                            <option value="BSEE">BSEE</option>
                            <option value="BSCE">BSCE</option>
                            <option value="BSME">BSME</option>
                            <option value="BSED">BSED</option>
                        </select>
                    </div>

                    <h3>Login Account</h3>
                    <div class="field">
                        <label for="user_email">Email</label>
                        <input type="email" id="user_email" name="user_email" required>
                    </div>
                    <div class="field">
                        <label for="user_username">Username</label>
                        <input type="text" id="user_username" name="user_username" required>
                    </div>
                    <div class="field">
                        <label for="user_password">Password</label>
                        <input type="password" id="user_password" name="user_password" required>
                        <label class="checkbox">
                            <input type="checkbox" id="toggle_default_password" onclick="toggleDefaultPassword()">
                            Use default password (password123)
                        </label>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn">
                            <span class="material-icons" aria-hidden="true">save</span>
                            Save
                        </button>
                        <a href="index.php">Cancel</a>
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
            <div class="actions">
                <a class="btn" href="index.php?action=create">
                    <span class="material-icons" aria-hidden="true">person_add</span>
                    Add Student
                </a>
                <a class="btn secondary" href="../import-students.php">
                    <span class="material-icons" aria-hidden="true">upload_file</span>
                    Import CSV
                </a>
                <a class="btn secondary" href="grades.php">
                    <span class="material-icons" aria-hidden="true">grading</span>
                    Manage Grades
                </a>
            </div>

            <form class="filters" method="GET">
                <div class="field search">
                    <label for="search">Search</label>
                    <input type="text" id="search" name="search" placeholder="School ID or name" value="<?= htmlspecialchars($search) ?>">
                </div>
                <div class="field">
                    <label for="filter_course">Course</label>
                    <select id="filter_course" name="filter_course">
                        <option value="">All</option>
                        <?php foreach (['BSIT','BSA-AGRONOMY','BSEE','BSCE','BSME','BSED'] as $c): ?>
                            <option value="<?= $c ?>" <?= $filterCourse === $c ? 'selected' : '' ?>><?= $c ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="filter_year">Year Level</label>
                    <select id="filter_year" name="filter_year">
                        <option value="">All</option>
                        <?php for ($y = 1; $y <= 5; $y++): ?>
                            <option value="<?= $y ?>" <?= $filterYear === (string)$y ? 'selected' : '' ?>><?= $y ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="filter_status">Status</label>
                    <select id="filter_status" name="filter_status">
                        <option value="">All</option>
                        <?php foreach (['active','inactive','graduated','dropped'] as $s): ?>
                            <option value="<?= $s ?>" <?= $filterStatus === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-actions">
                    <button type="submit" class="btn">
                        <span class="material-icons" aria-hidden="true">filter_list</span>
                        Filter
                    </button>
                    <?php if ($hasFilters): ?>
                        <a class="clear" href="index.php">
                            <span class="material-icons" aria-hidden="true">close</span>
                            Clear
                        </a>
                    <?php endif; ?>
                </div>
            </form>

            <p class="results-count">
                <?= count($students) ?> student<?= count($students) === 1 ? '' : 's' ?> found
            </p>

            <div class="card">
                <table id="studentsTable">
                    <thead>
                        <tr>
                            <th>School ID</th>
                            <th>Name</th>
                            <th>Course</th>
                            <th>Year Level</th>
                            <th>Status</th>
                            <th>Admission</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($students)): ?>
                            <tr>
                                <td colspan="7" class="empty">
                                    <?= $hasFilters ? 'No students match your filters.' : 'No students yet. Add one to get started.' ?>
                                </td>
                            </tr>
                        <?php else: ?>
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
                                        <a href="student.php?id=<?= generateSecureId($student['student_id']) ?>">
                                            View / Edit
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php if (isset($_SESSION['alert'])): ?>
            <script>alert(<?= json_encode($_SESSION['alert']) ?>);</script>
            <?php unset($_SESSION['alert']); ?>
        <?php endif; ?>
    </main>
</body>
</html>