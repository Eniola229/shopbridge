-- Only if you do not run php artisan migrate.
ALTER TABLE notification_broadcasts
  ADD popup TINYINT(1) NOT NULL DEFAULT 0,
  ADD media_key VARCHAR(200) NULL,
  ADD media_type VARCHAR(40) NULL,
  ADD button_label VARCHAR(40) NULL;
ALTER TABLE app_notifications
  ADD popup TINYINT(1) NOT NULL DEFAULT 0,
  ADD popup_seen_at TIMESTAMP NULL;
INSERT INTO migrations (migration, batch) SELECT '2027_01_01_000001_popup_notices', COALESCE(MAX(batch), 0) + 1 FROM migrations;
