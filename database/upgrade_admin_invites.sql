USE management_app;

CREATE TABLE IF NOT EXISTS employees (
  user_id BIGINT UNSIGNED PRIMARY KEY,
  employment_type ENUM('full_time','part_time_4h','part_time_2h') NOT NULL DEFAULT 'full_time',
  notes TEXT NULL,
  CONSTRAINT employees_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS invitations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,
  expires_at DATETIME NOT NULL,
  accepted_at DATETIME NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT invitations_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT invitations_creator_fk FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;