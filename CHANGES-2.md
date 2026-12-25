# Changes, round 2 (apply after the channels-by-plan zip)

Commands: back up the database, then `php artisan migrate --force && php artisan view:clear && php artisan queue:restart`. No new environment variables. Deleted files: none.

- Automatic replies switch on with the first connected channel; the owner can still switch them off. Already connected shops that never saved the switch are turned on by the migration.
- Assistant permissions can be set in the AI assistant step of setup.
- AI Studio (pictures and videos) uses the new panel, canvas and prompt box layout, with picture styles.

Tested: PHP and JavaScript syntax only. Not run in Laravel or a browser.
