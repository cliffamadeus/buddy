<?php
require '../../../config/config.php';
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
        header('Location: import-students.php'); exit;
    }

    $filePath = $tempDir . $tempFileName;
    
    if (file_exists($filePath)) {
        $pdo->beginTransaction();
        try {
            $handle = fopen($filePath, "r");
            $bom = fread($handle, 3);
            if ($bom !== "\xEF\xBB\xBF") rewind($handle);
            fgetcsv($handle); // skip header

            $stmtStudent = $pdo->prepare("INSERT INTO students (student_school_id, student_last_name, student_first_name, student_middle_name, student_course) VALUES (?, ?, ?, ?, ?)");
            $stmtUser = $pdo->prepare("INSERT INTO users (student_id, user_email, user_username, user_password, user_role, user_verified) VALUES (?, ?, ?, ?, 'student', 0)");
            
            $successCount = 0;
            $defaultPassword = password_hash('password123', PASSWORD_DEFAULT);
            
            while (($data = fgetcsv($handle)) !== FALSE) {
                if (empty($data[0])) continue; 
                
                // Map the reordered columns
                $schoolId   = trim($data[0]);
                $lastName   = trim($data[1]);
                $firstName  = trim($data[2]);
                $middleName = trim($data[3]);
                $middleName = $middleName === '' ? null : $middleName; // Handle empty middle name
                $course     = trim($data[4]);
                $email      = trim($data[5]);

                // Auto-generate Username from First Name
                $username = strtolower($firstName);

                $stmtStudent->execute([$schoolId, $lastName, $firstName, $middleName, $course]);
                $studentId = (int)$pdo->lastInsertId();
                
                $stmtUser->execute([$studentId, $email, $username, $defaultPassword]);
                $successCount++;
            }
            fclose($handle);
            $pdo->commit();
            @unlink($filePath);
            
            logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'import-students', 'success');
            $_SESSION['alert'] = "Successfully imported $successCount students.";
            header('Location: students.php'); exit;
        } catch (PDOException $e) {
            $pdo->rollBack();
            $_SESSION['alert'] = ($e->errorInfo[1] === 1062) ? 'Import failed: Duplicate School ID, Email, or Username (First Name) found.' : 'Import failed: Database error.';
            header('Location: import-students.php'); exit;
        }
    } else {
        $_SESSION['alert'] = 'Temporary file expired. Please upload again.';
        header('Location: import-students.php'); exit;
    }
}

$previewData = null;
$tempFileName = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['preview_import'])) {
    if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
        $_SESSION['alert'] = 'Please upload a valid CSV file.';
        header('Location: import-students.php'); exit;
    }

    $file = $_FILES['csv_file']['tmp_name'];
    $tempFileName = 'import_stu_' . time() . '_' . uniqid() . '.csv';
    
    if (move_uploaded_file($file, $tempDir . $tempFileName)) {
        $handle = fopen($tempDir . $tempFileName, "r");
        $bom = fread($handle, 3);
        if ($bom !== "\xEF\xBB\xBF") rewind($handle);
        
        $headers = fgetcsv($handle);
        if (!$headers) {
            $_SESSION['alert'] = 'The uploaded CSV file is empty.';
            @unlink($tempDir . $tempFileName);
            header('Location: import-students.php'); exit;
        }
        
        $previewData = [];
        $rowCount = 0;
        $hasErrors = false;
        
        while (($data = fgetcsv($handle)) !== FALSE && $rowCount < 100) {
            if (empty($data[0])) continue;
            
            // Ensure 6 columns
            if (count($data) < 6) {
                $_SESSION['alert'] = "Error on row " . ($rowCount + 2) . ": Missing columns.";
                $hasErrors = true; break;
            }
            
            // Clean up
            foreach ($data as $key => $val) {
                $data[$key] = trim(preg_replace('/\s+/', ' ', $val));
            }
            
            // Inject auto-generated username and password for preview
            // Note: First Name is now at index 2 ($data[2])
            $data[6] = strtolower($data[2]); // Username from First Name
            $data[7] = 'password123';        // Password
            
            $previewData[] = $data;
            $rowCount++;
        }
        fclose($handle);

        if ($hasErrors) {
            @unlink($tempDir . $tempFileName);
            header('Location: import-students.php'); exit;
        }
    } else {
        $_SESSION['alert'] = 'Failed to save temporary file.';
        header('Location: import-students.php'); exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><title>Import Students</title></head>
<body>
    <h1>Import Students via CSV</h1>
    <nav><a href="index.php">Dashboard</a> | <a href="index.php">Back to Students</a></nav>
    <hr>

    <?php if ($previewData === null): ?>
        <h2>Step 1: Upload CSV</h2>
        <p>Format: <strong>student_school_id, student_last_name, student_first_name, student_middle_name, student_course, user_email</strong></p>
        <p><em>Note: Username is auto-generated from the First Name, and password defaults to 'password123'. Middle name can be left blank.</em></p>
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
                    <th>School ID</th><th>Last Name</th><th>First Name</th><th>Middle Name</th><th>Course</th><th>Email</th><th>Username (Auto)</th><th>Password (Auto)</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($previewData as $row): ?>
                    <tr>
                        <?php for($i=0; $i<8; $i++): ?>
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
            <button type="submit" name="confirm_import" onclick="return confirm('Import these students?');">Confirm & Import</button>
            <a href="import-students.php">Cancel</a>
        </form>
    <?php endif; ?>
    <?php if (isset($_SESSION['alert'])): ?><script>alert(<?= json_encode($_SESSION['alert']) ?>);</script><?php unset($_SESSION['alert']); ?><?php endif; ?>
</body>
</html>