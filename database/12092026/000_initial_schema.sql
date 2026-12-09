SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";
SET NAMES utf8mb4;

START TRANSACTION;

-- ------------------------------------------------------------
-- Curriculum / subjects
-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `curriculums` (
  `curriculum_id` int(11) NOT NULL AUTO_INCREMENT,
  `curriculum_name` varchar(100) NOT NULL,
  PRIMARY KEY (`curriculum_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `subjects` (
  `subject_id` int(11) NOT NULL AUTO_INCREMENT,
  `subject_code` varchar(20) NOT NULL,
  `subject_title` varchar(100) NOT NULL,
  `subject_lec_hours` decimal(3,1) NOT NULL DEFAULT 0.0,
  `subject_lab_hours` decimal(3,1) NOT NULL DEFAULT 0.0,
  `subject_units` decimal(3,1) NOT NULL,
  PRIMARY KEY (`subject_id`),
  UNIQUE KEY `subject_code` (`subject_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `curriculum_subjects` (
  `curriculum_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `year_level` enum('1st Year','2nd Year','3rd Year','4th Year') NOT NULL,
  `semester` enum('1st Semester','2nd Semester','Summer') NOT NULL,
  PRIMARY KEY (`curriculum_id`,`subject_id`),
  KEY `subject_id` (`subject_id`),
  CONSTRAINT `curriculum_subjects_ibfk_1` FOREIGN KEY (`curriculum_id`) REFERENCES `curriculums` (`curriculum_id`) ON DELETE CASCADE,
  CONSTRAINT `curriculum_subjects_ibfk_2` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`subject_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `subject_prerequisites` (
  `subject_id` int(11) NOT NULL,
  `prerequisite_subject_id` int(11) NOT NULL,
  PRIMARY KEY (`subject_id`,`prerequisite_subject_id`),
  KEY `prerequisite_subject_id` (`prerequisite_subject_id`),
  CONSTRAINT `subject_prerequisites_ibfk_1` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`subject_id`) ON DELETE CASCADE,
  CONSTRAINT `subject_prerequisites_ibfk_2` FOREIGN KEY (`prerequisite_subject_id`) REFERENCES `subjects` (`subject_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ------------------------------------------------------------
-- Faculty / specializations
-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `specializations` (
  `specialization_id` int(11) NOT NULL AUTO_INCREMENT,
  `specialization_name` varchar(100) NOT NULL,
  PRIMARY KEY (`specialization_id`),
  UNIQUE KEY `specialization_name` (`specialization_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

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

CREATE TABLE IF NOT EXISTS `faculty_specializations` (
  `faculty_id` int(11) NOT NULL,
  `specialization_id` int(11) NOT NULL,
  PRIMARY KEY (`faculty_id`,`specialization_id`),
  KEY `specialization_id` (`specialization_id`),
  CONSTRAINT `faculty_specializations_ibfk_1` FOREIGN KEY (`faculty_id`) REFERENCES `faculty` (`faculty_id`) ON DELETE CASCADE,
  CONSTRAINT `faculty_specializations_ibfk_2` FOREIGN KEY (`specialization_id`) REFERENCES `specializations` (`specialization_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ------------------------------------------------------------
-- Students / users
-- ------------------------------------------------------------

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

CREATE TABLE IF NOT EXISTS `users` (
  `user_id` int(11) NOT NULL AUTO_INCREMENT,
  `student_id` int(11) DEFAULT NULL,
  `faculty_id` int(11) DEFAULT NULL,
  `user_email` varchar(50) NOT NULL,
  `user_username` varchar(20) NOT NULL,
  `user_password` varchar(255) DEFAULT NULL,
  `google_id` varchar(255) DEFAULT NULL,
  `user_role` enum('admin','manager','user') NOT NULL DEFAULT 'user',
  `user_verified` tinyint(1) NOT NULL DEFAULT 0,
  `user_created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `user_updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `user_email` (`user_email`),
  UNIQUE KEY `user_username` (`user_username`),
  UNIQUE KEY `idx_google_id` (`google_id`),
  KEY `fk_users_student` (`student_id`),
  KEY `fk_users_faculty` (`faculty_id`),
  CONSTRAINT `fk_users_faculty` FOREIGN KEY (`faculty_id`) REFERENCES `faculty` (`faculty_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_users_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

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

-- ------------------------------------------------------------
-- Scheduling
-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `sections` (
  `section_id` int(11) NOT NULL AUTO_INCREMENT,
  `section_name` varchar(50) NOT NULL,
  `course` varchar(50) NOT NULL,
  `year_level` enum('1st Year','2nd Year','3rd Year','4th Year') NOT NULL,
  PRIMARY KEY (`section_id`),
  UNIQUE KEY `section_name` (`section_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `schedules` (
  `schedule_id` int(11) NOT NULL AUTO_INCREMENT,
  `subject_id` int(11) NOT NULL,
  `faculty_id` int(11) NOT NULL,
  `section_id` int(11) NOT NULL,
  `school_year` varchar(20) NOT NULL,
  `semester` enum('1st Semester','2nd Semester','Summer') NOT NULL,
  `room` varchar(50) NOT NULL,
  `day_of_week` enum('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday') NOT NULL,
  `time_start` time NOT NULL,
  `time_end` time NOT NULL,
  PRIMARY KEY (`schedule_id`),
  KEY `subject_id` (`subject_id`),
  KEY `faculty_id` (`faculty_id`),
  KEY `section_id` (`section_id`),
  CONSTRAINT `schedules_ibfk_1` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`subject_id`) ON DELETE CASCADE,
  CONSTRAINT `schedules_ibfk_2` FOREIGN KEY (`faculty_id`) REFERENCES `faculty` (`faculty_id`) ON DELETE CASCADE,
  CONSTRAINT `schedules_ibfk_3` FOREIGN KEY (`section_id`) REFERENCES `sections` (`section_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ------------------------------------------------------------
-- Grades
-- ------------------------------------------------------------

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

-- ------------------------------------------------------------
-- Auth sessions / audit log
-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `user_sessions` (
  `session_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `session_start` datetime NOT NULL DEFAULT current_timestamp(),
  `session_end` datetime DEFAULT NULL,
  `session_duration` int(11) DEFAULT NULL,
  PRIMARY KEY (`session_id`),
  KEY `fk_user_sessions_user_id` (`user_id`),
  CONSTRAINT `fk_user_sessions_user_id` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `activity_logs` (
  `activity_log_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` varchar(50) DEFAULT NULL,
  `user_email` varchar(50) DEFAULT NULL,
  `activity_log_action` varchar(50) NOT NULL,
  `activity_log_status` enum('success','failed') DEFAULT 'success',
  `activity_log_ip_address` varchar(45) DEFAULT NULL,
  `activity_log_user_agent` varchar(255) DEFAULT NULL,
  `activity_log_created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`activity_log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ============================================================
-- Seed data
-- ============================================================

-- curriculums
INSERT INTO `curriculums` (`curriculum_id`, `curriculum_name`) VALUES
(1, 'CCS BSIT 2020 Curriculum');

-- subjects
INSERT INTO `subjects` (`subject_id`, `subject_code`, `subject_title`, `subject_lec_hours`, `subject_lab_hours`, `subject_units`) VALUES
(136, 'IT10', 'Introduction to Computing (with IT Fundamentals)', 2.0, 3.0, 3.0),
(137, 'IT11', 'Fundamentals of Programming 1', 2.0, 3.0, 3.0),
(138, 'MATH21', 'Discrete Mathematics', 3.0, 0.0, 3.0),
(139, 'GE1', 'Understanding the Self', 3.0, 0.0, 3.0),
(140, 'PATH-FIT1', 'Movement Competency Training', 2.0, 0.0, 2.0),
(141, 'NSTP1', 'National Service Training Program 1', 3.0, 0.0, 3.0),
(142, 'CCS1', 'Introduction to Collegiate Education', 3.0, 0.0, 3.0),
(143, 'RSS1', 'Return Service System 1', 1.0, 0.0, 1.0),
(144, 'IT12', 'Human Computer Interaction', 2.0, 3.0, 3.0),
(145, 'IT13', 'Fundamentals of Programming 2', 2.0, 3.0, 3.0),
(146, 'IT14', 'Quantitative Methods', 3.0, 0.0, 3.0),
(147, 'IT15', 'Platform Technologies', 2.0, 3.0, 3.0),
(148, 'GE2', 'Readings in Philippine History', 3.0, 0.0, 3.0),
(149, 'PATH-FIT2', 'Fitness Training', 2.0, 0.0, 2.0),
(150, 'NSTP2', 'National Service Training Program 2', 3.0, 0.0, 3.0),
(151, 'CCS2', 'Personality Development', 3.0, 0.0, 3.0),
(152, 'RSS2', 'Return Service System 2', 1.0, 0.0, 1.0),
(153, 'IT20', 'Data Structures and Algorithm', 2.0, 3.0, 3.0),
(154, 'IT21', 'Object Oriented Programming', 2.0, 3.0, 3.0),
(155, 'IT22', 'Fundamentals of Networking', 2.0, 3.0, 3.0),
(156, 'IT23', 'Elective 1 (Web System and Technologies)', 2.0, 3.0, 3.0),
(157, 'IT24', 'Event Driven Programming', 2.0, 3.0, 3.0),
(158, 'IT25', 'Multimedia Systems Development', 2.0, 3.0, 3.0),
(159, 'GE3', 'Contemporary World', 3.0, 0.0, 3.0),
(160, 'PATH-FIT3', 'Dance', 2.0, 0.0, 2.0),
(161, 'CCS3', 'Critical Literacy', 3.0, 0.0, 3.0),
(162, 'RSS 3', 'Return Service System 3', 1.0, 0.0, 1.0),
(163, 'IT26', 'Fundamentals of Database Systems', 2.0, 3.0, 3.0),
(164, 'IT27', 'Information Management', 2.0, 3.0, 3.0),
(165, 'IT28', 'Elective 2 (E-Commerce)', 2.0, 3.0, 3.0),
(166, 'IT29', 'Advance Networking', 2.0, 3.0, 3.0),
(167, 'GE4', 'Arts Appreciation', 3.0, 0.0, 3.0),
(168, 'GE5', 'Mathematics in the Modern World', 3.0, 0.0, 3.0),
(169, 'GE6', 'Ethics', 3.0, 0.0, 3.0),
(170, 'PATH-FIT5', 'Sports', 2.0, 0.0, 2.0),
(171, 'CCS4', 'Environmental Science', 3.0, 0.0, 3.0),
(172, 'RSS4', 'Return Service System 4', 1.0, 0.0, 1.0),
(173, 'IT30', 'Advance Database System', 2.0, 3.0, 3.0),
(174, 'IT31', 'Professional Ethics', 3.0, 0.0, 3.0),
(175, 'IT32', 'System Integration & Architecture 1', 2.0, 3.0, 3.0),
(176, 'IT33', 'Elective 3 (Data Mining)', 2.0, 3.0, 3.0),
(177, 'IT34', 'Information Assurance & Security 1', 2.0, 3.0, 3.0),
(178, 'GE7', 'Purposive Communication', 3.0, 0.0, 3.0),
(179, 'GE8', 'Science, Technology and Society', 3.0, 0.0, 3.0),
(180, 'GE9', 'Life, Works and Writings of Rizal', 3.0, 0.0, 3.0),
(181, 'CCS5', 'Living in the IT Era', 3.0, 0.0, 3.0),
(182, 'RSS5', 'Return Service System 5', 1.0, 0.0, 1.0),
(183, 'IT35', 'Application Dev. & Emerging Technologies', 2.0, 3.0, 3.0),
(184, 'IT36', 'Information Assurance & Security 2', 2.0, 3.0, 3.0),
(185, 'IT37', 'Elective 4 (Hardware Implementation Technologies)', 2.0, 3.0, 3.0),
(186, 'IT38', 'Enterprise Systems', 2.0, 3.0, 3.0),
(187, 'IT39', 'System Integration & Architecture 2', 2.0, 0.0, 3.0),
(188, 'GE10', 'GE Elective 1 (Gender and Society)', 3.0, 0.0, 3.0),
(189, 'GE11', 'GE Elective 2 (Indigenous Communities Peace Studies)', 3.0, 0.0, 3.0),
(190, 'GE12', 'GE Elective 3 (People and the Earth\'s Ecosystem)', 3.0, 0.0, 3.0),
(191, 'CCS6', 'Indigenous Creative Crafts', 3.0, 0.0, 3.0),
(192, 'RSS6', 'Return Service System 6', 1.0, 0.0, 1.0),
(193, 'MATH31', 'Probability and Statistics for IT Research', 3.0, 0.0, 3.0),
(194, 'IT40', 'Capstone Project 1', 3.0, 0.0, 3.0),
(195, 'IT41', 'Capstone Project 2', 3.0, 0.0, 3.0),
(196, 'IT42', 'Trends in Computer Technology & Field Trip', 3.0, 2.0, 3.0),
(197, 'IT43', 'System Administration & Maintenance', 3.0, 2.0, 3.0),
(198, 'RSS7', 'Return Service System 7', 2.0, 0.0, 2.0),
(199, 'IT44', 'On-Job-Training (486 Hours)', 0.0, 9.0, 9.0);

-- curriculum_subjects
INSERT INTO `curriculum_subjects` (`curriculum_id`, `subject_id`, `year_level`, `semester`) VALUES
(1, 136, '1st Year', '1st Semester'),
(1, 137, '1st Year', '1st Semester'),
(1, 138, '1st Year', '1st Semester'),
(1, 139, '1st Year', '1st Semester'),
(1, 140, '1st Year', '1st Semester'),
(1, 141, '1st Year', '1st Semester'),
(1, 142, '1st Year', '1st Semester'),
(1, 143, '1st Year', '1st Semester'),
(1, 144, '1st Year', '2nd Semester'),
(1, 145, '1st Year', '2nd Semester'),
(1, 146, '1st Year', '2nd Semester'),
(1, 147, '1st Year', '2nd Semester'),
(1, 148, '1st Year', '2nd Semester'),
(1, 149, '1st Year', '2nd Semester'),
(1, 150, '1st Year', '2nd Semester'),
(1, 151, '1st Year', '2nd Semester'),
(1, 152, '1st Year', '2nd Semester'),
(1, 153, '2nd Year', '1st Semester'),
(1, 154, '2nd Year', '1st Semester'),
(1, 155, '2nd Year', '1st Semester'),
(1, 156, '2nd Year', '1st Semester'),
(1, 157, '2nd Year', '1st Semester'),
(1, 158, '2nd Year', '1st Semester'),
(1, 159, '2nd Year', '1st Semester'),
(1, 160, '2nd Year', '1st Semester'),
(1, 161, '2nd Year', '1st Semester'),
(1, 162, '2nd Year', '1st Semester'),
(1, 163, '2nd Year', '2nd Semester'),
(1, 164, '2nd Year', '2nd Semester'),
(1, 165, '2nd Year', '2nd Semester'),
(1, 166, '2nd Year', '2nd Semester'),
(1, 167, '2nd Year', '2nd Semester'),
(1, 168, '2nd Year', '2nd Semester'),
(1, 169, '2nd Year', '2nd Semester'),
(1, 170, '2nd Year', '2nd Semester'),
(1, 171, '2nd Year', '2nd Semester'),
(1, 172, '2nd Year', '2nd Semester'),
(1, 173, '3rd Year', '1st Semester'),
(1, 174, '3rd Year', '1st Semester'),
(1, 175, '3rd Year', '1st Semester'),
(1, 176, '3rd Year', '1st Semester'),
(1, 177, '3rd Year', '1st Semester'),
(1, 178, '3rd Year', '1st Semester'),
(1, 179, '3rd Year', '1st Semester'),
(1, 180, '3rd Year', '1st Semester'),
(1, 181, '3rd Year', '1st Semester'),
(1, 182, '3rd Year', '1st Semester'),
(1, 183, '3rd Year', '2nd Semester'),
(1, 184, '3rd Year', '2nd Semester'),
(1, 185, '3rd Year', '2nd Semester'),
(1, 186, '3rd Year', '2nd Semester'),
(1, 187, '3rd Year', '2nd Semester'),
(1, 188, '3rd Year', '2nd Semester'),
(1, 189, '3rd Year', '2nd Semester'),
(1, 190, '3rd Year', '2nd Semester'),
(1, 191, '3rd Year', '2nd Semester'),
(1, 192, '3rd Year', '2nd Semester'),
(1, 193, '3rd Year', 'Summer'),
(1, 194, '3rd Year', 'Summer'),
(1, 195, '4th Year', '1st Semester'),
(1, 196, '4th Year', '1st Semester'),
(1, 197, '4th Year', '1st Semester'),
(1, 198, '4th Year', '1st Semester'),
(1, 199, '4th Year', '2nd Semester');

-- specializations
INSERT INTO `specializations` (`specialization_id`, `specialization_name`) VALUES
(4, 'Cybersecurity'),
(2, 'Data Science'),
(3, 'Networking'),
(1, 'Web Development');

-- default accounts (change these passwords after first deploy)
INSERT INTO `users` (`user_id`, `student_id`, `faculty_id`, `user_email`, `user_username`, `user_password`, `google_id`, `user_role`, `user_verified`) VALUES
(1, NULL, NULL, 'admin@example.com', 'admin', '$2y$10$HNfhClczEWBxcFuJwP53iu2Y75Tba7IEtmX8vX.1tp0dZ5EVt9CbO', NULL, 'admin', 1),
(2, NULL, NULL, 'manager@example.com', 'manager', '$2y$10$HNfhClczEWBxcFuJwP53iu2Y75Tba7IEtmX8vX.1tp0dZ5EVt9CbO', NULL, 'manager', 1),
(3, NULL, NULL, 'user@example.com', 'user', '$2y$10$HNfhClczEWBxcFuJwP53iu2Y75Tba7IEtmX8vX.1tp0dZ5EVt9CbO', NULL, 'user', 1);

COMMIT;