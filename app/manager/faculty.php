<?php

require '../../config/config.php';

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
    header('Location: faculties.php');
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
    
    // Verify Manager Password
    $stmt = $pdo->prepare("SELECT user_password FROM users WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $manager = $stmt->fetch();

    if (!$manager || !password_verify($password, $manager['user_password'])) {
        $_SESSION['alert'] = 'Incorrect password. Deletion cancelled.';
        header("Location: faculty.php?id=$facultyId&action=delete");
        exit;
    }

    try {
        // Delete faculty (Users table will cascade if FK is set to ON DELETE CASCADE)
        $stmt = $pdo->prepare("DELETE FROM faculty WHERE faculty_id = ?");
        $stmt->execute([$facultyId]);

        logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'delete-faculty-ID-' . $facultyId, 'success');
        $_SESSION['alert'] = 'Faculty and user records deleted successfully.';
        header('Location: faculties.php');
        exit;
    } catch (PDOException $e) {
        $_SESSION['alert'] = 'Error deleting faculty: ' . $e->getMessage();
        header("Location: faculty.php?id=$facultyId&action=delete");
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

    if ($schoolId !== '' && $firstName !== '' && $lastName !== '' && $department !== '' && $schoolYear !== '') {
        $pdo->beginTransaction();
        try {
            // 1. Update faculty details
            $stmt = $pdo->prepare("
                UPDATE faculty 
                SET faculty_school_id = ?, faculty_first_name = ?, faculty_last_name = ?, faculty_department = ?, faculty_status = ?, faculty_school_year = ? 
                WHERE faculty_id = ?
            ");
            $stmt->execute([$schoolId, $firstName, $lastName, $department, $status, $schoolYear, $facultyId]);

            // 2. Update specializations (Delete existing, then insert new)
            $stmt = $pdo->prepare("DELETE FROM faculty_specializations WHERE faculty_id = ?");
            $stmt->execute([$facultyId]);

            if (!empty($specIds)) {
                $stmt = $pdo->prepare("INSERT INTO faculty_specializations (faculty_id, specialization_id) VALUES (?, ?)");
                foreach ($specIds as $specId) {
                    $stmt->execute([$facultyId, (int)$specId]);
                }
            }

            $pdo->commit();

            // Log Success
            if (isset($_SESSION['user_id'])) {
                logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'update-faculty-ID-' . $facultyId, 'success');
            }

            $_SESSION['alert'] = 'Faculty updated successfully.';
            header("Location: faculty.php?id=$facultyId");
            exit;

        } catch (PDOException $e) {
            $pdo->rollBack();
            $_SESSION['alert'] = 'Error updating faculty: ' . $e->getMessage();
            header("Location: faculty.php?action=update&id=$facultyId");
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
    <title>Faculty Profile - Library System</title>
</head>
<body>
    <h1>Faculty Profile</h1>
    <nav>
        <a href="index.php">Dashboard</a> |
        <a href="students.php">Students</a> |
        <a href="faculties.php">Faculties List</a> |
        <a href="books.php">Books</a> |
        <a href="borrow.php">Borrow</a>
    </nav>
    <hr>

    <?php if ($action === 'delete'): ?>
        <!-- DELETE CONFIRMATION VIEW -->
        <h2>Delete Faculty</h2>
        <p style="color: red; font-weight: bold;">
            Warning: This will permanently delete the faculty member (<strong><?= htmlspecialchars($faculty['faculty_first_name'] . ' ' . $faculty['faculty_last_name']) ?></strong>) and their linked user account.
        </p>
        
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <p>
                <label>Enter Manager Password to Confirm:</label><br>
                <input type="password" name="manager_password" required>
            </p>
            <button type="submit" onclick="return confirm('Are you absolutely sure you want to delete this faculty?');">Confirm Delete</button>
            <a href="faculty.php?id=<?= $facultyId ?>">Cancel</a>
        </form>

    <?php elseif ($action === 'update'): ?>
        <!-- UPDATE FORM VIEW -->
        <h2>Update Faculty</h2>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <p>
                <label>School ID</label><br>
                <input type="text" name="faculty_school_id" value="<?= htmlspecialchars($faculty['faculty_school_id']) ?>" required>
            </p>
            <p>
                <label>First Name</label><br>
                <input type="text" name="faculty_first_name" value="<?= htmlspecialchars($faculty['faculty_first_name']) ?>" required>
            </p>
            <p>
                <label>Last Name</label><br>
                <input type="text" name="faculty_last_name" value="<?= htmlspecialchars($faculty['faculty_last_name']) ?>" required>
            </p>
            <p>
                <label>Department</label><br>
                <input type="text" name="faculty_department" value="<?= htmlspecialchars($faculty['faculty_department']) ?>" required>
            </p>
            <p>
                <label>Status</label><br>
                <select name="faculty_status" required>
                    <option value="regular" <?= $faculty['faculty_status'] === 'regular' ? 'selected' : '' ?>>Regular</option>
                    <option value="contract of service" <?= $faculty['faculty_status'] === 'contract of service' ? 'selected' : '' ?>>Contract of Service</option>
                </select>
            </p>
            <p>
                <label>School Year</label><br>
                <input type="text" name="faculty_school_year" value="<?= htmlspecialchars($faculty['faculty_school_year']) ?>" required>
            </p>
            <p>
                <label>Specializations (Hold Ctrl/Cmd to select multiple)</label><br>
                <select name="specializations[]" multiple size="5" style="width: 100%; max-width: 300px;">
                    <?php foreach ($allSpecializations as $spec): ?>
                        <option value="<?= $spec['specialization_id'] ?>" <?= in_array($spec['specialization_id'], $currentSpecIds) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($spec['specialization_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </p>
            <button type="submit">Update</button>
            <a href="faculty.php?id=<?= $facultyId ?>">Cancel</a>
        </form>

    <?php else: ?>
        <!-- READ-ONLY PROFILE VIEW -->
        <h2><?= htmlspecialchars($faculty['faculty_first_name'] . ' ' . $faculty['faculty_last_name']) ?></h2>

        <table border="1" cellpadding="8">
            <tbody>
                <tr>
                    <th>School ID</th>
                    <td><?= htmlspecialchars($faculty['faculty_school_id']) ?></td>
                </tr>
                <tr>
                    <th>Department</th>
                    <td><?= htmlspecialchars($faculty['faculty_department']) ?></td>
                </tr>
                <tr>
                    <th>Status</th>
                    <td><?= htmlspecialchars(ucwords($faculty['faculty_status'])) ?></td>
                </tr>
                <tr>
                    <th>School Year</th>
                    <td><?= htmlspecialchars($faculty['faculty_school_year']) ?></td>
                </tr>
                <tr>
                    <th>Specializations</th>
                    <td>
                        <?php 
                        if (empty($currentSpecIds)) {
                            echo "None assigned";
                        } else {
                            $placeholders = implode(',', array_fill(0, count($currentSpecIds), '?'));
                            $stmt = $pdo->prepare("SELECT specialization_name FROM specializations WHERE specialization_id IN ($placeholders)");
                            $stmt->execute($currentSpecIds);
                            $assignedSpecs = $stmt->fetchAll(PDO::FETCH_COLUMN);
                            echo htmlspecialchars(implode(', ', $assignedSpecs));
                        }
                        ?>
                    </td>
                </tr>
                <tr>
                    <th>Registered On</th>
                    <td><?= htmlspecialchars($faculty['faculty_created_at']) ?></td>
                </tr>
            </tbody>
        </table>

        <br>
        <p>
            <a href="faculty.php?action=update&id=<?= $facultyId ?>">Edit Faculty Details</a> | 
            <a href="faculty.php?action=delete&id=<?= $facultyId ?>" style="color: red;">Delete Faculty</a>
        </p>
    <?php endif; ?>

    <?php if (isset($_SESSION['alert'])): ?>
        <script>alert(<?= json_encode($_SESSION['alert']) ?>);</script>
        <?php unset($_SESSION['alert']); ?>
    <?php endif; ?>
</body>
</html>