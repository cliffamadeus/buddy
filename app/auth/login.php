
<?php
require '../../config/config.php';

// Initialize Google Client
$client = new Google\Client();
$client->setClientId(GOOGLE_CLIENT_ID);
$client->setClientSecret(GOOGLE_CLIENT_SECRET);
$client->setRedirectUri(GOOGLE_REDIRECT_URI);
$client->addScope("email");
$client->addScope("profile");

// Generate Auth URL
$authUrl = $client->createAuthUrl();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Login - ICS Buddy</title>
</head>
<body>
    <h1>Login</h1>
    
    <!-- Existing Login Form -->
    <form method="POST" action="process-login.php">
        <p>
            <label>Email or Username</label><br>
            <input type="text" name="login_id" required>
        </p>
        <p>
            <label>Password</label><br>
            <input type="password" name="password" required>
        </p>
        <button type="submit">Login</button>
    </form>

    <hr>

    <!-- New Google Login Button -->
    <h3>For Faculty & Students</h3>
    <a href="<?= htmlspecialchars($authUrl) ?>">
        <button type="button" style="padding: 10px; background-color: #db4437; color: white; border: none; border-radius: 4px; cursor: pointer;">
            Sign in with Google
        </button>
    </a>
</body>
</html>