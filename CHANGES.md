# Part 1: help from the database, rich text editor, newsletter to blog

Copy these files over your project (same folder paths), then run:

    composer require symfony/html-sanitizer
    php artisan migrate --force
    php artisan optimize:clear

Restart the queue worker. Details are in README.md, section "Help, newsletter, blog and push notifications".

No files were deleted. New: app/Support/{HelpCentre,RichText,SafeStyle}.php, the migration
2026_12_31_000001_help_and_editor.php, resources/views/admin/partials/editor.blade.php and public/vendor/jodit/.
