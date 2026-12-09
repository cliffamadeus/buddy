-- #1 students table
CREATE TABLE IF NOT EXISTS students (
    -- Primary key for the students table
    student_id INT PRIMARY KEY AUTO_INCREMENT,

    -- Student name
    student_first_name VARCHAR(50) NOT NULL,
    student_last_name VARCHAR(50) NOT NULL,

    -- Student course
    student_course VARCHAR(50) NOT NULL,

    -- Student created at timestamp
    student_created_at TIMESTAMP NOT NULL
        DEFAULT CURRENT_TIMESTAMP

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_general_ci;

-- Insert statement #1: Insert Students
INSERT INTO students (
    student_first_name,
    student_last_name,
    student_course
) VALUES
('CLIFF AMADEUS', 'EVANGELIO', 'BSIT'),
('JAN XAVIER', 'EVANGELIO', 'BSA-AGRONOMY'),
('RON EDMUND', 'EVANGELIO', 'BSEE'),
('RK', 'FERNANDEZ', 'BSIT');

-- Student to user
ALTER TABLE users
ADD COLUMN student_id INT NULL AFTER user_id,
ADD CONSTRAINT fk_users_student
    FOREIGN KEY (student_id) REFERENCES students(student_id)
    ON UPDATE CASCADE
    ON DELETE SET NULL;

-- Additional student columns for status
ALTER TABLE students 
ADD COLUMN student_status ENUM('regular', 'irregular') NOT NULL DEFAULT 'regular' AFTER student_course,
ADD COLUMN student_admission_status ENUM('enrolled', 'not enrolled') NOT NULL DEFAULT 'enrolled' AFTER student_status;

-- Year level standing
ALTER TABLE students 
ADD COLUMN student_year_level ENUM('1st Year', '2nd Year', '3rd Year', '4th Year') NOT NULL DEFAULT '1st Year' AFTER student_admission_status;