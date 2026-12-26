# Shopbridge

Laravel 11/12, PHP 8.2+, MySQL or MariaDB, Blade and plain JavaScript. Front end based on Pagezo.
This file is cumulative: each stage adds its own section.

| Stage | State |
|---|---|
| 1 Foundation | Code written. **Not yet run or signed off** (see STAGE1_CHECKLIST.md) |
| 2 to 5, 9 | Written; see their sections |
| 6 and 7 AI and AI Studio | Code written. **Not yet run on a real installation** (section at the end) |
| 10 | Part 1 written, **not yet run** (section at the end) |

---

## Install

Use a fresh Laravel 11 or 12 project with an **empty database**. These files replace bootstrap/app.php,
bootstrap/providers.php, routes/web.php, routes/console.php, config/auth.php, config/services.php, the three
default migrations, the User model and DatabaseSeeder. Back up first.

1. Copy everything in this zip over your project.
2. `composer require laravel/socialite pragmarx/google2fa bacon/bacon-qr-code aws/aws-sdk-php symfony/html-sanitizer`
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

## Stage 5: messaging through Zernio

WhatsApp, Instagram, Messenger and X go through Zernio **API v2** (`https://api.zernio.com/v2`). The inbox, AI replies, takeover, assignment and booking receipts work as before. Old connections are marked "Reconnect needed"; conversations are kept.

### How it works
- One Zernio profile per business (`externalId` = business ID). `external_id` on a connection is the Zernio account ID.
- Connect: `POST /connections`, then the result is read back with `GET /connections/{id}` and checked against the business's own profile.
- Webhook: `POST /webhooks/zernio`, signed with `webhook-id`, `webhook-timestamp` and `webhook-signature` (v2 does not send `X-Zernio-Signature`). Repeats are ignored by event ID; processing is queued.
- Replies: `POST /messages` with an idempotency key. A rate limit waits for `Retry-After`.
- `shopbridge:zernio-health` runs hourly and flags accounts that need reconnecting.

### Install
1. Back up the database. Copy the update over the project.
2. `php artisan migrate --force` (or `database/sql/2026_12_29_zernio.sql`, not both).
3. Create an API key at zernio.com and set `ZERNIO_API_KEY`. Zernio bills per connected account and may require a card first.
4. `php artisan shopbridge:zernio-webhook` once (needs a public HTTPS `APP_URL`), then set the printed `ZERNIO_WEBHOOK_SECRET`.
5. `php artisan optimize:clear` on web and worker, restart the worker. Scheduler and worker must run.
6. The private R2 bucket is required: Zernio fetches outgoing files from a short-lived link.

### Variables
`ZERNIO_API_KEY`, `ZERNIO_WEBHOOK_SECRET`; optional `ZERNIO_HUMAN_AGENT` (default `false`), `ZERNIO_BASE_URL`; `REALTIME_*` as before.

### Testing
`php artisan test tests/Unit/ZernioEventsTest.php`. Then per channel: connect, message it from a second account, reply, send a picture each way, check delivered/read where the platform reports them (Instagram has no delivered receipt; X has none), and disconnect.

### Known limits
- Chats from before the move can be answered after the customer writes again.
- "Send failed" receipts are reported for WhatsApp only among these four.
- X reading and sending is billed by Zernio at X's cost.

### Recovering missed messages
`shopbridge:zernio-recover` runs every 15 minutes. It switches the webhook back on if Zernio stopped it, reprocesses saved events that never finished, and reads back conversations changed since the last good sweep. Recovered messages show as unread and are never answered automatically.

After a long outage, run `php artisan shopbridge:zernio-recover --hours=240` (any number of hours). The first run for a connection looks back up to 7 days.

Limits: only what Zernio has stored can be recovered (not encrypted X Chat, and not text if Zernio content retention is off). Missed delivered and read ticks are not replayed.

