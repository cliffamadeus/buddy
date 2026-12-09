-- ============================================================
-- 011_create_users.sql
-- ICS Buddy: users table + default accounts (FKs to students/faculty are added in 015/016)
-- ============================================================

CREATE TABLE IF NOT EXISTS `users` (
  `user_id` int(11) NOT NULL AUTO_INCREMENT,
  `student_id` int(11) DEFAULT NULL,
  `faculty_id` int(11) DEFAULT NULL,
  `user_email` varchar(50) NOT NULL,
  `user_username` varchar(20) NOT NULL,
  `user_password` varchar(255) DEFAULT NULL,
  `google_id` varchar(255) DEFAULT NULL,
  `user_role` enum('admin','manager','faculty','student') NOT NULL DEFAULT 'student',
  `user_verified` tinyint(1) NOT NULL DEFAULT 0,
  `user_created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `user_updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `user_email` (`user_email`),
  UNIQUE KEY `user_username` (`user_username`),
  UNIQUE KEY `idx_google_id` (`google_id`),
  KEY `fk_users_student` (`student_id`),
  KEY `fk_users_faculty` (`faculty_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- default accounts (change these passwords after first deploy)
INSERT IGNORE INTO `users` (`user_id`, `student_id`, `faculty_id`, `user_email`, `user_username`, `user_password`, `google_id`, `user_role`, `user_verified`) VALUES
(1, NULL, NULL, 'admin@example.com', 'admin', '$2y$10$HNfhClczEWBxcFuJwP53iu2Y75Tba7IEtmX8vX.1tp0dZ5EVt9CbO', NULL, 'admin', 1),
(2, NULL, NULL, 'manager@example.com', 'manager', '$2y$10$HNfhClczEWBxcFuJwP53iu2Y75Tba7IEtmX8vX.1tp0dZ5EVt9CbO', NULL, 'manager', 1),
(3, NULL, NULL, 'faculty@example.com', 'faculty', '$2y$10$HNfhClczEWBxcFuJwP53iu2Y75Tba7IEtmX8vX.1tp0dZ5EVt9CbO', NULL, 'faculty', 1),
(4, NULL, NULL, 'student@example.com', 'student', '$2y$10$HNfhClczEWBxcFuJwP53iu2Y75Tba7IEtmX8vX.1tp0dZ5EVt9CbO', NULL, 'student', 1);
