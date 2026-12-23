# Shopbridge

Laravel 11/12, PHP 8.2+, MySQL or MariaDB, Blade and plain JavaScript. Front end based on Pagezo.
This file is cumulative: each stage adds its own section.

| Stage | State |
|---|---|
| 1 Foundation | Code written. **Not yet run or signed off** (see STAGE1_CHECKLIST.md) |
| 2 to 10 | Not started |

---

## Install

Use a fresh Laravel 11 or 12 project with an **empty database**. These files replace bootstrap/app.php,
bootstrap/providers.php, routes/web.php, routes/console.php, config/auth.php, config/services.php, the three
default migrations, the User model and DatabaseSeeder. Back up first.

1. Copy everything in this zip over your project.
2. `composer require laravel/socialite pragmarx/google2fa bacon/bacon-qr-code aws/aws-sdk-php`
3. Delete `tests/Feature/ExampleTest.php`.
4. Add the lines in `.env.example` to your `.env` and fill them in. On your own computer use `APP_ENV=local`,
   `APP_DEBUG=true`, `APP_SCHEME=http` and `SESSION_SECURE_COOKIE=false`.
5. `php artisan migrate --force && php artisan db:seed --force`
6. `php artisan shopbridge:super-admin you@example.com "Your Name"`
7. Run the queue worker (all email goes through it): `php artisan queue:work --max-time=3600`
8. Run the scheduler every minute from cron: `php artisan schedule:run`
9. `php artisan test`

**Already installed the earlier Stage 1 zip?** Copy this one over it, then run step 5 again. The earlier zip
was missing the migration for the admin, roles, invitation and audit log tables; it is included now.
The seeder only gives permissions to roles it creates, so if the Content role already exists, tick
"View legal pages" and "Edit and publish legal pages" for it in Admin > Roles.

### PXXL
Set the variables in PXXL, run `php artisan migrate --force` as a job, run `queue:work` as a worker service
and add the every-minute cron for `schedule:run`.

---

## Stage 1: Foundation

### What was built
- Public site, sign-up, log in, password reset, email confirmation, Google sign-in
- Profile: name, email (confirmed at the new address first), password, picture, country, time zone, currency,
  theme, marketing switch
- Optional two-factor for users, with recovery codes
- Business team: Owner, Manager, Sales agent, Viewer; email invitations, role change, removal, business switcher
- Admin panel: separate login and session cookie, required two-factor, lock-out, IP allow-list, invitations,
  roles, users (suspend with reason), audit log with filters and CSV, settings, versioned legal pages
- Email through the Brevo API, queued, with delivery status, webhooks and a suppression list
- Uploads straight to Cloudflare R2 (multipart above 8 MB, 25 MB limit), content check, cleanup job
- Also early (belongs to Stage 3): products with a five-step add form

### How it works
- **Tenancy:** models using `BelongsToBusiness` only return rows of the business you are working in.
  Policies in `app/Policies` decide what each team role may do. A person's own business is created when
  they first need one; an invited new person joins the inviter's business instead.
- **Team links:** single use, 72 hours, only a hash is stored. Clicking one proves the mailbox, so a new
  account made from it is already confirmed.
- **Two-factor:** password and Google sign-in both go through `app/Services/SignIn.php`, so neither skips it.
  "Keep me logged in" keeps that browser signed in without asking again.
- **Legal pages:** every publish is a new version. Sign-up records which versions were accepted.
- **Admins:** a Super Admin can only be changed by another Super Admin, and the last one cannot be suspended
  or demoted.
- **Suppression:** addresses with a hard bounce, block or spam report are not emailed again.

### Files and modules
| Folder | What is in it |
|---|---|
| app/Http/Controllers | `Auth`, `App` (signed-in users), `Admin`, public site, webhooks |
| app/Http/Requests | validation for every form |
| app/Models, app/Policies | data and permissions |
| app/Services | sign-in, two-factor, R2, Brevo, audit log |
| app/Mail, app/Notifications | emails |
| resources/views, public | screens, Pagezo styles and scripts |
| resources/content | wording, plans, default legal text, country list |

### Database changes
UUID keys. Migrations:
- `0001_01_01_*`: users, password resets, sessions, cache, jobs
- `2026_12_14_000001`: roles, permissions, admins, admin invitations, admin password resets, audit_logs
- `2026_12_23_000001`: settings, businesses, members, products, uploads, email messages, webhook events,
  suppressions, cookie consents
