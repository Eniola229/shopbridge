-- Stage 4, part 5. Run after part 4. Use this OR "php artisan migrate", not both.
alter table `shipments` add `connection_id` char(36) null  ;
alter table `shipments` add `provider_ref` varchar(80) null  ;
alter table `shipments` add `courier_ref` varchar(80) null  ;
alter table `shipments` add `label_url` varchar(500) null  ;
INSERT INTO migrations (migration, batch) SELECT '2026_12_24_000006_shipment_tracking', COALESCE(MAX(batch),0)+1 FROM migrations;
