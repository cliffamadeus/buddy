<?php

require '../../config/config.php';

requireRole('manager');
requireCsrfToken();

$action = $_GET['action'] ?? '';
$subjectId = (int) ($_GET['id'] ?? 0);

// Fetch all subjects
$stmt = $pdo->query("SELECT * FROM subjects ORDER BY subject_code ASC");
$subjects = $stmt->fetchAll();

// Fetch all subjects for the prerequisites dropdown
$allSubjects = $subjects; 

// CREATE Subject
if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $code  = trim($_POST['subject_code'] ?? '');
    $title = trim($_POST['subject_title'] ?? '');
    $lec   = (float) ($_POST['subject_lec_hours'] ?? 0);
    $lab   = (float) ($_POST['subject_lab_hours'] ?? 0);
    $units = (float) ($_POST['subject_units'] ?? 0);
    $preReqs = $_POST['pre_reqs'] ?? [];

    if ($code !== '' && $title !== '') {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("INSERT INTO subjects (subject_code, subject_title, subject_lec_hours, subject_lab_hours, subject_units) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$code, $title, $lec, $lab, $units]);
            $newSubjectId = (int) $pdo->lastInsertId();

            if (!empty($preReqs)) {
                $stmt = $pdo->prepare("INSERT INTO subject_prerequisites (subject_id, prerequisite_subject_id) VALUES (?, ?)");
                foreach ($preReqs as $preReqId) {
                    $stmt->execute([$newSubjectId, (int)$preReqId]);
                }
            }
            $pdo->commit();
            logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'create-subject-ID-' . $newSubjectId, 'success');
            $_SESSION['alert'] = 'Subject created successfully.';
            header('Location: subjects.php');
            exit;
        } catch (PDOException $e) {
            $pdo->rollBack();
            $_SESSION['alert'] = ($e->errorInfo[1] === 1062) ? 'Subject code already exists.' : 'Error creating subject.';
            header('Location: subjects.php?action=create');
            exit;
        }
    }
}

// UPDATE Subject
if ($action === 'update' && $subjectId > 0) {
    $stmt = $pdo->prepare("SELECT * FROM subjects WHERE subject_id = ?");
    $stmt->execute([$subjectId]);
    $editSubject = $stmt->fetch();

    $stmt = $pdo->prepare("SELECT prerequisite_subject_id FROM subject_prerequisites WHERE subject_id = ?");
    $stmt->execute([$subjectId]);
    $currentPreReqs = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $code  = trim($_POST['subject_code'] ?? '');
        $title = trim($_POST['subject_title'] ?? '');
        $lec   = (float) ($_POST['subject_lec_hours'] ?? 0);
        $lab   = (float) ($_POST['subject_lab_hours'] ?? 0);
        $units = (float) ($_POST['subject_units'] ?? 0);
        $preReqs = $_POST['pre_reqs'] ?? [];

        if ($code !== '' && $title !== '') {
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare("UPDATE subjects SET subject_code = ?, subject_title = ?, subject_lec_hours = ?, subject_lab_hours = ?, subject_units = ? WHERE subject_id = ?");
                $stmt->execute([$code, $title, $lec, $lab, $units, $subjectId]);

                $stmt = $pdo->prepare("DELETE FROM subject_prerequisites WHERE subject_id = ?");
                $stmt->execute([$subjectId]);

                if (!empty($preReqs)) {
                    $stmt = $pdo->prepare("INSERT INTO subject_prerequisites (subject_id, prerequisite_subject_id) VALUES (?, ?)");
                    foreach ($preReqs as $preReqId) {
                        $stmt->execute([$subjectId, (int)$preReqId]);
                    }
                }
                $pdo->commit();
                logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'update-subject-ID-' . $subjectId, 'success');
                $_SESSION['alert'] = 'Subject updated successfully.';
                header('Location: subjects.php');
                exit;
            } catch (PDOException $e) {
                $pdo->rollBack();
                $_SESSION['alert'] = 'Error updating subject.';
                header("Location: subjects.php?action=update&id=$subjectId");
                exit;
            }
        }
    }
}

