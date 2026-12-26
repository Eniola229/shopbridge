-- Only if you do not run php artisan migrate.
CREATE TABLE tracking_events (
  id CHAR(36) NOT NULL PRIMARY KEY, event_id VARCHAR(120) NOT NULL UNIQUE, name VARCHAR(40) NOT NULL, user_id CHAR(36) NULL,
  payload TEXT NOT NULL, browser_pending TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
  INDEX (user_id, browser_pending));
CREATE TABLE tracking_deliveries (
  id CHAR(36) NOT NULL PRIMARY KEY, tracking_event_id CHAR(36) NOT NULL, service VARCHAR(20) NOT NULL, status VARCHAR(10) NOT NULL,
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0, error VARCHAR(300) NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
  INDEX (created_at), FOREIGN KEY (tracking_event_id) REFERENCES tracking_events(id) ON DELETE CASCADE);
ALTER TABLE users ADD tracking_data TEXT NULL;
INSERT INTO migrations (migration, batch) SELECT '2027_01_01_000002_ad_tracking', COALESCE(MAX(batch), 0) + 1 FROM migrations;
