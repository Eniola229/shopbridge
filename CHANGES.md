# Stage 3 changes

## Added
- app/Http/Controllers/App/DiscountController.php
- app/Http/Controllers/App/InventoryController.php
- app/Http/Controllers/App/ProductFileController.php
- app/Http/Controllers/DownloadController.php
- app/Mail/DownloadMail.php
- app/Mail/LowStockMail.php
- app/Mail/OrderStatusMail.php
- app/Models/Discount.php
- app/Models/Download.php
- app/Models/ProductFile.php
- app/Services/DigitalDelivery.php
- app/Services/InventoryService.php
- database/migrations/2026_12_23_000007_stage_three_commerce.php
- database/sql/2026_12_23_stage_three.sql
- public/js/digital-upload.js
- resources/views/app/discounts/index.blade.php
- resources/views/app/inventory/index.blade.php
- resources/views/app/orders/form.blade.php
- resources/views/app/products/files.blade.php
- resources/views/download.blade.php
- resources/views/mail/downloads.blade.php
- resources/views/mail/low-stock.blade.php
- resources/views/mail/order-status.blade.php
- tests/Feature/CommerceTest.php

## Changed
- README.md
- app/Console/Commands/CleanUploads.php
- app/Http/Controllers/App/BusinessController.php
- app/Http/Controllers/App/CustomerController.php
- app/Http/Controllers/App/DashboardController.php
- app/Http/Controllers/App/OrderController.php
- app/Http/Controllers/App/ProductController.php
- app/Http/Requests/ProductRequest.php
- app/Models/Business.php
- app/Models/Product.php
- app/Providers/AppServiceProvider.php
- app/Services/OrderService.php
- app/Services/R2Storage.php
- config/menus.php
- config/r2.php
- config/shopbridge.php
- public/js/uploader.js
- resources/views/app/business.blade.php
- resources/views/app/customers/index.blade.php
- resources/views/app/customers/show.blade.php
- resources/views/app/orders/index.blade.php
- resources/views/app/orders/show.blade.php
- resources/views/app/products/form.blade.php
- resources/views/app/products/index.blade.php
- routes/web.php

## Delete this file
- resources/views/app/orders/create.blade.php

## Steps
1. Copy these files over your project.
2. Database: `php artisan migrate --force` OR run database/sql/2026_12_23_stage_three.sql once.
3. Add `R2_PRIVATE_BUCKET=` to .env.
4. `php artisan config:clear && php artisan view:clear && php artisan queue:restart`
