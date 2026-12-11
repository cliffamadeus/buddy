<?php
session_start();

require_once(__DIR__ . '/../functions/activity.php');
require_once(__DIR__ . '/../functions/auth.php');
require_once(__DIR__ . '/../functions/redirect.php');
require_once(__DIR__ . '/../functions/session.php');
require_once(__DIR__ . '/../functions/csrf.php');
require_once(__DIR__ . '/../functions/secure-url.php');

require_once(__DIR__ . '/../functions/app/course-plan.php');

define('BASE_URL','http://localhost/ics-buddy');

require_once(__DIR__ . '/../vendor/autoload.php');
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->load();

define('DB_HOST',$_ENV['DB_HOST'] ?? '');
define('DB_NAME',$_ENV['DB_NAME'] ?? '');
define('DB_USER',$_ENV['DB_USER'] ?? '');
define('DB_PASS',$_ENV['DB_PASS'] ?? '');

// Add Google OAuth Constants
define('GOOGLE_CLIENT_ID', $_ENV['GOOGLE_CLIENT_ID'] ?? '');
define('GOOGLE_CLIENT_SECRET', $_ENV['GOOGLE_CLIENT_SECRET'] ?? '');
define('GOOGLE_REDIRECT_URI', $_ENV['GOOGLE_REDIRECT_URI'] ?? '');

// Add Secure Salt
define('SECURE_URL_SALT', $_ENV['SECURE_URL_SALT'] ?? 'fallback_secret_key_change_me');
try{
    $pdo =new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" .DB_NAME, DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
}catch(PDOException $e){
    die("Connection failed: " . $e->getMessage());
}
?>