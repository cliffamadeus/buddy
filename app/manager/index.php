<?php

require '../../config/config.php';

requireRole('manager');
requireCsrfToken();

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manager Dashboard</title>
</head>
<body>
    <form method="POST" action="../../auth/signout.php">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
        <button type="submit">Sign Out</button>
    </form>

    <h1>Manager Dashboard</h1>

    <nav>
        <ul>
            <li><a href="faculty/index.php">Manage Faculty</a></li>
            <li><a href="students/index.php">Manage Students</a></li>
            <li><a href="curriculum/index.php">Manage Curriculum</a></li>
            <li><a href="subjects/index.php">Manage Subjects</a></li>
        </ul>
    </nav>
</body>
</html>