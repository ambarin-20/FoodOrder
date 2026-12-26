-- Run once in phpMyAdmin (my_database -> SQL tab). Back up the database first.

-- 1) Table used for rate limiting
CREATE TABLE IF NOT EXISTS rate_limits (
  bucket   CHAR(64)     NOT NULL PRIMARY KEY,
  hits     INT UNSIGNED NOT NULL,
  reset_at INT UNSIGNED NOT NULL
);

-- 2) One account per email and per phone number.
--    If a line fails with "Duplicate entry", remove the duplicate account first.
CREATE UNIQUE INDEX IF NOT EXISTS uq_users_email ON users (email);
CREATE UNIQUE INDEX IF NOT EXISTS uq_users_phone ON users (phone);

-- 3) Stop using "root" with an empty password. Choose your own password,
--    remove the leading "-- ", run, then put the same values in config.local.php.
-- CREATE USER 'foodorder_app'@'localhost' IDENTIFIED BY 'CHANGE-THIS-LONG-PASSWORD';
-- GRANT SELECT, INSERT, UPDATE, DELETE ON my_database.* TO 'foodorder_app'@'localhost';
