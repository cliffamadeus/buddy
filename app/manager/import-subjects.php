<?php

require '../../config/config.php';

requireRole('manager');
requireCsrfToken();

// Use the system's default temp directory (guaranteed writable)
$tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR;

// Handle POST request (Password Confirmation & Insertion)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_import'])) {
    
    $password = $_POST['manager_password'] ?? '';
    $tempFileName = $_POST['temp_file'] ?? '';
    
    // 1. Verify Manager Password
    $stmt = $pdo->prepare("SELECT user_password FROM users WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['user_password'])) {
        $_SESSION['alert'] = 'Incorrect password. Import cancelled.';
        header('Location: import-subjects.php');
        exit;
    }

    // 2. Process CSV
    $filePath = $tempDir . $tempFileName;
    
    if (file_exists($filePath)) {
        $pdo->beginTransaction();
        try {
            $handle = fopen($filePath, "r");
            
            // Remove BOM from the first line if it exists
            $bom = fread($handle, 3);
            if ($bom !== "\xEF\xBB\xBF") {
                rewind($handle); // Not a BOM, go back to start
            }

            // Skip the header row
            fgetcsv($handle);

            $stmt = $pdo->prepare("
                INSERT INTO subjects (subject_code, subject_title, subject_lec_hours, subject_lab_hours, subject_units) 
                VALUES (?, ?, ?, ?, ?)
            ");

            $successCount = 0;
            while (($data = fgetcsv($handle)) !== FALSE) {
                if (empty($data[0])) continue; // Skip empty rows

                // Clean up the data
                $code  = trim($data[0]);
                $title = trim(preg_replace('/\s+/', ' ', $data[1] ?? ''));
                $lec   = (float)($data[2] ?? 0);
                $lab   = (float)($data[3] ?? 0);
                $units = (float)($data[4] ?? 0);

                $stmt->execute([$code, $title, $lec, $lab, $units]);
                $successCount++;
            }
            fclose($handle);

            $pdo->commit();
            
            // Clean up the temp file after successful import
            @unlink($filePath);

            logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'import-subjects', 'success');
            $_SESSION['alert'] = "Successfully imported $successCount subjects.";
            header('Location: subjects.php');
            exit;

        } catch (PDOException $e) {
            $pdo->rollBack();
            $_SESSION['alert'] = ($e->errorInfo[1] === 1062) ? 'Import failed: Duplicate subject code found in CSV.' : 'Import failed: Database error.';
            header('Location: import-subjects.php');
            exit;
        }
    } else {
        $_SESSION['alert'] = 'Temporary file expired or could not be found. Please upload again.';
        header('Location: import-subjects.php');
        exit;
    }
}

