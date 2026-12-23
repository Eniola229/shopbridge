ALTER TABLE businesses ADD description TEXT NULL, ADD category TEXT NULL, ADD phone TEXT NULL, ADD address TEXT NULL, ADD return_policy TEXT NULL, ADD refund_policy TEXT NULL, ADD logo_key TEXT NULL;
INSERT INTO migrations (migration, batch) SELECT '2026_12_23_000006_add_profile_to_businesses', COALESCE(MAX(batch),0)+1 FROM migrations;
