<?php

require '../../config/config.php';

requireRole('manager');
requireCsrfToken();

$action = $_GET['action'] ?? '';

// Fetch books
$stmt = $pdo->query("SELECT * FROM books ORDER BY book_id DESC");
$books = $stmt->fetchAll();

// Create Book
if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $title    = trim($_POST['book_title'] ?? '');
    $author   = trim($_POST['book_author'] ?? '');
    $category = trim($_POST['book_category'] ?? '');

    if ($title !== '' && $author !== '' && $category !== '') {
        $stmt = $pdo->prepare("INSERT INTO books (book_title, book_author, book_category) VALUES (?, ?, ?)");
        $stmt->execute([$title, $author, $category]);

        if (isset($_SESSION['user_id'])) {
            logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'add-book', 'success');
        }

        $_SESSION['alert'] = 'Book added successfully.';
        header('Location: books.php');
        exit;
    }
}

// Update Book
if ($action === 'update') {
    $bookId = (int) ($_GET['id'] ?? 0);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $title    = trim($_POST['book_title'] ?? '');
        $author   = trim($_POST['book_author'] ?? '');
        $category = trim($_POST['book_category'] ?? '');

        $stmt = $pdo->prepare("UPDATE books SET book_title = ?, book_author = ?, book_category = ? WHERE book_id = ?");
        $stmt->execute([$title, $author, $category, $bookId]);

        if (isset($_SESSION['user_id'])) {
            logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'update-book', 'success');
        }

        $_SESSION['alert'] = 'Book updated successfully.';
        header('Location: books.php');
        exit;
    }

    $stmt = $pdo->prepare("SELECT * FROM books WHERE book_id = ?");
    $stmt->execute([$bookId]);
    $book = $stmt->fetch();

    if (!$book) {
        die('Book not found.');
    }
}

// Delete Book
if ($action === 'delete') {
    $bookId = (int) ($_GET['id'] ?? 0);
    
    $stmt = $pdo->prepare("DELETE FROM books WHERE book_id = ?");
    $stmt->execute([$bookId]);
    
    $_SESSION['alert'] = 'Book deleted successfully.';
    header('Location: books.php');
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Books - Library System</title>
</head>
<body>
    <h1>Books</h1>
    <nav>
        <a href="index.php">Dashboard</a> |
        <a href="students.php">Students</a> |
        <a href="borrow.php">Borrow</a>
    </nav>
    <hr>

    <?php if ($action === 'create'): ?>
        <h3>Add Book</h3>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <p>
                <label>Title:</label><br>
                <input type="text" name="book_title" required>
            </p>
            <p>
                <label>Author:</label><br>
                <input type="text" name="book_author" required>
            </p>
            <p>
                <label>Category:</label><br>
                <input type="text" name="book_category" required>
            </p>
            <button type="submit">Save</button>
            <a href="books.php">Cancel</a>
        </form>

    <?php elseif ($action === 'update'): ?>
        <h3>Update Book</h3>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <p>
                <label>Title:</label><br>
                <input type="text" name="book_title" value="<?= htmlspecialchars($book['book_title']) ?>" required>
            </p>
            <p>
                <label>Author:</label><br>
                <input type="text" name="book_author" value="<?= htmlspecialchars($book['book_author']) ?>" required>
            </p>
            <p>
                <label>Category:</label><br>
                <input type="text" name="book_category" value="<?= htmlspecialchars($book['book_category']) ?>" required>
            </p>
            <button type="submit">Update</button>
            <a href="books.php">Cancel</a>
        </form>

    <?php else: ?>
        <p><a href="books.php?action=create">Add Book</a></p>
        <table border="1" cellpadding="8">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Title</th>
                    <th>Author</th>
                    <th>Category</th>
                    <th>Created At</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($books as $book): ?>
                    <tr>
                        <td><?= htmlspecialchars($book['book_id']) ?></td>
                        <td><?= htmlspecialchars($book['book_title']) ?></td>
                        <td><?= htmlspecialchars($book['book_author']) ?></td>
                        <td><?= htmlspecialchars($book['book_category']) ?></td>
                        <td><?= htmlspecialchars($book['book_created_at']) ?></td>
                        <td>
                            <a href="books.php?action=update&id=<?= $book['book_id'] ?>">Edit</a> |
                            <a href="books.php?action=delete&id=<?= $book['book_id'] ?>" onclick="return confirm('Delete this book?');">Delete</a>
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