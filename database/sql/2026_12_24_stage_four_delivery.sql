-- Stage 4, part 6. Run after part 5. Use this OR "php artisan migrate", not both.
alter table `businesses` add `delivery_zones` text null  ;
alter table `businesses` add `tax_inclusive` tinyint(1) not null default '0'  ;
alter table `businesses` add `tax_shipping` tinyint(1) not null default '0'  ;
alter table `orders` add `shipping_minor` bigint unsigned not null default '0'  ;
alter table `orders` add `delivery_zone` varchar(60) null  ;
alter table `orders` add `tax_inclusive` tinyint(1) not null default '0'  ;
INSERT INTO migrations (migration, batch) SELECT '2026_12_24_000007_delivery_and_tax', COALESCE(MAX(batch),0)+1 FROM migrations;
