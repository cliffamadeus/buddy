<?php

require '../../config/config.php';

requireRole('admin');
requireCsrfToken();

// Determine current section
$section = $_GET['section'] ?? 'activity-logs';

// Filter for logs (all-time is default; specific dates optional)
$logFilter = $_GET['log_filter'] ?? 'all';
$logFrom   = $_GET['log_from'] ?? '';
$logTo     = $_GET['log_to'] ?? '';

// ---- Analytics ----

// Users by role
$roleCounts = [];
$stmt = $pdo->query("SELECT user_role, COUNT(*) AS c FROM users GROUP BY user_role");
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $roleCounts[$r['user_role']] = (int) $r['c'];
}
$totalUsers = array_sum($roleCounts);

// Active sessions count
$activeSessions = (int) $pdo->query("SELECT COUNT(*) FROM user_sessions WHERE session_end IS NULL")->fetchColumn();

// Activity log total
$totalLogs = (int) $pdo->query("SELECT COUNT(*) FROM activity_logs")->fetchColumn();

// Activity in last 7 days (always all-time view of recent activity)
$stmt = $pdo->query("
    SELECT DATE(activity_log_created_at) AS d, COUNT(*) AS c
    FROM activity_logs
    WHERE activity_log_created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
    GROUP BY DATE(activity_log_created_at)
    ORDER BY d ASC
");
$dailyRaw = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $dailyRaw[$r['d']] = (int) $r['c'];
}
$last7Days = [];
for ($i = 6; $i >= 0; $i--) {
    $day = date('Y-m-d', strtotime("-$i days"));
    $last7Days[$day] = $dailyRaw[$day] ?? 0;
}
$maxDaily = max(1, max($last7Days));

