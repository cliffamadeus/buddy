-- ============================================================
-- 014_create_curriculums.sql
-- ICS Buddy: curriculums table + seed
-- ============================================================

CREATE TABLE IF NOT EXISTS `curriculums` (
  `curriculum_id` int(11) NOT NULL AUTO_INCREMENT,
  `curriculum_name` varchar(100) NOT NULL,
  `curriculum_created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`curriculum_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO `curriculums` (`curriculum_id`, `curriculum_name`) VALUES
(1, 'CCS BSIT 2020 Curriculum');
