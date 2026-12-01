-- ============================================================
-- install.sql — Satu Data Toli-Toli Database Schema
-- Run this file to create the database structure from scratch.
-- ============================================================

SET NAMES utf8mb4;
SET time_zone = '+08:00';
SET foreign_key_checks = 0;
SET sql_mode = 'NO_AUTO_VALUE_ON_ZERO';

-- ── ORGANIZATIONS ──────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `organizations` (
  `id`            INT            NOT NULL AUTO_INCREMENT,
  `name`          VARCHAR(255)   NOT NULL,
  `slug`          VARCHAR(255)   NOT NULL,
  `description`   TEXT,
  `icon`          VARCHAR(100)   NOT NULL DEFAULT 'fas fa-building',
  `dataset_count` INT            NOT NULL DEFAULT 0,
  `created_at`    TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_org_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── CATEGORIES ─────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `categories` (
  `id`            INT            NOT NULL AUTO_INCREMENT,
  `name`          VARCHAR(255)   NOT NULL,
  `slug`          VARCHAR(255)   NOT NULL,
  `description`   TEXT,
  `icon`          VARCHAR(100)   NOT NULL DEFAULT 'fas fa-folder',
  `color`         VARCHAR(20)    NOT NULL DEFAULT '#1565C0',
  `dataset_count` INT            NOT NULL DEFAULT 0,
  `created_at`    TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cat_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── DATASETS ───────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `datasets` (
  `id`               INT                              NOT NULL AUTO_INCREMENT,
  `title`            VARCHAR(500)                     NOT NULL,
  `slug`             VARCHAR(500)                     NOT NULL,
  `description`      TEXT                             NOT NULL,
  `organization_id`  INT                              NOT NULL,
  `category_id`      INT                              NOT NULL,
  `license`          VARCHAR(100)                     NOT NULL DEFAULT 'CC-BY 4.0',
  `update_frequency` VARCHAR(100)                     NOT NULL DEFAULT 'Tahunan',
  `tags`             VARCHAR(500),
  `views`            INT                              NOT NULL DEFAULT 0,
  `total_downloads`  INT                              NOT NULL DEFAULT 0,
  `featured`         TINYINT(1)                       NOT NULL DEFAULT 0,
  `status`           ENUM('published','draft','archived') NOT NULL DEFAULT 'published',
  `published_at`     DATE,
  `created_at`       TIMESTAMP                        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       TIMESTAMP                        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ds_slug` (`slug`(191)),
  KEY `idx_ds_org`      (`organization_id`),
  KEY `idx_ds_cat`      (`category_id`),
  KEY `idx_ds_status`   (`status`),
  KEY `idx_ds_featured` (`featured`),
  KEY `idx_ds_pub`      (`published_at`),
  CONSTRAINT `fk_ds_org` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `fk_ds_cat` FOREIGN KEY (`category_id`)     REFERENCES `categories`    (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── DATASET FILES ──────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `dataset_files` (
  `id`             INT          NOT NULL AUTO_INCREMENT,
  `dataset_id`     INT          NOT NULL,
  `format`         VARCHAR(10)  NOT NULL,
  `file_path`      VARCHAR(500) NOT NULL,
  `file_size`      BIGINT       NOT NULL DEFAULT 0,
  `download_count` INT          NOT NULL DEFAULT 0,
  `created_at`     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_df_dataset` (`dataset_id`),
  CONSTRAINT `fk_df_ds` FOREIGN KEY (`dataset_id`) REFERENCES `datasets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── USERS ──────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `users` (
  `id`            INT                                   NOT NULL AUTO_INCREMENT,
  `username`      VARCHAR(100)                          NOT NULL,
  `email`         VARCHAR(255)                          NOT NULL,
  `password_hash` VARCHAR(255)                          NOT NULL,
  `full_name`     VARCHAR(255),
  `role`          ENUM('super_admin','admin','editor')  NOT NULL DEFAULT 'editor',
  `last_login`    TIMESTAMP                             NULL,
  `is_active`     TINYINT(1)                            NOT NULL DEFAULT 1,
  `created_at`    TIMESTAMP                             NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_user_username` (`username`),
  UNIQUE KEY `uq_user_email`    (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── DOWNLOAD LOGS ──────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `download_logs` (
  `id`              INT          NOT NULL AUTO_INCREMENT,
  `dataset_file_id` INT          NOT NULL,
  `ip_address`      VARCHAR(45),
  `user_agent`      VARCHAR(500),
  `downloaded_at`   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_dl_file` (`dataset_file_id`),
  KEY `idx_dl_date` (`downloaded_at`),
  CONSTRAINT `fk_dl_file` FOREIGN KEY (`dataset_file_id`) REFERENCES `dataset_files` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── ACTIVITY LOGS ──────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `activity_logs` (
  `id`          INT          NOT NULL AUTO_INCREMENT,
  `user_id`     INT,
  `action`      VARCHAR(100) NOT NULL,
  `target_type` VARCHAR(50),
  `target_id`   INT,
  `description` TEXT,
  `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_al_user`   (`user_id`),
  KEY `idx_al_action` (`action`),
  KEY `idx_al_date`   (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET foreign_key_checks = 1;
