<?php
require '../../config/config.php';
requireRole('manager');
requireCsrfToken();

$tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_import'])) {
    $password = $_POST['manager_password'] ?? '';
    $tempFileName = $_POST['temp_file'] ?? '';
    
    $stmt = $pdo->prepare("SELECT user_password FROM users WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['user_password'])) {
        $_SESSION['alert'] = 'Incorrect password. Import cancelled.';
        header('Location: import-faculties.php'); exit;
    }

    $filePath = $tempDir . $tempFileName;
    
    if (file_exists($filePath)) {
        $pdo->beginTransaction();
        try {
            $handle = fopen($filePath, "r");
            $bom = fread($handle, 3);
            if ($bom !== "\xEF\xBB\xBF") rewind($handle);
            fgetcsv($handle); // skip header

            $stmtFaculty = $pdo->prepare("INSERT INTO faculty (faculty_school_id, faculty_first_name, faculty_last_name, faculty_department, faculty_status, faculty_school_year) VALUES (?, ?, ?, ?, ?, ?)");
            $stmtUser = $pdo->prepare("INSERT INTO users (faculty_id, user_email, user_username, user_password, user_role, user_verified) VALUES (?, ?, ?, ?, 'user', 0)");
            
            $successCount = 0;
            $defaultPassword = password_hash('password123', PASSWORD_DEFAULT);

            while (($data = fgetcsv($handle)) !== FALSE) {
                if (empty($data[0])) continue; 
                $schoolId   = trim($data[0]);
                $firstName  = trim($data[1]);
                $lastName   = trim($data[2]);
                $dept       = trim($data[3]);
                $status     = trim($data[4]);
                $schoolYear = trim($data[5]);
                $email      = trim($data[6]);

                // Auto-generate Username from First Name
                $username = strtolower($firstName);

                $stmtFaculty->execute([$schoolId, $firstName, $lastName, $dept, $status, $schoolYear]);
                $facultyId = (int)$pdo->lastInsertId();
                
                $stmtUser->execute([$facultyId, $email, $username, $defaultPassword]);
                $successCount++;
            }
            fclose($handle);
            $pdo->commit();
            @unlink($filePath);
            
            logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'import-faculties', 'success');
            $_SESSION['alert'] = "Successfully imported $successCount faculties.";
            header('Location: faculties.php'); exit;
        } catch (PDOException $e) {
            $pdo->rollBack();
            $_SESSION['alert'] = ($e->errorInfo[1] === 1062) ? 'Import failed: Duplicate School ID, Email, or Username (First Name) found.' : 'Import failed: Database error.';
            header('Location: import-faculties.php'); exit;
        }
    } else {
        $_SESSION['alert'] = 'Temporary file expired. Please upload again.';
        header('Location: import-faculties.php'); exit;
    }
}

$previewData = null;
$tempFileName = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['preview_import'])) {
    if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
        $_SESSION['alert'] = 'Please upload a valid CSV file.';
        header('Location: import-faculties.php'); exit;
    }

    $file = $_FILES['csv_file']['tmp_name'];
    $tempFileName = 'import_fac_' . time() . '_' . uniqid() . '.csv';
    
    if (move_uploaded_file($file, $tempDir . $tempFileName)) {
        $handle = fopen($tempDir . $tempFileName, "r");
        $bom = fread($handle, 3);
        if ($bom !== "\xEF\xBB\xBF") rewind($handle);
        
        $headers = fgetcsv($handle);
        if (!$headers) {
            $_SESSION['alert'] = 'The uploaded CSV file is empty.';
            @unlink($tempDir . $tempFileName);
            header('Location: import-faculties.php'); exit;
        }
        
        $previewData = [];
        $rowCount = 0;
        $hasErrors = false;
        
        while (($data = fgetcsv($handle)) !== FALSE && $rowCount < 100) {
            if (empty($data[0])) continue;
            
            // Ensure 7 columns for faculty import
            if (count($data) < 7) {
                $_SESSION['alert'] = "Error on row " . ($rowCount + 2) . ": Missing columns.";
                $hasErrors = true; break;
            }
            
            // Clean up
            foreach ($data as $key => $val) {
                $data[$key] = trim(preg_replace('/\s+/', ' ', $val));
            }
            
            // Inject auto-generated username and password
            $data[7] = strtolower($data[1]); // Username from First Name
            $data[8] = 'password123';        // Password
            
            $previewData[] = $data;
            $rowCount++;
        }
        fclose($handle);

        if ($hasErrors) {
            @unlink($tempDir . $tempFileName);
            header('Location: import-faculties.php'); exit;
        }
    } else {
        $_SESSION['alert'] = 'Failed to save temporary file.';
        header('Location: import-faculties.php'); exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><title>Import Faculties</title></head>
<body>
    <h1>Import Faculties via CSV</h1>
    <nav><a href="index.php">Dashboard</a> | <a href="faculties.php">Back to Faculties</a></nav>
    <hr>

    <?php if ($previewData === null): ?>
        <h2>Step 1: Upload CSV</h2>
        <p>Format: <strong>faculty_school_id, faculty_first_name, faculty_last_name, faculty_department, faculty_status, faculty_school_year, user_email</strong></p>
        <p><em>Note: Username is auto-generated as the lowercase first name, and password defaults to 'password123'.</em></p>
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <p><input type="file" name="csv_file" accept=".csv" required></p>
            <button type="submit" name="preview_import">Preview Data</button>
        </form>
    <?php else: ?>
        <h2>Step 2: Preview & Confirm</h2>
        <table border="1" cellpadding="8" style="margin-bottom: 20px;">
            <thead>
                <tr>
                    <th>School ID</th><th>First Name</th><th>Last Name</th><th>Dept</th><th>Status</th><th>School Year</th><th>Email</th><th>Username (Auto)</th><th>Password (Auto)</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($previewData as $row): ?>
                    <tr>
                        <?php for($i=0; $i<9; $i++): ?>
                            <td><?= htmlspecialchars($row[$i] ?? '') ?></td>
                        <?php endfor; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <input type="hidden" name="temp_file" value="<?= htmlspecialchars($tempFileName) ?>">
            <h3>Confirm Import</h3>
            <p><label>Enter Manager Password:</label><br><input type="password" name="manager_password" required></p>
            <button type="submit" name="confirm_import" onclick="return confirm('Import these faculties?');">Confirm & Import</button>
            <a href="import-faculties.php">Cancel</a>
        </form>
    <?php endif; ?>
    <?php if (isset($_SESSION['alert'])): ?><script>alert(<?= json_encode($_SESSION['alert']) ?>);</script><?php unset($_SESSION['alert']); ?><?php endif; ?>
</body>
</html>