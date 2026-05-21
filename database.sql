-- ============================================
-- Water Intake Reminder - Database Setup
-- Import this file into phpMyAdmin
-- ============================================

CREATE DATABASE IF NOT EXISTS water_tracker CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE water_tracker;

-- ============================================
-- Table: users
-- ============================================
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    full_name VARCHAR(100) NOT NULL,
    password VARCHAR(255) NOT NULL,
    daily_goal INT NOT NULL DEFAULT 2000,
    reminder_enabled TINYINT(1) NOT NULL DEFAULT 0,
    reminder_interval INT NOT NULL DEFAULT 60,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ============================================
-- Table: water_logs
-- ============================================
CREATE TABLE IF NOT EXISTS water_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    amount INT NOT NULL,
    logged_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    log_date DATE GENERATED ALWAYS AS (DATE(logged_at)) STORED,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_date (user_id, log_date),
    INDEX idx_logged_at (logged_at)
) ENGINE=InnoDB;

-- ============================================
-- Sample user (password: admin123)
-- ============================================
-- INSERT INTO users (username, full_name, password, daily_goal) 
-- VALUES ('admin', 'Admin User', '$2y$10$...hashed...', 2000);
