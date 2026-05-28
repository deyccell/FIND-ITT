-- Find It — OSAS Lost & Found System
-- Run this in phpMyAdmin or MySQL CLI

CREATE DATABASE IF NOT EXISTS findit CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE findit;

-- Users (both students and staff, authenticated via Google)
CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  google_id VARCHAR(255) UNIQUE NOT NULL,
  email VARCHAR(255) UNIQUE NOT NULL,
  name VARCHAR(255) NOT NULL,
  avatar VARCHAR(500),
  role ENUM('student', 'staff', 'admin') DEFAULT 'student',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Surrendered items logged by OSAS staff
CREATE TABLE IF NOT EXISTS items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  category VARCHAR(100) NOT NULL,
  description TEXT NOT NULL,
  hidden_identifier TEXT,
  location_found VARCHAR(255) NOT NULL,
  date_found DATE NOT NULL,
  image_path VARCHAR(500),
  ai_tags TEXT,
  status ENUM('unclaimed', 'pending', 'claimed') DEFAULT 'unclaimed',
  logged_by INT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (logged_by) REFERENCES users(id)
);

-- Student claims with AI verification
CREATE TABLE IF NOT EXISTS claims (
  id INT AUTO_INCREMENT PRIMARY KEY,
  item_id INT NOT NULL,
  student_id INT NOT NULL,
  match_score DECIMAL(4,3),
  ai_question TEXT,
  student_answer TEXT,
  ai_confidence ENUM('high', 'medium', 'low'),
  ai_confidence_reason TEXT,
  status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
  staff_notes TEXT,
  reviewed_by INT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE,
  FOREIGN KEY (student_id) REFERENCES users(id),
  FOREIGN KEY (reviewed_by) REFERENCES users(id)
);

-- Audit log for all actions
CREATE TABLE IF NOT EXISTS audit_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  action VARCHAR(100) NOT NULL,
  actor_id INT,
  item_id INT,
  claim_id INT,
  details JSON,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Insert a default admin (update google_id and email after first login)
-- You can promote any user to staff/admin via phpMyAdmin:
-- UPDATE users SET role = 'staff' WHERE email = 'yourname@fbc.ph.education';
