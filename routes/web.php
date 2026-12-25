<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\App;
use App\Http\Controllers\Auth;
use App\Http\Controllers\BrevoWebhookController;
use App\Http\Controllers\ConsentController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\TeamInvitationController;
use Illuminate\Support\Facades\Route;

Route::get('/webhooks/meta', [\App\Http\Controllers\MetaWebhookController::class, 'verify']);
Route::post('/webhooks/meta', [\App\Http\Controllers\MetaWebhookController::class, 'receive'])->name('webhooks.meta');
Route::post('/webhooks/bachs/platform', \App\Http\Controllers\BachsWebhookController::class)->name('webhooks.bachs');
Route::post('/webhooks/{provider}/{connection}', [\App\Http\Controllers\PayController::class, 'webhook'])->whereIn('provider', ['paystack', 'stripe', 'flutterwave', 'bachs'])->whereUuid('connection')->name('webhooks.merchant');
Route::get('/pay/{token}', [\App\Http\Controllers\PayController::class, 'show'])->middleware('throttle:30,1')->name('pay.show');
Route::post('/pay/{token}', [\App\Http\Controllers\PayController::class, 'start'])->middleware('throttle:10,1')->name('pay.start');
Route::get('/pay/{token}/return/{reference}', [\App\Http\Controllers\PayController::class, 'return'])->middleware('throttle:30,1')->name('pay.return');
Route::post('/webhooks/mail/brevo', BrevoWebhookController::class)->name('webhooks.brevo');

// Admin panel: its own guard. /admin by default, or its own host when ADMIN_HOST is set.
$admin = Route::middleware('admin.access')->name('admin.');
config('shopbridge.admin_host') ? $admin->domain(config('shopbridge.admin_host')) : $admin->prefix('admin');

