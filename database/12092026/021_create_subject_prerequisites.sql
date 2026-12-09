-- ============================================================
-- 021_create_subject_prerequisites.sql
-- ICS Buddy: subject_prerequisites table (needs 019)
-- ============================================================

CREATE TABLE IF NOT EXISTS `subject_prerequisites` (
  `subject_id` int(11) NOT NULL,
  `prerequisite_subject_id` int(11) NOT NULL,
  PRIMARY KEY (`subject_id`,`prerequisite_subject_id`),
  KEY `prerequisite_subject_id` (`prerequisite_subject_id`),
  CONSTRAINT `subject_prerequisites_ibfk_1` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`subject_id`) ON DELETE CASCADE,
  CONSTRAINT `subject_prerequisites_ibfk_2` FOREIGN KEY (`prerequisite_subject_id`) REFERENCES `subjects` (`subject_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
