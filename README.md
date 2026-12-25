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

## Stage 3 update (24 December 2026)

### What was built
- Bundles (Products > Add a bundle): own price and photos; stock comes from the items inside and is returned exactly on cancel or refund.
- Related products (Products > Related). The availability check does not suggest them yet.
- Download history (Customers > a customer > Download history): Resend emails a new link and ends the old one; Reset restores the count and expiry of the current link.
- Bookings: bookable items (step-by-step form), bookings, month calendar, search, filters, CSV export. Rooms are booked by the night. No free-text field on bookings, so medical details are not collected. Payment is marked unpaid until Stage 4.
- Availability check (dashboard): picture or link. The AI only names a category and keywords; the answer is read from your records.
- Admin > AI: Anthropic key (encrypted) and model identifier, with a connection test.
- Website media: page and empty filters; slots for Features (and each feature page), Pricing, Help, Contact, legal pages and the sign-in pages. Blog and Careers pages do not exist yet (Stage 8), so they have no slots.
- Fixes: verification links survive http/https and domain differences and tracking tags; expired links offer a resend; suspension and reactivation emails; unpublished products stay visible when editing an order.

### Database
New: bundle_items, product_relations, bookable_items, availability_rules, bookings, usage_counters; order_items.components.

### Install
1. Copy the files over the project. Delete `resources/views/app/orders/create.blade.php`.
2. Run `php artisan migrate --force` (or `database/sql/2026_12_24_stage_three_remaining.sql`, not both).
3. Run `php artisan optimize:clear` on the web app and the worker, then restart the worker.
4. The web app and worker must share one APP_KEY.
5. Admin > AI: save the key and press Test connection.

Verification emails sent before this update no longer verify; the user presses "Send the link again".

### Settings
- Optional: LIMIT_BOOKABLE_ITEMS (100), LIMIT_AVAILABILITY_CHECKS (300 per month).
- R2 must allow your app's origin (CORS) for photo uploads, as for product photos.
- The availability check needs outbound HTTPS to api.anthropic.com and to the links being checked.

### Testing
Feature tests are in `tests/Feature` and need PHPUnit and Mockery (`composer require --dev phpunit/phpunit mockery/mockery`).

### Known limits
No public booking page (customers book through chat from Stage 5). Receipts arrive with payment in Stage 4. Trial and subscription-change emails need the Stage 4 subscription code. Pages that build their content with JavaScript may give the link check little to read.

## Stage 4, part 1: plans, limits and currency display

- Admin > Plans: price, yearly discount, pricing-page lines and the enforced limits (products, bookable items, availability checks). A plan in use is switched off, not deleted.
- Admin > Users > a user: "Give plan" applies to the businesses they own and emails them.
- Pricing page: currency switch using rates saved by a daily job. Pages never call the rate service.

Install: `php artisan migrate --force` (or the stage four SQL file), `php artisan db:seed --class=PlanSeeder --force`, `php artisan shopbridge:exchange-rates`, `php artisan optimize:clear`. The scheduler must be running.

Not built yet: subscriptions and checkout, coupons, Feature Manager, merchant payment providers, webhooks, shipping and tracking. Payment text on the pricing page is unchanged because online payment is not open.

## Stage 4, parts 2 and 3: subscriptions, required plan, refunds, features

