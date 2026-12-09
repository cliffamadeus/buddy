-- 1. Add 'is_major' flag to subjects
ALTER TABLE `subjects` 
ADD COLUMN `is_major` TINYINT(1) NOT NULL DEFAULT 0 AFTER `subject_units`;

-- 2. Create the Subject Rules table
CREATE TABLE IF NOT EXISTS `subject_rules` (
    `rule_id` int(11) NOT NULL AUTO_INCREMENT,
    `subject_id` int(11) NOT NULL,
    `rule_type` ENUM('year_standing', 'major_requirement', 'none') NOT NULL,
    `rule_value` VARCHAR(50) NULL, -- Used for '3rd Year', '4th Year', etc.
    PRIMARY KEY (`rule_id`),
    UNIQUE KEY `subject_rule_unique` (`subject_id`),
    CONSTRAINT `subject_rules_ibfk_1` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`subject_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Drop the old boolean if it exists
ALTER TABLE `subjects` DROP COLUMN `is_major`;

-- Add the new subject_type column
ALTER TABLE `subjects` 
ADD COLUMN `subject_type` ENUM('core', 'major', 'general') NOT NULL DEFAULT 'general' AFTER `subject_units`;