<?php

require '../../config/config.php';

requireRole('manager');
requireCsrfToken();

$action = $_GET['action'] ?? '';
$curriculumId = (int) ($_GET['id'] ?? 0);

// Fetch all curriculums
$stmt = $pdo->query("SELECT * FROM curriculums ORDER BY curriculum_name ASC");
$curriculums = $stmt->fetchAll();

// CREATE Curriculum
if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['curriculum_name'] ?? '');
    if ($name !== '') {
        $stmt = $pdo->prepare("INSERT INTO curriculums (curriculum_name) VALUES (?)");
        $stmt->execute([$name]);
        $newId = (int) $pdo->lastInsertId();
        
        logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'create-curriculum-ID-' . $newId, 'success');
        $_SESSION['alert'] = 'Curriculum created successfully.';
        // Redirect straight to the curriculum view to add subjects
        header("Location: curriculum.php?id=$newId");
        exit;
    }
}

// DELETE Curriculum
if ($action === 'delete' && $curriculumId > 0) {
    $stmt = $pdo->prepare("DELETE FROM curriculums WHERE curriculum_id = ?");
    $stmt->execute([$curriculumId]);
    logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'delete-curriculum-ID-' . $curriculumId, 'success');
    $_SESSION['alert'] = 'Curriculum deleted successfully.';
    header('Location: curriculums.php');
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Curriculums - Library System</title>
</head>
<body>
    <h1>Curriculums</h1>
    <nav>
        <a href="index.php">Dashboard</a> |
        <a href="students.php">Students</a> |
        <a href="faculties.php">Faculties</a> |
        <a href="books.php">Books</a> |
        <a href="borrow.php">Borrow</a> |
        <a href="subjects.php">Subjects</a> |
        <a href="curriculums.php">Curriculums</a>
    </nav>
    <hr>

    <?php if ($action === 'create'): ?>
        <h2>Add Curriculum</h2>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <p>
                <label>Curriculum Name</label><br>
                <input type="text" name="curriculum_name" placeholder="e.g., BSIT 2026-2027" required>
            </p>
            <button type="submit">Create</button>
            <a href="curriculums.php">Cancel</a>
        </form>

    <?php else: ?>
        <p><a href="curriculums.php?action=create">Add Curriculum</a></p>
        <table border="1" cellpadding="8">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Curriculum Name</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($curriculums as $curr): ?>
                    <tr>
                        <td><?= htmlspecialchars($curr['curriculum_id']) ?></td>
                        <td><?= htmlspecialchars($curr['curriculum_name']) ?></td>
                        <td>
                            <a href="curriculum.php?id=<?= $curr['curriculum_id'] ?>">Manage Subjects</a> |
                            <a href="curriculums.php?action=delete&id=<?= $curr['curriculum_id'] ?>" onclick="return confirm('Delete this curriculum?');">Delete</a>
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