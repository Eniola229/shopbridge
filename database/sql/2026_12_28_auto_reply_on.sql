-- Run once, only if you do not use "php artisan migrate". MySQL / MariaDB.
START TRANSACTION;
UPDATE channel_connections c JOIN businesses b ON b.id = c.business_id SET c.auto_reply = 1
 WHERE c.status <> 'disconnected' AND (b.ai_settings IS NULL OR b.ai_settings NOT LIKE '%"agent"%');
UPDATE businesses b SET b.ai_settings = JSON_MERGE_PATCH(COALESCE(NULLIF(b.ai_settings, ''), '{}'), '{"agent":true}')
 WHERE (b.ai_settings IS NULL OR b.ai_settings NOT LIKE '%"agent"%')
 AND EXISTS (SELECT 1 FROM channel_connections c WHERE c.business_id = b.id AND c.status <> 'disconnected');
INSERT INTO migrations (migration, batch) SELECT '2026_12_28_000002_auto_reply_on', COALESCE(MAX(batch),0)+1 FROM migrations;
COMMIT;
