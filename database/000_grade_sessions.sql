CREATE TABLE IF NOT EXISTS grade_sessions (
    session_id INT AUTO_INCREMENT PRIMARY KEY,
    manager_id INT NOT NULL,
    student_id INT NOT NULL,
    session_start TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    session_end TIMESTAMP NULL,
    minutes_spent INT NULL,
    FOREIGN KEY (manager_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- If you already created the table with minutes_spent, rename it:
ALTER TABLE grade_sessions CHANGE minutes_spent time_spent VARCHAR(50);
-- Note: We are changing it to VARCHAR so we can store a formatted string like "5 mins" instead of just an integer.