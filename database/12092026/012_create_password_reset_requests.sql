-- ============================================================
-- 012_create_password_reset_requests.sql
-- ICS Buddy: password_reset_requests table (needs 011)
-- ============================================================

CREATE TABLE IF NOT EXISTS `password_reset_requests` (
  `reset_request_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `reset_request_status` enum('pending','done') NOT NULL DEFAULT 'pending',
  `reset_request_created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `reset_request_resolved_at` timestamp NULL DEFAULT NULL,
  `reset_request_resolved_by` int(11) DEFAULT NULL,
  `reset_pending_marker` tinyint(4) GENERATED ALWAYS AS (case when `reset_request_status` = 'pending' then 1 else NULL end) STORED,
  PRIMARY KEY (`reset_request_id`),
  UNIQUE KEY `uniq_pending_per_user` (`user_id`,`reset_pending_marker`),
  KEY `fk_reset_request_admin` (`reset_request_resolved_by`),
  CONSTRAINT `fk_reset_request_admin` FOREIGN KEY (`reset_request_resolved_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_reset_request_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
