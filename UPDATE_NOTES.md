# Businesses list, step-by-step add form, one upload pop-up

1. Back up, then copy these files over your project.
2. Delete `resources/views/app/business.blade.php`.
3. `php artisan migrate --force` (or `database/sql/2026_12_25_business_cover.sql`, not both).
4. `php artisan db:seed --class=FeatureSeeder --force`
5. `php artisan optimize:clear`, then restart the queue worker.

Check Admin > Features: each plan should have a "Stores" number (starter plans: 1, 3, 10).
Plans you made yourself start with Stores off.

All shops on one plan share its limits: products, bookable items, team seats (each person once), monthly
availability checks and storage. Admin feature overrides apply from the paying shop.

Not run in Laravel or a browser: only PHP and JavaScript syntax was checked.
