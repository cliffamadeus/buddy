<?php

require '../../config/config.php';

requireRole('admin');

requireCsrfToken();

// Determine current section
$section = $_GET['section'] ?? 'users';

// CRUD Operations
$action = $_GET['action'] ?? '';

//-----------------------------------------------------------
// Users
//-----------------------------------------------------------

// Fetch users
if ($section === 'users') {
    $stmt = $pdo->query("
        SELECT *
        FROM users
        ORDER BY user_id DESC
    ");

    $users = $stmt->fetchAll();
}

// Fetch pending password reset requests
if ($section === 'reset_requests') {

    $stmt = $pdo->query("
        SELECT
            password_reset_requests.reset_request_id,
            password_reset_requests.user_id,
            password_reset_requests.reset_request_status,
            password_reset_requests.reset_request_created_at,
            password_reset_requests.reset_request_resolved_at,

            users.user_email,
            users.user_username

        FROM password_reset_requests

        INNER JOIN users
            ON password_reset_requests.user_id = users.user_id

        ORDER BY
            CASE password_reset_requests.reset_request_status
                WHEN 'pending' THEN 0
                ELSE 1
            END,
            password_reset_requests.reset_request_id DESC
    ");

    $resetRequests = $stmt->fetchAll();
}

// Create User
if ($section === 'users' && $action === 'create') {

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        $email    = trim($_POST['user_email'] ?? '');
        $username = trim($_POST['user_username'] ?? '');
        $password = $_POST['user_password'] ?? '';
        $role     = $_POST['user_role'] ?? 'user';

        // Validate role whitelist
        $allowedRoles = ['admin', 'manager', 'user'];
        if (!in_array($role, $allowedRoles, true)) {
            $role = 'user';
        }

        if ($email !== '' && $username !== '' && $password !== '') {

            // Check for duplicate email/username
            $stmt = $pdo->prepare("
                SELECT user_id
                FROM users
                WHERE user_email = ? OR user_username = ?
                LIMIT 1
            ");
            $stmt->execute([$email, $username]);

            if ($stmt->fetch()) {

                $_SESSION['alert'] = 'Email or username already exists.';

            } else {

                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

                $stmt = $pdo->prepare("
                    INSERT INTO users (
                        user_email,
                        user_username,
                        user_password,
                        user_role,
                        user_verified
                    )
                    VALUES (?, ?, ?, ?, 0)
                ");

                $stmt->execute([
                    $email,
                    $username,
                    $hashedPassword,
                    $role
                ]);

                if (isset($_SESSION['user_id'])) {
                    logActivity(
                        $pdo,
                        $_SESSION['user_id'],
                        $_SESSION['user_email'] ?? null,
                        'create-user',
                        'success'
                    );
                }

                $_SESSION['alert'] = 'User created successfully. Account is pending verification.';

                header("Location: users.php?section=users");
                exit;
            }
        } else {
            $_SESSION['alert'] = 'Please fill in all required fields.';
        }
    }
}

// Update User
if ($section === 'users' && $action === 'update') {

    $userId = (int) ($_GET['id'] ?? 0);

    // Retrieve User Information
    $stmt = $pdo->prepare("
        SELECT *
        FROM users
        WHERE user_id = ?
    ");

    $stmt->execute([$userId]);

    $user = $stmt->fetch();

    if (!$user) {
        die("User not found.");
    }

    // Update User Info
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        $email    = trim($_POST['user_email'] ?? '');
        $username = trim($_POST['user_username'] ?? '');
        $password = $_POST['user_password'] ?? '';
        $role     = $_POST['user_role'] ?? 'user';

        $allowedRoles = ['admin', 'manager', 'user'];
        if (!in_array($role, $allowedRoles, true)) {
            $role = 'user';
        }

        if ($email !== '' && $username !== '') {

            // Check for duplicates excluding current user
            $stmt = $pdo->prepare("
                SELECT user_id
                FROM users
                WHERE (user_email = ? OR user_username = ?)
                    AND user_id != ?
                LIMIT 1
            ");
            $stmt->execute([$email, $username, $userId]);

            if ($stmt->fetch()) {

                $_SESSION['alert'] = 'Email or username already in use.';

            } else {

                if ($password !== '') {
                    // Update with new password
                    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

                    $stmt = $pdo->prepare("
                        UPDATE users
                        SET
                            user_email = ?,
                            user_username = ?,
                            user_password = ?,
                            user_role = ?
                        WHERE user_id = ?
                    ");

                    $stmt->execute([
                        $email,
                        $username,
                        $hashedPassword,
                        $role,
                        $userId
                    ]);
                } else {
                    // Update without changing password
                    $stmt = $pdo->prepare("
                        UPDATE users
                        SET
                            user_email = ?,
                            user_username = ?,
                            user_role = ?
                        WHERE user_id = ?
                    ");

                    $stmt->execute([
                        $email,
                        $username,
                        $role,
                        $userId
                    ]);
                }

                if (isset($_SESSION['user_id'])) {
                    logActivity(
                        $pdo,
                        $_SESSION['user_id'],
                        $_SESSION['user_email'] ?? null,
                        'update-user',
                        'success'
                    );
                }

                $_SESSION['alert'] = 'User updated successfully.';

                header("Location: users.php?section=users");
                exit;
            }
        }
    }
}

// Verify User
if ($section === 'users' && $action === 'verify') {

    $userId = (int) ($_GET['id'] ?? 0);

    $stmt = $pdo->prepare("
        UPDATE users
        SET user_verified = 1
        WHERE user_id = ?
    ");

    $stmt->execute([$userId]);

    if (isset($_SESSION['user_id'])) {
        logActivity(
            $pdo,
            $_SESSION['user_id'],
            $_SESSION['user_email'] ?? null,
            'verify-user',
            'success'
        );
    }

    $_SESSION['alert'] = 'User verified successfully.';

    header("Location: users.php?section=users");
    exit;
}

// Unverify User
if ($section === 'users' && $action === 'unverify') {

    $userId = (int) ($_GET['id'] ?? 0);

    $stmt = $pdo->prepare("
        UPDATE users
        SET user_verified = 0
        WHERE user_id = ?
    ");

    $stmt->execute([$userId]);

    if (isset($_SESSION['user_id'])) {
        logActivity(
            $pdo,
            $_SESSION['user_id'],
            $_SESSION['user_email'] ?? null,
            'unverify-user',
            'success'
        );
    }

    $_SESSION['alert'] = 'User unverified successfully.';

    header("Location: users.php?section=users");
    exit;
}

// Delete User
if ($section === 'users' && $action === 'delete') {

    $userId = (int) ($_GET['id'] ?? 0);

    // Prevent admin from deleting themselves
    if (isset($_SESSION['user_id']) && (int) $_SESSION['user_id'] === $userId) {

        $_SESSION['alert'] = 'You cannot delete your own account.';

        header("Location: users.php?section=users");
        exit;
    }

    // Retrieve the target user to show in confirmation
    $stmt = $pdo->prepare("
        SELECT user_id, user_email, user_username, user_role
        FROM users
        WHERE user_id = ?
    ");

    $stmt->execute([$userId]);

    $userToDelete = $stmt->fetch();

    if (!$userToDelete) {

        $_SESSION['alert'] = 'User not found.';

        header("Location: users.php?section=users");
        exit;
    }

    // ------------------------------------------------------------
    // CONSTRAINT: Cannot delete the last user of a given role
    // ------------------------------------------------------------
    $roleCounts = [
        'admin'   => 0,
        'manager' => 0,
        'user'    => 0,
    ];

    $stmt = $pdo->query("
        SELECT user_role, COUNT(*) AS total
        FROM users
        GROUP BY user_role
    ");

    foreach ($stmt->fetchAll() as $row) {
        if (isset($roleCounts[$row['user_role']])) {
            $roleCounts[$row['user_role']] = (int) $row['total'];
        }
    }

    $targetRole = $userToDelete['user_role'];

    if (isset($roleCounts[$targetRole]) && $roleCounts[$targetRole] <= 1) {

        $_SESSION['alert'] =
            'Cannot delete this user: they are the only remaining "' .
            $targetRole .
            '" in the system.';

        header("Location: users.php?section=users");
        exit;
    }

    // Handle password confirmation submission
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        $adminPassword = $_POST['admin_password'] ?? '';

        if ($adminPassword === '') {

            $_SESSION['alert'] = 'Please enter your password to confirm deletion.';

        } else {

            // Fetch the currently logged-in admin's details
            $stmt = $pdo->prepare("
                SELECT user_id, user_email, user_password, user_role
                FROM users
                WHERE user_id = ?
                LIMIT 1
            ");

            $stmt->execute([$_SESSION['user_id'] ?? 0]);

            $admin = $stmt->fetch();

            // Verify the admin exists and has admin role
            if (!$admin || $admin['user_role'] !== 'admin') {

                $_SESSION['alert'] = 'Only administrators can delete users.';

                header("Location: users.php?section=users");
                exit;
            }

            // Verify the supplied password against the stored hash
            if (!password_verify($adminPassword, $admin['user_password'])) {

                // Log failed attempt
                logActivity(
                    $pdo,
                    $_SESSION['user_id'],
                    $_SESSION['user_email'] ?? null,
                    'delete-user-failed-password',
                    'failure'
                );

                $_SESSION['alert'] = 'Incorrect password. User was not deleted.';

            } else {

                // Re-check the constraint here too, in case the DB changed
                // between page load and form submission.
                $stmt = $pdo->prepare("
                    SELECT COUNT(*) AS total
                    FROM users
                    WHERE user_role = ?
                ");

                $stmt->execute([$targetRole]);

                $freshCount = (int) $stmt->fetchColumn();

                if ($freshCount <= 1) {

                    $_SESSION['alert'] =
                        'Cannot delete this user: they are the only remaining "' .
                        $targetRole .
                        '" in the system.';

                    header("Location: users.php?section=users");
                    exit;
                }

                // Constraint passed — proceed with deletion
                $stmt = $pdo->prepare("
                    DELETE FROM users
                    WHERE user_id = ?
                ");

                $stmt->execute([$userId]);

                // Audit trail
                logActivity(
                    $pdo,
                    $_SESSION['user_id'],
                    $_SESSION['user_email'] ?? null,
                    'delete-user',
                    'success'
                );

                $_SESSION['alert'] = 'User deleted successfully.';

                header("Location: users.php?section=users");
                exit;
            }
        }
    }
}


// Reset User Password
if ($section === 'users' && $action === 'reset_password') {

    $userId = (int) ($_GET['id'] ?? 0);

    // Retrieve user
    $stmt = $pdo->prepare("
        SELECT user_id, user_email
        FROM users
        WHERE user_id = ?
    ");

    $stmt->execute([$userId]);

    $user = $stmt->fetch();

    if (!$user) {
        die("User not found.");
    }

    // Handle form submission
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        $newPassword     = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if ($newPassword === '' || $confirmPassword === '') {

            $_SESSION['alert'] = 'Please fill in both password fields.';

        } elseif ($newPassword !== $confirmPassword) {

            $_SESSION['alert'] = 'Passwords do not match.';

        } elseif (strlen($newPassword) < 8) {

            $_SESSION['alert'] = 'Password must be at least 8 characters.';

        } else {

            $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);

            // 1. Update the user's password
            $stmt = $pdo->prepare("
                UPDATE users
                SET user_password = ?
                WHERE user_id = ?
            ");

            $stmt->execute([$hashedPassword, $userId]);

            // 2. Mark any pending reset request for this user as done
            $stmt = $pdo->prepare("
                UPDATE password_reset_requests
                SET
                    reset_request_status = 'done',
                    reset_request_resolved_at = CURRENT_TIMESTAMP,
                    reset_request_resolved_by = ?
                WHERE user_id = ?
                    AND reset_request_status = 'pending'
            ");

            $stmt->execute([
                $_SESSION['user_id'] ?? null,
                $userId
            ]);

            // 3. Audit trail
            if (isset($_SESSION['user_id'])) {
                logActivity(
                    $pdo,
                    $_SESSION['user_id'],
                    $_SESSION['user_email'] ?? null,
                    'reset-user-password',
                    'success'
                );
            }

            $_SESSION['alert'] = 'User password reset successfully.';

            header("Location: users.php?section=users");
            exit;
        }
    }
}

// Dismiss a reset request (mark done without resetting password)
if ($section === 'reset_requests' && $action === 'dismiss') {

    $requestId = (int) ($_GET['id'] ?? 0);

    $stmt = $pdo->prepare("
        UPDATE password_reset_requests
        SET
            reset_request_status = 'done',
            reset_request_resolved_at = CURRENT_TIMESTAMP,
            reset_request_resolved_by = ?
        WHERE reset_request_id = ?
            AND reset_request_status = 'pending'
    ");

    $stmt->execute([
        $_SESSION['user_id'] ?? null,
        $requestId
    ]);

    if (isset($_SESSION['user_id'])) {
        logActivity(
            $pdo,
            $_SESSION['user_id'],
            $_SESSION['user_email'] ?? null,
            'dismiss-password-reset',
            'success'
        );
    }

    $_SESSION['alert'] = 'Reset request dismissed.';

    header("Location: users.php?section=reset_requests");
    exit;
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/icon?family=Material+Icons">
    <style>
        :root {
            --bg: #f5f5f5;
            --surface: #ffffff;
            --text: #212121;
            --muted: #757575;
            --primary: #1976d2;
            --danger: #d32f2f;
            --success: #2e7d32;
            --warning: #ed6c02;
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

        .app-bar form { margin: 0; }
        .app-bar .material-icons { font-size: 20px; }

        main {
            max-width: 1200px;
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
        .btn .material-icons { font-size: 18px; }

        .btn.secondary {
            background: var(--surface);
            color: var(--text);
            border: 1px solid var(--border);
            box-shadow: var(--shadow);
        }

        .btn.danger {
            background: var(--surface);
            color: var(--danger);
            border: 1px solid var(--border);
            box-shadow: var(--shadow);
        }

        .btn.danger:hover { background: #fdecea; border-color: #f5c6cb; }

        .btn.danger-solid {
            background: var(--danger);
            color: #fff;
        }

        .btn.small {
            padding: 5px 10px;
            font-size: .8125rem;
        }

        /* Tabs */
        .tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 4px;
            border-bottom: 1px solid var(--border);
            margin-bottom: 24px;
        }

        .tabs a {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 10px 16px;
            font-size: .875rem;
            font-weight: 500;
            color: var(--muted);
            text-decoration: none;
            border-bottom: 2px solid transparent;
            margin-bottom: -1px;
            border-radius: var(--radius) var(--radius) 0 0;
        }

        .tabs a:hover { color: var(--text); background: #fafafa; }
        .tabs a.active { color: var(--primary); border-bottom-color: var(--primary); }
        .tabs a:focus-visible { outline: 2px solid var(--primary); outline-offset: -2px; }
        .tabs a .material-icons { font-size: 18px; }

        /* Toolbar */
        .toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 12px;
            margin-bottom: 16px;
        }

        .toolbar .spacer { flex: 1; }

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
            font-size: .8125rem;
        }

        thead th {
            text-align: left;
            padding: 12px 16px;
            font-weight: 500;
            color: var(--muted);
            border-bottom: 1px solid var(--border);
            white-space: nowrap;
            background: #fafafa;
        }

        tbody td {
            padding: 10px 16px;
            border-bottom: 1px solid var(--border);
            vertical-align: middle;
        }

        tbody tr:last-child td { border-bottom: none; }
        tbody tr:hover { background: #fafafa; }

        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .75rem; }
        .nowrap { white-space: nowrap; }

        .badge {
            display: inline-block;
            font-size: .6875rem;
            font-weight: 600;
            padding: 2px 8px;
            border-radius: 999px;
            text-transform: capitalize;
            white-space: nowrap;
        }

        .badge.success { background: #e8f5e9; color: var(--success); }
        .badge.danger  { background: #fdecea; color: var(--danger); }
        .badge.warning { background: #fff3e0; color: var(--warning); }
        .badge.muted   { background: #f0f0f0; color: var(--muted); }

        .actions-cell {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            justify-content: flex-end;
        }

        .empty-row td {
            text-align: center;
            padding: 40px 16px;
            color: var(--muted);
        }

        /* Forms */
        .form-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            padding: 24px;
            max-width: 560px;
        }

        .form-card h2 {
            font-size: 1.125rem;
            font-weight: 500;
            margin: 0 0 16px;
            display: flex;
            align-items: center;
            gap: 8px;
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

        /* Delete confirm */
        .delete-summary {
            display: grid;
            grid-template-columns: 120px 1fr;
            gap: 8px 16px;
            font-size: .875rem;
            margin-bottom: 20px;
            padding: 16px;
            background: #fafafa;
            border: 1px solid var(--border);
            border-radius: var(--radius);
        }

        .delete-summary dt {
            font-weight: 600;
            color: var(--muted);
            margin: 0;
        }

        .delete-summary dd {
            margin: 0;
        }

        .warning-banner {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            background: #fdecea;
            border: 1px solid #f5c6cb;
            border-radius: var(--radius);
            padding: 12px 16px;
            font-size: .875rem;
            color: #b71c1c;
            margin-bottom: 20px;
        }

        .warning-banner .material-icons { font-size: 20px; flex-shrink: 0; }

        @media (max-width: 640px) {
            .delete-summary { grid-template-columns: 1fr; }
            .delete-summary dt { margin-top: 8px; }
        }
    </style>
</head>
<body>

    <header class="app-bar">
        <h1>
            <span class="material-icons" aria-hidden="true">manage_accounts</span>
            User Management
        </h1>
        <form method="POST" action="../../auth/signout.php">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <button type="submit" class="btn">
                <span class="material-icons" aria-hidden="true">logout</span>
                Sign Out
            </button>
        </form>
    </header>

    <main>
        <nav class="tabs">
            <a href="index.php">
                <span class="material-icons" aria-hidden="true">arrow_back</span>
                Dashboard
            </a>
            <a href="users.php?section=users" class="<?= $section === 'users' ? 'active' : '' ?>">
                <span class="material-icons" aria-hidden="true">group</span>
                Users
            </a>
            <a href="users.php?section=reset_requests" class="<?= $section === 'reset_requests' ? 'active' : '' ?>">
                <span class="material-icons" aria-hidden="true">lock_reset</span>
                Password Reset Requests
            </a>
        </nav>

        <!--USERS SECTION-->
        <?php if ($section === 'users'): ?>

            <?php if ($action === 'create'): ?>
                <div class="form-card">
                    <h2>
                        <span class="material-icons" aria-hidden="true">person_add</span>
                        Add User
                    </h2>

                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">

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
                        </div>

                        <div class="field">
                            <label for="user_role">Role</label>
                            <select id="user_role" name="user_role" required>
                                <option value="user">User</option>
                                <option value="manager">Manager</option>
                                <option value="admin">Admin</option>
                            </select>
                            <p class="hint">Newly created accounts are unverified and must be verified by an admin.</p>
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn">
                                <span class="material-icons" aria-hidden="true">save</span>
                                Save
                            </button>
                            <a href="users.php?section=users">Cancel</a>
                        </div>
                    </form>
                </div>

            <?php elseif ($action === 'update'): ?>
                <div class="form-card">
                    <h2>
                        <span class="material-icons" aria-hidden="true">edit</span>
                        Update User
                    </h2>

                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">

                        <div class="field">
                            <label for="user_email">Email</label>
                            <input type="email" id="user_email" name="user_email" value="<?= htmlspecialchars($user['user_email']) ?>" required>
                        </div>

                        <div class="field">
                            <label for="user_username">Username</label>
                            <input type="text" id="user_username" name="user_username" value="<?= htmlspecialchars($user['user_username']) ?>" required>
                        </div>

                        <div class="field">
                            <label for="user_password">Password</label>
                            <input type="password" id="user_password" name="user_password" placeholder="Leave blank to keep current password">
                        </div>

                        <div class="field">
                            <label for="user_role">Role</label>
                            <select id="user_role" name="user_role" required>
                                <option value="user"    <?= $user['user_role'] === 'user'    ? 'selected' : '' ?>>User</option>
                                <option value="manager" <?= $user['user_role'] === 'manager' ? 'selected' : '' ?>>Manager</option>
                                <option value="admin"   <?= $user['user_role'] === 'admin'   ? 'selected' : '' ?>>Admin</option>
                            </select>
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn">
                                <span class="material-icons" aria-hidden="true">save</span>
                                Update
                            </button>
                            <a href="users.php?section=users">Cancel</a>
                        </div>
                    </form>
                </div>

            <?php elseif ($action === 'delete'): ?>
                <div class="form-card">
                    <h2>
                        <span class="material-icons" aria-hidden="true">delete</span>
                        Confirm User Deletion
                    </h2>

                    <div class="warning-banner">
                        <span class="material-icons" aria-hidden="true">warning</span>
                        <div>
                            You are about to permanently delete the following user. This action cannot be undone.
                        </div>
                    </div>

                    <dl class="delete-summary">
                        <dt>ID</dt>       <dd><?= htmlspecialchars($userToDelete['user_id']) ?></dd>
                        <dt>Email</dt>    <dd><?= htmlspecialchars($userToDelete['user_email']) ?></dd>
                        <dt>Username</dt> <dd><?= htmlspecialchars($userToDelete['user_username']) ?></dd>
                        <dt>Role</dt>     <dd><?= htmlspecialchars($userToDelete['user_role']) ?></dd>
                    </dl>

                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">

                        <div class="field">
                            <label for="admin_password">Enter your admin password to confirm</label>
                            <input type="password" id="admin_password" name="admin_password" required autofocus>
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn danger-solid"
                                    onclick="return confirm('Permanently delete this user?');">
                                <span class="material-icons" aria-hidden="true">delete_forever</span>
                                Delete User
                            </button>
                            <a href="users.php?section=users">Cancel</a>
                        </div>
                    </form>
                </div>

            <?php elseif ($action === 'reset_password'): ?>
                <div class="form-card">
                    <h2>
                        <span class="material-icons" aria-hidden="true">lock_reset</span>
                        Reset Password
                    </h2>

                    <p style="font-size: .875rem; color: var(--muted); margin: 0 0 16px;">
                        Resetting password for <strong><?= htmlspecialchars($user['user_email']) ?></strong>
                    </p>

                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">

                        <div class="field">
                            <label for="new_password">New Password</label>
                            <input type="password" id="new_password" name="new_password" minlength="8" required>
                        </div>

                        <div class="field">
                            <label for="confirm_password">Confirm New Password</label>
                            <input type="password" id="confirm_password" name="confirm_password" minlength="8" required>
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn">
                                <span class="material-icons" aria-hidden="true">lock_reset</span>
                                Reset Password
                            </button>
                            <a href="users.php?section=users">Cancel</a>
                        </div>
                    </form>
                </div>

            <?php else: ?>
                <div class="toolbar">
                    <a class="btn" href="users.php?section=users&action=create">
                        <span class="material-icons" aria-hidden="true">person_add</span>
                        Add User
                    </a>
                </div>

                <p class="results-count">
                    <?= count($users) ?> user<?= count($users) === 1 ? '' : 's' ?> total
                </p>

                <div class="card">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Email</th>
                                <th>Username</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th>Created At</th>
                                <th style="text-align: right;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($users)): ?>
                                <tr class="empty-row">
                                    <td colspan="7">No users yet. Add one to get started.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($users as $u): ?>
                                    <tr>
                                        <td class="mono"><?= htmlspecialchars($u['user_id']) ?></td>
                                        <td><?= htmlspecialchars($u['user_email']) ?></td>
                                        <td><?= htmlspecialchars($u['user_username']) ?></td>
                                        <td>
                                            <span class="badge muted"><?= htmlspecialchars($u['user_role']) ?></span>
                                        </td>
                                        <td>
                                            <?php if ($u['user_verified']): ?>
                                                <span class="badge success">Verified</span>
                                            <?php else: ?>
                                                <span class="badge danger">Unverified</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="nowrap"><?= htmlspecialchars($u['user_created_at']) ?></td>
                                        <td>
                                            <div class="actions-cell">
                                                <a href="users.php?section=users&action=update&id=<?= $u['user_id'] ?>" class="btn secondary small">
                                                    <span class="material-icons" aria-hidden="true">edit</span>
                                                    Edit
                                                </a>
                                                <a href="users.php?section=users&action=reset_password&id=<?= $u['user_id'] ?>" class="btn secondary small">
                                                    <span class="material-icons" aria-hidden="true">lock_reset</span>
                                                    Reset
                                                </a>
                                                <?php if ($u['user_verified']): ?>
                                                    <a href="users.php?section=users&action=unverify&id=<?= $u['user_id'] ?>" class="btn secondary small"
                                                       onclick="return confirm('Unverify this user?');">
                                                        <span class="material-icons" aria-hidden="true">remove_moderator</span>
                                                        Unverify
                                                    </a>
                                                <?php else: ?>
                                                    <a href="users.php?section=users&action=verify&id=<?= $u['user_id'] ?>" class="btn secondary small"
                                                       onclick="return confirm('Verify this user?');">
                                                        <span class="material-icons" aria-hidden="true">verified_user</span>
                                                        Verify
                                                    </a>
                                                <?php endif; ?>
                                                <a href="users.php?section=users&action=delete&id=<?= $u['user_id'] ?>" class="btn danger small">
                                                    <span class="material-icons" aria-hidden="true">delete</span>
                                                    Delete
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

        <?php endif; ?>

        <!--RESET REQUESTS SECTION-->
        <?php if ($section === 'reset_requests'): ?>

            <p class="results-count">
                <?= count($resetRequests) ?> request<?= count($resetRequests) === 1 ? '' : 's' ?> total
            </p>

            <div class="card">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Username</th>
                            <th>Email</th>
                            <th>Status</th>
                            <th>Requested At</th>
                            <th>Resolved At</th>
                            <th style="text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($resetRequests)): ?>
                            <tr class="empty-row">
                                <td colspan="7">No password reset requests.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($resetRequests as $request): ?>
                                <tr>
                                    <td class="mono"><?= htmlspecialchars($request['reset_request_id']) ?></td>
                                    <td><?= htmlspecialchars($request['user_username'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($request['user_email'] ?? '-') ?></td>
                                    <td>
                                        <?php if ($request['reset_request_status'] === 'pending'): ?>
                                            <span class="badge warning">Pending</span>
                                        <?php else: ?>
                                            <span class="badge success">Done</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="nowrap"><?= htmlspecialchars($request['reset_request_created_at']) ?></td>
                                    <td class="nowrap">
                                        <?= $request['reset_request_resolved_at']
                                            ? htmlspecialchars($request['reset_request_resolved_at'])
                                            : '—' ?>
                                    </td>
                                    <td>
                                        <div class="actions-cell">
                                            <?php if ($request['reset_request_status'] === 'pending'): ?>
                                                <a href="users.php?section=users&action=reset_password&id=<?= (int) $request['user_id'] ?>" class="btn secondary small">
                                                    <span class="material-icons" aria-hidden="true">lock_reset</span>
                                                    Reset Password
                                                </a>
                                                <a href="users.php?section=reset_requests&action=dismiss&id=<?= (int) $request['reset_request_id'] ?>" class="btn danger small"
                                                   onclick="return confirm('Dismiss this reset request without changing the password?');">
                                                    <span class="material-icons" aria-hidden="true">close</span>
                                                    Dismiss
                                                </a>
                                            <?php else: ?>
                                                <span style="color: var(--muted);">—</span>
                                            <?php endif; ?>
                                        </div>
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