$admin->group(function () {
    Route::middleware('guest:admin')->group(function () {
        Route::get('/login', [Admin\AuthController::class, 'create'])->name('login');
        Route::post('/login', [Admin\AuthController::class, 'store'])->middleware('throttle:login');
        Route::get('/forgot-password', [Admin\AuthController::class, 'forgot'])->name('password.request');
        Route::post('/forgot-password', [Admin\AuthController::class, 'sendReset'])->middleware('throttle:password-reset')->name('password.email');
        Route::get('/reset-password/{token}', [Admin\AuthController::class, 'resetForm'])->name('password.reset');
        Route::post('/reset-password', [Admin\AuthController::class, 'reset'])->name('password.update');
        Route::get('/two-factor', [Admin\AuthController::class, 'challenge'])->name('2fa.challenge');
        Route::post('/two-factor', [Admin\AuthController::class, 'verify'])->middleware('throttle:two-factor')->name('2fa.verify');
        Route::get('/two-factor/setup', [Admin\AuthController::class, 'setup'])->name('2fa.setup');
        Route::post('/two-factor/setup', [Admin\AuthController::class, 'confirmSetup'])->middleware('throttle:two-factor')->name('2fa.confirm');
        Route::get('/invite/{token}', [Admin\InvitationController::class, 'show'])->name('invite.show');
        Route::post('/invite/{token}', [Admin\InvitationController::class, 'accept'])->name('invite.accept');
    });

    Route::middleware('auth:admin')->group(function () {
        Route::post('/logout', [Admin\AuthController::class, 'destroy'])->name('logout');
        Route::get('/', Admin\DashboardController::class)->name('dashboard');
        Route::get('/recovery-codes', [Admin\AuthController::class, 'recovery'])->name('2fa.recovery');

        Route::get('/users', [Admin\CustomerController::class, 'index'])->name('customers.index');
        Route::post('/users/{customer}/suspend', [Admin\CustomerController::class, 'suspend'])->name('customers.suspend');
        Route::post('/users/{customer}/reactivate', [Admin\CustomerController::class, 'reactivate'])->name('customers.reactivate');
        Route::get('/users/{customer}', [Admin\CustomerController::class, 'show'])->name('customers.show');
        Route::post('/users/{customer}/notes', [Admin\CustomerController::class, 'note'])->name('customers.note');
        Route::post('/users/{customer}/resend', [Admin\CustomerController::class, 'resendVerification'])->middleware('throttle:6,1')->name('customers.resend');
        Route::post('/users/{customer}/impersonate', [Admin\CustomerController::class, 'impersonate'])->name('customers.impersonate');

        Route::get('/team', [Admin\TeamController::class, 'index'])->name('team.index');
        Route::get('/team/invite', [Admin\TeamController::class, 'create'])->name('team.create');
        Route::post('/team/invite', [Admin\TeamController::class, 'store'])->name('team.store');
        Route::post('/team/invitations/{invitation}/resend', [Admin\TeamController::class, 'resend'])->name('team.resend');
        Route::delete('/team/invitations/{invitation}', [Admin\TeamController::class, 'revoke'])->name('team.revoke');
        Route::get('/team/{admin}/edit', [Admin\TeamController::class, 'edit'])->name('team.edit');
        Route::put('/team/{admin}', [Admin\TeamController::class, 'update'])->name('team.update');
        Route::post('/team/{admin}/suspend', [Admin\TeamController::class, 'suspend'])->name('team.suspend');
        Route::post('/team/{admin}/reactivate', [Admin\TeamController::class, 'reactivate'])->name('team.reactivate');
        Route::post('/team/{admin}/logout-everywhere', [Admin\TeamController::class, 'forceLogout'])->name('team.logout');
        Route::post('/team/{admin}/reset-2fa', [Admin\TeamController::class, 'resetTwoFactor'])->name('team.reset2fa');

        Route::get('/legal', [Admin\LegalController::class, 'index'])->name('legal.index');
        Route::get('/legal/{slug}', [Admin\LegalController::class, 'edit'])->name('legal.edit');
        Route::put('/legal/{slug}', [Admin\LegalController::class, 'update'])->name('legal.update');

        Route::get('/roles', [Admin\RoleController::class, 'index'])->name('roles.index');
        Route::post('/roles', [Admin\RoleController::class, 'store'])->name('roles.store');
        Route::put('/roles', [Admin\RoleController::class, 'update'])->name('roles.update');
        Route::delete('/roles/{role}', [Admin\RoleController::class, 'destroy'])->name('roles.destroy');
        Route::get('/audit-log', [Admin\AuditController::class, 'index'])->name('audit.index');

        Route::get('/settings', [Admin\SettingsController::class, 'index'])->name('settings.index');
        Route::put('/settings', [Admin\SettingsController::class, 'update'])->name('settings.update');
        Route::post('/settings/r2-test', [Admin\SettingsController::class, 'testR2'])->name('settings.r2');
        Route::post('/settings/mail-test', [Admin\SettingsController::class, 'testMail'])->name('settings.mail');
        Route::get('/subscriptions', [Admin\SubscriptionController::class, 'index'])->name('subscriptions.index');
        Route::get('/subscriptions/{subscription}', [Admin\SubscriptionController::class, 'show'])->name('subscriptions.show');
        Route::get('/plans', [Admin\PlanController::class, 'index'])->name('plans.index');
        Route::get('/plans/create', [Admin\PlanController::class, 'form'])->name('plans.create');
        Route::post('/plans', [Admin\PlanController::class, 'save'])->name('plans.store');
        Route::get('/plans/{plan}/edit', [Admin\PlanController::class, 'form'])->name('plans.edit');
        Route::put('/plans/{plan}', [Admin\PlanController::class, 'save'])->name('plans.update');
        Route::delete('/plans/{plan}', [Admin\PlanController::class, 'destroy'])->name('plans.destroy');
        Route::post('/users/{customer}/plan', [Admin\CustomerController::class, 'plan'])->name('customers.plan');
        Route::get('/coupons', [Admin\CouponController::class, 'index'])->name('coupons.index');
        Route::post('/coupons', [Admin\CouponController::class, 'store'])->name('coupons.store');
        Route::post('/coupons/{coupon}/toggle', [Admin\CouponController::class, 'toggle'])->name('coupons.toggle');
        Route::get('/features', [Admin\FeatureController::class, 'index'])->name('features.index');
        Route::put('/features/plans/{plan}', [Admin\FeatureController::class, 'update'])->name('features.update');
        Route::post('/features/{feature}/status', [Admin\FeatureController::class, 'status'])->name('features.status');
        Route::post('/users/{customer}/features', [Admin\FeatureController::class, 'override'])->name('customers.features');
        Route::get('/ai', [Admin\AiController::class, 'index'])->name('ai.index');
        Route::post('/ai/models', [Admin\AiController::class, 'store'])->name('ai.models.store');
        Route::put('/ai/models/{model}', [Admin\AiController::class, 'update'])->name('ai.models.update');
        Route::post('/ai/models/{model}/{action}', [Admin\AiController::class, 'action'])->whereIn('action', ['test', 'default', 'delete'])->middleware('throttle:20,1')->name('ai.models.action');
        Route::put('/ai/tasks', [Admin\AiController::class, 'tasks'])->name('ai.tasks');
        Route::get('/ai/skills', [Admin\AiSkillController::class, 'index'])->name('ai.skills.index');
        Route::post('/ai/skills', [Admin\AiSkillController::class, 'store'])->name('ai.skills.store');
        Route::get('/ai/skills/{skill}', [Admin\AiSkillController::class, 'edit'])->name('ai.skills.edit');
        Route::put('/ai/skills/{skill}', [Admin\AiSkillController::class, 'update'])->name('ai.skills.update');
        Route::post('/ai/skills/{skill}/{action}', [Admin\AiSkillController::class, 'action'])->whereIn('action', ['publish', 'toggle', 'duplicate', 'delete', 'test'])->middleware('throttle:20,1')->name('ai.skills.action');
        Route::get('/media', [Admin\MediaController::class, 'index'])->name('media.index');
        Route::post('/media/presign', [Admin\MediaController::class, 'presign'])->name('media.presign');
        Route::post('/media/complete', [Admin\MediaController::class, 'complete'])->name('media.complete');
        Route::delete('/media', [Admin\MediaController::class, 'destroy'])->name('media.destroy');
    });
});

