# Stage 8 checklist (the stage gate is NOT fully passed)

| Requirement | State | Where |
|---|---|---|
| 15 Profiles, tags, notes, search (existing), segments, history, lifetime value | Done | app/customers views, Segments |
| 15 Deletion requests clear consent, alerts, referral code | Done | CustomerController |
| 16 Abandoned checkout, follow-up, re-engagement | Done | Automations |
| 16 Campaigns, coupons, segmentation, recommendations, tracking | Done | Campaigns |
| 16 Loyalty, referrals, back in stock, order updates | Done | Loyalty, Automations |
| 16 Newsletter integration | Brevo done; Sendbyte needs API docs | GrowthController |
| 17 Business manager with confirmation | Done | Manager |
| 23 Email, push, in-app, reminders, preferences | Done | Notifier, WebPush |
| 23 Notification administration | Done (triggers: wording and on/off only) | Admin > Notifications and email |
| 23 Help centre, contextual help, video links | Done | contents |
| 24.2 Newsletters: blocks, preview, test, templates, autosave, segments, A/B, blog, unsubscribe | Done | Admin > Newsletters |
| 24.3 Blog and careers | Done | ContentController |
| 24.4 Editable email templates and test | Done (subject and added note) | Admin > Notifications and email |
| 24.1 Ad tracking (Meta, TikTok, X) | NOT BUILT. Not in Stage 8's list, and not found in the code | |

## Tested here
PHPUnit on SQLite and MariaDB 10.x with Laravel 12 assembled from GitHub releases; migrations and seeders on an empty database; Blade compile; admin create and send flows; JavaScript syntax.

## NOT tested (needed before calling the stage complete)
- A real Brevo send for each new email (needs your key and verified sender).
- Push in a real browser; screens clicked and viewed in a browser.
- AI business manager with a real model; R2 uploads; the merchant Brevo copy.
- Earlier stages' own tests: the zip you sent had no tests folder.
