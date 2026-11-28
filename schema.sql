-- Run this once on your MySQL server (phpMyAdmin > SQL tab, or the mysql command line).
CREATE DATABASE IF NOT EXISTS praeworks CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE praeworks;

CREATE TABLE IF NOT EXISTS enquiries (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name       VARCHAR(120)  NOT NULL,
  company    VARCHAR(160)  NOT NULL DEFAULT '',
  email      VARCHAR(200)  NOT NULL,
  need       VARCHAR(400)  NOT NULL DEFAULT '',
  message    TEXT          NOT NULL,
  ip         VARCHAR(64)   NOT NULL DEFAULT '',
  created_at TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_created (created_at),
  INDEX idx_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Recommended: a dedicated user that can only add rows.
-- Replace the password and the host ('%' allows remote connections; restrict it if you can).
-- CREATE USER 'praeworks_web'@'%' IDENTIFIED BY 'CHANGE_ME_STRONG_PASSWORD';
-- GRANT INSERT ON praeworks.enquiries TO 'praeworks_web'@'%';
-- FLUSH PRIVILEGES;
