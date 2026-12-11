<?php

require '../../config/config.php';

requireRole('admin');
requireCsrfToken();

// ---------------------------------------------------------------
// Request state
// ---------------------------------------------------------------
$validSections = ['overview', 'activity-logs', 'user-sessions'];
$section = $_GET['section'] ?? 'overview';
if (!in_array($section, $validSections, true)) {
    $section = 'overview';
}

// Overview range (drives Top Activities + Top Active Users)
$range = $_GET['range'] ?? 'all';
if (!in_array($range, ['7d', '30d', 'all'], true)) {
    $range = 'all';
}
$rangeSqlMap = [
    '7d'  => "activity_log_created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)",
    '30d' => "activity_log_created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
    'all' => '',
];
$rangeSql = $rangeSqlMap[$range];
$rangeLabels = ['7d' => 'Last 7 days', '30d' => 'Last 30 days', 'all' => 'All time'];

// Activity log filters (all-time is default; specific dates optional)
$logFilter = $_GET['log_filter'] ?? 'all';
$logFrom   = $_GET['log_from'] ?? '';
$logTo     = $_GET['log_to'] ?? '';
$logStatus = $_GET['log_status'] ?? 'all';
$logQuery  = trim($_GET['log_q'] ?? '');

if (!in_array($logFilter, ['all', 'today', '7d', '30d', 'custom'], true)) {
    $logFilter = 'all';
}
if (!in_array($logStatus, ['all', 'success', 'failed'], true)) {
    $logStatus = 'all';
}

$failedSql  = "LOWER(activity_log_status) IN ('failed','failure','error')";
$successSql = "LOWER(activity_log_status) IN ('success','ok')";

// ---------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------
$h = function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};

$logsUrl = function (array $params): string {
    return 'index.php?' . http_build_query(array_merge(['section' => 'activity-logs'], $params));
};

function fmtDuration(int $seconds): string {
    $h = floor($seconds / 3600);
    $m = floor(($seconds % 3600) / 60);
    $s = $seconds % 60;
    return sprintf('%02d hr %02d min %02d sec', $h, $m, $s);
}

// "update-student" -> "Update Student"
function prettyAction(string $action): string {
    return ucwords(trim(str_replace(['-', '_'], ' ', $action)));
}

$roleColors = [
    'admin'   => '#5e35b1',
    'manager' => '#1565c0',
    'faculty' => '#2e7d32',
    'student' => '#e65100',
];

// ---------------------------------------------------------------
// Counts used on every tab (tab badges)
// ---------------------------------------------------------------
$activeSessions = (int) $pdo->query("SELECT COUNT(*) FROM user_sessions WHERE session_end IS NULL")->fetchColumn();
$totalLogs      = (int) $pdo->query("SELECT COUNT(*) FROM activity_logs")->fetchColumn();

