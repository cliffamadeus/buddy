<?php

require '../../config/config.php';

requireRole('manager');
requireCsrfToken();

$action = $_GET['action'] ?? '';

// Fetch dropdown lists
$stmt = $pdo->query("SELECT student_id, student_first_name, student_last_name FROM students ORDER BY student_last_name, student_first_name");
$students = $stmt->fetchAll();

$stmt = $pdo->query("SELECT book_id, book_title, book_author FROM books ORDER BY book_title");
$books = $stmt->fetchAll();

// Fetch records
$stmt = $pdo->query("
    SELECT 
        borrow_transactions.borrow_id, borrow_transactions.borrow_date, 
        borrow_transactions.borrow_due_date, borrow_transactions.borrow_return_date,
        students.student_first_name, students.student_last_name,
        books.book_title, books.book_author
    FROM borrow_transactions
    INNER JOIN students ON borrow_transactions.student_id = students.student_id
    INNER JOIN books ON borrow_transactions.book_id = books.book_id
    ORDER BY borrow_transactions.borrow_id DESC
");
$borrowRecords = $stmt->fetchAll();

// Borrow a book
if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $studentId = (int) ($_POST['student_id'] ?? 0);
    $bookId    = (int) ($_POST['book_id'] ?? 0);
    $dueDate   = $_POST['borrow_due_date'] ?? '';

    if ($studentId > 0 && $bookId > 0 && $dueDate !== '') {
        // Check if student has unreturned book
        $stmt = $pdo->prepare("SELECT borrow_id FROM borrow_transactions WHERE student_id = ? AND borrow_return_date IS NULL LIMIT 1");
        $stmt->execute([$studentId]);
        
        if ($stmt->fetch()) {
            $_SESSION['alert'] = 'This student cannot borrow another book because a previous book has not been returned.';
        } else {
            // Check if book is borrowed
            $stmt = $pdo->prepare("SELECT borrow_id FROM borrow_transactions WHERE book_id = ? AND borrow_return_date IS NULL LIMIT 1");
            $stmt->execute([$bookId]);

            if ($stmt->fetch()) {
                $_SESSION['alert'] = 'This book cannot be borrowed because it has not been returned.';
            } else {
                // Create record
                $stmt = $pdo->prepare("INSERT INTO borrow_transactions (student_id, book_id, borrow_due_date) VALUES (?, ?, ?)");
                $stmt->execute([$studentId, $bookId, $dueDate]);

                if (isset($_SESSION['user_id'])) {
                    logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'borrow-book', 'success');
                }
                $_SESSION['alert'] = 'Book borrowed successfully.';
            }
        }
        header('Location: borrow.php');
        exit;
    }
    $_SESSION['alert'] = 'Please select a student, book, and due date.';
}

// Return a book
if ($action === 'return') {
    $borrowId = (int) ($_GET['id'] ?? 0);
    $stmt = $pdo->prepare("UPDATE borrow_transactions SET borrow_return_date = CURRENT_TIMESTAMP WHERE borrow_id = ?");
    $stmt->execute([$borrowId]);

    $_SESSION['alert'] = 'Book returned successfully.';
    header('Location: borrow.php');
    exit;
}

// Delete record
if ($action === 'delete') {
    $borrowId = (int) ($_GET['id'] ?? 0);
    $stmt = $pdo->prepare("DELETE FROM borrow_transactions WHERE borrow_id = ?");
    $stmt->execute([$borrowId]);

    $_SESSION['alert'] = 'Borrow record deleted.';
    header('Location: borrow.php');
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Borrow - Library System</title>
</head>
<body>
    <h1>Borrowings</h1>
    <nav>
        <a href="index.php">Dashboard</a> |
        <a href="students.php">Students</a> |
        <a href="books.php">Books</a>
    </nav>
    <hr>

    <?php if ($action === 'create'): ?>
        <h3>Borrow a Book</h3>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            
            <p>
                <label>Student:</label><br>
                <select name="student_id" required>
                    <option value="">-- Select Student --</option>
                    <?php foreach ($students as $student): ?>
                        <option value="<?= $student['student_id'] ?>">
                            <?= htmlspecialchars($student['student_first_name'] . ' ' . $student['student_last_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </p>

            <p>
                <label>Book:</label><br>
                <select name="book_id" required>
                    <option value="">-- Select Book --</option>
                    <?php foreach ($books as $book): ?>
                        <option value="<?= $book['book_id'] ?>">
                            <?= htmlspecialchars($book['book_title'] . ' - ' . $book['book_author']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </p>

            <p>
                <label>Due Date:</label><br>
                <input type="date" name="borrow_due_date" min="<?= date('Y-m-d') ?>" required>
            </p>
            
            <button type="submit">Borrow</button>
            <a href="borrow.php">Cancel</a>
        </form>

    <?php else: ?>
        <p><a href="borrow.php?action=create">Borrow a Book</a></p>
        <table border="1" cellpadding="8">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Student</th>
                    <th>Book</th>
                    <th>Borrow Date</th>
                    <th>Due Date</th>
                    <th>Return Date</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($borrowRecords as $borrow): ?>
                    <tr>
                        <td><?= htmlspecialchars($borrow['borrow_id']) ?></td>
                        <td><?= htmlspecialchars($borrow['student_first_name'] . ' ' . $borrow['student_last_name']) ?></td>
                        <td><?= htmlspecialchars($borrow['book_title'] . ' - ' . $borrow['book_author']) ?></td>
                        <td><?= htmlspecialchars($borrow['borrow_date']) ?></td>
                        <td>
                            <?php
                            $today   = new DateTime();
                            $dueDate = new DateTime($borrow['borrow_due_date']);
                            if (empty($borrow['borrow_return_date']) && $dueDate < $today) {
                                $daysOverdue = $today->diff($dueDate)->days;
                                echo '<strong style="color: red;">Overdue by ' . $daysOverdue . ' day(s)</strong>';
                            } else {
                                echo htmlspecialchars($borrow['borrow_due_date']);
                            }
                            ?>
                        </td>
                        <td><?= $borrow['borrow_return_date'] ? htmlspecialchars($borrow['borrow_return_date']) : 'Not returned' ?></td>
                        <td><?= $borrow['borrow_return_date'] ? 'Returned' : 'Borrowed' ?></td>
                        <td>
                            <?php if (!$borrow['borrow_return_date']): ?>
                                <a href="borrow.php?action=return&id=<?= $borrow['borrow_id'] ?>" onclick="return confirm('Mark this book as returned?');">Return</a> |
                            <?php endif; ?>
                            <a href="borrow.php?action=delete&id=<?= $borrow['borrow_id'] ?>" onclick="return confirm('Delete this borrow record?');">Delete</a>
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