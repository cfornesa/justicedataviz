CREATE TABLE IF NOT EXISTS `exhibits` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `slug` VARCHAR(100) NOT NULL,
    `title` VARCHAR(255) NOT NULL,
    `description` TEXT NOT NULL,
    `html` MEDIUMTEXT NOT NULL,
    `css` MEDIUMTEXT NOT NULL,
    `js` MEDIUMTEXT NOT NULL,
    `source_name` VARCHAR(255) NOT NULL,
    `source_url` VARCHAR(500) NOT NULL,
    `credit_line` VARCHAR(500) NOT NULL,
    `data_path` VARCHAR(255) NOT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `published` TINYINT(1) NOT NULL DEFAULT 0,
    `sort_order` INT NOT NULL DEFAULT 0,
    `embed_theme_default` VARCHAR(20) NOT NULL DEFAULT 'dark',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_exhibits_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