// Top 5 most active users
$stmt = $pdo->query("
    SELECT user_email, COUNT(*) AS c
    FROM activity_logs
    WHERE user_email IS NOT NULL AND user_email <> ''
    GROUP BY user_email
    ORDER BY c DESC
    LIMIT 5
");
$topUsers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ---- Section data ----

if ($section === 'activity-logs') {
    // Build filter clause
    $where = [];
    $params = [];

    if ($logFilter === 'today') {
        $where[] = "DATE(activity_log_created_at) = CURDATE()";
    } elseif ($logFilter === '7d') {
        $where[] = "activity_log_created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
    } elseif ($logFilter === '30d') {
        $where[] = "activity_log_created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
    } elseif ($logFilter === 'custom') {
        if ($logFrom !== '') { $where[] = "DATE(activity_log_created_at) >= ?"; $params[] = $logFrom; }
        if ($logTo !== '')   { $where[] = "DATE(activity_log_created_at) <= ?"; $params[] = $logTo; }
    }

    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $sql = "SELECT * FROM activity_logs $whereSql ORDER BY activity_log_created_at DESC LIMIT 100";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $activities = $stmt->fetchAll(PDO::FETCH_ASSOC);

} elseif ($section === 'user-sessions') {

    $stmt = $pdo->query("
        SELECT
            us.session_id,
            us.user_id,
            u.user_username,
            u.user_email,
            u.user_role,
            us.session_start,
            us.session_end,
            us.session_duration
        FROM user_sessions us
        INNER JOIN users u ON us.user_id = u.user_id
        WHERE us.session_end IS NULL
        ORDER BY us.session_start DESC
    ");
    $sessions = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function fmtDuration(int $seconds): string {
    $h = floor($seconds / 3600);
    $m = floor(($seconds % 3600) / 60);
    $s = $seconds % 60;
    return sprintf('%02d hr %02d min %02d sec', $h, $m, $s);
}

$roleColors = [
    'admin'   => '#5e35b1',
    'manager' => '#1565c0',
    'faculty' => '#2e7d32',
    'student' => '#e65100',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard</title>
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

        /* Stat grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }

        .stat-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            padding: 16px;
        }

        .stat-card .label {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: .75rem;
            font-weight: 600;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: .04em;
            margin-bottom: 6px;
        }

        .stat-card .label .material-icons { font-size: 16px; color: var(--primary); }

        .stat-card .value {
            font-size: 1.75rem;
            font-weight: 600;
            line-height: 1.2;
        }

        /* Analytics cards */
        .analytics-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }

        .card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            padding: 20px;
        }

        .card h2 {
            font-size: .875rem;
            font-weight: 600;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: .04em;
            margin: 0 0 16px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .card h2 .material-icons { font-size: 18px; color: var(--primary); }

        /* Role bars */
        .role-row {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 10px;
            font-size: .8125rem;
        }

        .role-row .role-name {
            flex: 0 0 80px;
            font-weight: 500;
            text-transform: capitalize;
        }

        .role-row .bar-track {
            flex: 1;
            height: 8px;
            background: var(--bg);
            border-radius: 999px;
            overflow: hidden;
        }

        .role-row .bar-fill { height: 100%; border-radius: 999px; }

        .role-row .role-count {
            flex: 0 0 40px;
            text-align: right;
            color: var(--muted);
            font-variant-numeric: tabular-nums;
        }

        /* Activity bars */
        .activity-bars {
            display: flex;
            align-items: flex-end;
            gap: 8px;
            height: 100px;
            padding-top: 8px;
        }

        .activity-bar-col {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 6px;
            height: 100%;
        }

        .activity-bar {
            flex: 1;
            width: 100%;
            display: flex;
            align-items: flex-end;
        }

        .activity-bar .fill {
            width: 100%;
            background: var(--primary);
            border-radius: 4px 4px 0 0;
            min-height: 2px;
        }

        .activity-bar-col .day { font-size: .6875rem; color: var(--muted); white-space: nowrap; }
        .activity-bar-col .count { font-size: .6875rem; font-weight: 600; }

        /* Top users */
        .top-list { list-style: none; margin: 0; padding: 0; }

        .top-list li {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 8px 0;
            border-bottom: 1px solid var(--border);
            font-size: .8125rem;
        }

        .top-list li:last-child { border-bottom: none; }

        .top-list .who {
            display: flex;
            align-items: center;
            gap: 8px;
            min-width: 0;
        }

        .top-list .who .material-icons { font-size: 18px; color: var(--muted); flex-shrink: 0; }

        .top-list .who span {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .top-list .count { font-weight: 600; color: var(--primary); flex-shrink: 0; }

        .empty-hint {
            font-size: .8125rem;
            color: var(--muted);
            font-style: italic;
            padding: 8px 0;
        }

        /* Filters */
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
            margin-bottom: 16px;
        }

        .filters .field {
            display: flex;
            flex-direction: column;
            gap: 6px;
            min-width: 150px;
        }

        .filters label {
            font-size: .8125rem;
            font-weight: 500;
            color: var(--muted);
        }

        .filters select,
        .filters input[type="date"] {
            font: inherit;
            font-size: .875rem;
            padding: 8px 12px;
            border: 1px solid var(--border);
            border-radius: var(--radius);
            background: var(--surface);
            color: var(--text);
        }

        .filters select:focus,
        .filters input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 2px rgba(25,118,210,.2);
        }

        .filters .filter-actions {
            display: flex;
            gap: 8px;
            margin-left: auto;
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

        /* Tables */
        .table-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            overflow-x: auto;
            margin-bottom: 16px;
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
        .clip { max-width: 320px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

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
        .badge.failure, .badge.failed { background: #fdecea; color: var(--danger); }
        .badge.active { background: #e8f5e9; color: var(--success); }

        .empty-row td {
            text-align: center;
            padding: 40px 16px;
            color: var(--muted);
        }

        .section-title {
            font-size: 1rem;
            font-weight: 500;
            margin: 0 0 12px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .section-title .material-icons { font-size: 20px; color: var(--primary); }

        .section-title .meta {
            font-weight: 400;
            color: var(--muted);
            font-size: .8125rem;
            margin-left: 4px;
        }

        @media (max-width: 640px) {
            .stats-grid { grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); }
            .filters .filter-actions { margin-left: 0; width: 100%; }
            .filters .field { min-width: 100%; }
        }
    </style>
</head>
<body>

    <header class="app-bar">
        <h1>
            <span class="material-icons" aria-hidden="true">admin_panel_settings</span>
            Admin Dashboard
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
        <!-- Tabs -->
        <nav class="tabs">
            <a href="index.php?section=activity-logs" class="<?= $section === 'activity-logs' ? 'active' : '' ?>">
                <span class="material-icons" aria-hidden="true">history</span>
                Activity Logs
            </a>
            <a href="index.php?section=user-sessions" class="<?= $section === 'user-sessions' ? 'active' : '' ?>">
                <span class="material-icons" aria-hidden="true">devices</span>
                Active Sessions
            </a>
            <a href="users.php">
                <span class="material-icons" aria-hidden="true">manage_accounts</span>
                User Management
            </a>
        </nav>

        <!-- Stat cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="label"><span class="material-icons">group</span>Total Users</div>
                <div class="value"><?= number_format($totalUsers) ?></div>
            </div>
            <div class="stat-card">
                <div class="label"><span class="material-icons">sensors</span>Active Sessions</div>
                <div class="value"><?= number_format($activeSessions) ?></div>
            </div>
            <div class="stat-card">
                <div class="label"><span class="material-icons">history</span>Activity Logs</div>
                <div class="value"><?= number_format($totalLogs) ?></div>
            </div>
        </div>

        <!-- Analytics -->
        <div class="analytics-grid">
            <div class="card">
                <h2><span class="material-icons">pie_chart</span>Users by Role</h2>
                <?php if (empty($roleCounts)): ?>
                    <p class="empty-hint">No user data available.</p>
                <?php else: ?>
                    <?php foreach ($roleCounts as $role => $count):
                        $color = $roleColors[$role] ?? '#616161';
                        $pct = $totalUsers > 0 ? ($count / $totalUsers) * 100 : 0;
                    ?>
                        <div class="role-row">
                            <span class="role-name"><?= htmlspecialchars($role) ?></span>
                            <div class="bar-track">
                                <div class="bar-fill" style="width: <?= round($pct, 1) ?>%; background: <?= $color ?>;"></div>
                            </div>
                            <span class="role-count"><?= number_format($count) ?></span>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <div class="card">
                <h2><span class="material-icons">bar_chart</span>Activity (Last 7 Days)</h2>
                <div class="activity-bars">
                    <?php foreach ($last7Days as $day => $count):
                        $h = ($count / $maxDaily) * 100;
                    ?>
                        <div class="activity-bar-col" title="<?= htmlspecialchars($day . ': ' . $count . ' events') ?>">
                            <span class="count"><?= $count ?></span>
                            <div class="activity-bar">
                                <div class="fill" style="height: <?= max(2, round($h)) ?>%;"></div>
                            </div>
                            <span class="day"><?= date('D', strtotime($day)) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="card">
                <h2><span class="material-icons">trending_up</span>Top Active Users</h2>
                <?php if (empty($topUsers)): ?>
                    <p class="empty-hint">No activity recorded yet.</p>
                <?php else: ?>
                    <ul class="top-list">
                        <?php foreach ($topUsers as $u): ?>
                            <li>
                                <div class="who">
                                    <span class="material-icons" aria-hidden="true">person</span>
                                    <span title="<?= htmlspecialchars($u['user_email']) ?>"><?= htmlspecialchars($u['user_email']) ?></span>
                                </div>
                                <span class="count"><?= number_format((int) $u['c']) ?> events</span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>

        <!-- Section: Activity Logs -->
        <?php if ($section === 'activity-logs'): ?>
            <h2 class="section-title">
                <span class="material-icons">history</span>
                Recent Activity Logs
                <span class="meta">(showing up to 100)</span>
            </h2>

            <form class="filters" method="GET">
                <input type="hidden" name="section" value="activity-logs">

                <div class="field">
                    <label for="log_filter">Time range</label>
                    <select id="log_filter" name="log_filter" onchange="toggleCustomDates()">
                        <option value="all"    <?= $logFilter === 'all'    ? 'selected' : '' ?>>All time</option>
                        <option value="today"  <?= $logFilter === 'today'  ? 'selected' : '' ?>>Today</option>
                        <option value="7d"     <?= $logFilter === '7d'     ? 'selected' : '' ?>>Last 7 days</option>
                        <option value="30d"    <?= $logFilter === '30d'    ? 'selected' : '' ?>>Last 30 days</option>
                        <option value="custom" <?= $logFilter === 'custom' ? 'selected' : '' ?>>Custom range</option>
                    </select>
                </div>

                <div class="field custom-dates" style="<?= $logFilter === 'custom' ? '' : 'display:none;' ?>">
                    <label for="log_from">From</label>
                    <input type="date" id="log_from" name="log_from" value="<?= htmlspecialchars($logFrom) ?>">
                </div>
                <div class="field custom-dates" style="<?= $logFilter === 'custom' ? '' : 'display:none;' ?>">
                    <label for="log_to">To</label>
                    <input type="date" id="log_to" name="log_to" value="<?= htmlspecialchars($logTo) ?>">
                </div>

                <div class="filter-actions">
                    <button type="submit" class="btn">
                        <span class="material-icons" aria-hidden="true">filter_list</span>
                        Filter
                    </button>
                    <?php if ($logFilter !== 'all'): ?>
                        <a class="clear" href="index.php?section=activity-logs">
                            <span class="material-icons" aria-hidden="true">close</span>
                            Clear
                        </a>
                    <?php endif; ?>
                </div>
            </form>

            <div class="table-card">
                <table id="activityTable">
                    <thead>
                        <tr>
                            <th>Record ID</th>
                            <th>User ID</th>
                            <th>User Email</th>
                            <th>Action</th>
                            <th>Status</th>
                            <th>IP Address</th>
                            <th>User Agent</th>
                            <th>Date &amp; Time</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($activities)): ?>
                            <tr class="empty-row">
                                <td colspan="8">No activity logs match the current filter.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($activities as $activity):
                                $statusKey = strtolower((string) $activity['activity_log_status']);
                                $statusClass = in_array($statusKey, ['success', 'ok'], true) ? 'success' : (in_array($statusKey, ['failure','failed','error'], true) ? 'failure' : '');
                            ?>
                                <tr>
                                    <td class="mono"><?= htmlspecialchars($activity['activity_log_id']) ?></td>
                                    <td class="mono"><?= htmlspecialchars($activity['user_id']) ?></td>
                                    <td><?= htmlspecialchars($activity['user_email']) ?></td>
                                    <td><?= htmlspecialchars($activity['activity_log_action']) ?></td>
                                    <td>
                                        <span class="badge <?= $statusClass ?>">
                                            <?= htmlspecialchars($activity['activity_log_status']) ?>
                                        </span>
                                    </td>
                                    <td class="mono"><?= htmlspecialchars($activity['activity_log_ip_address']) ?></td>
                                    <td class="clip" title="<?= htmlspecialchars($activity['activity_log_user_agent']) ?>">
                                        <?= htmlspecialchars($activity['activity_log_user_agent']) ?>
                                    </td>
                                    <td class="nowrap"><?= htmlspecialchars($activity['activity_log_created_at']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <!-- Section: Active Sessions -->
        <?php if ($section === 'user-sessions'): ?>
            <h2 class="section-title">
                <span class="material-icons">devices</span>
                Active Sessions
                <span class="meta">(<?= number_format($activeSessions) ?> currently active)</span>
            </h2>

            <div class="table-card">
                <table id="sessionTable">
                    <thead>
                        <tr>
                            <th>Session ID</th>
                            <th>User ID</th>
                            <th>Username</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Session Start</th>
                            <th>Duration</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($sessions)): ?>
                            <tr class="empty-row">
                                <td colspan="7">No active sessions right now.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($sessions as $session): ?>
                                <tr>
                                    <td class="mono"><?= htmlspecialchars($session['session_id']) ?></td>
                                    <td class="mono"><?= htmlspecialchars($session['user_id']) ?></td>
                                    <td><?= htmlspecialchars($session['user_username']) ?></td>
                                    <td><?= htmlspecialchars($session['user_email']) ?></td>
                                    <td>
                                        <span class="badge" style="background:#f0f0f0; color:#616161;">
                                            <?= htmlspecialchars($session['user_role']) ?>
                                        </span>
                                    </td>
                                    <td class="nowrap"><?= htmlspecialchars($session['session_start']) ?></td>
                                    <td class="nowrap mono">
                                        <?php if ($session['session_duration'] !== null): ?>
                                            <?= htmlspecialchars(fmtDuration((int) $session['session_duration'])) ?>
                                        <?php else: ?>
                                            <span class="badge active">Active</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <script>
                // Optional: show live elapsed for active sessions with null duration
                // (kept as-is; the badge simply shows "Active")
            </script>
        <?php endif; ?>

        <script>
            function toggleCustomDates() {
                const sel = document.getElementById('log_filter');
                const fields = document.querySelectorAll('.custom-dates');
                const show = sel && sel.value === 'custom';
                fields.forEach(f => f.style.display = show ? '' : 'none');
            }
        </script>
    </main>
</body>
</html>