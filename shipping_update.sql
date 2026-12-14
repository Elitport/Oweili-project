-- =====================================================================
--  shipping_update.sql — shipping tracking for paid artwork orders
--  (owner, 15 Dec 2026). Only adds two columns; safe to run more than once.
--  The admin adds the shipping company and the tracking number; the collector
--  sees them and gets an email; the artist only sees "On its way".
-- =====================================================================
ALTER TABLE `orders` ADD COLUMN IF NOT EXISTS `ship_company`  VARCHAR(20) NOT NULL DEFAULT '' AFTER `shipped_at`;
ALTER TABLE `orders` ADD COLUMN IF NOT EXISTS `ship_tracking` VARCHAR(40) NOT NULL DEFAULT '' AFTER `ship_company`;
