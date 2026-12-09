-- ============================================================
-- 024_create_student_grades.sql
-- ICS Buddy: student_grades table (needs 014, 015, 019)
-- ============================================================

CREATE TABLE IF NOT EXISTS `student_grades` (
  `grade_id` int(11) NOT NULL AUTO_INCREMENT,
  `student_id` int(11) NOT NULL,
  `curriculum_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `grade` decimal(4,2) DEFAULT NULL,
  `status` enum('passed','failed','enrolled','ungraded') DEFAULT 'ungraded',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`grade_id`),
  UNIQUE KEY `unique_student_subject` (`student_id`,`subject_id`),
  KEY `curriculum_id` (`curriculum_id`),
  KEY `subject_id` (`subject_id`),
  CONSTRAINT `student_grades_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE,
  CONSTRAINT `student_grades_ibfk_2` FOREIGN KEY (`curriculum_id`) REFERENCES `curriculums` (`curriculum_id`) ON DELETE CASCADE,
  CONSTRAINT `student_grades_ibfk_3` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`subject_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
