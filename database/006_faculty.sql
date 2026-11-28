-- 1. Create Specializations Table
CREATE TABLE IF NOT EXISTS specializations (
    specialization_id INT AUTO_INCREMENT PRIMARY KEY,
    specialization_name VARCHAR(100) UNIQUE NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Insert some default specializations for testing
INSERT IGNORE INTO specializations (specialization_name) VALUES 
('Web Development'), 
('Data Science'), 
('Networking'), 
('Cybersecurity');

-- 2. Create Faculty Table
CREATE TABLE IF NOT EXISTS faculty (
    faculty_id INT AUTO_INCREMENT PRIMARY KEY,
    faculty_first_name VARCHAR(50) NOT NULL,
    faculty_last_name VARCHAR(50) NOT NULL,
    faculty_department VARCHAR(50) NOT NULL,
    faculty_status ENUM('regular', 'contract of service') NOT NULL DEFAULT 'regular',
    faculty_school_year VARCHAR(20) NOT NULL DEFAULT '2026-2027',
    faculty_created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Create Pivot Table for Specializations
CREATE TABLE IF NOT EXISTS faculty_specializations (
    faculty_id INT NOT NULL,
    specialization_id INT NOT NULL,
    PRIMARY KEY (faculty_id, specialization_id),
    FOREIGN KEY (faculty_id) REFERENCES faculty(faculty_id) ON DELETE CASCADE,
    FOREIGN KEY (specialization_id) REFERENCES specializations(specialization_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. Add faculty_id to users table
ALTER TABLE users 
ADD COLUMN faculty_id INT NULL AFTER student_id,
ADD CONSTRAINT fk_users_faculty FOREIGN KEY (faculty_id) REFERENCES faculty(faculty_id) ON DELETE SET NULL;