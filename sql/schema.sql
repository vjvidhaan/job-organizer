-- =====================================================================
--  Job Organizer — MySQL schema  (Foreman VTSP, Option C)
-- ---------------------------------------------------------------------
--  You normally do NOT need to run this by hand: the app auto-creates
--  these tables and seeds sample data on first load (see api/Db.php).
--  This file is provided so you can import the schema explicitly in
--  hPanel -> phpMyAdmin -> Import if you prefer.
--
--  Charset utf8mb4 so emoji/notes store cleanly.
-- =====================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- ---------------------------------------------------------------------
-- jobs: one construction job / project.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `jobs` (
  `id`         INT AUTO_INCREMENT PRIMARY KEY,
  `name`       VARCHAR(255) NOT NULL,
  `client`     VARCHAR(255) DEFAULT NULL,
  `address`    VARCHAR(255) DEFAULT NULL,
  `status`     VARCHAR(40)  DEFAULT 'in_progress',
  `created_at` VARCHAR(32)  DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- items: one organized entry from the job stream. Key fields are stored
-- as columns for querying; the full structured object is in `payload`.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `items` (
  `id`                  INT AUTO_INCREMENT PRIMARY KEY,
  `job_id`              INT NOT NULL,
  `category`            VARCHAR(40)  DEFAULT 'other',
  `category_confidence` DECIMAL(4,3) DEFAULT 0.000,
  `title`               VARCHAR(255) DEFAULT NULL,
  `summary`             TEXT,
  `occurred_at`         VARCHAR(20)  DEFAULT NULL,
  `vendor`              VARCHAR(255) DEFAULT NULL,
  `amount`              DECIMAL(12,2) DEFAULT NULL,
  `currency`            VARCHAR(8)   DEFAULT 'USD',
  `labor_hours`         DECIMAL(8,2) DEFAULT NULL,
  `phase`               VARCHAR(40)  DEFAULT NULL,
  `location`            VARCHAR(255) DEFAULT NULL,
  `needs_review`        TINYINT(1)   DEFAULT 0,
  `flags`               TEXT,
  `payload`             MEDIUMTEXT,
  `source_index`        INT          DEFAULT 0,
  `created_at`          VARCHAR(32)  DEFAULT NULL,
  KEY `idx_items_job` (`job_id`),
  KEY `idx_items_category` (`category`),
  CONSTRAINT `fk_items_job` FOREIGN KEY (`job_id`) REFERENCES `jobs`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- actions: the "next actions" checklist for each job, materialized from
-- the items so a checkbox's done state persists across page loads.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `actions` (
  `id`         INT AUTO_INCREMENT PRIMARY KEY,
  `job_id`     INT NOT NULL,
  `text`       TEXT,
  `done`       TINYINT(1)  DEFAULT 0,
  `done_at`    VARCHAR(32) DEFAULT NULL,
  `sort_order` INT         DEFAULT 0,
  `created_at` VARCHAR(32) DEFAULT NULL,
  KEY `idx_actions_job` (`job_id`),
  CONSTRAINT `fk_actions_job` FOREIGN KEY (`job_id`) REFERENCES `jobs`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Sample data is inserted automatically by the application on first run.
-- To reseed manually, TRUNCATE both tables and reload the site, or run
-- scripts/seed.php from the command line.
