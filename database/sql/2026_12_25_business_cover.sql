-- Use this OR php artisan migrate, not both.
ALTER TABLE businesses ADD COLUMN covered_by CHAR(36) NULL, ADD INDEX businesses_covered_by_index (covered_by);
INSERT INTO migrations (migration, batch) SELECT '2026_12_25_000002_business_cover', COALESCE(MAX(batch), 0) + 1 FROM migrations;
