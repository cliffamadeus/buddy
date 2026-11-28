<?php
require '../config/config.php';

$client = new Google\Client();
$client->setClientId(GOOGLE_CLIENT_ID);
$client->setClientSecret(GOOGLE_CLIENT_SECRET);
$client->setRedirectUri(GOOGLE_REDIRECT_URI);

// 1. Check if code is present
if (isset($_GET['code'])) {
    $token = $client->fetchAccessTokenWithAuthCode($_GET['code']);
    
    if (!isset($token['error'])) {
        $client->setAccessToken($token['access_token']);

        // 2. Get user profile from Google
        $google_oauth = new Google\Service\Oauth2($client);
        $google_account_info = $google_oauth->userinfo->get();
        
        $email = $google_account_info->email;
        $google_id = $google_account_info->id;

        // 3. Find user in database by Google ID or Email
        $stmt = $pdo->prepare("SELECT * FROM users WHERE google_id = ? OR user_email = ?");
        $stmt->execute([$google_id, $email]);
        $user = $stmt->fetch();

        if ($user) {
            // 4. Link Google ID if they haven't logged in with Google before
            if (empty($user['google_id'])) {
                $updateStmt = $pdo->prepare("UPDATE users SET google_id = ? WHERE user_id = ?");
                $updateStmt->execute([$google_id, $user['user_id']]);
            }

            // 5. Check verification status
            if ($user['user_verified'] == 0) {
                $_SESSION['alert'] = 'Your account is not yet verified by the administration.';
                header('Location: ' . BASE_URL . '/app/auth/login.php');
                exit;
            }

            // 6. Set Sessions
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['user_email'] = $user['user_email'];
            $_SESSION['user_role'] = $user['user_role'];

            // Log Activity
            logActivity($pdo, $user['user_id'], $user['user_email'], 'login-google', 'success');

            // 7. Redirect based on Role
            if ($user['user_role'] === 'admin' || $user['user_role'] === 'manager') {
                header('Location: ' . BASE_URL . '/app/manager/index.php');
            } else {
                header('Location: ' . BASE_URL . '/app/user/index.php'); // Or student/faculty dashboard
            }
            exit;

        } else {
            // 8. User doesn't exist in our DB
            $_SESSION['alert'] = 'No account found for this Google email. Please contact the administrator.';
            header('Location: ' . BASE_URL . '/app/auth/login.php');
            exit;
        }
    }
}

$_SESSION['alert'] = 'Google authentication failed or was cancelled.';
header('Location: ' . BASE_URL . '/app/auth/login.php');
exit;

?>