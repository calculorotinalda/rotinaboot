-- ============================================================================
-- ROTINABOOT ULTIMATE — Database Schema (MariaDB 10.6+ / MySQL 8.0+)
-- Calculorotina Unip. Lda.
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';

CREATE TABLE IF NOT EXISTS `rb_users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(64) NOT NULL,
  `email` VARCHAR(190) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `full_name` VARCHAR(120) NOT NULL DEFAULT '',
  `role` ENUM('superadmin','admin','viewer') NOT NULL DEFAULT 'admin',
  `must_change_password` TINYINT(1) NOT NULL DEFAULT 1,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `failed_attempts` INT UNSIGNED NOT NULL DEFAULT 0,
  `locked_until` DATETIME NULL DEFAULT NULL,
  `last_login_at` DATETIME NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_rb_users_username` (`username`),
  UNIQUE KEY `uk_rb_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rb_software_versions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `platform` ENUM('windows','macos') NOT NULL,
  `version_number` VARCHAR(40) NOT NULL,
  `display_name` VARCHAR(120) NOT NULL,
  `file_name` VARCHAR(160) NOT NULL,
  `stored_filename` VARCHAR(255) NOT NULL,
  `file_size` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `sha256_hash` CHAR(64) NOT NULL DEFAULT '',
  `release_notes` TEXT NULL,
  `release_date` DATE NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 0,
  `is_download_enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `uploaded_by` VARCHAR(64) NOT NULL DEFAULT 'system',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rb_versions_platform_active` (`platform`, `is_active`),
  KEY `idx_rb_versions_release_date` (`release_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rb_visits` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `session_hash` CHAR(64) NOT NULL,
  `visited_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ip_address` VARCHAR(45) NULL DEFAULT NULL,
  `country` VARCHAR(80) NOT NULL DEFAULT 'Desconhecido',
  `country_code` VARCHAR(8) NOT NULL DEFAULT '--',
  `city` VARCHAR(120) NOT NULL DEFAULT 'Desconhecida',
  `browser` VARCHAR(80) NOT NULL DEFAULT 'Outro',
  `os` VARCHAR(80) NOT NULL DEFAULT 'Outro',
  `device_type` ENUM('desktop','mobile','tablet','bot') NOT NULL DEFAULT 'desktop',
  `page_url` VARCHAR(255) NOT NULL DEFAULT '/',
  `referrer` VARCHAR(500) NULL DEFAULT NULL,
  `language` VARCHAR(8) NOT NULL DEFAULT 'pt',
  `consent_analytics` TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_rb_visits_visited_at` (`visited_at`),
  KEY `idx_rb_visits_session_page` (`session_hash`, `visited_at`),
  KEY `idx_rb_visits_country` (`country`),
  KEY `idx_rb_visits_os` (`os`),
  KEY `idx_rb_visits_ip` (`ip_address`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rb_downloads` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `version_id` INT UNSIGNED NULL DEFAULT NULL,
  `platform` ENUM('windows','macos') NOT NULL,
  `version_number` VARCHAR(40) NOT NULL DEFAULT '',
  `file_name` VARCHAR(160) NOT NULL DEFAULT '',
  `file_sha256` CHAR(64) NOT NULL DEFAULT '',
  `ip_address` VARCHAR(45) NULL DEFAULT NULL,
  `country` VARCHAR(80) NOT NULL DEFAULT 'Desconhecido',
  `city` VARCHAR(120) NOT NULL DEFAULT 'Desconhecida',
  `browser` VARCHAR(80) NOT NULL DEFAULT 'Outro',
  `os` VARCHAR(80) NOT NULL DEFAULT 'Outro',
  `device_type` ENUM('desktop','mobile','tablet','bot') NOT NULL DEFAULT 'desktop',
  `session_hash` CHAR(64) NULL DEFAULT NULL,
  `status` ENUM('initiated','completed','aborted','failed') NOT NULL DEFAULT 'initiated',
  `bytes_sent` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `file_size` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `started_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `completed_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_rb_downloads_platform_date` (`platform`, `started_at`),
  KEY `idx_rb_downloads_status` (`status`),
  KEY `idx_rb_downloads_started_at` (`started_at`),
  KEY `idx_rb_downloads_ip` (`ip_address`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rb_admin_sessions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `session_id` VARCHAR(128) NOT NULL,
  `user_id` INT UNSIGNED NULL DEFAULT NULL,
  `username` VARCHAR(64) NOT NULL,
  `source` ENUM('panel','wordpress') NOT NULL DEFAULT 'panel',
  `public_ip` VARCHAR(45) NOT NULL DEFAULT '',
  `private_ip` VARCHAR(45) NULL DEFAULT NULL,
  `computer_name` VARCHAR(120) NULL DEFAULT NULL,
  `os` VARCHAR(80) NOT NULL DEFAULT 'Desconhecido',
  `browser` VARCHAR(80) NOT NULL DEFAULT 'Desconhecido',
  `country` VARCHAR(80) NOT NULL DEFAULT 'Desconhecido',
  `city` VARCHAR(120) NOT NULL DEFAULT 'Desconhecida',
  `status` ENUM('active','ended','revoked') NOT NULL DEFAULT 'active',
  `started_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_activity_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ended_at` DATETIME NULL DEFAULT NULL,
  `user_agent` VARCHAR(500) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_rb_admin_sessions_sid` (`session_id`, `source`),
  KEY `idx_rb_sessions_status` (`status`),
  KEY `idx_rb_sessions_username` (`username`),
  KEY `idx_rb_sessions_ip` (`public_ip`),
  KEY `idx_rb_sessions_started` (`started_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rb_login_history` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NULL DEFAULT NULL,
  `username` VARCHAR(120) NOT NULL,
  `source` ENUM('panel','wordpress') NOT NULL DEFAULT 'panel',
  `event_type` ENUM('login_success','login_failed','logout','password_changed','session_revoked') NOT NULL,
  `public_ip` VARCHAR(45) NOT NULL DEFAULT '',
  `private_ip` VARCHAR(45) NULL DEFAULT NULL,
  `computer_name` VARCHAR(120) NULL DEFAULT NULL,
  `os` VARCHAR(80) NOT NULL DEFAULT 'Desconhecido',
  `browser` VARCHAR(80) NOT NULL DEFAULT 'Desconhecido',
  `country` VARCHAR(80) NOT NULL DEFAULT 'Desconhecido',
  `city` VARCHAR(120) NOT NULL DEFAULT 'Desconhecida',
  `session_id` VARCHAR(128) NULL DEFAULT NULL,
  `details` VARCHAR(500) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rb_login_source_date` (`source`, `created_at`),
  KEY `idx_rb_login_event_type` (`event_type`),
  KEY `idx_rb_login_username` (`username`),
  KEY `idx_rb_login_ip` (`public_ip`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rb_security_events` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `severity` ENUM('info','warning','critical') NOT NULL DEFAULT 'info',
  `event_type` VARCHAR(80) NOT NULL,
  `ip_address` VARCHAR(45) NOT NULL DEFAULT '',
  `username` VARCHAR(120) NULL DEFAULT NULL,
  `request_uri` VARCHAR(255) NOT NULL DEFAULT '',
  `details` TEXT NULL,
  `is_resolved` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rb_sec_severity_date` (`severity`, `created_at`),
  KEY `idx_rb_sec_type` (`event_type`),
  KEY `idx_rb_sec_ip` (`ip_address`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rb_contact_messages` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(190) NOT NULL,
  `phone` VARCHAR(40) NOT NULL,
  `message` TEXT NOT NULL,
  `status` ENUM('nova','em_tratamento','respondida') NOT NULL DEFAULT 'nova',
  `ip_address` VARCHAR(45) NOT NULL DEFAULT '',
  `email_sent` TINYINT(1) NOT NULL DEFAULT 0,
  `email_error` VARCHAR(500) NULL DEFAULT NULL,
  `admin_notes` TEXT NULL,
  `submitted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rb_contacts_status` (`status`),
  KEY `idx_rb_contacts_email` (`email`),
  KEY `idx_rb_contacts_date` (`submitted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rb_cookie_consents` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `consent_token` CHAR(64) NOT NULL,
  `policy_version` VARCHAR(20) NOT NULL DEFAULT '1.0',
  `necessary` TINYINT(1) NOT NULL DEFAULT 1,
  `functional` TINYINT(1) NOT NULL DEFAULT 0,
  `analytics` TINYINT(1) NOT NULL DEFAULT 0,
  `marketing` TINYINT(1) NOT NULL DEFAULT 0,
  `language` VARCHAR(8) NOT NULL DEFAULT 'pt',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_rb_cookie_token` (`consent_token`),
  KEY `idx_rb_cookie_date` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rb_audit_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NULL DEFAULT NULL,
  `username` VARCHAR(64) NOT NULL DEFAULT 'system',
  `action` VARCHAR(100) NOT NULL,
  `entity_type` VARCHAR(60) NOT NULL DEFAULT '',
  `entity_id` VARCHAR(64) NULL DEFAULT NULL,
  `ip_address` VARCHAR(45) NOT NULL DEFAULT '',
  `details` TEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rb_audit_date` (`created_at`),
  KEY `idx_rb_audit_user` (`username`),
  KEY `idx_rb_audit_action` (`action`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rb_system_settings` (
  `setting_key` VARCHAR(100) NOT NULL,
  `setting_value` TEXT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
