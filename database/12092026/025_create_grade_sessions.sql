-- ============================================================
-- 025_create_grade_sessions.sql
-- ICS Buddy: grade_sessions table (needs 011, 015)
-- ============================================================

CREATE TABLE IF NOT EXISTS `grade_sessions` (
  `session_id` int(11) NOT NULL AUTO_INCREMENT,
  `manager_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `session_start` timestamp NOT NULL DEFAULT current_timestamp(),
  `session_end` timestamp NULL DEFAULT NULL,
  `time_spent` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`session_id`),
  KEY `manager_id` (`manager_id`),
  KEY `student_id` (`student_id`),
  CONSTRAINT `grade_sessions_ibfk_1` FOREIGN KEY (`manager_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  CONSTRAINT `grade_sessions_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