// Handle POST request (Generate Preview)
$previewData = null;
$tempFileName = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['preview_import'])) {
    
    // 1. Check for upload errors
    if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
        $errorCode = $_FILES['csv_file']['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($errorCode === UPLOAD_ERR_INI_SIZE || $errorCode === UPLOAD_ERR_FORM_SIZE) {
            $_SESSION['alert'] = 'Upload failed: The file is too large.';
        } elseif ($errorCode === UPLOAD_ERR_PARTIAL) {
            $_SESSION['alert'] = 'Upload failed: The file was only partially uploaded.';
        } else {
            $_SESSION['alert'] = 'Please upload a valid CSV file.';
        }
        header('Location: import-subjects.php');
        exit;
    }

    $file = $_FILES['csv_file']['tmp_name'];
    $tempFileName = 'import_' . time() . '_' . uniqid() . '.csv';
    
    if (move_uploaded_file($file, $tempDir . $tempFileName)) {
        
        $handle = fopen($tempDir . $tempFileName, "r");
        
        // 2. Remove BOM from the first line if it exists
        $bom = fread($handle, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($handle); // Not a BOM, go back to start
        }

        // 3. Check if file has a header / is not empty
        $headers = fgetcsv($handle);
        if (!$headers) {
            $_SESSION['alert'] = 'The uploaded CSV file is empty or invalid.';
            @unlink($tempDir . $tempFileName);
            header('Location: import-subjects.php');
            exit;
        }
        
        $previewData = [];
        $rowCount = 0;
        $hasErrors = false;
        
        // 4. Read up to 100 rows for preview and validate columns
        while (($data = fgetcsv($handle)) !== FALSE && $rowCount < 100) {
            if (empty($data[0])) continue; // Skip empty rows
            
            // Validate column count (Must be at least 5)
            if (count($data) < 5) {
                $_SESSION['alert'] = "Error on row " . ($rowCount + 2) . ": Missing columns. Check for missing commas or invalid formatting.";
                $hasErrors = true;
                break;
            }
            
            // Clean up data for the preview so it looks nice
            $data[0] = trim($data[0]);
            $data[1] = trim(preg_replace('/\s+/', ' ', $data[1]));
            $data[2] = trim($data[2]);
            $data[3] = trim($data[3]);
            $data[4] = trim($data[4]);
            
            $previewData[] = $data;
            $rowCount++;
        }
        fclose($handle);

        // If an error was caught in the loop, delete temp file and redirect
        if ($hasErrors) {
            @unlink($tempDir . $tempFileName);
            header('Location: import-subjects.php');
            exit;
        }

    } else {
        $_SESSION['alert'] = 'Failed to save temporary file. Check server permissions.';
        header('Location: import-subjects.php');
        exit;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Import Subjects - Library System</title>
</head>
<body>
    <h1>Import Subjects via CSV</h1>
    <nav>
        <a href="index.php">Dashboard</a> |
        <a href="subjects.php">Back to Subjects</a>
    </nav>
    <hr>

    <?php if ($previewData === null): ?>
        <!-- Step 1: Upload CSV -->
        <h2>Step 1: Upload CSV</h2>
        <p>Ensure your CSV has the following columns in order: <strong>subject_code, subject_title, subject_lec_hours, subject_lab_hours, subject_units</strong></p>
        <p><em>Note: If your CSV contains line breaks inside a cell, the preview will clean them up.</em></p>
        
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <p>
                <input type="file" name="csv_file" accept=".csv" required>
            </p>
            <button type="submit" name="preview_import">Preview Data</button>
        </form>

    <?php else: ?>
        <!-- Step 2: Preview and Confirm -->
        <h2>Step 2: Preview & Confirm</h2>
        <p>Showing up to 100 rows. If this looks correct, enter your password to confirm the import.</p>

        <table border="1" cellpadding="8" style="margin-bottom: 20px;">
            <thead>
                <tr>
                    <th>Subject Code</th>
                    <th>Title</th>
                    <th>Lec Hours</th>
                    <th>Lab Hours</th>
                    <th>Units</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($previewData as $row): ?>
                    <tr>
                        <td><?= htmlspecialchars($row[0] ?? '') ?></td>
                        <td><?= htmlspecialchars($row[1] ?? '') ?></td>
                        <td><?= htmlspecialchars($row[2] ?? '') ?></td>
                        <td><?= htmlspecialchars($row[3] ?? '') ?></td>
                        <td><?= htmlspecialchars($row[4] ?? '') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <!-- We pass the temp file name to bypass uploading it again -->
            <input type="hidden" name="temp_file" value="<?= htmlspecialchars($tempFileName) ?>">
            
            <h3>Confirm Import</h3>
            <p>
                <label>Enter Manager Password:</label><br>
                <input type="password" name="manager_password" required>
            </p>
            
            <button type="submit" name="confirm_import" onclick="return confirm('Are you sure you want to import these subjects?');">Confirm & Import</button>
            <a href="import-subjects.php">Cancel</a>
        </form>
    <?php endif; ?>

    <?php if (isset($_SESSION['alert'])): ?>
        <script>alert(<?= json_encode($_SESSION['alert']) ?>);</script>
        <?php unset($_SESSION['alert']); ?>
    <?php endif; ?>
</body>
</html>