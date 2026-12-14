-- Upgrade for an EXISTING database (December 2026 fixes). Run it ONCE.
-- It assumes the earlier upgrades were applied (admin_invites, profile, holiday_packs, budget_management).
-- Back up the database first (phpMyAdmin > Export).
-- In phpMyAdmin select the management_app database, then Import this file.

SET NAMES utf8mb4;

-- 1. "Log out other devices": every session stores this number; increasing it ends other sessions.
ALTER TABLE users ADD COLUMN session_version INT UNSIGNED NOT NULL DEFAULT 1 AFTER locale;

-- 2. Time entries reference the location list (location_id), may link to an event,
--    and record who edited them last.
--    Location names that were typed before and are no longer in the list are kept as inactive locations.
INSERT IGNORE INTO work_locations (name, active)
  SELECT DISTINCT location, 0 FROM time_entries;

ALTER TABLE time_entries
  ADD COLUMN location_id BIGINT UNSIGNED NULL AFTER worked_minutes,
  ADD COLUMN event_id BIGINT UNSIGNED NULL AFTER description,
  ADD COLUMN last_edited_by BIGINT UNSIGNED NULL AFTER submitted_at;

UPDATE time_entries t JOIN work_locations l ON l.name = t.location SET t.location_id = l.id;

ALTER TABLE time_entries
  MODIFY location_id BIGINT UNSIGNED NOT NULL,
  DROP COLUMN location,
  ADD CONSTRAINT entries_location_fk FOREIGN KEY (location_id) REFERENCES work_locations(id) ON DELETE RESTRICT,
  ADD CONSTRAINT entries_event_fk FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE SET NULL,
  ADD CONSTRAINT entries_editor_fk FOREIGN KEY (last_edited_by) REFERENCES users(id);

-- 3. Forgot / reset password.
CREATE TABLE password_resets (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT password_resets_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Rate limiting for login, password reset and invitations.
CREATE TABLE rate_limits (
  key_hash CHAR(64) PRIMARY KEY,
  attempts INT UNSIGNED NOT NULL DEFAULT 0,
  reset_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Daily reminder e-mails (prevents sending twice on the same day).
CREATE TABLE reminder_log (
  user_id BIGINT UNSIGNED NOT NULL,
  reminder_date DATE NOT NULL,
  sent_at DATETIME NOT NULL,
  PRIMARY KEY (user_id, reminder_date),
  CONSTRAINT reminder_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Faster lookups.
ALTER TABLE activity_logs ADD INDEX activity_created (created_at);
ALTER TABLE events ADD INDEX events_date (event_date);
ALTER TABLE absences ADD INDEX absences_lookup (user_id, start_date, end_date);

-- 7. Invitations are now stored in local time (Europe/Vilnius) like every other date.
--    Existing pending invitations were stored in UTC; give them the 2-3 hour difference back.
UPDATE invitations SET expires_at = DATE_ADD(expires_at, INTERVAL 2 HOUR) WHERE accepted_at IS NULL;
