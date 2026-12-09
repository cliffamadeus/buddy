-- 1. Subjects Table
CREATE TABLE IF NOT EXISTS subjects (
    subject_id INT AUTO_INCREMENT PRIMARY KEY,
    subject_code VARCHAR(20) UNIQUE NOT NULL,
    subject_title VARCHAR(100) NOT NULL,
    subject_lec_hours DECIMAL(3,1) NOT NULL DEFAULT 0.0,
    subject_lab_hours DECIMAL(3,1) NOT NULL DEFAULT 0.0,
    subject_units DECIMAL(3,1) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Subject Prerequisites Table
CREATE TABLE IF NOT EXISTS subject_prerequisites (
    subject_id INT NOT NULL,
    prerequisite_subject_id INT NOT NULL,
    PRIMARY KEY (subject_id, prerequisite_subject_id),
    FOREIGN KEY (subject_id) REFERENCES subjects(subject_id) ON DELETE CASCADE,
    FOREIGN KEY (prerequisite_subject_id) REFERENCES subjects(subject_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Curriculums Table
CREATE TABLE IF NOT EXISTS curriculums (
    curriculum_id INT AUTO_INCREMENT PRIMARY KEY,
    curriculum_name VARCHAR(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. Curriculum Subjects Pivot Table
CREATE TABLE IF NOT EXISTS curriculum_subjects (
    curriculum_id INT NOT NULL,
    subject_id INT NOT NULL,
    year_level ENUM('1st Year', '2nd Year', '3rd Year', '4th Year') NOT NULL,
    semester ENUM('1st Semester', '2nd Semester', 'Summer') NOT NULL,
    PRIMARY KEY (curriculum_id, subject_id),
    FOREIGN KEY (curriculum_id) REFERENCES curriculums(curriculum_id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(subject_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;