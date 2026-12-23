# Shopbridge: front end and Stage 1 foundation

Status: **not signed off**. PHP syntax was checked and public pages were previewed with a stand-in renderer,
but Laravel, the tests, the database, Brevo, R2 and Google sign-in have NOT been run.

## Install
Use a fresh Laravel 11 or 12 project (PHP 8.2+) with an **empty database**. These files replace
bootstrap/app.php, bootstrap/providers.php, routes/web.php, routes/console.php, config/auth.php,
config/services.php, three default migrations, the User model and DatabaseSeeder. Back up your project first.

1. Copy everything in this zip over your project.
2. composer require laravel/socialite pragmarx/google2fa bacon/bacon-qr-code aws/aws-sdk-php spatie/laravel-permission
3. Delete tests/Feature/ExampleTest.php.
4. Add the lines from .env.example to your .env and fill them in.
5. php artisan migrate --force && php artisan db:seed --force
6. php artisan shopbridge:super-admin you@example.com "Your Name"
7. Run the queue worker (all email goes through it): php artisan queue:work --max-time=3600
8. php artisan test

Admin panel: /admin (or set ADMIN_HOST to use its own domain).
Behind Cloudflare, sign-up country comes from the CF-IPCountry header.

## Services
- Brevo: verified sender, BREVO_API_KEY. Delivery webhook: POST /webhooks/mail/brevo?token=BREVO_WEBHOOK_TOKEN
- Google: redirect URI = APP_URL/auth/google/callback
- R2: set the five R2_ values, then this CORS rule on the bucket, then Admin > Settings > Test R2 and upload a product photo.

    [{"AllowedOrigins":["https://your-domain.com"],"AllowedMethods":["GET","PUT","HEAD"],
      "AllowedHeaders":["Content-Type"],"ExposeHeaders":["ETag"]}]

## PXXL
Set the variables in PXXL, run `php artisan migrate --force` as a job, run the queue worker as a worker service,
and add a cron every minute: `php artisan schedule:run`.

## What is built
- Marketing pages, login, sign-up, password reset, email check, user dashboard, profile (from Pagezo)
- Products: list, search, add and edit in five steps, delete, photos to R2
- Admin: login with required two-factor, invites, roles, users (suspend), audit log, settings
- Database with UUID keys, per-business isolation, Brevo mailer and delivery log

## Not done yet
Stage 1: business team invitations (the roles table exists, no screens), profile avatar, optional user two-factor,
large-file multipart upload, a real Brevo test send, running the tests. Some forms validate in the controller rather
than in Form Requests, and authorization uses gates and tenant scopes rather than Policy classes.
Stage 2: AI setup chat screens and guided onboarding.
Later stages: orders, customers, digital files, payments, subscription billing, shipping, messaging, AI, analytics.
Legal pages are drafts and are not yet versioned or editable in admin.
Plan prices live in resources/content/plans.php until Stage 4.

## Files
app/ (logic), resources/views (screens), resources/content (wording, plans, legal), public/ (Pagezo styles and scripts),
database/ (tables and roles), tests/Feature (not yet run).
