CREATE TABLE `activity_logs` (
    `activity_log_id` int(11) NOT NULL,
    `user_id` varchar(50) DEFAULT NULL,
    `user_email` varchar(50) DEFAULT NULL,
    `activity_log_action` varchar(50) NOT NULL,
    `activity_log_status` enum('success','failed') DEFAULT 'success',
    `activity_log_ip_address` varchar(45) DEFAULT NULL,
    `activity_log_user_agent` varchar(255) DEFAULT NULL,
    `activity_log_created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


CREATE TABLE IF NOT EXISTS users(
    user_id INT AUTO_INCREMENT PRIMARY KEY,

    user_email VARCHAR(50) UNIQUE NOT NULL,
    user_username VARCHAR(20) UNIQUE NOT NULL,
    user_password VARCHAR(255) NOT NULL,
    user_role ENUM('admin','manager', 'user') NOT NULL DEFAULT 'user',
    
    user_created_at TIMESTAMP
        DEFAULT CURRENT_TIMESTAMP,
    
    user_updated_at TIMESTAMP
        DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4;

INSERT INTO users
(
    user_email,
    user_username,
    user_password,
    user_role
)
VALUES
(
    'admin@example.com',
    'admin',
    '$2y$10$HNfhClczEWBxcFuJwP53iu2Y75Tba7IEtmX8vX.1tp0dZ5EVt9CbO',
    'admin'
),
(
    'manager@example.com',
    'manager',
    '$2y$10$HNfhClczEWBxcFuJwP53iu2Y75Tba7IEtmX8vX.1tp0dZ5EVt9CbO',
    'manager'
),
(
    'user@example.com',
    'user',
    '$2y$10$HNfhClczEWBxcFuJwP53iu2Y75Tba7IEtmX8vX.1tp0dZ5EVt9CbO',
    'user'
);

-- User verification
ALTER TABLE users
ADD COLUMN user_verified TINYINT(1) NOT NULL DEFAULT 0 AFTER user_role;

-- Mark existing users as verified so they aren't locked out
UPDATE users SET user_verified = 1;

CREATE TABLE user_sessions(
    session_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    session_start DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    session_end DATETIME DEFAULT NULL,
    session_duration INT DEFAULT NULL,

    CONSTRAINT fk_user_sessions_user_id 
        FOREIGN KEY (user_id) 
        REFERENCES users(user_id) 
        ON DELETE CASCADE
        ON UPDATE CASCADE
);

CREATE TABLE IF NOT EXISTS password_reset_requests (
    reset_request_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    reset_request_status ENUM('pending','done') NOT NULL DEFAULT 'pending',
    reset_request_created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    reset_request_resolved_at TIMESTAMP NULL,
    reset_request_resolved_by INT NULL,

    reset_pending_marker TINYINT
        GENERATED ALWAYS AS (
            CASE WHEN reset_request_status = 'pending' THEN 1 ELSE NULL END
        ) STORED,

    CONSTRAINT fk_reset_request_user
        FOREIGN KEY (user_id) REFERENCES users(user_id)
        ON DELETE CASCADE,

    CONSTRAINT fk_reset_request_admin
        FOREIGN KEY (reset_request_resolved_by) REFERENCES users(user_id)
        ON DELETE SET NULL,

    UNIQUE KEY uniq_pending_per_user (user_id, reset_pending_marker)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. Add faculty_id to users table
ALTER TABLE users 
ADD COLUMN faculty_id INT NULL AFTER student_id,
ADD CONSTRAINT fk_users_faculty FOREIGN KEY (faculty_id) REFERENCES faculty(faculty_id) ON DELETE SET NULL;

-- 1. Expand the ENUM to include all new roles (keeping 'user' temporarily)
ALTER TABLE users 
MODIFY COLUMN user_role ENUM('admin', 'manager', 'student', 'faculty', 'user') NOT NULL DEFAULT 'student';

-- 2. Update existing 'user' records to 'student' by default
-- (You can manually change specific users to 'faculty' afterward if needed)
UPDATE users SET user_role = 'student' WHERE user_role = 'user';

-- 3. Remove the old 'user' role and set the default to 'student'
ALTER TABLE users 
MODIFY COLUMN user_role ENUM('admin', 'manager', 'student', 'faculty') NOT NULL DEFAULT 'student';