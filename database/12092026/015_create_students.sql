-- ============================================================
-- 015_create_students.sql
-- ICS Buddy: students table + seed, adds users.student_id FK (needs 011, 014)
-- ============================================================

CREATE TABLE IF NOT EXISTS `students` (
  `student_id` int(11) NOT NULL AUTO_INCREMENT,
  `student_school_id` varchar(20) NOT NULL,
  `student_first_name` varchar(50) NOT NULL,
  `student_middle_name` varchar(50) DEFAULT NULL,
  `student_last_name` varchar(50) NOT NULL,
  `student_course` varchar(50) NOT NULL,
  `curriculum_id` int(11) DEFAULT NULL,
  `student_status` enum('regular','irregular') NOT NULL DEFAULT 'regular',
  `student_admission_status` enum('enrolled','not enrolled') NOT NULL DEFAULT 'enrolled',
  `student_year_level` enum('1st Year','2nd Year','3rd Year','4th Year') NOT NULL DEFAULT '1st Year',
  `student_created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`student_id`),
  UNIQUE KEY `student_school_id` (`student_school_id`),
  KEY `fk_student_curriculum` (`curriculum_id`),
  CONSTRAINT `fk_student_curriculum` FOREIGN KEY (`curriculum_id`) REFERENCES `curriculums` (`curriculum_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO `students` (`student_id`, `student_school_id`, `student_first_name`, `student_middle_name`, `student_last_name`, `student_course`, `curriculum_id`, `student_status`, `student_admission_status`, `student_year_level`, `student_created_at`) VALUES
(1, '2013300475', 'CLIFF AMADEUS', NULL, 'EVANGELIO', 'BSIT', NULL, 'regular', 'enrolled', '1st Year', '2026-11-28 00:07:48');

ALTER TABLE `users`
  ADD CONSTRAINT `fk_users_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE SET NULL ON UPDATE CASCADE;
