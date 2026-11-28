ALTER TABLE users 
MODIFY COLUMN user_password VARCHAR(255) NULL;

ALTER TABLE users 
ADD COLUMN google_id VARCHAR(255) NULL AFTER user_password,
ADD UNIQUE INDEX idx_google_id (google_id);