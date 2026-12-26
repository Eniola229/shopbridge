# Website AI chat (apply after the locations and languages updates)

Added:
- app/Http/Controllers/App/WebChatSettingsController.php
- app/Http/Controllers/WebChatController.php
- app/Services/Channels/Web.php
- database/migrations/2027_01_13_000001_website_chat.php
- public/js/chat-button.js
- resources/views/app/shop/chat.blade.php
- resources/views/site/chat.blade.php

Changed:
- README.md
- app/Console/Commands/ZernioHealth.php
- app/Console/Commands/ZernioRecover.php
- app/Http/Controllers/App/CustomerController.php
- app/Http/Controllers/App/InboxController.php
- app/Http/Middleware/CustomDomain.php
- app/Http/Middleware/SecurityHeaders.php
- app/Services/Channels/Channels.php
- app/Services/Channels/Outbox.php
- app/Services/Features.php
- app/Services/Growth/Messenger.php
- app/Services/PlanLimits.php
- app/Support/SetupSteps.php
- config/menus.php
- lang/ar.json
- lang/es.json
- lang/fr.json
- lang/pt.json
- lang/sw.json
- resources/content/features.php
- resources/views/app/inbox/index.blade.php
- resources/views/app/shop/index.blade.php
- resources/views/site/shop.blade.php
- routes/web.php

- app/Http/Controllers/App/ChannelController.php

Deleted: none.

Run (after a database backup):

    php artisan migrate --force
    php artisan optimize:clear
    php artisan queue:restart

Tested: PHP and JavaScript syntax; language files parse.
Not tested: any of it on a running Laravel app, in a browser, or with a real AI model.
