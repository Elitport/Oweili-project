-- =====================================================================
--  bank_update.sql — bank details for payouts (owner, 29 Nov 2026)
--  Artists (My Studio → Sales and payouts) and art institutes (their
--  dashboard → Earnings and payouts). The IBAN is encrypted (the same key as
--  the identity documents); only its last 4 digits are kept in clear.
--  Every new or changed set waits for the owner's approval.
--  Only adds. Safe to run more than once.
-- =====================================================================
CREATE TABLE IF NOT EXISTS `bank_details` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`      BIGINT UNSIGNED NOT NULL,                     -- the artist's or the institute's account
  `role`         VARCHAR(12)     NOT NULL DEFAULT 'artist',    -- artist / institute
  `holder_name`  VARCHAR(150)    NOT NULL DEFAULT '',
  `bank_name`    VARCHAR(100)    NOT NULL DEFAULT '',
  `iban_enc`     TEXT            NULL,                          -- encrypted; emptied once replaced or refused
  `iban_last4`   VARCHAR(4)      NOT NULL DEFAULT '',
  `status`       VARCHAR(10)     NOT NULL DEFAULT 'pending',    -- pending / approved / refused / replaced / withdrawn
  `reason`       VARCHAR(500)    NOT NULL DEFAULT '',
  `created_at`   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `decided_at`   DATETIME        NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_bank_user` (`user_id`, `status`),
  KEY `idx_bank_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