- `2026_12_23_000002`: team invitations, legal documents and acceptances; new user columns (two-factor,
  current business, pending email) and upload columns (owner, purpose, multipart id)

### Environment variables
See `.env.example`. No secrets are in this package.
`APP_*`, `ADMIN_HOST`, `ADMIN_IP_ALLOWLIST`, `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` (all
`database`), `MAIL_*`, `BREVO_API_KEY`, `BREVO_WEBHOOK_TOKEN`, `GOOGLE_*`, `R2_*`.

### API setup
**Brevo:** verify your sending domain (SPF, DKIM, DMARC), set `BREVO_API_KEY` and `MAIL_FROM_ADDRESS`.
Add a transactional webhook to `https://your-domain.com/webhooks/mail/brevo?token=YOUR_BREVO_WEBHOOK_TOKEN`
for delivered, opened, clicked, hard bounce, soft bounce, blocked, spam and unsubscribed. Then use
Admin > Settings to send a test email.

**Google:** create an OAuth web client with redirect URI `APP_URL/auth/google/callback`.

**Cloudflare R2:** create a bucket, an API token and a public custom domain; fill the `R2_*` lines. Set this
CORS rule with your own origins (no `*` in production):

```json
[
  {
    "AllowedOrigins": ["https://your-domain.com", "https://staging.your-domain.com", "http://localhost:8000"],
    "AllowedMethods": ["GET", "PUT", "HEAD"],
    "AllowedHeaders": ["Content-Type"],
    "ExposeHeaders": ["ETag"]
  }
]
```
Test: Admin > Settings > Test R2, then upload a profile picture (single upload) and a product photo larger
than 8 MB (multipart).

**Meta (start now, used in Stage 5):** create a Meta developer account and business app, and apply for
business verification early because approval takes time.

### Testing
`php artisan test` runs `tests/Feature/ShopbridgeTest.php` and `StageOneTest.php` (public pages, products,
tenant isolation, team roles and invitations, two-factor, email change, legal versions, admin permissions,
webhooks). Use a test database. **These tests have not been run yet.**

Click through: sign up, confirm email, add a product, invite a second email as Viewer, turn on two-factor,
log out and in, then in /admin invite another admin, suspend a test user and check the audit log.

### Known limitations and differences from the spec
- Nothing has been run in Laravel. PHP syntax was checked, templates compile in a stand-in, and class, route
  and view references were cross-checked by script.
- Roles use our own tables, **not spatie/laravel-permission** as the spec asks. It can be switched.
- Email goes through Laravel's mail transport with a Brevo driver, not a separate `EmailProvider` interface.
- Editing email templates in admin is not built.
- The admin website media manager (spec section 21) is not built; planned with the landing page in Stage 2.
- Legal text is a draft: get it reviewed and add your company name, address and governing law.
- Apple sign-in removed at your request.
- Team size limits per plan arrive with billing (Stage 4). Plan prices are in `resources/content/plans.php`.

### Next steps
Install, run the tests, send real emails, test R2 and Google, and report any errors. Then Stage 2:
dashboards review, AI setup chat screens and guided onboarding.

---

## Stage 3: Commerce

### What was built
- **Inventory:** stock per product and per option, adjustments with a reason, full history, CSV export,
  low-stock filter and email to the owner.
- **Orders:** choose options, discount code, tax, edit while unpaid, internal notes, search and filters,
  CSV export, status history, status emails to the customer.
- **Customers:** country, tags, search, total paid, CSV export, deletion (details are wiped when orders exist).
- **Discount codes:** percent or fixed, smallest order, total uses, start and end dates.
- **Tax:** per country, on the Business page. Added on top of prices.
- **Digital products:** private files, private links emailed when an order is marked paid
  (5 downloads, 7 days; change in `config/shopbridge.php`).

### Database changes
Migration `2026_12_23_000007_stage_three_commerce`, or run `database/sql/2026_12_23_stage_three.sql` once. Not both.

### Environment variables
`R2_PRIVATE_BUCKET`: a second R2 bucket with **no public access**, used only for digital product files.
Give it the same CORS rule as the public bucket, and make sure your R2 API token can use both.

### Testing
`php artisan test` (`tests/Feature/CommerceTest.php`).

### Known limitations
- Nothing takes or returns money yet. "Paid" and "Refunded" are set by hand until Stage 4.
- Goods already shipped are not restocked on refund. Add them in Inventory when they come back.
- Free-shipping codes come with shipping in Stage 4.