### WhatsApp templates
In a WhatsApp chat press **Send a template**. Approved templates are read from Zernio; create them in WhatsApp Manager. Text, media link headers, link endings and copy codes are supported. Carousel, authentication, flow, catalogue and limited-time-offer templates are not. Marketing templates are refused for customers who opted out.

Install: `php artisan migrate --force`, or run `database/sql/2026_12_30_recovery_templates.sql` (not both). Then `php artisan optimize:clear` and restart the worker.

### To delete after the live test passes
`app/Services/Channels/{WhatsApp,Instagram,Messenger,X,MetaEvents}.php`, `MetaWebhookController.php`, `ProcessMetaEvent.php`, `PollX.php`, `RefreshChannelTokens.php`, `public/js/wa-signup.js`, the `/webhooks/meta` routes, the `meta`, `instagram` and `x` blocks of `config/channels.php`, and the `META_*` messaging, `INSTAGRAM_*` and `X_*` messaging variables. Keep the ad tracking variables.

## Stages 6 and 7: AI and AI Studio

### What was built
- **Sales assistant** (`/app/assistant`): answers customers in the inbox from your products and policies, searches and compares, suggests related items, takes orders, sends payment links, reports order status, reads voice notes and product photos, notes mood and language, remembers stated preferences, and hands over to a person.
- **Permissions and approvals:** the owner chooses what it may do (not allowed, ask me first, allowed). Waiting requests are approved or rejected on the same page.
- **Setup by chat** (`/app/setup-chat`): proposes business details and products. Nothing is saved until the owner ticks it. Products are saved as drafts.
- **AI Studio** (`/app/studio`): pictures (10 kinds, up to 4 shapes), product description drafts, and videos: storyboard, scenes, redo one scene, voiceover, captions, joining.
- **Admin > AI:** models of each kind with prices, model and backups per task, emergency stop, feature and provider switches, spending caps, usage and cost page. Plan form shows the worst-case AI cost per month.

### How it works
- Every AI job reserves the plan allowance and the money first, then settles on what was really used. Failures give both back.
- Orders, links, prices and stock come from the database. A reply quoting an amount that is not in your records is not sent; the chat goes to a person.
- Media jobs run on the queue, are copied to R2, and video is billed on the length actually returned.

### Database changes
New tables `ai_generations`, `ai_reservations`, `ai_spend`, `ai_media`, `video_projects`, `video_scenes`, `ai_approvals`, `ai_conversation_marks`. New columns `businesses.ai_settings`, `businesses.setup_chat`, `conversations.sentiment`, `conversations.language`, `customers.ai_notes`. 13 skills are added if missing.

### Install
1. Back up the database, then copy the files over your project.
2. `php artisan migrate --force` (or `database/sql/2026_12_27_ai_platform.sql`, not both).
3. `php artisan db:seed --class=FeatureSeeder --force`
4. `php artisan optimize:clear` on the web app and the worker.
5. Run the worker as `php artisan queue:work --timeout=300 --max-time=3600` and keep the scheduler running.

### Environment variables
No new ones needed. Set `DB_QUEUE_RETRY_AFTER=330` so the queue does not hand a long video job to a second worker.

### API setup
Keys are added in Admin > AI, never in files.
1. Chat: any listed company. Choose a model that reads pictures for image search.
2. Voice notes: a "Voice note to text" model on an OpenAI-compatible service that offers `/audio/transcriptions`.
3. Pictures, video and voiceover: fal.ai. Check current prices on fal.ai before typing them in.

