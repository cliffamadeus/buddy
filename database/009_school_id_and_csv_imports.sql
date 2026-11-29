-- 1. Add columns as NULL first (so we don't break existing records)
ALTER TABLE students ADD COLUMN student_school_id VARCHAR(20) NULL AFTER student_id;
ALTER TABLE faculty ADD COLUMN faculty_school_id VARCHAR(20) NULL AFTER faculty_id;

-- 2. Populate existing records with dummy unique IDs
UPDATE students SET student_school_id = CONCAT('STU-', student_id);
UPDATE faculty SET faculty_school_id = CONCAT('FAC-', faculty_id);

-- 3. Enforce NOT NULL and UNIQUE
ALTER TABLE students MODIFY COLUMN student_school_id VARCHAR(20) NOT NULL UNIQUE;
ALTER TABLE faculty MODIFY COLUMN faculty_school_id VARCHAR(20) NOT NULL UNIQUE;

-- Drop the old constraint
ALTER TABLE users DROP FOREIGN KEY fk_users_faculty;

-- Add the new constraint with CASCADE
ALTER TABLE users 
ADD CONSTRAINT fk_users_faculty 
FOREIGN KEY (faculty_id) REFERENCES faculty(faculty_id) 
ON DELETE CASCADE;

-- Clean up any existing orphaned users
DELETE FROM users WHERE faculty_id IS NOT NULL AND faculty_id NOT IN (SELECT faculty_id FROM faculty);

-- Students Middle Name
ALTER TABLE students ADD COLUMN student_middle_name VARCHAR(50) NULL AFTER student_first_name;