ALTER TABLE products ADD type VARCHAR(10) NOT NULL DEFAULT 'physical', ADD weight_grams INT UNSIGNED NULL, ADD length_cm INT UNSIGNED NULL, ADD width_cm INT UNSIGNED NULL, ADD height_cm INT UNSIGNED NULL;
INSERT INTO migrations (migration, batch) SELECT '2026_12_23_000005_add_delivery_to_products', COALESCE(MAX(batch),0)+1 FROM migrations;