| Task | fal.ai model ID | Price unit | Note |
| --- | --- | --- | --- |
| Image generation | `fal-ai/nano-banana` | picture | about $0.0398 when checked |
| Image editing | `fal-ai/nano-banana/edit` | picture | |
| Video from text | `fal-ai/kling-video/v2.5-turbo/pro/text-to-video` | second | lengths `5,10` |
| Video from a picture | `fal-ai/kling-video/v2.6/pro/image-to-video` | second | lengths `5,10`, picture field `start_image_url`, about $0.07, send shape off |
| Voiceover | `fal-ai/elevenlabs/tts/eleven-v3` | 1,000 characters | about $0.10 |
| Joining scenes | `fal-ai/ffmpeg-api/merge-videos` | second | price required |
| Adding the voice | `fal-ai/ffmpeg-api/merge-audio-video` | second | price required |
| Captions | `fal-ai/workflow-utilities/auto-subtitle` | second | price required |

4. Set a monthly platform spending cap. **Video stays off until you do.**
5. Each owner switches the assistant on at `/app/assistant`, and each channel needs automatic replies on.

### Testing
- `php tests/smoke/ai_smoke.php` (passed here).
- `php artisan test tests/Feature/AiLimitsTest.php` (written, not run here).
- Live: make one picture, one 5 second video and one chat order, then compare Admin > AI > Usage with your fal.ai and chat company bills.

### Limitations
- Only fal.ai makes media. Another company needs a new driver behind `MediaDriver`.
- Plan 1 allows 8 second videos, so with a 5/10 second model it can make one 5 second scene.
- Video editing means changing, reordering, removing or redoing scenes, and changing voice or captions. No trimming.
- Captions need a voiceover. A video made from a picture takes that picture's shape.
- The assistant never changes prices or stock and never moves money back; approving a refund only marks the order.
- Voice note length is estimated from file size for cost records.
- Media models have no Test button; make one item instead.
- An account with no plan (billing not set up) has no allowance limits from plans; spending caps still apply.
- Skills for business manager, marketing, newsletter and support assistant are stored; those features are not built yet.

### Next steps
Stage 8.


## Channels by plan and plan cards

- Each platform is a feature (`channel_whatsapp`, `channel_instagram`, `channel_messenger`, `channel_x`). Switch it per plan in the admin Features matrix. Per-customer overrides and global pause also apply.
- Checks live in `PlanLimits::platformBlock` / `connectBlock` and `Channels::block`: connecting, sending (including queued messages) and AI replies. Incoming messages are still stored.
- A paused platform stays connected. No automatic disconnect happens.
- Plan cards no longer list features; the comparison table does.
- Update: back up the database, copy the files, run `php artisan migrate --force`, `php artisan view:clear`, `php artisan queue:restart`. No new environment variables.
- To test: turn one platform off for a test plan, check the pricing table, try to connect it, and send from an existing conversation on it. Turn it back on and send again.

## Help, newsletter, blog and push notifications

### Install this update
1. Back up the database, then copy the files over your project.
2. `composer require symfony/html-sanitizer` (needed: it cleans everything written in the editor).
3. `php artisan migrate --force` and then `php artisan optimize:clear`. Restart the queue worker.

There is no `.sql` version of this migration, so it must be run with `artisan migrate`.

### Help: one source, the database
Edit it in **Admin > Help, blog and careers**.

| What the visitor sees | Where you edit it |
|---|---|
| `/help` article list, search and article pages | Help articles |
| "Common questions" on the home, pricing and help pages | Common questions (tick "Show on") |
| Questions and articles in the support pop-up | Common questions (tick "Support pop-up") and Help articles (all published ones) |
| "Before you choose" on the plan page | Common questions (tick "Choose a plan page") |
| "What to get ready" on the channel cards of `/help` | The four "Get ready to connect ..." articles |
| "Help with this page" link in the dashboard | A help article with "Also link it from" set to that page |

Changes show on the next page load (the pop-up reloads them each time it opens). Drafts and future-dated items stay hidden.
The words in `resources/content/marketing.php` under `faq` and in `resources/content/help.php` are only the starting text
that the migrations copy once; editing those files afterwards changes nothing.

