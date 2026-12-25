-- Stage 4, part 2. Use this OR "php artisan migrate", not both.
alter table `users` add `plan_required` tinyint(1) not null default '0'  ;
alter table `users` add `trial_used_at` timestamp null  ;
alter table `plans` add `trial_days` smallint unsigned not null default '0'  ;
alter table `webhook_events` add `processed_at` timestamp null  ;
alter table `webhook_events` add `error` text null  ;
create table `subscriptions` (`id` char(36) not null, `business_id` char(36) not null, `user_id` char(36) not null, `plan_id` char(36) not null, `interval` varchar(5) not null, `status` varchar(10) not null, `amount_minor` bigint unsigned not null, `bachs_checkout_id` varchar(80) null, `bachs_subscription_id` varchar(80) null, `bachs_customer_id` varchar(80) null, `bachs_product_id` varchar(80) not null, `trial_ends_at` timestamp null, `current_period_start` timestamp null, `current_period_end` timestamp null, `cancel_at_period_end` tinyint(1) not null default '0', `last_event_at` timestamp null, `created_at` timestamp null, `updated_at` timestamp null, primary key (`id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci'  ;
alter table `subscriptions` add constraint `subscriptions_business_id_foreign` foreign key (`business_id`) references `businesses` (`id`) on delete cascade  ;
alter table `subscriptions` add index `subscriptions_business_id_index`(`business_id`)  ;
alter table `subscriptions` add index `subscriptions_user_id_index`(`user_id`)  ;
alter table `subscriptions` add unique `subscriptions_bachs_subscription_id_unique`(`bachs_subscription_id`)  ;
create table `billing_products` (`key` varchar(64) not null, `plan_id` char(36) not null, `bachs_product_id` varchar(80) not null, primary key (`key`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci'  ;
alter table `billing_products` add index `billing_products_plan_id_index`(`plan_id`)  ;
alter table `billing_products` add index `billing_products_bachs_product_id_index`(`bachs_product_id`)  ;
create table `billing_refunds` (`charge_id` varchar(80) not null, `subscription_id` char(36) not null, `full` tinyint(1) not null, `invoice_id` varchar(80) null, `period_start` timestamp null, `period_end` timestamp null, `created_at` timestamp null, `updated_at` timestamp null, primary key (`charge_id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci'  ;
alter table `billing_refunds` add index `billing_refunds_subscription_id_index`(`subscription_id`)  ;
INSERT INTO migrations (migration, batch) SELECT '2026_12_24_000003_stage_four_subscriptions', COALESCE(MAX(batch),0)+1 FROM migrations;
