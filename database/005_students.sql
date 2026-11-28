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