// DELETE Subject
if ($action === 'delete' && $subjectId > 0) {
    $stmt = $pdo->prepare("DELETE FROM subjects WHERE subject_id = ?");
    $stmt->execute([$subjectId]);
    logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'delete-subject-ID-' . $subjectId, 'success');
    $_SESSION['alert'] = 'Subject deleted successfully.';
    header('Location: subjects.php');
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Subjects - Library System</title>
</head>
<body>
    <h1>Subjects</h1>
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

    <?php if ($action === 'create' || $action === 'update'): ?>
        <h2><?= $action === 'create' ? 'Add Subject' : 'Update Subject' ?></h2>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <p>
                <label>Subject Code</label><br>
                <input type="text" name="subject_code" value="<?= $action === 'update' ? htmlspecialchars($editSubject['subject_code']) : '' ?>" required>
            </p>
            <p>
                <label>Descriptive Title</label><br>
                <input type="text" name="subject_title" value="<?= $action === 'update' ? htmlspecialchars($editSubject['subject_title']) : '' ?>" required>
            </p>
            <p>
                <label>Lec Hours</label><br>
                <input type="number" step="0.1" name="subject_lec_hours" value="<?= $action === 'update' ? htmlspecialchars($editSubject['subject_lec_hours']) : '0.0' ?>" required>
            </p>
            <p>
                <label>Lab Hours</label><br>
                <input type="number" step="0.1" name="subject_lab_hours" value="<?= $action === 'update' ? htmlspecialchars($editSubject['subject_lab_hours']) : '0.0' ?>" required>
            </p>
            <p>
                <label>Units</label><br>
                <input type="number" step="0.1" name="subject_units" value="<?= $action === 'update' ? htmlspecialchars($editSubject['subject_units']) : '3.0' ?>" required>
            </p>
            <p>
                <label>Pre-Requisites (Hold Ctrl/Cmd to select multiple)</label><br>
                <select name="pre_reqs[]" multiple size="5" style="width: 100%; max-width: 300px;">
                    <?php foreach ($allSubjects as $sub): 
                        // Skip current subject in update mode
                        if ($action === 'update' && $sub['subject_id'] == $subjectId) continue;
                        $selected = ($action === 'update' && in_array($sub['subject_id'], $currentPreReqs)) ? 'selected' : '';
                    ?>
                        <option value="<?= $sub['subject_id'] ?>" <?= $selected ?>>
                            <?= htmlspecialchars($sub['subject_code'] . ' - ' . $sub['subject_title']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </p>
            <button type="submit">Save</button>
            <a href="subjects.php">Cancel</a>
        </form>

    <?php else: ?>
        <p><a href="subjects.php?action=create">Add Subject</a></p>
        <table border="1" cellpadding="8">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Descriptive Title</th>
                    <th>Lec</th>
                    <th>Lab</th>
                    <th>Units</th>
                    <th>Pre-Req</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($subjects as $subject): ?>
                    <tr>
                        <td><?= htmlspecialchars($subject['subject_code']) ?></td>
                        <td><?= htmlspecialchars($subject['subject_title']) ?></td>
                        <td><?= htmlspecialchars($subject['subject_lec_hours']) ?></td>
                        <td><?= htmlspecialchars($subject['subject_lab_hours']) ?></td>
                        <td><?= htmlspecialchars($subject['subject_units']) ?></td>
                        <td>
                            <?php
                            // Fetch pre-reqs for this subject
                            $stmtReq = $pdo->prepare("
                                SELECT s.subject_code 
                                FROM subject_prerequisites sp
                                JOIN subjects s ON sp.prerequisite_subject_id = s.subject_id
                                WHERE sp.subject_id = ?
                            ");
                            $stmtReq->execute([$subject['subject_id']]);
                            $reqs = $stmtReq->fetchAll(PDO::FETCH_COLUMN);
                            echo htmlspecialchars(implode(', ', $reqs) ?: 'None');
                            ?>
                        </td>
                        <td>
                            <a href="subjects.php?action=update&id=<?= $subject['subject_id'] ?>">Edit</a> |
                            <a href="subjects.php?action=delete&id=<?= $subject['subject_id'] ?>" onclick="return confirm('Delete this subject?');">Delete</a>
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