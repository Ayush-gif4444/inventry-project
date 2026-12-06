
-- ==========================================
-- DATABASE MIGRATION: Add Authentication Security Columns
-- ==========================================
-- Run this in phpMyAdmin to update your existing UniversityInventory database
-- ==========================================

USE UniversityInventory;

-- Add new columns to users table
ALTER TABLE users 
ADD COLUMN email_verified TINYINT(1) DEFAULT 0 AFTER status,
ADD COLUMN email_verification_token VARCHAR(255) NULL AFTER email_verified,
ADD COLUMN password_reset_token VARCHAR(255) NULL AFTER email_verification_token,
ADD COLUMN password_reset_expires DATETIME NULL AFTER password_reset_token,
ADD COLUMN failed_login_attempts INT DEFAULT 0 AFTER password_reset_expires,
ADD COLUMN lockout_until DATETIME NULL AFTER failed_login_attempts,
ADD COLUMN remember_token VARCHAR(255) NULL AFTER lockout_until;

-- Create login_attempts table for IP-based rate limiting
CREATE TABLE IF NOT EXISTS login_attempts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ip_address VARCHAR(45) NOT NULL,
    attempts INT DEFAULT 0,
    last_attempt DATETIME DEFAULT CURRENT_TIMESTAMP,
    locked_until DATETIME NULL,
    INDEX idx_ip (ip_address)
) ENGINE=InnoDB;

-- Insert default departments (for signup department dropdown)
INSERT IGNORE INTO departments (department_name, description) VALUES
('Computer Science', 'Computer Science Department'),
('Physics', 'Physics Department'),
('Mathematics', 'Mathematics Department'),
('Chemistry', 'Chemistry Department'),
('Biology', 'Biology Department'),
('Administration', 'Administration Department');

-- ==========================================
-- END OF MIGRATION
-- ==========================================