**Who can edit.** `help.manage` covers help articles and common questions; `content.manage` covers blog and careers.
Change this in **Admin > Roles**. The migration gives `help.manage` to every role that already had `content.manage`,
so nobody loses access. Super Admin has both.

### Rich text editor
Help, common questions, blog posts, job openings and newsletters use **Jodit** (free, MIT licence), served from
`public/vendor/jodit`, so there is no account or API key. Formatting, colours, lists, links, tables, pictures, a button,
preview and HTML source are available. Pictures upload to Cloudflare R2 (PNG, JPG or WebP, up to 5 MB), so the `R2_*`
variables and the CORS rule must be set. Scripts, event handlers, iframes (including video embeds) and unsafe styles are
removed when saved; link to a video instead. Older Markdown articles and block newsletters open in the editor already
formatted and are converted when you save them.

### Newsletters and the blog
- **Admin > Newsletters > New newsletter.** `{name}`, `{email}` and `{app}` are filled in for each reader.
- Drafts autosave. "Send test to me" emails you a copy. "Schedule" sends it (now, or at the UTC time you give).
- **Using a newsletter as a blog post** (your choice, per newsletter):
  - tick "Also use as a blog post when it is sent", or
  - press "Save and publish on blog now" (no email goes out), or
  - press **Add to blog** / **Remove** in the newsletter list, including for ones already sent.
- The blog copy says "there" for `{name}`, leaves `{email}` empty, takes the first picture as its cover, and appears under
  the category "Newsletter". Pressing "Add to blog" or "Update the blog post" again overwrites edits made to that post
  in Admin > Help, blog and careers.
- Sending needs the queue worker, the scheduler (`shopbridge:growth` runs every minute) and Brevo.

### Push notifications: how they work
**Set up once**
1. Run `php artisan shopbridge:vapid`. Copy the two lines it prints into `.env` (`VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`).
   Keep the same pair: changing it silently disconnects every browser already signed up.
2. The site must be on HTTPS (`localhost` also works), with the queue worker and scheduler running.

**Turning it on (each user, each browser)**
The user opens **Notifications** in the dashboard and presses "Turn on notices in this browser" (the button only shows when
the VAPID keys are set). The browser asks for permission, installs `public/sw.js`, and gives us a private push address,
saved in the `push_subscriptions` table.

**What happens when something occurs**
1. `App\Services\Notify\Notifier` saves the notice in `app_notifications` (the in-app list).
2. If the user allows browser notices and it is not their quiet hours (default 21:00 to 08:00 in their time zone), the
   server sends an **empty** signal to the browser's push service (Google, Mozilla, Microsoft or Apple).
3. `sw.js` wakes up, asks our server for the newest unread notice and shows it. No message text passes through the push company.
4. Clicking it opens the right page. Addresses the push service reports as gone are deleted.

**What triggers a notice**
| Trigger | When |
|---|---|
| New order (owner and managers) | Straight away, through the queue |
| Support team reply | Straight away, at most one an hour |
| Your announcement: **Admin > Notifications and email** (everyone, one plan or one country) | At the time you set (checked every minute) |
| Reminders (finish setup, add a product, connect a channel or payments, billing, AI limit and so on) | Checked hourly; at most one a day, the same one at most 3 times, 3 days apart |

Reminder wording can be edited or switched off in **Admin > Notifications and email**.

**Limits.** A push held back by quiet hours is not sent later (the notice stays in the in-app list). If the user is logged out,
the browser shows a general "You have a new notice". iPhone and iPad only allow web push for sites added to the Home Screen
with a web app manifest, which this project does not have yet. Browser push is for Shopbridge's users (shop owners and
their team), not for their shoppers.

### Fixed along the way
- `routes/support.php` was never loaded, so the support pop-up and `/admin/support` returned "not found". It is now
  loaded at the end of `routes/web.php`. If your live `bootstrap/app.php` already loads it, remove one of the two.
  `/admin/support` has no menu link yet.
