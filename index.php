<?php
require_once 'config/config.php';

// Redirect if already logged in
if(isset($_SESSION['user_id'])){
    header('Location: ' . BASE_URL . '/app/' . $_SESSION['user_role'] . '/index.php');
    exit;
}

$appName = 'ICS Buddy';

// 1. Initialize Google Client
$client = new Google\Client();
$client->setClientId(GOOGLE_CLIENT_ID);
$client->setClientSecret(GOOGLE_CLIENT_SECRET);
$client->setRedirectUri(GOOGLE_REDIRECT_URI);
$client->addScope("email");
$client->addScope("profile");

// 2. Generate Google Auth URL
$authUrl = $client->createAuthUrl();

$error='';

if($_SERVER['REQUEST_METHOD'] === 'POST'){

    requireCsrfToken();

    $login = trim($_POST['login'] ?? '');
    $password = $_POST['password'] ?? '';

    $error = 'Invalid login credentials';

    if ($login==='' || $password ===''){
        
        // Log incomplete login attempt
        logActivity(
            $pdo,
            null,
            $login,
            'login',
            'failed'
        );

    } else {

        $result = loginUser($pdo, $login, $password);

        if ($result === true) {

            if ($result === true) {

                $role = $_SESSION['user_role'];

                if ($role === 'student') {
                    header('Location: ' . BASE_URL . '/student/');
                }else if ($role === 'faculty') {
                    header('Location: ' . BASE_URL . '/faculty/');
                } else {
                    header('Location: ' . BASE_URL . '/app/' . $role . '/');
                }

                exit;

            }

        } elseif ($result === 'active_session') {

            $error = 'This account is already logged in on another device';

        } elseif ($result === 'unverified') {

            $error = 'Your account is pending admin verification. Please contact an administrator.';

        } else {

            $error = 'Invalid Login Credentials';
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0d2137">
    <title>Sign In · <?= htmlspecialchars($appName) ?></title>

    <link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700;900&display=swap" rel="stylesheet">

    <style>
        /* =========================================================
           MOBILE-FIRST
           Base styles = phones. Larger screens enhance via min-width.
        ========================================================= */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            border-radius: 0;
            -webkit-tap-highlight-color: transparent;
        }

        html {
            -webkit-text-size-adjust: 100%;
        }

        body {
            font-family: 'Roboto', 'Helvetica', 'Arial', sans-serif;
            background: #ffffff;
            color: #212121;
            -webkit-font-smoothing: antialiased;
            min-height: 100vh;
            min-height: 100dvh;
            overflow-x: hidden;
        }

        .login-layout {
            display: flex;
            flex-direction: column;
            min-height: 100vh;
            min-height: 100dvh;
        }

        /* =========================
           BRAND — compact header on mobile
        ========================= */
        .brand-panel {
            background: #0d2137;
            color: #ffffff;
            padding: calc(24px + env(safe-area-inset-top, 0px)) 20px 36px;
            position: relative;
            overflow: hidden;
        }

        .brand-panel::before {
            content: '';
            position: absolute;
            top: -90px;
            right: -70px;
            width: 220px;
            height: 220px;
            background: #1565c0;
            transform: rotate(20deg);
            opacity: 0.55;
            pointer-events: none;
        }

        .brand-panel::after {
            content: '';
            position: absolute;
            bottom: -70px;
            left: -60px;
            width: 140px;
            height: 140px;
            background: #f9a825;
            transform: rotate(45deg);
            opacity: 0.85;
            pointer-events: none;
        }

        .brand-logo {
            display: flex;
            align-items: center;
            gap: 12px;
            position: relative;
            z-index: 2;
        }

        .brand-logo-mark {
            width: 40px;
            height: 40px;
            background: #f9a825;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 900;
            font-size: 18px;
            color: #0d2137;
        }

        .brand-logo-name {
            font-size: 14px;
            font-weight: 500;
            letter-spacing: 2px;
            text-transform: uppercase;
            color: rgba(255, 255, 255, 0.9);
        }

        .brand-content {
            position: relative;
            z-index: 2;
            margin-top: 28px;
        }

        /* Desktop-only pieces are hidden on phones */
        .brand-eyebrow,
        .brand-subline,
        .brand-features,
        .brand-footer {
            display: none;
        }

        .brand-headline {
            font-size: 28px;
            font-weight: 300;
            line-height: 1.15;
            letter-spacing: -0.5px;
            color: #ffffff;
        }

        .brand-headline .highlight {
            font-weight: 700;
            color: #f9a825;
        }

        /* =========================
           FORM
        ========================= */
        .form-panel {
            flex: 1;
            display: flex;
            justify-content: center;
            padding: 28px 20px calc(24px + env(safe-area-inset-bottom, 0px));
            background: #ffffff;
        }

        .form-container {
            width: 100%;
            max-width: 420px;
            display: flex;
            flex-direction: column;
        }

        .form-header {
            margin-bottom: 28px;
        }

        .form-title {
            font-size: 28px;
            font-weight: 300;
            letter-spacing: -0.5px;
            color: #212121;
            margin-bottom: 6px;
        }

        .form-title strong {
            font-weight: 500;
            color: #1565c0;
        }

        .form-subtitle {
            font-size: 14px;
            color: #757575;
        }

        /* Messages */
        .form-alert {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 12px 14px;
            margin-bottom: 24px;
            font-size: 14px;
            line-height: 1.5;
            border-left: 3px solid;
        }

        .form-alert .material-icons {
            font-size: 20px;
            flex-shrink: 0;
        }

        .form-alert.error {
            background: #ffebee;
            border-color: #c62828;
            color: #b71c1c;
        }

        .form-alert.warning {
            background: #fff8e1;
            border-color: #f9a825;
            color: #8d6200;
        }

        .form-group {
            margin-bottom: 24px;
        }

        .form-label {
            display: block;
            font-size: 11px;
            font-weight: 500;
            color: #1565c0;
            margin-bottom: 4px;
            letter-spacing: 1.2px;
            text-transform: uppercase;
        }

        .form-input-wrapper {
            position: relative;
        }

        .form-input-wrapper .input-icon {
            position: absolute;
            left: 0;
            top: 50%;
            transform: translateY(-50%);
            color: #bdbdbd;
            font-size: 22px;
            pointer-events: none;
            transition: color 0.2s ease;
        }

        /* 16px font stops iOS Safari from zooming on focus; 48px = comfortable tap target */
        .form-input {
            width: 100%;
            height: 48px;
            padding: 0 44px 0 36px;
            border: none;
            border-bottom: 1px solid #e0e0e0;
            background: transparent;
            font-family: 'Roboto', sans-serif;
            font-size: 16px;
            color: #212121;
            outline: none;
            -webkit-appearance: none;
            appearance: none;
            transition: border-color 0.2s ease;
        }

        .form-input::placeholder {
            color: #bdbdbd;
            font-weight: 300;
        }

        .form-input:focus {
            border-bottom: 2px solid #1565c0;
        }

        .form-input:focus ~ .input-icon {
            color: #1565c0;
        }

        /* Show / hide password */
        .toggle-password {
            position: absolute;
            right: 0;
            top: 50%;
            transform: translateY(-50%);
            width: 44px;
            height: 44px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: transparent;
            border: none;
            color: #9e9e9e;
            cursor: pointer;
        }

        .toggle-password .material-icons {
            font-size: 22px;
        }

        .toggle-password:active {
            color: #1565c0;
        }

        .form-submit {
            width: 100%;
            min-height: 52px;
            padding: 0 24px;
            background: #1565c0;
            color: #ffffff;
            border: none;
            font-family: 'Roboto', sans-serif;
            font-size: 14px;
            font-weight: 500;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            transition: background 0.2s ease;
        }

        .form-submit:active {
            background: #0d47a1;
        }

        .form-submit:disabled {
            background: #90a4ae;
            cursor: default;
        }

        .form-submit .material-icons {
            font-size: 20px;
        }

        .form-divider {
            display: flex;
            align-items: center;
            gap: 16px;
            margin: 28px 0;
            color: #9e9e9e;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            font-weight: 500;
        }

        .form-divider::before,
        .form-divider::after {
            content: '';
            flex: 1;
            height: 1px;
            background: #e0e0e0;
        }

        .sso-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            min-height: 52px;
            padding: 0 16px;
            background: #ffffff;
            border: 2px solid #e0e0e0;
            color: #616161;
            font-family: 'Roboto', sans-serif;
            font-size: 13px;
            font-weight: 500;
            letter-spacing: 1px;
            text-transform: uppercase;
            text-decoration: none;
            transition: all 0.2s ease;
        }

        .sso-btn:active {
            border-color: #1565c0;
            color: #1565c0;
            background: #f5f5f5;
        }

        .sso-btn .material-icons {
            font-size: 20px;
        }

        .form-trust {
            margin-top: auto;
            padding-top: 32px;
            text-align: center;
            font-size: 11px;
            color: #9e9e9e;
            text-transform: uppercase;
            letter-spacing: 1.2px;
            font-weight: 500;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .form-trust .material-icons {
            font-size: 14px;
            color: #f9a825;
        }

        /* Entrance animation */
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(12px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        .form-header,
        .form-alert,
        .form-group,
        .form-submit,
        .form-divider,
        .sso-btn,
        .form-trust {
            animation: fadeUp 0.4s ease backwards;
        }

        .form-header   { animation-delay: 0.05s; }
        .form-alert    { animation-delay: 0.08s; }
        .form-group:nth-of-type(1) { animation-delay: 0.10s; }
        .form-group:nth-of-type(2) { animation-delay: 0.15s; }
        .form-submit   { animation-delay: 0.20s; }
        .form-divider  { animation-delay: 0.25s; }
        .sso-btn       { animation-delay: 0.30s; }
        .form-trust    { animation-delay: 0.35s; }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation: none !important;
                transition: none !important;
            }
        }

        /* Hover only where a real pointer exists (not sticky on touch) */
        @media (hover: hover) {
            .form-submit:hover:not(:disabled) { background: #0d47a1; }
            .sso-btn:hover {
                border-color: #1565c0;
                color: #1565c0;
                background: #f5f5f5;
            }
            .toggle-password:hover { color: #1565c0; }
        }

        /* =========================================================
           TABLET (≥ 600px) — roomier header
        ========================================================= */
        @media (min-width: 600px) {
            .brand-panel { padding-left: 40px; padding-right: 40px; }
            .brand-headline { font-size: 34px; }
            .form-panel { padding-top: 48px; }
        }

        /* =========================================================
           DESKTOP (≥ 969px) — split layout
        ========================================================= */
        @media (min-width: 969px) {
            .login-layout {
                display: grid;
                grid-template-columns: 1fr 1fr;
            }

            .brand-panel {
                padding: 64px 56px;
                display: flex;
                flex-direction: column;
                justify-content: space-between;
            }

            .brand-panel::before {
                top: -120px;
                right: -120px;
                width: 340px;
                height: 340px;
            }

            .brand-panel::after {
                bottom: -100px;
                left: -100px;
                width: 240px;
                height: 240px;
            }

            .brand-logo-mark { width: 44px; height: 44px; font-size: 20px; }
            .brand-logo-name { font-size: 15px; }

            .brand-content { margin-top: 0; max-width: 500px; }

            .brand-eyebrow {
                display: inline-flex;
                align-items: center;
                gap: 8px;
                padding: 7px 14px;
                background: rgba(249, 168, 37, 0.14);
                border-left: 3px solid #f9a825;
                color: #f9a825;
                font-size: 11px;
                font-weight: 700;
                letter-spacing: 1.8px;
                text-transform: uppercase;
                margin-bottom: 32px;
            }

            .brand-eyebrow::before {
                content: '';
                width: 6px;
                height: 6px;
                background: #f9a825;
                border-radius: 50%;
                animation: pulse 2s ease-in-out infinite;
            }

            @keyframes pulse {
                0%, 100% { opacity: 1; }
                50% { opacity: 0.3; }
            }

            .brand-headline {
                font-size: 52px;
                line-height: 1.08;
                letter-spacing: -1.5px;
                margin-bottom: 24px;
            }

            .brand-subline {
                display: block;
                font-size: 15px;
                line-height: 1.75;
                color: rgba(255, 255, 255, 0.65);
                max-width: 440px;
            }

            .brand-features {
                list-style: none;
                margin-top: 40px;
                display: flex;
                flex-direction: column;
                gap: 14px;
            }

            .brand-features li {
                display: flex;
                align-items: center;
                gap: 12px;
                font-size: 13px;
                color: rgba(255, 255, 255, 0.75);
            }

            .brand-features li .material-icons {
                font-size: 16px;
                color: #f9a825;
                background: rgba(249, 168, 37, 0.12);
                padding: 4px;
            }

            .brand-footer {
                position: relative;
                z-index: 2;
                display: grid;
                grid-template-columns: repeat(3, 1fr);
                gap: 24px;
                padding-top: 32px;
                border-top: 1px solid rgba(255, 255, 255, 0.1);
            }

            .brand-stat-value {
                font-size: 20px;
                font-weight: 700;
                letter-spacing: -0.5px;
                margin-bottom: 6px;
                line-height: 1;
            }

            .brand-stat-label {
                font-size: 10px;
                text-transform: uppercase;
                letter-spacing: 1.4px;
                color: rgba(255, 255, 255, 0.5);
                font-weight: 500;
            }

            .form-panel {
                align-items: center;
                padding: 40px;
            }

            .form-header { margin-bottom: 40px; }
            .form-title { font-size: 32px; }

            .form-trust { margin-top: 40px; padding-top: 24px; border-top: 1px solid #f0f0f0; }
        }
    </style>
</head>

<body>

<div class="login-layout">

    <!-- BRAND (compact header on phones, full panel on desktop) -->
    <div class="brand-panel">

        <div class="brand-logo">
            <div class="brand-logo-mark"><?= strtoupper(substr($appName, 0, 1)) ?></div>
            <div class="brand-logo-name"><?= htmlspecialchars($appName) ?></div>
        </div>

        <div class="brand-content">

            <span class="brand-eyebrow">Student &amp; Faculty Portal</span>

            <h1 class="brand-headline">
                Your academics,<br>
                <span class="highlight">in one place.</span>
            </h1>

            <p class="brand-subline">
                Curriculum, schedules, and grades for students, faculty,
                and administrators, all unified in a single platform.
            </p>

            <ul class="brand-features">
                <li>
                    <i class="material-icons">check</i>
                    Track your curriculum and grades
                </li>
                <li>
                    <i class="material-icons">check</i>
                    Plan your next semester's subjects
                </li>
                <li>
                    <i class="material-icons">check</i>
                    Role-based access for students, faculty, and admins
                </li>
            </ul>

        </div>

        <div class="brand-footer">
            <div>
                <div class="brand-stat-value">Curriculum</div>
                <div class="brand-stat-label">Plan</div>
            </div>
            <div>
                <div class="brand-stat-value">Schedules</div>
                <div class="brand-stat-label">Manage</div>
            </div>
            <div>
                <div class="brand-stat-value">Grades</div>
                <div class="brand-stat-label">Track</div>
            </div>
        </div>

    </div>

    <!-- FORM -->
    <div class="form-panel">

        <div class="form-container">

            <div class="form-header">
                <h2 class="form-title">Welcome <strong>back</strong></h2>
                <p class="form-subtitle">Sign in to access your dashboard</p>
            </div>

            <?php if ($error !== ''): ?>
                <div class="form-alert error" role="alert">
                    <i class="material-icons">error_outline</i>
                    <span><?= htmlspecialchars($error) ?></span>
                </div>
            <?php endif; ?>

            <?php if (isset($_GET['timeout'])): ?>
                <div class="form-alert warning" role="status">
                    <i class="material-icons">schedule</i>
                    <span>Your session has expired due to inactivity. Please log in again.</span>
                </div>
            <?php endif; ?>

            <form method="POST" id="loginForm">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">

                <div class="form-group">
                    <label class="form-label" for="login">Username or Email</label>
                    <div class="form-input-wrapper">
                        <input
                            id="login"
                            name="login"
                            type="text"
                            class="form-input"
                            placeholder="Username or email"
                            autocomplete="username"
                            autocapitalize="none"
                            autocorrect="off"
                            spellcheck="false"
                            inputmode="email"
                            enterkeyhint="next"
                            required
                        >
                        <i class="material-icons input-icon">person_outline</i>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="password">Password</label>
                    <div class="form-input-wrapper">
                        <input
                            id="password"
                            name="password"
                            type="password"
                            class="form-input"
                            placeholder="••••••••"
                            autocomplete="current-password"
                            enterkeyhint="go"
                            required
                        >
                        <i class="material-icons input-icon">lock_outline</i>
                        <button type="button" class="toggle-password" id="togglePassword" aria-label="Show password">
                            <i class="material-icons">visibility</i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="form-submit" id="submitBtn">
                    <span id="submitLabel">Sign in</span>
                    <i class="material-icons">arrow_forward</i>
                </button>

            </form>

            <!-- Google Login Section -->
            <div class="form-divider">Student or faculty?</div>

            <a href="<?= htmlspecialchars($authUrl) ?>" class="sso-btn">
                <i class="material-icons">school</i>
                Sign in with Google
            </a>

            <div class="form-trust">
                <i class="material-icons">verified_user</i>
                Authorized users only
            </div>

        </div>

    </div>

</div>

<script>
    (function () {
        var form      = document.getElementById('loginForm');
        var pwd       = document.getElementById('password');
        var toggle    = document.getElementById('togglePassword');
        var submitBtn = document.getElementById('submitBtn');
        var label     = document.getElementById('submitLabel');

        // Show / hide password
        toggle.addEventListener('click', function () {
            var show = pwd.type === 'password';
            pwd.type = show ? 'text' : 'password';
            toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
            toggle.querySelector('.material-icons').textContent = show ? 'visibility_off' : 'visibility';
        });

        // Prevent double taps on slow mobile connections
        form.addEventListener('submit', function () {
            submitBtn.disabled = true;
            label.textContent = 'Signing in…';
        });

        // Re-enable if the user returns via the back button (bfcache)
        window.addEventListener('pageshow', function (e) {
            if (e.persisted) {
                submitBtn.disabled = false;
                label.textContent = 'Sign in';
            }
        });
    })();
</script>

</body>

</html>