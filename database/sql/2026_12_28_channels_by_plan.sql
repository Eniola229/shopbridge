-- Run once, only if you do not use "php artisan migrate". MySQL / MariaDB.
START TRANSACTION;
SET @s := (SELECT sort FROM features WHERE `key` = 'channels');
UPDATE features SET sort = sort + 4 WHERE sort > @s;
INSERT IGNORE INTO features (`key`, name, area, unit, sort) VALUES
 ('channel_whatsapp','WhatsApp','Messaging',NULL,@s+1),('channel_instagram','Instagram','Messaging',NULL,@s+2),
 ('channel_messenger','Facebook Messenger','Messaging',NULL,@s+3),('channel_x','X','Messaging',NULL,@s+4);
INSERT IGNORE INTO plan_features (plan_id, feature_key, enabled, quota)
 SELECT p.plan_id, f.`key`, 1, NULL FROM (SELECT DISTINCT plan_id FROM plan_features) p
 JOIN features f ON f.`key` IN ('channel_whatsapp','channel_instagram','channel_messenger','channel_x');
INSERT INTO migrations (migration, batch) SELECT '2026_12_28_000001_channels_by_plan', COALESCE(MAX(batch),0)+1 FROM migrations;
COMMIT;