### How it works
- New accounts confirm their email, then must choose a plan and pay on Bachs. Accounts created before this update are not forced. The gate is off while no Bachs keys are set.
- A plan is given only by a signed webhook. The return and plan pages handle a saved one if the queue has not yet. Trials save the card; one per account.
- A full refund of a subscription payment removes that billing period, cancels at Bachs so there is no further charge, and emails the user. Partial refunds are recorded and change nothing. Refunds of periods already over are recorded only.
- A lapsed account can read its data but not change it.
- Admin > Features: what each plan includes, pause or retire a feature, and (on a user's page) per-customer overrides. Items marked "Later" are stored but not yet enforced.

### Setup
1. `.env`: BACHS_SECRET_KEY and BACHS_WEBHOOK_SECRET (sandbox first).
2. In Bachs add the webhook `https://YOUR-DOMAIN/webhooks/bachs/platform` with: checkout.completed, customer.subscription.created, customer.subscription.updated, customer.subscription.deleted, refund.paid.
3. `php artisan migrate --force`, `php artisan db:seed --class=PlanSeeder --force` (also seeds features), `php artisan optimize:clear`.
4. Keep the queue worker running; webhooks are processed there.
5. Set trial days per plan in Admin > Plans (0 by default).

### Not built
Coupons and admin discounts, plan upgrades inside Shopbridge, invoices and billing history, reminder emails, subscription reconciliation, dispute handling, merchant payment providers, shipping and tracking.

## Stage 4, part 4: coupons, upgrades, invoices, reminders, customer payments, shipping

- Admin > Coupons and the discount fields on each plan. Discounts do not stack; the customer gets the better one.
- Billing page: switch plan (upgrades are charged now, downgrades settle at renewal) and download PDF invoices.
- Reminders run daily from the scheduler: trial ending (3 and 1 days), renewal (7 and 1 days).
- Menu > Accounts: a seller connects Paystack, Stripe, Flutterwave, Bachs, Shipbubble or Easyship, then adds the shown webhook address in the provider.
- On an order: "Create payment link", and "Shipping" for rates, booking and tracking numbers.

Add `collection.succeeded` to the Bachs platform webhook (needed for invoices). For a seller's own Bachs account subscribe to `checkout.completed`; for Paystack `charge.success`; for Stripe `checkout.session.completed`.

Refunds of customer orders are made in the payment provider, then the order is marked refunded.

## Stage 4, part 5: Easyship labels, tracking, expiry check

- Easyship: choosing a rate creates the shipment and buys the label from the seller's Easyship balance. If buying fails, "Buy label" retries. Set the item category under Accounts.
- Open Shipbubble and Easyship shipments are checked every 30 minutes; the order moves to Shipped or Delivered and the customer is emailed.
- Every hour, subscriptions more than a day past their period are checked with Bachs; ended ones lose the plan and the user is emailed.

Install: `php artisan migrate --force` (or the tracking SQL file), `php artisan optimize:clear`, restart the worker, and keep the scheduler running.

## Stage 4, part 6: delivery and tax

- Business profile: delivery zones, one per line (`name | countries | fee | free over`), and two tax options (prices include tax; tax on delivery).
- Orders pick the zone from the customer's country, or you choose one. Digital-only orders have no fee. The fee is part of the order total and the payment link.
- Discount type "Free delivery" removes the fee.

Run `php artisan migrate --force` (or the delivery SQL file).

## Fixes before Stage 5: batch 1
- Plan selection: every business with no plan is now sent to the plans page, not only newly registered ones. Former subscribers can still read their data but cannot change it. The gate stays open if Bachs keys or active plans are missing.
- Accounts page: Shipping is listed first, then Payments. "(Nigeria)" removed from the Shipbubble name.
- No migrations or new variables. Run `php artisan view:clear` after copying the files.

## Fixes before Stage 5: batch 2
- Admin > Subscriptions (needs `plans.edit`): counts, search, status and plan filters, details and invoices.
- Admin > Users > a user > Subscription tab: plan, free tier, status, price, next payment, history and invoices for each business they own.
- No migrations. Run `php artisan route:clear`, `config:clear` and `view:clear`.

## Fixes before Stage 5: batch 3
- Admin overview: totals, monthly graphs for 3, 6 or 12 months and orders by status. MRR, ARR, subscription counts and revenue need `plans.edit`.
- MRR counts active and past due subscriptions, yearly divided by 12; trials are left out.
- Admin users: filters for status, verification, plan or free tier, subscription status, country and join date.
- No migrations. Run `php artisan view:clear`.

## Fixes before Stage 5: batch 4a, guided setup
- /app/setup opens once on the owner's first dashboard visit. Steps save one at a time, can be skipped and resume. The dashboard shows what is left.
- The AI helper uses the key in Admin > AI (30 questions per business per day). It is hidden when no key is set.
- While a payment from the last 2 hours is unconfirmed, setup and uploads stay open. Paid limits are not granted.
- Run `php artisan migrate --force`, `route:clear` and `view:clear`.

## Fix: admin overview error
- Stat cards now accept formatted text such as MRR and ARR. Run `php artisan view:clear`.

## Fixes before Stage 5: batch 4b, AI models and skills
- Admin > AI: a model and fallback model for each AI feature.
- Admin > AI > Edit AI skills: create, draft, test, publish, roll back, duplicate and turn off skills. Instructions are stored in the database; output format rules stay in code.
- Anthropic is the only provider driver so far.
- Run `php artisan migrate --force`, `route:clear` and `view:clear`.

## Fixes before Stage 5: batch 5a, plans
- A user with no plan sees a standalone plans page with no side navigation, with the comparison table below.
- Compare plans table on the pricing page, and in a closed drop-down on the billing page. It reads plans, limits and features from the database.
- No migrations. Run `php artisan view:clear`.

## Fixes before Stage 5: batch 5b, asset pop-up
- Every upload button in the business dashboard opens one pop-up. Product, logo and booking pictures show Images, Videos, Files and Upload new. Avatar, availability check and digital files show Upload new only.
- CSV import stays a plain file field. Admin media keeps its own library.
- Videos and Files tabs stay empty until those upload types are accepted.
- Run `php artisan migrate --force`, `route:clear` and `view:clear`.

## Fixes before Stage 5: batch 6, bookings
- The create and edit booking page is step by step like the product page, with progress, validation and Save draft.
- "Add booking" is at the top of the Bookings and bookable items pages, including when empty.
- No migrations. Run `php artisan view:clear`.

---

## Pricing pages update (before Stage 5)

- One month/year switch, plan cards and comparison table for the home page, pricing page, billing page and the
  no-plan page: `resources/views/partials/` (`pricing-switch`, `plan-cards`, `compare`), `public/css/pricing.css`
  and `public/js/pricing.js`. The no-plan page also uses `public/css/choose.css`.
- Yearly shows twelve normal monthly payments crossed out, the yearly price and the saving.
- The currency selector was removed from the pricing page; prices are shown in US dollars only.
- `resources/views/app/billing/cards.blade.php` is no longer used. **Delete it** if you copy over an earlier install.


---

## Admin AI and business counts update

- Admin > AI: add any number of models (Anthropic, OpenAI, Google, OpenRouter, Groq, Mistral, DeepSeek, xAI or any
  OpenAI-compatible address), each with its own key, and choose a main and backup model for each AI feature.
- Admin > Users > a user > Businesses: counts and order totals for each business.
- Run `php artisan migrate --force` (moves the existing key and model names into the new list), then
  `php artisan optimize:clear` and restart the queue worker.
- `app/Services/Ai/AnthropicProvider.php` is replaced by `AiRouter.php`. **Delete the old file.**

---

## Local currency on pricing pages

- Prices show in the visitor's currency (account setting, then the visitor's IP country from Cloudflare's header or `/cdn-cgi/trace`, otherwise US dollars).
  Bachs is still charged the stored US dollar amount.
- Run `php artisan shopbridge:exchange-rates` once now. The scheduler then refreshes the rates daily.

---

## Stage 5: messaging channels and unified inbox

### What was built
- **Channels** (`/app/channels`, owner only): connect WhatsApp, Instagram, Facebook Messenger and X, with a setup guide on each card, plan limits, disconnect, and a switch for automatic availability answers (off by default).
- **Inbox** (`/app/inbox`): live conversations with history, older messages on scroll, unread counts, sent/delivered/read/failed with Retry, pictures, video, PDF, emoji picker, assignment, take over and hand back, "teammate is writing", customer linking with their orders, and bookings made from the chat with the receipt sent back on the same channel.
- "Coming soon" stays on a channel until a real message has been received **and** a reply accepted on this installation. Then the marketing pages and setup drop it by themselves (allow 5 minutes).

### How it works
Meta posts to `/webhooks/meta`. The signature is checked, the raw event stored once, and a queued job saves the messages. Replies are queued and sent by the driver for that channel (`app/Services/Channels/`). X has no webhook here: the scheduler collects new direct messages every `X_POLL_MINUTES`. Browsers refresh through a Pusher-compatible WebSocket when configured and by short polling otherwise.

### Install
1. Back up the database. Copy the files in this update over your project.
2. `php artisan migrate --force` (or `database/sql/2026_12_25_stage_five.sql`, not both).
3. `php artisan db:seed --class=FeatureSeeder --force`
4. Add the variables below, then `php artisan optimize:clear` on the web app and the worker, and restart the worker.
5. The scheduler and queue worker must both be running.
6. The private R2 bucket (`R2_PRIVATE_BUCKET`) is required for chat files. Allow `PUT` from your site in its CORS rules.

### Environment variables
| Variable | For |
| --- | --- |
| `META_APP_ID`, `META_APP_SECRET`, `META_VERIFY_TOKEN` | WhatsApp, Messenger, and the webhook (you invent the verify token) |
| `META_GRAPH_VERSION` | optional, default `v26.0` |
| `META_WHATSAPP_CONFIG_ID` | optional, turns on Embedded Signup |
| `META_MESSENGER_CONFIG_ID` | optional, Facebook Login for Business configuration |
| `META_HUMAN_AGENT` | `true` only after Meta approves Human Agent |
| `INSTAGRAM_APP_ID`, `INSTAGRAM_APP_SECRET` | Instagram (shown in the app's Instagram product) |
| `X_CLIENT_ID`, `X_CLIENT_SECRET`, `X_POLL_MINUTES` | X (default 2 minutes) |
| `REALTIME_APP_ID`, `REALTIME_KEY`, `REALTIME_SECRET`, `REALTIME_CLUSTER` | optional, Pusher |
| `REALTIME_API_HOST`, `REALTIME_WS_HOST` | optional, a self-hosted Reverb server (HTTPS on port 443) |

### Meta setup (WhatsApp, Messenger, Instagram)
1. At developers.facebook.com create a developer account and a Business app. Add WhatsApp, Messenger and Instagram.
2. Start **business verification** now. It takes time and live customers depend on it.
3. Webhooks: callback `https://YOUR-DOMAIN/webhooks/meta`, verify token = `META_VERIFY_TOKEN`. Subscribe `messages` (WhatsApp and Instagram) and `messages`, `message_deliveries`, `message_reads`, `message_echoes` (Page).
4. Valid OAuth redirect URIs: `https://YOUR-DOMAIN/app/channels/messenger/callback` (Facebook Login) and `https://YOUR-DOMAIN/app/channels/instagram/callback` (Instagram).
5. App settings need your privacy policy URL and data deletion instructions.
6. App review: `whatsapp_business_messaging`, `whatsapp_business_management`, `pages_show_list`, `pages_messaging`, `pages_manage_metadata`, `instagram_business_basic`, `instagram_business_manage_messages`. Until approved, only accounts with a role on the app, or WhatsApp test recipients, work.
7. WhatsApp testing: use the test number in WhatsApp > API Setup and the "Enter the details by hand" form.
8. Embedded Signup additionally needs Meta's Tech Provider onboarding and a Facebook Login for Business configuration.

### X setup
1. At developer.x.com create a project and app, enable OAuth 2.0 (confidential client), redirect URI `https://YOUR-DOMAIN/app/channels/x/callback`.
2. Scopes: `dm.read dm.write tweet.read users.read media.write offline.access`.
3. **Confirm the current price before turning it on.** When built, X charged per message read and sent.
4. **Important:** from 1 January 2027 X moves eligible one-to-one chats to end-to-end encrypted X Chat. Those do not reach the endpoints used here. See https://docs.x.com/xchat/migrate-from-legacy-dms/faq

### Testing
- `php tests/smoke/channels_smoke.php` (event reading and signatures, no framework needed).
- `php artisan test tests/Feature/ChannelsTest.php`
- Live check per channel: connect, send a message from a second account, reply, and send a picture each way.

### Database changes
New tables `channel_connections`, `conversations`, `messages`; new column `bookings.conversation_id`.

### Fixed along the way
The hourly upload clean-up did not count bookable item pictures as used, so it deleted them after 7 days. It does now. **Pictures already deleted must be uploaded again.**

### Limitations
- No WhatsApp message templates: after 24 hours you must wait for the customer to write.
- X: pictures only when sending, no delivery or read receipts, no group chats, no encrypted X Chat, delay up to the polling interval.
- Customer typing is not shown; only teammates'.
- Replying from the WhatsApp, Instagram or Messenger app does not switch a chat to "team replying". Use Take over.
- Instagram, Messenger and X cannot receive every file type; the inbox says which.
- Automatic availability answers cover photos and links only, not typed questions.

### Next steps
Meta business verification and app review; decide on X Chat; WhatsApp templates.
