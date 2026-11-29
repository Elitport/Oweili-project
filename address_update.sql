-- =====================================================================
--  address_update.sql — the collector's delivery address (owner, 29 Nov 2026)
--  Only adds. Safe to run more than once.
--  shipping_addresses already exists (dashboards_update.sql, empty until now);
--  this adds the Saudi National Address parts, the notes, and the link to an
--  order (an order keeps its own frozen copy of the address).
-- =====================================================================
CREATE TABLE IF NOT EXISTS `shipping_addresses` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `public_id`   CHAR(36)        NOT NULL DEFAULT (UUID()),
  `user_id`     BIGINT UNSIGNED NOT NULL,
  `full_name`   VARCHAR(150)    NOT NULL,
  `phone`       VARCHAR(40)     NOT NULL,
  `country`     VARCHAR(80)     NOT NULL,
  `city`        VARCHAR(100)    NOT NULL,
  `district`    VARCHAR(100)    NULL DEFAULT NULL,
  `street`      VARCHAR(255)    NOT NULL,
  `postal_code` VARCHAR(20)     NULL DEFAULT NULL,
  `is_default`  TINYINT(1)      NOT NULL DEFAULT 0,
  `status`      ENUM('active','archived') NOT NULL DEFAULT 'active',
  `created_at`  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_ship_public_id` (`public_id`),
  KEY `idx_ship_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `shipping_addresses` ADD COLUMN IF NOT EXISTS `building_no`   VARCHAR(10)  NOT NULL DEFAULT '' AFTER `street`;
ALTER TABLE `shipping_addresses` ADD COLUMN IF NOT EXISTS `additional_no` VARCHAR(10)  NOT NULL DEFAULT '' AFTER `building_no`;
ALTER TABLE `shipping_addresses` ADD COLUMN IF NOT EXISTS `short_code`    VARCHAR(10)  NOT NULL DEFAULT '' AFTER `postal_code`;
ALTER TABLE `shipping_addresses` ADD COLUMN IF NOT EXISTS `notes`         VARCHAR(300) NOT NULL DEFAULT '' AFTER `short_code`;
-- NULL = the collector's saved address (Profile); a number = the frozen copy kept with that order
ALTER TABLE `shipping_addresses` ADD COLUMN IF NOT EXISTS `order_id`      BIGINT UNSIGNED NULL DEFAULT NULL AFTER `user_id`;
ALTER TABLE `shipping_addresses` ADD INDEX IF NOT EXISTS `idx_ship_order` (`order_id`);
-- the whole address, ENCRYPTED with the identity documents' key (owner, 29 Nov 2026); the other address columns stay empty
ALTER TABLE `shipping_addresses` ADD COLUMN IF NOT EXISTS `addr_enc`      TEXT         NULL AFTER `notes`;

ALTER TABLE `orders` ADD COLUMN IF NOT EXISTS `address_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `buyer_phone`;
