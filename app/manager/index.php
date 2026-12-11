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
        }

        .app-bar form { margin: 0; }

        button {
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
            transition: opacity .15s ease;
        }

        button:hover { opacity: .9; }
        button:focus-visible { outline: 2px solid var(--primary); outline-offset: 2px; }

        button .material-icons { font-size: 18px; }

        main {
            max-width: 960px;
            margin: 0 auto;
            padding: 24px 20px 48px;
        }

        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
            gap: 16px;
        }

        .card {
            display: block;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: 20px;
            text-decoration: none;
            color: inherit;
            box-shadow: var(--shadow);
            transition: transform .15s ease, box-shadow .15s ease;
        }

        .card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(0,0,0,.12);
        }

        .card:focus-visible {
            outline: 2px solid var(--primary);
            outline-offset: 2px;
        }

        .card .material-icons {
            font-size: 28px;
            color: var(--primary);
            margin-bottom: 12px;
        }

        .card h2 {
            font-size: 1rem;
            font-weight: 500;
            margin: 0 0 4px;
        }

        .card p {
            font-size: .875rem;
            color: var(--muted);
            margin: 0;
        }
    </style>
</head>
<body>
    <header class="app-bar">
        <h1>Manager Dashboard</h1>
        <form method="POST" action="../../auth/signout.php">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <button type="submit">
                <span class="material-icons" aria-hidden="true">logout</span>
                Sign Out
            </button>
        </form>
    </header>

    <main>
        <div class="grid">
            <a class="card" href="faculty/index.php">
                <span class="material-icons" aria-hidden="true">groups</span>
                <h2>Faculty</h2>
                <p>Add, edit, and manage faculty accounts.</p>
            </a>
            <a class="card" href="students/index.php">
                <span class="material-icons" aria-hidden="true">school</span>
                <h2>Students</h2>
                <p>Add, edit, and manage student accounts.</p>
            </a>
            <a class="card" href="curriculum/index.php">
                <span class="material-icons" aria-hidden="true">account_tree</span>
                <h2>Curriculum</h2>
                <p>Organize programs and curriculum structure.</p>
            </a>
            <a class="card" href="subjects/index.php">
                <span class="material-icons" aria-hidden="true">menu_book</span>
                <h2>Subjects</h2>
                <p>Manage subject listings and details.</p>
            </a>
        </div>
    </main>
</body>
</html>