// ---------------------------------------------------------------
// Section data
// ---------------------------------------------------------------
if ($section === 'overview') {

    // Users by role
    $roleCounts = [];
    $stmt = $pdo->query("SELECT user_role, COUNT(*) AS c FROM users GROUP BY user_role");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $roleCounts[$r['user_role']] = (int) $r['c'];
    }
    $totalUsers = array_sum($roleCounts);

    // KPI numbers
    $eventsToday = (int) $pdo->query("SELECT COUNT(*) FROM activity_logs WHERE DATE(activity_log_created_at) = CURDATE()")->fetchColumn();
    $failed7d    = (int) $pdo->query("SELECT COUNT(*) FROM activity_logs WHERE activity_log_created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) AND $failedSql")->fetchColumn();

    // Activity in last 7 days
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

    // Top activities: "update-student-ID-12" and "update-student-ID-40" count as one "update-student"
    $rangeWhere = $rangeSql !== '' ? "WHERE $rangeSql" : '';
    $stmt = $pdo->query("
        SELECT
            SUBSTRING_INDEX(activity_log_action, '-ID-', 1) AS action_name,
            COUNT(*) AS c,
            SUM(CASE WHEN $failedSql THEN 1 ELSE 0 END) AS failures
        FROM activity_logs
        $rangeWhere
        GROUP BY action_name
        ORDER BY c DESC
        LIMIT 8
    ");
    $topActivities = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $topActivityMax = 1;
    foreach ($topActivities as $a) {
        $topActivityMax = max($topActivityMax, (int) $a['c']);
    }

    // Top 5 most active users
    $userWhere = "WHERE user_email IS NOT NULL AND user_email <> ''" . ($rangeSql !== '' ? " AND $rangeSql" : '');
    $stmt = $pdo->query("
        SELECT user_email, COUNT(*) AS c
        FROM activity_logs
        $userWhere
        GROUP BY user_email
        ORDER BY c DESC
        LIMIT 5
    ");
    $topUsers = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Latest activity preview
    $stmt = $pdo->query("
        SELECT user_email, activity_log_action, activity_log_status, activity_log_created_at
        FROM activity_logs
        ORDER BY activity_log_created_at DESC
        LIMIT 8
    ");
    $recentActivities = $stmt->fetchAll(PDO::FETCH_ASSOC);

} elseif ($section === 'activity-logs') {

    $where  = [];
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

    if ($logStatus === 'failed') {
        $where[] = $failedSql;
    } elseif ($logStatus === 'success') {
        $where[] = $successSql;
    }

    if ($logQuery !== '') {
        $where[] = "(user_email LIKE ? OR activity_log_action LIKE ?)";
        $like = '%' . addcslashes($logQuery, '%_\\') . '%';
        $params[] = $like;
        $params[] = $like;
    }

    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM activity_logs $whereSql");
    $stmt->execute($params);
    $matchCount = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT * FROM activity_logs $whereSql ORDER BY activity_log_created_at DESC LIMIT 100");
    $stmt->execute($params);
    $activities = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $hasLogFilters = ($logFilter !== 'all' || $logStatus !== 'all' || $logQuery !== '');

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

// Status badge class helper
$statusClassFor = function ($status): string {
    $key = strtolower((string) $status);
    if (in_array($key, ['success', 'ok'], true)) return 'success';
    if (in_array($key, ['failure', 'failed', 'error'], true)) return 'failure';
    return '';
};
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
            --bg: #f0f2f5;
            --surface: #ffffff;
            --text: #1f2933;
            --muted: #6b7280;
            --primary: #1976d2;
            --primary-dark: #0d47a1;
            --danger: #d32f2f;
            --success: #2e7d32;
            --warning: #ed6c02;
            --border: #dfe3e8;
            --shadow: 0 1px 3px rgba(0,0,0,.10), 0 1px 2px rgba(0,0,0,.06);
            --radius: 0;
        }

        * { box-sizing: border-box; border-radius: 0; }

        body {
            margin: 0;
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            background: var(--bg);
            color: var(--text);
            line-height: 1.5;
        }

        a { color: var(--primary); }

        /* ---------- App bar (level 1) ---------- */
        .app-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 12px 24px;
            background: var(--primary-dark);
            color: #fff;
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

        /* ---------- Tabs (level 2) ---------- */
        .tabbar {
            background: var(--surface);
            border-bottom: 1px solid var(--border);
            box-shadow: var(--shadow);
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .tabs {
            max-width: 1240px;
            margin: 0 auto;
            padding: 0 24px;
            display: flex;
            flex-wrap: wrap;
            gap: 4px;
        }

        .tabs a {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 14px 18px;
            font-size: .875rem;
            font-weight: 500;
            color: var(--muted);
            text-decoration: none;
            border-bottom: 3px solid transparent;
        }

        .tabs a:hover { color: var(--text); background: #f7f8fa; }
        .tabs a.active { color: var(--primary); border-bottom-color: var(--primary); }
        .tabs a:focus-visible { outline: 2px solid var(--primary); outline-offset: -2px; }
        .tabs a .material-icons { font-size: 20px; }
        .tabs .spacer { margin-left: auto; }

        .tab-count {
            font-size: .6875rem;
            font-weight: 600;
            background: #e8eaed;
            color: var(--muted);
            padding: 1px 7px;
            font-variant-numeric: tabular-nums;
        }

        .tabs a.active .tab-count { background: #e3f0fc; color: var(--primary); }

        /* ---------- Page ---------- */
        main {
            max-width: 1240px;
            margin: 0 auto;
            padding: 28px 24px 56px;
        }

        .page-head {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 24px;
        }

        .page-head h2 {
            font-size: 1.5rem;
            font-weight: 600;
            margin: 0;
            line-height: 1.2;
        }

        .page-head p {
            margin: 4px 0 0;
            font-size: .875rem;
            color: var(--muted);
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font: inherit;
            font-size: .875rem;
            font-weight: 500;
            cursor: pointer;
            border: 1px solid var(--primary);
            padding: 8px 16px;
            background: var(--primary);
            color: #fff;
            text-decoration: none;
            transition: background .15s ease;
        }

        .btn:hover { background: var(--primary-dark); border-color: var(--primary-dark); }
        .btn:focus-visible { outline: 2px solid var(--primary); outline-offset: 2px; }
        .btn .material-icons { font-size: 18px; }

        .btn.on-dark { background: transparent; border-color: rgba(255,255,255,.6); }
        .btn.on-dark:hover { background: rgba(255,255,255,.12); border-color: #fff; }

        /* Segmented control (range) */
        .segmented { display: inline-flex; border: 1px solid var(--border); background: var(--surface); }
        .segmented a {
            padding: 7px 14px;
            font-size: .8125rem;
            font-weight: 500;
            color: var(--muted);
            text-decoration: none;
            border-right: 1px solid var(--border);
        }
        .segmented a:last-child { border-right: none; }
        .segmented a:hover { background: #f7f8fa; color: var(--text); }
        .segmented a.active { background: var(--primary); color: #fff; }

        /* ---------- KPI cards (level 3: biggest numbers) ---------- */
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }

        .kpi {
            background: var(--surface);
            border: 1px solid var(--border);
            border-left: 4px solid var(--primary);
            box-shadow: var(--shadow);
            padding: 16px 18px;
        }

        .kpi.good   { border-left-color: var(--success); }
        .kpi.alert  { border-left-color: var(--danger); }
        .kpi.accent { border-left-color: var(--warning); }

        .kpi .label {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: .6875rem;
            font-weight: 600;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: .05em;
        }

        .kpi .label .material-icons { font-size: 16px; }

        .kpi .value {
            font-size: 2rem;
            font-weight: 700;
            line-height: 1.15;
            margin: 6px 0 2px;
            font-variant-numeric: tabular-nums;
        }

        .kpi .sub { font-size: .75rem; color: var(--muted); }
        .kpi.alert .value { color: var(--danger); }

        /* ---------- Analytics cards ---------- */
        .grid-12 {
            display: grid;
            grid-template-columns: repeat(12, 1fr);
            gap: 16px;
            margin-bottom: 16px;
        }

        .span-7 { grid-column: span 7; }
        .span-5 { grid-column: span 5; }
        .span-12 { grid-column: span 12; }

        .card {
            background: var(--surface);
            border: 1px solid var(--border);
            box-shadow: var(--shadow);
            padding: 20px;
            min-width: 0;
        }

        .card-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 16px;
        }

        .card-head h3 {
            font-size: .8125rem;
            font-weight: 600;
            color: var(--text);
            text-transform: uppercase;
            letter-spacing: .05em;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .card-head h3 .material-icons { font-size: 18px; color: var(--primary); }

        .card-head .link {
            font-size: .8125rem;
            font-weight: 500;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 2px;
        }

        .card-head .link:hover { text-decoration: underline; }
        .card-head .link .material-icons { font-size: 16px; }

        .card-note { font-size: .75rem; color: var(--muted); margin: -8px 0 14px; }

        /* Top activities (ranked list) */
        .rank-list { display: flex; flex-direction: column; }

        .rank-row {
            display: grid;
            grid-template-columns: 28px minmax(130px, 1.1fr) 2fr 56px;
            align-items: center;
            gap: 12px;
            padding: 9px 8px;
            border-bottom: 1px solid var(--border);
            color: inherit;
            text-decoration: none;
        }

        .rank-row:last-child { border-bottom: none; }
        .rank-row:hover { background: #f7f8fa; }

        .rank-num {
            font-size: .8125rem;
            font-weight: 700;
            color: var(--muted);
            text-align: center;
        }

        .rank-row:first-child .rank-num { color: var(--primary); }

        .rank-name { font-size: .875rem; font-weight: 500; min-width: 0; }
        .rank-name small { display: block; font-size: .6875rem; font-weight: 500; color: var(--danger); }

        .rank-bar { height: 10px; background: var(--bg); }
        .rank-bar .fill { display: block; height: 100%; background: var(--primary); }
        .rank-row:first-child .rank-bar .fill { background: var(--primary-dark); }

        .rank-count {
            text-align: right;
            font-weight: 600;
            font-size: .875rem;
            font-variant-numeric: tabular-nums;
        }

        /* Role bars */
        .role-row {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 12px;
            font-size: .8125rem;
        }

        .role-row:last-child { margin-bottom: 0; }

        .role-row .role-name { flex: 0 0 76px; font-weight: 500; text-transform: capitalize; }
        .role-row .bar-track { flex: 1; height: 10px; background: var(--bg); overflow: hidden; }
        .role-row .bar-fill { height: 100%; }
        .role-row .role-count { flex: 0 0 40px; text-align: right; color: var(--muted); font-variant-numeric: tabular-nums; }

        /* 7-day activity */
        .activity-bars {
            display: flex;
            align-items: flex-end;
            gap: 10px;
            height: 150px;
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

        .activity-bar { flex: 1; width: 100%; display: flex; align-items: flex-end; }

        .activity-bar .fill {
            width: 100%;
            background: #90caf9;
            min-height: 2px;
        }

        .activity-bar-col.today .fill { background: var(--primary); }
        .activity-bar-col .day { font-size: .6875rem; color: var(--muted); white-space: nowrap; }
        .activity-bar-col.today .day { color: var(--primary); font-weight: 700; }
        .activity-bar-col .count { font-size: .6875rem; font-weight: 600; }

        /* Top users */
        .top-list { list-style: none; margin: 0; padding: 0; }

        .top-list li { border-bottom: 1px solid var(--border); }
        .top-list li:last-child { border-bottom: none; }

        .top-list a {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 9px 4px;
            font-size: .8125rem;
            color: inherit;
            text-decoration: none;
        }

        .top-list a:hover { background: #f7f8fa; }

        .top-list .who { display: flex; align-items: center; gap: 8px; min-width: 0; }
        .top-list .who .material-icons { font-size: 18px; color: var(--muted); flex-shrink: 0; }
        .top-list .who span:last-child { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .top-list .count { font-weight: 600; color: var(--primary); flex-shrink: 0; font-variant-numeric: tabular-nums; }

        .empty-hint { font-size: .8125rem; color: var(--muted); font-style: italic; padding: 8px 0; margin: 0; }

        /* ---------- Filters ---------- */
        .filters {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            gap: 12px;
            background: var(--surface);
            border: 1px solid var(--border);
            box-shadow: var(--shadow);
            padding: 16px;
            margin-bottom: 12px;
        }

        .filters .field { display: flex; flex-direction: column; gap: 6px; min-width: 150px; }
        .filters .field.grow { flex: 1; min-width: 220px; }

        .filters label { font-size: .75rem; font-weight: 600; color: var(--muted); text-transform: uppercase; letter-spacing: .04em; }

        .filters select,
        .filters input[type="date"],
        .filters input[type="search"],
        .filters input[type="text"] {
            font: inherit;
            font-size: .875rem;
            padding: 8px 12px;
            border: 1px solid var(--border);
            background: var(--surface);
            color: var(--text);
            width: 100%;
        }

        .filters select:focus,
        .filters input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 2px rgba(25,118,210,.2);
        }

        .filters .filter-actions { display: flex; align-items: center; gap: 8px; margin-left: auto; }

        .filters .clear {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            font-size: .875rem;
            color: var(--muted);
            text-decoration: none;
            padding: 8px;
        }

        .filters .clear:hover { background: var(--bg); }
        .filters .clear .material-icons { font-size: 18px; }

        .result-meta { font-size: .8125rem; color: var(--muted); margin: 0 0 8px; }
        .result-meta strong { color: var(--text); }

        /* ---------- Tables ---------- */
        .table-card {
            background: var(--surface);
            border: 1px solid var(--border);
            box-shadow: var(--shadow);
            overflow-x: auto;
            margin-bottom: 16px;
        }

        table { width: 100%; border-collapse: collapse; font-size: .8125rem; }

        thead th {
            text-align: left;
            padding: 12px 16px;
            font-size: .6875rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: .05em;
            color: var(--muted);
            border-bottom: 1px solid var(--border);
            white-space: nowrap;
            background: #f7f8fa;
        }

        tbody td { padding: 10px 16px; border-bottom: 1px solid var(--border); vertical-align: middle; }
        tbody tr:last-child td { border-bottom: none; }
        tbody tr:hover { background: #f7f8fa; }
        tbody tr.row-failed { box-shadow: inset 3px 0 0 var(--danger); }

        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .75rem; }
        .nowrap { white-space: nowrap; }
        .clip { max-width: 320px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

        .cell-link { color: inherit; text-decoration: none; border-bottom: 1px dotted var(--muted); }
        .cell-link:hover { color: var(--primary); border-bottom-color: var(--primary); }

        .badge {
            display: inline-block;
            font-size: .6875rem;
            font-weight: 600;
            padding: 2px 8px;
            text-transform: capitalize;
            white-space: nowrap;
            background: #eceff1;
            color: #546e7a;
        }

        .badge.success { background: #e8f5e9; color: var(--success); }
        .badge.failure { background: #fdecea; color: var(--danger); }
        .badge.active  { background: #e8f5e9; color: var(--success); }

        .empty-row td { text-align: center; padding: 48px 16px; color: var(--muted); }
        .empty-row .material-icons { display: block; font-size: 32px; margin: 0 auto 6px; color: #b0b7c0; }

        @media (max-width: 900px) {
            .span-7, .span-5 { grid-column: span 12; }
            .rank-row { grid-template-columns: 24px 1fr 56px; }
            .rank-bar { display: none; }
        }

        @media (max-width: 640px) {
            main { padding: 20px 16px 40px; }
            .tabs { padding: 0 8px; }
            .tabs a { padding: 12px 12px; }
            .tabs .spacer { margin-left: 0; }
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
            <input type="hidden" name="csrf_token" value="<?= $h(generateCsrfToken()) ?>">
            <button type="submit" class="btn on-dark">
                <span class="material-icons" aria-hidden="true">logout</span>
                Sign Out
            </button>
        </form>
    </header>

    <!-- Tabs -->
    <div class="tabbar">
        <nav class="tabs" aria-label="Dashboard sections">
            <a href="index.php?section=overview" class="<?= $section === 'overview' ? 'active' : '' ?>" <?= $section === 'overview' ? 'aria-current="page"' : '' ?>>
                <span class="material-icons" aria-hidden="true">dashboard</span>
                Overview
            </a>
            <a href="index.php?section=activity-logs" class="<?= $section === 'activity-logs' ? 'active' : '' ?>" <?= $section === 'activity-logs' ? 'aria-current="page"' : '' ?>>
                <span class="material-icons" aria-hidden="true">history</span>
                Activity Logs
                <span class="tab-count"><?= number_format($totalLogs) ?></span>
            </a>
            <a href="index.php?section=user-sessions" class="<?= $section === 'user-sessions' ? 'active' : '' ?>" <?= $section === 'user-sessions' ? 'aria-current="page"' : '' ?>>
                <span class="material-icons" aria-hidden="true">devices</span>
                User Sessions
                <span class="tab-count"><?= number_format($activeSessions) ?></span>
            </a>
            <a href="users.php" class="spacer">
                <span class="material-icons" aria-hidden="true">manage_accounts</span>
                User Management
            </a>
        </nav>
    </div>

    <main>

<?php if ($section === 'overview'): ?>

        <!-- ============ OVERVIEW ============ -->
        <div class="page-head">
            <div>
                <h2>Overview</h2>
                <p>System health and usage at a glance. The time range applies to Top Activities and Top Active Users.</p>
            </div>
            <div class="segmented" role="group" aria-label="Time range">
                <?php foreach (['7d' => '7 days', '30d' => '30 days', 'all' => 'All time'] as $key => $label): ?>
                    <a href="index.php?section=overview&amp;range=<?= $key ?>" class="<?= $range === $key ? 'active' : '' ?>"><?= $label ?></a>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- KPIs -->
        <div class="kpi-grid">
            <div class="kpi">
                <div class="label"><span class="material-icons" aria-hidden="true">group</span>Total Users</div>
                <div class="value"><?= number_format($totalUsers) ?></div>
                <div class="sub">Across <?= count($roleCounts) ?> role<?= count($roleCounts) === 1 ? '' : 's' ?></div>
            </div>
            <div class="kpi good">
                <div class="label"><span class="material-icons" aria-hidden="true">sensors</span>Active Sessions</div>
                <div class="value"><?= number_format($activeSessions) ?></div>
                <div class="sub">Signed in right now</div>
            </div>
            <div class="kpi accent">
                <div class="label"><span class="material-icons" aria-hidden="true">bolt</span>Events Today</div>
                <div class="value"><?= number_format($eventsToday) ?></div>
                <div class="sub">Since midnight</div>
            </div>
            <div class="kpi <?= $failed7d > 0 ? 'alert' : 'good' ?>">
                <div class="label"><span class="material-icons" aria-hidden="true"><?= $failed7d > 0 ? 'error_outline' : 'check_circle' ?></span>Failed Events</div>
                <div class="value"><?= number_format($failed7d) ?></div>
                <div class="sub">
                    <?php if ($failed7d > 0): ?>
                        <a href="<?= $h($logsUrl(['log_status' => 'failed', 'log_filter' => '7d'])) ?>">Review last 7 days</a>
                    <?php else: ?>
                        None in the last 7 days
                    <?php endif; ?>
                </div>
            </div>
            <div class="kpi">
                <div class="label"><span class="material-icons" aria-hidden="true">history</span>Total Logs</div>
                <div class="value"><?= number_format($totalLogs) ?></div>
                <div class="sub">All recorded activity</div>
            </div>
        </div>

        <!-- Top activities (primary analytics) + roles -->
        <div class="grid-12">
            <section class="card span-7">
                <div class="card-head">
                    <h3><span class="material-icons" aria-hidden="true">leaderboard</span>Top Activities</h3>
                    <a class="link" href="<?= $h($logsUrl(['log_filter' => $range === 'all' ? 'all' : $range])) ?>">
                        View logs<span class="material-icons" aria-hidden="true">chevron_right</span>
                    </a>
                </div>
                <p class="card-note"><?= $h($rangeLabels[$range]) ?> &middot; select an activity to see its log entries</p>

                <?php if (empty($topActivities)): ?>
                    <p class="empty-hint">No activity recorded for this period.</p>
                <?php else: ?>
                    <div class="rank-list">
                        <?php foreach ($topActivities as $i => $a):
                            $count = (int) $a['c'];
                            $fails = (int) $a['failures'];
                            $pct   = ($count / $topActivityMax) * 100;
                        ?>
                            <a class="rank-row" href="<?= $h($logsUrl(['log_q' => $a['action_name'], 'log_filter' => $range === 'all' ? 'all' : $range])) ?>"
                               title="<?= $h($a['action_name']) ?>">
                                <span class="rank-num"><?= $i + 1 ?></span>
                                <span class="rank-name">
                                    <?= $h(prettyAction($a['action_name'])) ?>
                                    <?php if ($fails > 0): ?>
                                        <small><?= number_format($fails) ?> failed</small>
                                    <?php endif; ?>
                                </span>
                                <span class="rank-bar"><span class="fill" style="width: <?= round($pct, 1) ?>%;"></span></span>
                                <span class="rank-count"><?= number_format($count) ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <section class="card span-5">
                <div class="card-head">
                    <h3><span class="material-icons" aria-hidden="true">pie_chart</span>Users by Role</h3>
                    <a class="link" href="users.php">Manage<span class="material-icons" aria-hidden="true">chevron_right</span></a>
                </div>
                <?php if (empty($roleCounts)): ?>
                    <p class="empty-hint">No user data available.</p>
                <?php else: ?>
                    <?php foreach ($roleCounts as $role => $count):
                        $color = $roleColors[$role] ?? '#616161';
                        $pct = $totalUsers > 0 ? ($count / $totalUsers) * 100 : 0;
                    ?>
                        <div class="role-row">
                            <span class="role-name"><?= $h($role) ?></span>
                            <div class="bar-track">
                                <div class="bar-fill" style="width: <?= round($pct, 1) ?>%; background: <?= $h($color) ?>;"></div>
                            </div>
                            <span class="role-count"><?= number_format($count) ?></span>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>
        </div>

        <!-- Trend + top users -->
        <div class="grid-12">
            <section class="card span-7">
                <div class="card-head">
                    <h3><span class="material-icons" aria-hidden="true">bar_chart</span>Activity (Last 7 Days)</h3>
                </div>
                <div class="activity-bars">
                    <?php $dayKeys = array_keys($last7Days); $lastDay = end($dayKeys); ?>
                    <?php foreach ($last7Days as $day => $count):
                        $hgt = ($count / $maxDaily) * 100;
                    ?>
                        <div class="activity-bar-col <?= $day === $lastDay ? 'today' : '' ?>" title="<?= $h($day . ': ' . $count . ' events') ?>">
                            <span class="count"><?= $count ?></span>
                            <div class="activity-bar">
                                <div class="fill" style="height: <?= max(2, round($hgt)) ?>%;"></div>
                            </div>
                            <span class="day"><?= $day === $lastDay ? 'Today' : date('D', strtotime($day)) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="card span-5">
                <div class="card-head">
                    <h3><span class="material-icons" aria-hidden="true">trending_up</span>Top Active Users</h3>
                </div>
                <p class="card-note"><?= $h($rangeLabels[$range]) ?></p>
                <?php if (empty($topUsers)): ?>
                    <p class="empty-hint">No activity recorded for this period.</p>
                <?php else: ?>
                    <ul class="top-list">
                        <?php foreach ($topUsers as $u): ?>
                            <li>
                                <a href="<?= $h($logsUrl(['log_q' => $u['user_email'], 'log_filter' => $range === 'all' ? 'all' : $range])) ?>" title="View activity for <?= $h($u['user_email']) ?>">
                                    <span class="who">
                                        <span class="material-icons" aria-hidden="true">person</span>
                                        <span><?= $h($u['user_email']) ?></span>
                                    </span>
                                    <span class="count"><?= number_format((int) $u['c']) ?> events</span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        </div>

        <!-- Latest activity preview -->
        <section class="card span-12" style="padding-bottom: 8px;">
            <div class="card-head">
                <h3><span class="material-icons" aria-hidden="true">schedule</span>Latest Activity</h3>
                <a class="link" href="index.php?section=activity-logs">View all<span class="material-icons" aria-hidden="true">chevron_right</span></a>
            </div>
            <div style="overflow-x: auto; margin: 0 -20px;">
                <table>
                    <thead>
                        <tr>
                            <th>Date &amp; Time</th>
                            <th>User</th>
                            <th>Action</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recentActivities)): ?>
                            <tr class="empty-row">
                                <td colspan="4"><span class="material-icons" aria-hidden="true">inbox</span>No activity recorded yet.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($recentActivities as $r):
                                $sc = $statusClassFor($r['activity_log_status']);
                            ?>
                                <tr class="<?= $sc === 'failure' ? 'row-failed' : '' ?>">
                                    <td class="nowrap"><?= $h($r['activity_log_created_at']) ?></td>
                                    <td><?= $h($r['user_email']) ?></td>
                                    <td><?= $h($r['activity_log_action']) ?></td>
                                    <td><span class="badge <?= $sc ?>"><?= $h($r['activity_log_status']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

<?php elseif ($section === 'activity-logs'): ?>

        <!-- ============ ACTIVITY LOGS ============ -->
        <div class="page-head">
            <div>
                <h2>Activity Logs</h2>
                <p>Search and filter everything users have done in the system.</p>
            </div>
        </div>

        <form class="filters" method="GET">
            <input type="hidden" name="section" value="activity-logs">

            <div class="field grow">
                <label for="log_q">Search</label>
                <input type="search" id="log_q" name="log_q" value="<?= $h($logQuery) ?>" placeholder="User email or action..." autocomplete="off">
            </div>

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
                <input type="date" id="log_from" name="log_from" value="<?= $h($logFrom) ?>">
            </div>
            <div class="field custom-dates" style="<?= $logFilter === 'custom' ? '' : 'display:none;' ?>">
                <label for="log_to">To</label>
                <input type="date" id="log_to" name="log_to" value="<?= $h($logTo) ?>">
            </div>

            <div class="field">
                <label for="log_status">Status</label>
                <select id="log_status" name="log_status">
                    <option value="all"     <?= $logStatus === 'all'     ? 'selected' : '' ?>>All statuses</option>
                    <option value="success" <?= $logStatus === 'success' ? 'selected' : '' ?>>Success</option>
                    <option value="failed"  <?= $logStatus === 'failed'  ? 'selected' : '' ?>>Failed</option>
                </select>
            </div>

            <div class="filter-actions">
                <?php if ($hasLogFilters): ?>
                    <a class="clear" href="index.php?section=activity-logs">
                        <span class="material-icons" aria-hidden="true">close</span>
                        Clear
                    </a>
                <?php endif; ?>
                <button type="submit" class="btn">
                    <span class="material-icons" aria-hidden="true">filter_list</span>
                    Apply
                </button>
            </div>
        </form>

        <p class="result-meta">
            Showing <strong><?= number_format(count($activities)) ?></strong>
            of <strong><?= number_format($matchCount) ?></strong>
            <?= $hasLogFilters ? 'matching' : 'total' ?> entries (latest 100 shown)
        </p>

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
                            <td colspan="8"><span class="material-icons" aria-hidden="true">search_off</span>No activity logs match the current filters.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($activities as $activity):
                            $sc = $statusClassFor($activity['activity_log_status']);
                            $baseAction = explode('-ID-', (string) $activity['activity_log_action'], 2)[0];
                        ?>
                            <tr class="<?= $sc === 'failure' ? 'row-failed' : '' ?>">
                                <td class="mono"><?= $h($activity['activity_log_id']) ?></td>
                                <td class="mono"><?= $h($activity['user_id']) ?></td>
                                <td>
                                    <?php if (!empty($activity['user_email'])): ?>
                                        <a class="cell-link" href="<?= $h($logsUrl(['log_q' => $activity['user_email']])) ?>" title="Show only this user's activity"><?= $h($activity['user_email']) ?></a>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a class="cell-link" href="<?= $h($logsUrl(['log_q' => $baseAction])) ?>" title="Show similar actions"><?= $h($activity['activity_log_action']) ?></a>
                                </td>
                                <td><span class="badge <?= $sc ?>"><?= $h($activity['activity_log_status']) ?></span></td>
                                <td class="mono"><?= $h($activity['activity_log_ip_address']) ?></td>
                                <td class="clip" title="<?= $h($activity['activity_log_user_agent']) ?>"><?= $h($activity['activity_log_user_agent']) ?></td>
                                <td class="nowrap"><?= $h($activity['activity_log_created_at']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

<?php elseif ($section === 'user-sessions'): ?>

        <!-- ============ USER SESSIONS ============ -->
        <div class="page-head">
            <div>
                <h2>User Sessions</h2>
                <p><?= number_format($activeSessions) ?> user<?= $activeSessions === 1 ? ' is' : 's are' ?> currently signed in.</p>
            </div>
        </div>

        <div class="filters">
            <div class="field grow">
                <label for="sessionSearch">Search</label>
                <input type="search" id="sessionSearch" placeholder="Username, email or session ID..." autocomplete="off" oninput="filterSessions()">
            </div>
            <div class="field">
                <label for="sessionRole">Role</label>
                <select id="sessionRole" onchange="filterSessions()">
                    <option value="">All roles</option>
                    <?php foreach (array_unique(array_column($sessions, 'user_role')) as $role): ?>
                        <option value="<?= $h(strtolower($role)) ?>"><?= $h(ucfirst($role)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <p class="result-meta" id="sessionMeta">Showing <strong><?= number_format(count($sessions)) ?></strong> of <strong><?= number_format(count($sessions)) ?></strong> active sessions</p>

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
                <tbody id="sessionBody">
                    <?php if (empty($sessions)): ?>
                        <tr class="empty-row">
                            <td colspan="7"><span class="material-icons" aria-hidden="true">person_off</span>No active sessions right now.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($sessions as $session): ?>
                            <tr class="session-row"
                                data-role="<?= $h(strtolower($session['user_role'])) ?>"
                                data-search="<?= $h(strtolower($session['session_id'] . ' ' . $session['user_username'] . ' ' . $session['user_email'] . ' ' . $session['user_role'])) ?>">
                                <td class="mono"><?= $h($session['session_id']) ?></td>
                                <td class="mono"><?= $h($session['user_id']) ?></td>
                                <td><?= $h($session['user_username']) ?></td>
                                <td><?= $h($session['user_email']) ?></td>
                                <td><span class="badge"><?= $h($session['user_role']) ?></span></td>
                                <td class="nowrap"><?= $h($session['session_start']) ?></td>
                                <td class="nowrap mono">
                                    <?php if ($session['session_duration'] !== null): ?>
                                        <?= $h(fmtDuration((int) $session['session_duration'])) ?>
                                    <?php else: ?>
                                        <span class="badge active">Active</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="empty-row" id="sessionEmpty" style="display: none;">
                            <td colspan="7"><span class="material-icons" aria-hidden="true">search_off</span>No sessions match your search.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <script>
            function filterSessions() {
                const q = document.getElementById('sessionSearch').value.trim().toLowerCase();
                const role = document.getElementById('sessionRole').value;
                const rows = document.querySelectorAll('.session-row');
                let shown = 0;

                rows.forEach(row => {
                    const ok = (q === '' || row.dataset.search.includes(q)) &&
                               (role === '' || row.dataset.role === role);
                    row.style.display = ok ? '' : 'none';
                    if (ok) shown++;
                });

                const empty = document.getElementById('sessionEmpty');
                if (empty) empty.style.display = (rows.length > 0 && shown === 0) ? '' : 'none';

                document.getElementById('sessionMeta').innerHTML =
                    'Showing <strong>' + shown + '</strong> of <strong>' + rows.length + '</strong> active sessions';
            }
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