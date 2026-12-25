-- Stage 4, part 1. Use this OR "php artisan migrate", not both.
create table `plans` (`id` char(36) not null, `name` varchar(80) not null, `slug` varchar(90) not null, `badge` varchar(30) null, `description` varchar(255) null, `sort` int unsigned not null default '0', `active` tinyint(1) not null default '1', `monthly_minor` bigint unsigned not null, `yearly_discount` tinyint unsigned not null default '20', `items` text null, `limits` text null, `created_at` timestamp null, `updated_at` timestamp null, primary key (`id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci'  ;
alter table `plans` add unique `plans_slug_unique`(`slug`)  ;
alter table `businesses` add `plan_id` char(36) null  ;
alter table `businesses` add index `businesses_plan_id_index`(`plan_id`)  ;
create table `exchange_rates` (`currency` varchar(3) not null, `rate` decimal(20, 8) not null, `fetched_at` timestamp null, primary key (`currency`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci'  ;
INSERT INTO migrations (migration, batch) SELECT '2026_12_24_000002_stage_four_plans', COALESCE(MAX(batch),0)+1 FROM migrations;
