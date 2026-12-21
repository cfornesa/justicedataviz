CREATE TABLE IF NOT EXISTS `admin_revisions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `slug` VARCHAR(100) NOT NULL,
    `rev_no` INT UNSIGNED NOT NULL,
    `parent_id` BIGINT UNSIGNED NULL,
    `origin` ENUM('seed','repo','admin') NOT NULL,
    `title` VARCHAR(255) NOT NULL,
    `description` TEXT NOT NULL,
    `html` MEDIUMTEXT NOT NULL,
    `css` MEDIUMTEXT NOT NULL,
    `js` MEDIUMTEXT NOT NULL,
    `source_name` VARCHAR(255) NOT NULL,
    `source_url` VARCHAR(500) NOT NULL,
    `credit_line` VARCHAR(500) NOT NULL,
    `embed_theme_default` VARCHAR(20) NOT NULL DEFAULT 'dark',
    `body_sha256` CHAR(64) NOT NULL,
    `note` VARCHAR(255) NULL,
    `created_at` DATETIME NOT NULL,
    UNIQUE KEY `uq_slug_rev` (`slug`, `rev_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `admin_publishes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `slug` VARCHAR(100) NOT NULL,
    `rev_id` BIGINT UNSIGNED NOT NULL,
    `action` ENUM('import','publish','revert') NOT NULL,
    `published_at` DATETIME NOT NULL,
    KEY `idx_slug_id` (`slug`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `admin_drafts` (
    `slug` VARCHAR(100) NOT NULL PRIMARY KEY,
    `rev_id` BIGINT UNSIGNED NULL,
    `updated_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `admin_actions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `at` DATETIME NOT NULL,
    `actor` ENUM('owner','system') NOT NULL,
    `action` VARCHAR(40) NOT NULL,
    `slug` VARCHAR(100) NULL,
    `target` VARCHAR(120) NULL,
    `result` ENUM('ok','noop','fail') NOT NULL,
    `detail` VARCHAR(300) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `admin_jobs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `slug` VARCHAR(100) NOT NULL,
    `kind` VARCHAR(20) NOT NULL,
    `state` ENUM('queued','running','ok','failed','locked') NOT NULL,
    `route` ENUM('r1','r3') NOT NULL,
    `requested_at` DATETIME NOT NULL,
    `started_at` DATETIME NULL,
    `finished_at` DATETIME NULL,
    `exit_code` SMALLINT NULL,
    `summary` VARCHAR(300) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
