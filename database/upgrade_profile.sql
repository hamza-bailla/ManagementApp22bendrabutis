USE management_app;
ALTER TABLE users ADD COLUMN avatar_path VARCHAR(255) NULL AFTER password;
