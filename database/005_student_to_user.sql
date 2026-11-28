ALTER TABLE users
ADD COLUMN student_id INT NULL AFTER user_id,
ADD CONSTRAINT fk_users_student
    FOREIGN KEY (student_id) REFERENCES students(student_id)
    ON UPDATE CASCADE
    ON DELETE SET NULL;