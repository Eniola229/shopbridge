# Stage 9, part 1: live support chat

The route, menu, permission and widget lines are already added to the shared files.

Forms: an agent presses "Send a form" in a chat, names it and adds up to 15 fields. The user fills it in the
chat and confirms before sending. Answers are stored encrypted with your APP_KEY. Never ask for passwords,
card numbers or PINs.

`.env`: `SUPPORT_NOTIFY_EMAIL=team@yourdomain.com` (gets an email for every new chat).

Then: `php artisan migrate --force`, `php artisan db:seed --force`, `php artisan optimize:clear`, restart the queue worker.
In Admin > Roles, tick "Answer support chats" for the Support role.
Attachments use `R2_PRIVATE_BUCKET` (with the same CORS rule as before).

Not built yet: user and admin analytics and reports, chat on the public website, WebSockets (it polls every
3 seconds), typing and agent-online indicators, canned replies, loading beyond the latest 200 messages.
Help search covers the existing FAQ until Stage 8 adds the help centre.
The pop-up shows on the dashboard, choose-a-plan and payment confirmation pages, not on the setup page.
Replaces `app/billing/choose.blade.php` and `return.blade.php`. Attachments do not count against plan storage.

Not run in Laravel or a browser: syntax checked only.
