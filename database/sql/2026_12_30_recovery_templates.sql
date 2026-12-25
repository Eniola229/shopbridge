-- Use this OR php artisan migrate, not both.
ALTER TABLE `messages` ADD `template` JSON NULL;
ALTER TABLE `channel_connections` ADD `synced_at` TIMESTAMP NULL;
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_30_000001_recovery_and_templates', COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`;
