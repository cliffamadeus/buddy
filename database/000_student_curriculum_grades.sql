-- 1. Add curriculum_id to students
ALTER TABLE students 
ADD COLUMN curriculum_id INT NULL AFTER student_course,
ADD CONSTRAINT fk_student_curriculum 
    FOREIGN KEY (curriculum_id) REFERENCES curriculums(curriculum_id) 
    ON DELETE SET NULL;

-- 2. Create student_grades table
CREATE TABLE IF NOT EXISTS student_grades (
    grade_id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    curriculum_id INT NOT NULL,
    subject_id INT NOT NULL,
    grade DECIMAL(4,2) NULL,
    status ENUM('passed', 'failed', 'enrolled', 'ungraded') DEFAULT 'ungraded',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    UNIQUE KEY unique_student_subject (student_id, subject_id),
    
    FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE,
    FOREIGN KEY (curriculum_id) REFERENCES curriculums(curriculum_id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(subject_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;