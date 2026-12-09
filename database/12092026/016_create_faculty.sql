-- ============================================================
-- 016_create_faculty.sql
-- ICS Buddy: faculty table + seed, adds users.faculty_id FK (needs 011)
-- ============================================================

CREATE TABLE IF NOT EXISTS `faculty` (
  `faculty_id` int(11) NOT NULL AUTO_INCREMENT,
  `faculty_school_id` varchar(20) NOT NULL,
  `faculty_first_name` varchar(50) NOT NULL,
  `faculty_last_name` varchar(50) NOT NULL,
  `faculty_department` varchar(50) NOT NULL,
  `faculty_status` enum('regular','contract of service') NOT NULL DEFAULT 'regular',
  `faculty_school_year` varchar(20) NOT NULL DEFAULT '2026-2027',
  `faculty_created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`faculty_id`),
  UNIQUE KEY `faculty_school_id` (`faculty_school_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO `faculty` (`faculty_id`, `faculty_school_id`, `faculty_first_name`, `faculty_last_name`, `faculty_department`, `faculty_status`, `faculty_school_year`, `faculty_created_at`) VALUES
(9, '2023-0000', 'CLIFF AMADEUS', 'EVNAGELIO', 'ICS', 'contract of service', '2026-2027', '2026-11-29 01:56:47');

ALTER TABLE `users`
  ADD CONSTRAINT `fk_users_faculty` FOREIGN KEY (`faculty_id`) REFERENCES `faculty` (`faculty_id`) ON DELETE CASCADE;