// Marketing site
Route::get('/', [SiteController::class, 'home'])->name('home');
Route::get('/features', [SiteController::class, 'features'])->name('features');
Route::get('/features/{slug}', [SiteController::class, 'feature'])->name('feature');
Route::get('/pricing', [SiteController::class, 'pricing'])->name('pricing');
Route::get('/help', [SiteController::class, 'help'])->name('help');
Route::get('/legal/{slug}', [SiteController::class, 'legal'])->name('legal');
Route::get('/contact', [SiteController::class, 'contact'])->name('contact');
Route::post('/contact', [SiteController::class, 'send'])->middleware('throttle:5,1')->name('contact.store');
Route::get('/sitemap.xml', [SiteController::class, 'sitemap'])->name('sitemap');
Route::post('/consent', [ConsentController::class, 'store'])->middleware('throttle:30,1')->name('consent.store');

// A buyer's private download link. No account needed.
Route::get('/d/{token}', [\App\Http\Controllers\DownloadController::class, 'show'])->middleware('throttle:30,1')->name('downloads.show');
Route::post('/d/{token}', [\App\Http\Controllers\DownloadController::class, 'fetch'])->middleware('throttle:10,1')->name('downloads.fetch');

// Team invitation links work whether or not the person has an account yet.
Route::get('/invite/{token}', [TeamInvitationController::class, 'show'])->name('team.invite.show');
Route::post('/invite/{token}', [TeamInvitationController::class, 'accept'])->middleware('throttle:10,1')->name('team.invite.accept');