- "Help with this page" did not appear on some pages (Business, Billing).

## Dashboard pop-up notifications

Admin > Notifications and email > Send a notification > tick **Show as a pop-up on the user dashboard**.
Optionally add a picture (PNG, JPG, WebP, GIF, up to 5 MB) or a video (MP4, WebM, up to 50 MB), a link and a button text.
Files go straight to R2, so the R2 keys and CORS rule must be set.

- The notice is sent by the scheduler. On your own computer keep `php artisan schedule:work` running.
- A user sees the newest unclosed pop-up on their next page load. Closing it or pressing the button stops it showing again.
- Pop-ups older than 30 days are not shown. They also stay in the user's notification list.
- Install: `php artisan migrate --force`, then `php artisan optimize:clear`.

## Browser push on Windows

`openssl_pkey_export(): Cannot get key` meant PHP could not find `openssl.cnf`. The app now uses `resources/openssl.cnf`.

1. `php artisan shopbridge:vapid`
2. Paste the two printed lines into `.env` (once only).
3. `php artisan config:clear`, then restart `php artisan serve`.
4. Open the site on `http://localhost:8000`, `http://127.0.0.1:8000` or HTTPS (other plain http addresses cannot use push).
5. Log in as a user > Notifications > **Turn on notices in this browser** > Allow.
6. Keep `php artisan schedule:work` running, then send a notification from admin.

Nothing arrives? Check quiet hours on the user's Notifications page (default 21:00 to 08:00) and `storage/logs/laravel.log`.
`cURL error 60` there means PHP needs a CA file: set `curl.cainfo` in `php.ini`.

## Ad tracking, Google Analytics, Google Ads and SEO

For Shopbridge's own site and app only, never for merchants' checkout pages. Admin > **Tracking** shows each
service, on/off switches per event, a test button and the server delivery log.

**Install**
1. `php artisan migrate --force`
2. `php artisan db:seed --class=RolesAndPermissionsSeeder --force` (adds `tracking.manage`; Super Admin has it already, give it to other roles in Admin > Roles)
3. Copy the lines you need from `tracking.env.example` into `.env`
4. `php artisan optimize:clear`, restart the queue worker (`php artisan queue:work`)

**Where to get the values**
| Service | Where |
| --- | --- |
| Meta | Events Manager > your dataset: ID, then Settings > Conversions API token. Test code is under Test events |
| TikTok | Ads Manager > Events: pixel ID, Settings > Events API access token, Test events code |
| X | Ads Manager > Events Manager: pixel ID and one event ID per event. Server sending needs Ads API access and four OAuth keys |
| GA4 | Admin > Data streams > Web: Measurement ID, then Measurement Protocol API secrets |
| Google Ads | Goals > Conversions: the `AW-...` ID and the label of each conversion |
| Search Console | Add property > HTML tag: copy only the `content` value. Then submit `/sitemap.xml` |

**How it works**
- Nothing loads or is sent before the visitor accepts cookies.
- Meta, TikTok and X get the browser and server copy with the same event ID, so they count it once.
- Google Analytics gets one copy: the browser for actions on a page, the server for trial and payment events.
- Google Ads is browser only. It gets a payment event the next time that user opens the app (within 7 days).
- Renewals are sent from the server only (Meta, TikTok, X, GA4).
- Page views and pricing/feature views are browser only.
- X counts page views by itself; its Page view switch cannot stop that.
- Failed server sends retry five times. Addresses with private tokens (password reset, invites, downloads, pay links) are never tracked.
- Add these services to your Cookie Policy and Privacy Policy (Admin > Legal pages).

**Test:** open the site in a private window, press Accept all, then check each service's test or realtime view.
Turn ad blockers off.

**SEO added:** `/robots.txt` with the sitemap address (delete the old `public/robots.txt`), legal pages in the sitemap,
robots and locale meta tags, Search Console verification.

## Stage 10, part 1: order tracking and return requests

