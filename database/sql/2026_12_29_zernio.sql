-- Use this OR `php artisan migrate --force`, not both. Back up first.
ALTER TABLE `businesses` ADD `zernio_profile_id` varchar(40) NULL;
ALTER TABLE `conversations` ADD `zernio_conversation_id` varchar(80) NULL, ADD INDEX `conversations_zernio_index` (`channel_connection_id`, `zernio_conversation_id`);
UPDATE `channel_connections` SET `status`='reconnect', `last_inbound_at`=NULL, `last_outbound_at`=NULL,
  `last_error`='Messaging has moved to a new service. Connect this account again.', `updated_at`=NOW() WHERE `status`<>'disconnected';
INSERT INTO migrations (migration, batch) SELECT '2026_12_29_000001_zernio', COALESCE(MAX(batch),0)+1 FROM migrations;
