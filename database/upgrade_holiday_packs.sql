USE management_app;

CREATE TABLE IF NOT EXISTS holiday_groups (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(160) NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  exclude_weekends BOOLEAN NOT NULL DEFAULT FALSE,
  is_custom BOOLEAN NOT NULL DEFAULT TRUE,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT holiday_groups_creator_fk FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

ALTER TABLE holidays
  ADD COLUMN IF NOT EXISTS holiday_group_id BIGINT UNSIGNED NULL AFTER id;

ALTER TABLE holidays
  ADD INDEX IF NOT EXISTS holidays_group (holiday_group_id);

ALTER TABLE holidays
  ADD CONSTRAINT holidays_group_fk
  FOREIGN KEY (holiday_group_id) REFERENCES holiday_groups(id) ON DELETE CASCADE;