- Public page `/track/{business id}` (link shown on Returns in the dashboard). Customer enters order reference plus email or phone.
- Customers can ask for a return or refund on paid orders. Approving does **not** move money; refund from the order page.
- Plan features `order_tracking` and `returns`, on for existing plans. Database: `return_requests`.
- Install: `php artisan migrate --force && php artisan db:seed --class=FeatureSeeder --force && php artisan optimize:clear`
- Test: find a paid order; try a wrong email; send a request twice (one is kept); approve it; switch each feature off in admin.
- Limits: no email alerts for requests yet; not yet run; no automated tests.

## Stage 10, part 2: QR and website ordering

- Dashboard > QR ordering: turn it on (off by default), get the link and QR code (optional table number), and a website button snippet.
- Public page `/shop/{business id}` creates a normal order, then opens the payment page if the plan includes merchant payments.
- Plan feature `qr_ordering`. Database: `businesses.web_ordering`. Install commands are the same as part 1.
- Abuse limits: 5 submissions a minute per visitor, 30 unpaid web orders an hour per shop. Unpaid orders hold stock until cancelled.
- Test: order with the toggle off (404) and on; a product with options; pay; switch the feature off in admin.
- Not included: AI chat assistant in the website widget, discount codes, product pictures. Not yet run; no automated tests.

## Stage 10, part 3: waitlists

- Sold-out products on the order page offer "Email me when it is back", using the existing `stock_alerts` list and Back in stock automation.
- Shown only when QR ordering is on, the Back in stock automation is enabled and the plan includes automation. No migration.
- Test: set a product's stock to 0, sign up, restock, run the scheduler and queue worker. Not yet run.

## Stage 10, part 4: affiliates

- Dashboard > Affiliates: tie a person to an existing discount code with a commission percent. Payouts are recorded, not sent.
- Chat: if the customer types an affiliate's code, the order the assistant creates uses it. The order page has a code box.
- Commission: goods only (no delivery or tax) on paid orders in the shop currency. A refund after payout shows as a negative balance.
- Plan feature `affiliates`. Database: `affiliates`. Run the same install commands as part 1.
- Test: order by chat with the code, with an expired code, and without; mark paid; refund. Not yet run; no automated tests.

## Stage 10, part 5: automatic store pages

- Every business has a store page with product pictures, description, contact details and policies. This replaces "off by default" in part 2; the owner can turn it off under QR ordering.
- Ordering on the page needs the `qr_ordering` plan feature; the page itself does not.
- Channels: the WhatsApp, Instagram and Messenger connect pop-ups show the store link with a Copy button.
- Install: `php artisan migrate --force && php artisan optimize:clear`. Not yet run.

## Stage 10, part 6: custom domains (PXXL custom hostnames)

- Dashboard > Domain: a merchant adds their domain, sees the DNS records, presses Check DNS. Their store, tracking and payment pages then work on it.
- Plan feature `custom_domain` (starting catalogue: Plan 3 only; change in admin). One domain per store.
- Set in PXXL variables: `PXXL_API_KEY` (scope `domains`) and `PXXL_PROJECT_ID` (the web project). `APP_URL` must be your main domain.
- PXXL Pro allows 1,000 hostnames per project.
- Install: `php artisan migrate --force && php artisan optimize:clear`
- Test with a spare subdomain: add, create records, Check DNS, open it, place and pay an order, confirm `/login` is 404 there, remove it.
- Limits: not yet run; no admin list of domains; deleting a business does not remove its hostname at PXXL.

## Stage 10, part 7: insights

- Dashboard > Insights: units sold this and last month, a simple next-month estimate and restock or promotion suggestions, from paid orders.
- Plan feature `insights`. No AI calls. Competitor monitoring and outside trends are not included.

## Stage 10, part 8: store subdomains