Route::middleware('guest:web')->group(function () {
    Route::get('/two-factor', [Auth\TwoFactorController::class, 'show'])->name('two-factor.challenge');
    Route::post('/two-factor', [Auth\TwoFactorController::class, 'store'])->middleware('throttle:user-two-factor')->name('two-factor.verify');
    Route::get('/register', [Auth\RegisterController::class, 'create'])->name('register');
    Route::post('/register', [Auth\RegisterController::class, 'store'])->middleware('throttle:register');
    Route::get('/login', [Auth\LoginController::class, 'create'])->name('login');
    Route::post('/login', [Auth\LoginController::class, 'store'])->middleware('throttle:login');
    Route::get('/forgot-password', [Auth\PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [Auth\PasswordResetController::class, 'email'])->middleware('throttle:password-reset')->name('password.email');
    Route::get('/reset-password/{token}', [Auth\PasswordResetController::class, 'reset'])->name('password.reset');
    Route::post('/reset-password', [Auth\PasswordResetController::class, 'update'])->name('password.update');
    Route::get('/auth/google', [Auth\GoogleController::class, 'redirect'])->name('google.redirect');
    Route::get('/auth/google/callback', [Auth\GoogleController::class, 'callback'])->name('google.callback');
});

Route::middleware(['auth:web', 'not.suspended'])->group(function () {
    Route::post('/logout', [Auth\LoginController::class, 'destroy'])->name('logout');
    Route::get('/verify-email', [Auth\VerifyEmailController::class, 'notice'])->name('verification.notice');
    Route::get('/verify-email/{id}/{hash}', [Auth\VerifyEmailController::class, 'verify'])->middleware(['signed:relative', 'throttle:6,1'])->name('verification.verify');
    Route::post('/verify-email/resend', [Auth\VerifyEmailController::class, 'resend'])->middleware('throttle:6,1')->name('verification.send');

    Route::prefix('app')->name('app.')->middleware(['verified', \App\Http\Middleware\RequirePlan::class])->group(function () {
        Route::get('/setup/{step?}', [App\SetupController::class, 'show'])->name('setup');
        Route::post('/setup/{step}', [App\SetupController::class, 'save'])->name('setup.save');
        Route::post('/setup/{step}/assist', [App\SetupController::class, 'assist'])->middleware('throttle:10,1')->name('setup.assist');
        Route::get('/billing', [App\BillingController::class, 'plans'])->name('billing.plans');
        Route::post('/billing/checkout', [App\BillingController::class, 'checkout'])->middleware('throttle:6,1')->name('billing.checkout');
        Route::post('/billing/change', [App\BillingController::class, 'change'])->middleware('throttle:6,1')->name('billing.change');
        Route::get('/billing/invoices/{invoice}', [App\BillingController::class, 'invoice'])->name('billing.invoice');
        Route::get('/billing/return', [App\BillingController::class, 'return'])->name('billing.return');
        Route::post('/billing/portal', [App\BillingController::class, 'portal'])->middleware('throttle:6,1')->name('billing.portal');
        Route::get('/', App\DashboardController::class)->name('dashboard');
        Route::get('/profile', [App\ProfileController::class, 'show'])->name('profile');
        Route::put('/profile', [App\ProfileController::class, 'update'])->name('profile.update');
        Route::put('/profile/password', [App\ProfileController::class, 'password'])->name('profile.password');

        Route::get('/profile/email/{hash}', [App\ProfileController::class, 'confirmEmail'])->middleware('signed')->name('profile.email.confirm');
        Route::delete('/profile/avatar', [App\ProfileController::class, 'removeAvatar'])->name('profile.avatar.remove');

        Route::post('/two-factor', [App\TwoFactorController::class, 'start'])->name('two-factor.start');
        Route::get('/two-factor/setup', [App\TwoFactorController::class, 'setup'])->name('two-factor.setup');
        Route::post('/two-factor/setup', [App\TwoFactorController::class, 'confirm'])->middleware('throttle:10,1')->name('two-factor.confirm');
        Route::get('/two-factor/codes', [App\TwoFactorController::class, 'codes'])->name('two-factor.codes');
        Route::delete('/two-factor', [App\TwoFactorController::class, 'destroy'])->middleware('throttle:10,1')->name('two-factor.destroy');

        Route::get('/team', [App\TeamController::class, 'index'])->name('team.index');
        Route::post('/team/invite', [App\TeamController::class, 'invite'])->middleware('throttle:20,1')->name('team.invite');
        Route::post('/team/invitations/{invitation}/resend', [App\TeamController::class, 'resend'])->middleware('throttle:20,1')->name('team.resend');
        Route::delete('/team/invitations/{invitation}', [App\TeamController::class, 'revoke'])->name('team.revoke');
        Route::put('/team/members/{member}', [App\TeamController::class, 'update'])->name('team.update');
        Route::delete('/team/members/{member}', [App\TeamController::class, 'destroy'])->name('team.destroy');
        Route::post('/team/switch', [App\TeamController::class, 'switch'])->name('team.switch');

        Route::get('/products-export', [App\ProductController::class, 'export'])->name('products.export');
        Route::post('/products-import', [App\ProductController::class, 'import'])->name('products.import')->middleware(\App\Http\Middleware\RequireFeature::class.':import_export');
        Route::get('/business', [App\BusinessController::class, 'edit'])->name('business.edit');
        Route::put('/business', [App\BusinessController::class, 'update'])->name('business.update');
        Route::resource('products', App\ProductController::class)->except('show');
        Route::get('/customers-export', [App\CustomerController::class, 'export'])->name('customers.export');
        Route::resource('customers', App\CustomerController::class)->only(['index', 'show', 'store', 'update', 'destroy']);
        Route::get('/orders-export', [App\OrderController::class, 'export'])->name('orders.export');
        Route::resource('orders', App\OrderController::class)->except('destroy');
        Route::post('/orders/{order}/status', [App\OrderController::class, 'status'])->name('orders.status');
        Route::post('/orders/{order}/note', [App\OrderController::class, 'note'])->name('orders.note');
        Route::post('/orders/{order}/downloads', [App\OrderController::class, 'resend'])->middleware('throttle:6,1')->name('orders.downloads');

        Route::get('/customers/{customer}/downloads', [App\CustomerDownloadController::class, 'index'])->name('customers.downloads');
        Route::post('/downloads/{download}/resend', [App\CustomerDownloadController::class, 'resend'])->middleware('throttle:6,1')->name('downloads.resend');
        Route::post('/downloads/{download}/reset', [App\CustomerDownloadController::class, 'reset'])->name('downloads.reset');

        Route::get('/bundles/create', [App\BundleController::class, 'create'])->name('bundles.create')->middleware(\App\Http\Middleware\RequireFeature::class.':bundles');
        Route::post('/bundles', [App\BundleController::class, 'store'])->name('bundles.store')->middleware(\App\Http\Middleware\RequireFeature::class.':bundles');
        Route::get('/bundles/{product}/edit', [App\BundleController::class, 'edit'])->name('bundles.edit')->middleware(\App\Http\Middleware\RequireFeature::class.':bundles');
        Route::put('/bundles/{product}', [App\BundleController::class, 'update'])->name('bundles.update')->middleware(\App\Http\Middleware\RequireFeature::class.':bundles');
        Route::get('/products/{product}/related', [App\RelatedProductController::class, 'edit'])->name('related.edit')->middleware(\App\Http\Middleware\RequireFeature::class.':related_products');
        Route::put('/products/{product}/related', [App\RelatedProductController::class, 'update'])->name('related.update')->middleware(\App\Http\Middleware\RequireFeature::class.':related_products');

        Route::resource('bookable', App\BookableItemController::class)->except('show')->parameters(['bookable' => 'item'])->middleware(\App\Http\Middleware\RequireFeature::class.':bookings');
        Route::get('/bookings', [App\BookingController::class, 'index'])->name('bookings.index')->middleware(\App\Http\Middleware\RequireFeature::class.':bookings');
        Route::post('/bookings', [App\BookingController::class, 'store'])->name('bookings.store')->middleware(\App\Http\Middleware\RequireFeature::class.':bookings');
        Route::get('/bookings-calendar', [App\BookingController::class, 'calendar'])->name('bookings.calendar')->middleware(\App\Http\Middleware\RequireFeature::class.':bookings');
        Route::get('/bookings-export', [App\BookingController::class, 'export'])->name('bookings.export')->middleware(\App\Http\Middleware\RequireFeature::class.':bookings');
        Route::post('/bookings/{booking}/status', [App\BookingController::class, 'status'])->name('bookings.status')->middleware(\App\Http\Middleware\RequireFeature::class.':bookings');

        Route::get('/availability-check', [App\AvailabilityCheckController::class, 'index'])->name('availability.index');
        Route::post('/availability-check', [App\AvailabilityCheckController::class, 'store'])->middleware('throttle:10,1')->name('availability.store');

        Route::post('/orders/{order}/paylink', [App\OrderController::class, 'paylink'])->middleware(\App\Http\Middleware\RequireFeature::class.':merchant_payments')->name('orders.paylink');
        Route::get('/accounts', [App\ConnectionController::class, 'index'])->name('connections.index');
        Route::post('/accounts/{provider}', [App\ConnectionController::class, 'save'])->name('connections.save');
        Route::post('/accounts/{provider}/test', [App\ConnectionController::class, 'test'])->middleware('throttle:6,1')->name('connections.test');
        Route::delete('/accounts/{provider}', [App\ConnectionController::class, 'destroy'])->name('connections.destroy');
        Route::get('/orders/{order}/shipping', [App\ShippingController::class, 'show'])->name('shipping.show');
        Route::post('/orders/{order}/shipping', [App\ShippingController::class, 'store'])->name('shipping.store');
        Route::post('/orders/{order}/shipping/quote', [App\ShippingController::class, 'quote'])->middleware([\App\Http\Middleware\RequireFeature::class.':shipping', 'throttle:10,1'])->name('shipping.quote');
        Route::post('/shipments/{shipment}/label', [App\ShippingController::class, 'label'])->middleware([\App\Http\Middleware\RequireFeature::class.':shipping', 'throttle:6,1'])->name('shipping.label');
        Route::get('/shipments/{shipment}/document', [App\ShippingController::class, 'document'])->name('shipping.document');
        Route::post('/shipping/settings', [App\ShippingController::class, 'settings'])->name('shipping.settings');
        Route::post('/shipments/{shipment}', [App\ShippingController::class, 'update'])->name('shipping.update');

        Route::get('/inventory', [App\InventoryController::class, 'index'])->name('inventory.index');
        Route::post('/inventory/{product}', [App\InventoryController::class, 'adjust'])->name('inventory.adjust');
        Route::get('/inventory-export', [App\InventoryController::class, 'export'])->name('inventory.export');

        Route::get('/discounts', [App\DiscountController::class, 'index'])->name('discounts.index')->middleware(\App\Http\Middleware\RequireFeature::class.':discount_codes');
        Route::post('/discounts', [App\DiscountController::class, 'store'])->name('discounts.store')->middleware(\App\Http\Middleware\RequireFeature::class.':discount_codes');
        Route::post('/discounts/{discount}/toggle', [App\DiscountController::class, 'toggle'])->name('discounts.toggle')->middleware(\App\Http\Middleware\RequireFeature::class.':discount_codes');
        Route::delete('/discounts/{discount}', [App\DiscountController::class, 'destroy'])->name('discounts.destroy')->middleware(\App\Http\Middleware\RequireFeature::class.':discount_codes');

        Route::get('/products/{product}/files', [App\ProductFileController::class, 'index'])->name('files.index');
        Route::post('/products/{product}/files/presign', [App\ProductFileController::class, 'presign'])->middleware('throttle:60,1')->name('files.presign');
        Route::post('/products/{product}/files/complete', [App\ProductFileController::class, 'complete'])->middleware('throttle:60,1')->name('files.complete');
        Route::delete('/products/{product}/files/{file}', [App\ProductFileController::class, 'destroy'])->name('files.destroy');
        Route::get('/channels', [App\ChannelController::class, 'index'])->name('channels.index');
        Route::post('/channels/whatsapp', [App\ChannelController::class, 'whatsapp'])->middleware([\App\Http\Middleware\RequireFeature::class.':channels', 'throttle:10,1'])->name('channels.whatsapp');
        Route::post('/channels/messenger/page', [App\ChannelController::class, 'page'])->middleware([\App\Http\Middleware\RequireFeature::class.':channels', 'throttle:10,1'])->name('channels.page');
        Route::post('/channels/{channel}/start', [App\ChannelController::class, 'start'])->whereIn('channel', ['instagram', 'messenger', 'x'])->middleware([\App\Http\Middleware\RequireFeature::class.':channels', 'throttle:10,1'])->name('channels.start');
        Route::get('/channels/{channel}/callback', [App\ChannelController::class, 'callback'])->whereIn('channel', ['instagram', 'messenger', 'x'])->middleware('throttle:10,1')->name('channels.callback');
        Route::post('/channels/{connection}/settings', [App\ChannelController::class, 'settings'])->whereUuid('connection')->name('channels.settings');
        Route::delete('/channels/{connection}', [App\ChannelController::class, 'destroy'])->whereUuid('connection')->name('channels.destroy');

        Route::get('/inbox', [App\InboxController::class, 'index'])->name('inbox.index');
        Route::get('/inbox/conversations', [App\InboxController::class, 'conversations'])->middleware('throttle:240,1,inbox-list')->name('inbox.conversations');
        Route::get('/inbox/customers', [App\InboxController::class, 'customers'])->middleware('throttle:60,1,inbox-customers')->name('inbox.customers');
        Route::post('/inbox/realtime-auth', [App\InboxController::class, 'realtimeAuth'])->middleware('throttle:60,1,inbox-auth')->name('inbox.realtime');
        Route::get('/inbox/media/{message}', [App\InboxController::class, 'media'])->whereUuid('message')->name('inbox.media');
        Route::post('/inbox/messages/{message}/retry', [App\InboxController::class, 'retry'])->whereUuid('message')->middleware([\App\Http\Middleware\RequireFeature::class.':channels', 'throttle:20,1,inbox-retry'])->name('inbox.retry');
        Route::get('/inbox/{conversation}/messages', [App\InboxController::class, 'messages'])->whereUuid('conversation')->middleware('throttle:240,1,inbox-thread')->name('inbox.messages');
        Route::post('/inbox/{conversation}/messages', [App\InboxController::class, 'send'])->whereUuid('conversation')->middleware([\App\Http\Middleware\RequireFeature::class.':channels', 'throttle:60,1,inbox-send'])->name('inbox.send');
        Route::post('/inbox/{conversation}/read', [App\InboxController::class, 'read'])->whereUuid('conversation')->name('inbox.read');
        Route::post('/inbox/{conversation}/assign', [App\InboxController::class, 'assign'])->whereUuid('conversation')->name('inbox.assign');
        Route::post('/inbox/{conversation}/mode', [App\InboxController::class, 'mode'])->whereUuid('conversation')->name('inbox.mode');
        Route::post('/inbox/{conversation}/customer', [App\InboxController::class, 'customer'])->whereUuid('conversation')->name('inbox.customer');
        Route::post('/inbox/{conversation}/typing', [App\InboxController::class, 'typing'])->whereUuid('conversation')->middleware('throttle:60,1,inbox-typing')->name('inbox.typing');
        Route::get('/assets', App\AssetController::class)->middleware('throttle:120,1')->name('assets');
        Route::post('/uploads/presign', [App\UploadController::class, 'presign'])->middleware('throttle:60,1')->name('uploads.presign');
        Route::post('/uploads/complete', [App\UploadController::class, 'complete'])->middleware('throttle:60,1')->name('uploads.complete');
    });
});

Route::get('/impersonate/{token}', function (string $token) {
    $data = \Illuminate\Support\Facades\Cache::pull('impersonate:'.$token);
    abort_unless($data, 403, 'This link has expired.');
    auth('web')->loginUsingId($data['user']);
    session(['impersonator' => $data['admin']]);

    return redirect()->route('app.dashboard');
})->name('impersonate.start');

Route::post('/impersonate-stop', function () {
    abort_unless(session()->has('impersonator'), 403);
    auth('web')->logout();
    session()->invalidate();
    session()->regenerateToken();

    return redirect()->route('admin.customers.index');
})->name('impersonate.stop');
