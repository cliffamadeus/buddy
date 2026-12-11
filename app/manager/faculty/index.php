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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Faculty Management</title>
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

        /* Buttons */
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font: inherit;
            font-size: .875rem;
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

        .btn.small {
            padding: 5px 10px;
            font-size: .8125rem;
        }

        .btn .material-icons { font-size: 18px; }

        /* Toolbar */
        .toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 12px;
            margin-bottom: 16px;
        }

        .toolbar .spacer { flex: 1; }

        .search-wrap {
            position: relative;
            flex: 1 1 260px;
            max-width: 360px;
        }

        .search-wrap .material-icons {
            position: absolute;
            left: 10px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 20px;
            color: var(--muted);
            pointer-events: none;
        }

        .search-wrap input {
            width: 100%;
            font: inherit;
            font-size: .875rem;
            padding: 9px 12px 9px 38px;
            border: 1px solid var(--border);
            border-radius: var(--radius);
            background: var(--surface);
            color: var(--text);
        }

        .search-wrap input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 2px rgba(25,118,210,.2);
        }

        .results-count {
            font-size: .875rem;
            color: var(--muted);
            margin: 0 0 12px;
        }

        /* Table card */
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

        .empty-row td {
            text-align: center;
            padding: 40px 16px;
            color: var(--muted);
        }

        /* Avatar */
        .avatar-cell {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .avatar,
        .avatar-placeholder {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            flex-shrink: 0;
        }

        .avatar {
            object-fit: cover;
            border: 1px solid var(--border);
            background: var(--bg);
        }

        .avatar-placeholder {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: var(--bg);
            color: var(--muted);
            border: 1px solid var(--border);
        }

        .avatar-placeholder .material-icons { font-size: 20px; }

        .cell-code { font-weight: 600; white-space: nowrap; }

        /* Form */
        .form-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            padding: 24px;
            max-width: 960px;
        }

        .form-card h2 {
            font-size: 1.125rem;
            font-weight: 500;
            margin: 0 0 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .form-card h3 {
            font-size: .8125rem;
            font-weight: 600;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: .04em;
            margin: 0 0 12px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 24px;
        }

        .field { margin-bottom: 16px; }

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
            font-size: .875rem;
            padding: 9px 12px;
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

        @media (max-width: 640px) {
            .toolbar .spacer { display: none; }
            .search-wrap { max-width: none; }
        }
    </style>
</head>
<body>

    <header class="app-bar">
        <h1>
            <span class="material-icons" aria-hidden="true">groups</span>
            <?= $action === 'create' ? 'Add Faculty' : 'Faculty' ?>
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
                    Add Faculty
                </h2>

                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">

                    <div class="form-grid">
                        <div>
                            <h3>Faculty Details</h3>
                            <div class="field">
                                <label for="faculty_school_id">School ID</label>
                                <input type="text" id="faculty_school_id" name="faculty_school_id" placeholder="e.g. FAC-2023-001" required>
                            </div>
                            <div class="field">
                                <label for="faculty_first_name">First Name</label>
                                <input type="text" id="faculty_first_name" name="faculty_first_name" required>
                            </div>
                            <div class="field">
                                <label for="faculty_last_name">Last Name</label>
                                <input type="text" id="faculty_last_name" name="faculty_last_name" required>
                            </div>
                            <div class="field">
                                <label for="faculty_department">Department</label>
                                <input type="text" id="faculty_department" name="faculty_department" required>
                            </div>
                            <div class="field">
                                <label for="faculty_status">Status</label>
                                <select id="faculty_status" name="faculty_status" required>
                                    <option value="regular" selected>Regular</option>
                                    <option value="contract of service">Contract of Service</option>
                                </select>
                            </div>
                            <div class="field">
                                <label for="faculty_school_year">School Year</label>
                                <input type="text" id="faculty_school_year" name="faculty_school_year" value="2026-2027" required>
                            </div>
                            <div class="field">
                                <label for="specializations">Specializations</label>
                                <select id="specializations" name="specializations[]" multiple size="5" required>
                                    <?php foreach ($specializations as $spec): ?>
                                        <option value="<?= $spec['specialization_id'] ?>"><?= htmlspecialchars($spec['specialization_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="hint">Hold Ctrl (Cmd on Mac) to select multiple.</p>
                            </div>
                        </div>

                        <div>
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
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn">
                            <span class="material-icons" aria-hidden="true">save</span>
                            Save Faculty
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
            <div class="toolbar">
                <a class="btn" href="index.php?action=create">
                    <span class="material-icons" aria-hidden="true">person_add</span>
                    Add Faculty
                </a>
                <a class="btn secondary" href="import-faculty.php">
                    <span class="material-icons" aria-hidden="true">upload_file</span>
                    Import CSV
                </a>
                <div class="spacer"></div>
                <div class="search-wrap">
                    <span class="material-icons" aria-hidden="true">search</span>
                    <input type="text" id="facultySearch" placeholder="Search ID, name, or department..." oninput="filterFaculties()">
                </div>
            </div>

            <p class="results-count" id="resultCount"></p>

            <div class="card">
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
                    <tbody id="facultyBody">
                        <?php foreach ($faculties as $faculty): ?>
                            <tr class="faculty-row">
                                <td class="cell-code"><?= htmlspecialchars($faculty['faculty_school_id']) ?></td>
                                <td>
                                    <div class="avatar-cell">
                                        <?php if (!empty($faculty['faculty_image'])): ?>
                                            <img src="<?= htmlspecialchars($faculty['faculty_image']) ?>" alt="" class="avatar">
                                        <?php else: ?>
                                            <span class="avatar-placeholder material-icons" aria-hidden="true">person</span>
                                        <?php endif; ?>
                                        <span><?= htmlspecialchars($faculty['faculty_first_name'] . ' ' . $faculty['faculty_last_name']) ?></span>
                                    </div>
                                </td>
                                <td><?= htmlspecialchars($faculty['faculty_department']) ?></td>
                                <td><?= htmlspecialchars(ucwords($faculty['faculty_status'])) ?></td>
                                <td><?= htmlspecialchars($faculty['faculty_school_year']) ?></td>
                                <td style="white-space: nowrap;">
                                    <a href="view.php?id=<?= $faculty['faculty_id'] ?>" class="btn secondary small">
                                        <span class="material-icons" aria-hidden="true">visibility</span>
                                        View / Edit
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="empty-row" id="emptyRow" style="display: none;">
                            <td colspan="6">No faculty match the current search.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <script>
                const rows = Array.from(document.querySelectorAll('.faculty-row'));
                const emptyRow = document.getElementById('emptyRow');
                const searchInput = document.getElementById('facultySearch');
                const resultCount = document.getElementById('resultCount');

                function filterFaculties() {
                    const filter = searchInput.value.trim().toUpperCase();
                    let shown = 0;

                    rows.forEach(row => {
                        const text = (row.textContent || row.innerText).toUpperCase();
                        const matches = filter === '' || text.indexOf(filter) > -1;
                        row.style.display = matches ? '' : 'none';
                        if (matches) shown++;
                    });

                    emptyRow.style.display = shown === 0 ? '' : 'none';
                    resultCount.textContent = `Showing ${shown} of ${rows.length} faculty`;
                }

                filterFaculties();
            </script>
        <?php endif; ?>

        <?php if (isset($_SESSION['alert'])): ?>
            <script>alert(<?= json_encode($_SESSION['alert']) ?>);</script>
            <?php unset($_SESSION['alert']); ?>
        <?php endif; ?>
    </main>
</body>
</html>