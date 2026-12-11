-- =====================================================================
--  museum_signup.sql — museums join ERTSSAM themselves (owner, 11 Dec 2026).
--  Only adds; safe to run more than once.
--   - museum_signups: what a museum sent at sign-up (names, legal name, city,
--     contact person, the registration: Commercial Register OR an official
--     letter / licence, its private document, the link for the owner's review
--     only, the Art Map place it chose or "not listed yet"), and the owner's
--     decision (approved / refused with the reason)
--   - art_places.hours_en / hours_ar: opening hours a museum keeps up to date
--     (every change waits for the owner's approval)
--  The National Address certificate and the 2 to 5 photos are kept encrypted
--  in identity_checks / identity_photos (role 'museum'), like institutes.
-- =====================================================================
CREATE TABLE IF NOT EXISTS `museum_signups` (
  `id`                INT UNSIGNED    NOT NULL AUTO_INCREMENT,
  `user_id`           BIGINT UNSIGNED NOT NULL,
  `name_en`           VARCHAR(200)    NOT NULL DEFAULT '',
  `name_ar`           VARCHAR(200)    NOT NULL DEFAULT '',
  `legal_name`        VARCHAR(200)    NOT NULL DEFAULT '',
  `city_en`           VARCHAR(120)    NOT NULL DEFAULT '',
  `city_ar`           VARCHAR(120)    NOT NULL DEFAULT '',
  `contact_person`    VARCHAR(150)    NOT NULL DEFAULT '',
  `phone`             VARCHAR(40)     NOT NULL DEFAULT '',
  `reg_type`          VARCHAR(10)     NOT NULL DEFAULT '',          -- cr / letter
  `reg_number`        VARCHAR(40)     NOT NULL DEFAULT '',
  `reg_file`          VARCHAR(60)     NOT NULL DEFAULT '',          -- private, .private/institute-docs/ (museum_doc.php)
  `review_link`       VARCHAR(300)    NOT NULL DEFAULT '',          -- for the owner's review only, never shown
  `place_id`          INT UNSIGNED    NULL DEFAULT NULL,            -- the Art Map place it chose; NULL = not listed yet
  `docs_confirmed_at` DATETIME        NULL DEFAULT NULL,
  `status`            VARCHAR(10)     NOT NULL DEFAULT 'pending',   -- pending / approved / refused
  `reject_reason`     VARCHAR(500)    NOT NULL DEFAULT '',
  `decided_at`        DATETIME        NULL DEFAULT NULL,
  `created_at`        TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ms_user` (`user_id`),
  KEY `idx_ms_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE art_places ADD COLUMN IF NOT EXISTS hours_en VARCHAR(400) NOT NULL DEFAULT '';
ALTER TABLE art_places ADD COLUMN IF NOT EXISTS hours_ar VARCHAR(400) NOT NULL DEFAULT '';
