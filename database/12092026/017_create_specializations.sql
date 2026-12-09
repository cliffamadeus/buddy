-- ============================================================
-- 017_create_specializations.sql
-- ICS Buddy: specializations table + seed
-- ============================================================

CREATE TABLE IF NOT EXISTS `specializations` (
  `specialization_id` int(11) NOT NULL AUTO_INCREMENT,
  `specialization_name` varchar(100) NOT NULL,
  PRIMARY KEY (`specialization_id`),
  UNIQUE KEY `specialization_name` (`specialization_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO `specializations` (`specialization_id`, `specialization_name`) VALUES
(4, 'Cybersecurity'),
(2, 'Data Science'),
(3, 'Networking'),
(1, 'Web Development');
