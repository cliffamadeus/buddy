-- ============================================================
-- 018_create_faculty_specializations.sql
-- ICS Buddy: faculty_specializations table (needs 016, 017)
-- ============================================================

CREATE TABLE IF NOT EXISTS `faculty_specializations` (
  `faculty_id` int(11) NOT NULL,
  `specialization_id` int(11) NOT NULL,
  PRIMARY KEY (`faculty_id`,`specialization_id`),
  KEY `specialization_id` (`specialization_id`),
  CONSTRAINT `faculty_specializations_ibfk_1` FOREIGN KEY (`faculty_id`) REFERENCES `faculty` (`faculty_id`) ON DELETE CASCADE,
  CONSTRAINT `faculty_specializations_ibfk_2` FOREIGN KEY (`specialization_id`) REFERENCES `specializations` (`specialization_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