- Set `STORE_DOMAIN` and add the wildcard `*.STORE_DOMAIN` in PXXL. Stores then open at `name.STORE_DOMAIN`; owners can rename under QR ordering.
- Without `STORE_DOMAIN` the `/shop/{id}` links are used. A live custom domain takes priority. Not yet run.

## Stage 10, part 9: expired plans and gift cards

- When a plan has expired, the store page, subdomain, custom domain, order tracking and payments stop. Data is kept; they return on renewal.
- Gift cards: created by the owner (money taken separately), used on the store page only when they cover the whole order. Plan feature `gift_cards`. Not yet run.

## Remaining features, step 1: gift cards, wholesale, subscription products, footer

### What was built
- **Gift cards** (Dashboard > Gift cards): a card can now cover part of an order, with the rest paid online. Customers can enter a code on the store page or on a payment link (so chat orders work too). Cards can be emailed, given a message and an expiry date. Customers can buy cards on the store page (off until you turn it on); the card is emailed only after payment. Money goes back to the card when an order is cancelled or refunded, or stays unpaid for 48 hours.
- **Wholesale** (Dashboard > Wholesale): a lower unit price from a minimum quantity, per product. "Approved only" prices apply to orders you make and chat orders from approved customers, never to the public store page (anyone can type someone else's email there).
- **Subscription products** (Dashboard > Subscription products): weekly or monthly. Customers subscribe on the store page; the subscription starts when the first order is paid. Each cycle makes an order and emails a payment link. **No card is stored or charged automatically.** An unpaid order is cancelled when the next one is due; after 3 unpaid orders the subscription stops. Every email has a cancel link.
- **Marketing footer:** sign-up banner, four steps, five link columns, channels, payment providers and business types.

### Plan gating
| Feature key | Gates |
|---|---|
| `gift_cards` (existing) | creating, selling and using cards |
| `wholesale` (new) | saving prices, approving buyers, applying the price, the assistant quoting it |
| `product_subscriptions` (new) | marking products, subscribing, renewals (they wait while off) |

Selling cards online and subscriptions also need `qr_ordering` and `merchant_payments`. Expired plans are blocked. Cancelling a subscription and removing an approved buyer always work. The new features are on for all existing plans, like your other commerce features; switch them off per plan in Admin > Features.

### Database
`2027_01_10_000001_stage_a_gift_wholesale_subscriptions`: new table `product_subscriptions`; new columns on `gift_cards`, `orders`, `products`, `customers`, `businesses`.

### Install
Back up the database, copy the files, then:

    php artisan migrate --force
    php artisan optimize:clear
    php artisan queue:restart

The scheduler must be running (`shopbridge:shop-tasks`, hourly) and the queue worker sends the emails. No new environment variables or packages.

### Test
1. Make a gift card smaller than an order, use it on the store page, pay the rest, then cancel an order and check the balance.
2. Turn on online card sales, buy one, and confirm the email arrives only after payment.
3. Set a wholesale price, order below and above the minimum, then with "Approved only" from chat.
4. Mark a product as a weekly subscription, subscribe and pay, then set `next_order_at` to the past and run `php artisan shopbridge:shop-tasks`.
5. Switch each feature off in Admin > Features and repeat.

### Known limits
- Not run yet: only PHP syntax checks were possible. There are no automated tests.
- A gift card sale counts as sales, and so does the order later paid with the card, so dashboard sales totals include both.
- Discount codes apply on top of wholesale prices.
- Commission for affiliates counts the full order, including any part paid by gift card.

### Next: step 2
Competitor and trend monitoring (needs a data source chosen).

## Remaining features, step 2a: multiple locations

Dashboard > Locations. Add shops, warehouses or branches, move stock between them, and choose which one fills an order.

- A product's stock number is still the total. The main location holds whatever is not placed elsewhere, so nothing needs moving after the update, and stock typed on a product goes to the main location.
- A new order takes one active location that can fill all of it (the customer's country first, then main). If none can, it takes from main, then the others. Cancelling returns stock to where it came from.
- Lowering a product's stock number takes from main first, then trims other locations.
- The AI assistant sees stock per location, so it can answer pickup questions.
- Plan feature `multi_location` (quota = number of locations, main included). On with no limit for existing plans; change it in Admin > Features.
- Store-page customers do not choose a location, and delivery fees do not vary by location.

Install: back up, copy the files, then `php artisan migrate --force && php artisan optimize:clear && php artisan queue:restart`.

Test: add a second location; move 3 units there; order more than main holds; cancel it and check both numbers return; change an order's location; remove the location and check the total is unchanged.

Not run on a real installation: only PHP syntax checks and a test of the splitting arithmetic.

## Remaining features, step 2b: languages and currencies

Dashboard > Languages and currencies.

- **Currencies:** pick extra selling currencies. Prices convert at the daily rate or your own rate, and each product or option can have a fixed price. The order keeps its rate. Discounts, delivery fees and wholesale prices convert too.
- **Languages:** French, Spanish, Portuguese, Arabic (right to left) and Swahili on the store and payment pages, with your own product and shop translations. "Translate empty languages with AI" needs the `translation` plan feature (100 a day).
- Store link options: `?lang=fr&currency=GHS`. The owner can also choose a currency when creating an order.
- Sales figures in the business manager and affiliate commission are converted back to the shop currency.
- Plan features `multi_currency` and `multi_language` (quota = extra ones), on with no limit for existing plans.

**Limits:** gift cards and subscription products work in the shop currency only. The AI assistant replies in the customer's language but quotes and orders in the shop currency. Emails, order tracking, most error messages and delivery zone names are not translated. Your payment provider must accept the currency. Have a speaker check the built-in translations.

Install: back up, copy the files, then `php artisan migrate --force && php artisan optimize:clear && php artisan queue:restart`. The scheduler must be fetching rates.

Test: add a currency and a language, set one fixed price, order from the store page with a discount and delivery, pay, then check the order, business manager and affiliate figures.

Not run on a real installation.

## Remaining features, step 2c: website AI chat assistant

Dashboard > QR and website > AI chat assistant. Turn it on, set a greeting and paste the script on your website. It also appears on your store page.

- Chats arrive in the Inbox as "Website". The sales assistant answers, takes orders and sends payment links within your permissions; you can take over.
- Needs the queue worker, the AI assistant switched on and the `ai_sales_agent` plan feature. Each new chat thread uses one AI conversation a month.
- Plan feature `web_chat`, on for existing plans. It does not count towards your connected channels.
- Abuse limits: 3 new chats an hour per visitor address, 100 new chats a day per shop, 8 messages a minute and 100 a day per chat.
- The browser checks for replies every 4 seconds. Text only; orders use the shop currency. A visitor who clears their browser starts a new chat.
- Marketing automations skip website chats and use email.

Install: back up, copy the files (including `public/js/chat-button.js`), then `php artisan migrate --force && php artisan optimize:clear && php artisan queue:restart`.

Test: paste the script on a page on another domain, ask about a product, order it, open the payment link, take over in the Inbox, then turn chat off (the button's window shows not found).

Not run on a real installation.

## Gemini only, new plans, more translated pages

1. In Admin > AI, paste your paid Gemini key under **AI company keys** and save. The Gemini models are added and assigned.
2. `php artisan db:seed --class=PlanRepriceSeeder --force` (replaces the four standard plans; run once)
3. Set the platform monthly spending cap (video stays closed without it), then test a chat, a voice note, a picture and a video.

To add another company later, save its key in the same card, add its models, and pick them per feature.

Google Flow has no API, so video uses the Gemini API (`gemini-omni-1.1-flash`). Videos are one scene, up to 10 seconds, 9:16 or 16:9, with Gemini's own sound.
Not run against Google or PHP yet.
