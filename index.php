<?php
require_once 'config/config.php';

// Redirect if already logged in
if(isset($_SESSION['user_id'])){
    header('Location: ' . BASE_URL . '/app/' . $_SESSION['user_role'] . '/index.php');
    exit;
}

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

            header('Location: ' . BASE_URL . '/app/' . $_SESSION['user_role'] . '/index.php');
            exit;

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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login</title>
    <style>
        .google-btn {
            display: inline-block;
            background-color: #db4437;
            color: white;
            padding: 10px 15px;
            text-decoration: none;
            border-radius: 4px;
            font-family: sans-serif;
            font-size: 14px;
            margin-top: 15px;
        }
        .google-btn:hover {
            background-color: #c53929;
        }
        .divider {
            margin: 20px 0;
            border-top: 1px solid #ccc;
            width: 300px;
        }
    </style>
</head>
<body>

<form method="POST">
    <label>Username or Email</label>
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>" >
    <input type="text" name="login" required>
    <br>
    <br>
    <label>Password</label>
    <input type="password" name="password" required>
    <br>
    <button type="submit">Sign In</button>
</form>

<!-- Google Login Section -->
<div class="divider"></div>

<p>Are you a student or faculty member?</p>
<a href="<?= htmlspecialchars($authUrl) ?>" class="google-btn">
    Sign in with Google
</a>

<?php if ($error !== ''): ?>
    <p style="color: red;">
        <?= htmlspecialchars($error) ?>
    </p>
<?php endif; ?>

<?php if (isset($_GET['timeout'])): ?>
    <p style="color: orange;">Your session has expired due to inactivity. Please log in again.</p>
<?php endif; ?>

</body>
</html>