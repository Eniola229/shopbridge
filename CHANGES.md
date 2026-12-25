# Stage 5 changes (messaging channels and unified inbox)

## Commands after copying the files
    php artisan migrate --force          (or database/sql/2026_12_25_stage_five.sql, not both)
    php artisan db:seed --class=FeatureSeeder --force
    php artisan optimize:clear           (web app and worker)
    then restart the queue worker; keep the scheduler running

## Deleted files
None.

## Checklist
"Written" means the code exists but has NOT been run inside Laravel.

| Requirement | State | Proving file |
| --- | --- | --- |
| Connect WhatsApp | Written, not tried with Meta | app/Services/Channels/WhatsApp.php, app/Http/Controllers/App/ChannelController.php |
| Connect Instagram | Written, not tried with Meta | app/Services/Channels/Instagram.php |
| Connect Messenger | Written, not tried with Meta | app/Services/Channels/Messenger.php |
| Connect X | Written, old DM API only, not tried with X | app/Services/Channels/X.php, app/Console/Commands/PollX.php |
| Connection screens and setup guides | Written | resources/views/app/channels/index.blade.php |
| Signed webhooks, stored once, queued | Written; signature and parsing checked | app/Http/Controllers/MetaWebhookController.php, app/Services/Channels/MetaEvents.php |
| Live inbox without reload | Written | resources/views/app/inbox/index.blade.php, public/js/inbox.js |
| Pictures, video, files, emojis, history | Written; limits differ per channel | app/Services/Channels/ChatMedia.php, Outbox.php |
| Assignment, takeover, notices | Written; email not sent for real | app/Http/Controllers/App/InboxController.php, app/Services/Channels/Team.php |
| Availability from a photo or link | Written, off until switched on per channel | app/Jobs/AutoAvailabilityReply.php |
| Booking receipts on the chat channel | Written (bookings made from the chat) | app/Services/Channels/Receipts.php |
| "Coming soon" removed only when working | Written | app/Services/Channels/Channels.php, resources/views/partials/channels.blade.php |
| Plan limit on connected channels | Written | app/Services/Channels/Channels.php |
| WhatsApp message templates | NOT built | |

## Test results
- PHP syntax check of the changed PHP classes: passed.
- JavaScript syntax check: passed.
- tests/smoke/channels_smoke.php (13 checks): passed.
- Attachment address allow-list (8 cases): passed.
- NOT run: migrations, seeders, the SQL file, tests/Feature/ChannelsTest.php, Blade rendering, click-through,
  any call to Meta, X, Pusher, R2 or Brevo. Laravel's packages were not available and could not be installed.
