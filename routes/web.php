<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\App;
use App\Http\Controllers\Auth;
use App\Http\Controllers\BrevoWebhookController;
use App\Http\Controllers\ConsentController;
use App\Http\Controllers\SiteController;
use Illuminate\Support\Facades\Route;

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

        Route::get('/roles', [Admin\RoleController::class, 'index'])->name('roles.index');
        Route::post('/roles', [Admin\RoleController::class, 'store'])->name('roles.store');
        Route::put('/roles', [Admin\RoleController::class, 'update'])->name('roles.update');
        Route::delete('/roles/{role}', [Admin\RoleController::class, 'destroy'])->name('roles.destroy');
        Route::get('/audit-log', [Admin\AuditController::class, 'index'])->name('audit.index');

        Route::get('/settings', [Admin\SettingsController::class, 'index'])->name('settings.index');
        Route::put('/settings', [Admin\SettingsController::class, 'update'])->name('settings.update');
        Route::post('/settings/r2-test', [Admin\SettingsController::class, 'testR2'])->name('settings.r2');
        Route::post('/settings/mail-test', [Admin\SettingsController::class, 'testMail'])->name('settings.mail');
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

Route::middleware('guest:web')->group(function () {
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
    Route::get('/verify-email/{id}/{hash}', [Auth\VerifyEmailController::class, 'verify'])->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/verify-email/resend', [Auth\VerifyEmailController::class, 'resend'])->middleware('throttle:6,1')->name('verification.send');

    Route::prefix('app')->name('app.')->middleware('verified')->group(function () {
        Route::get('/', App\DashboardController::class)->name('dashboard');
        Route::get('/profile', [App\ProfileController::class, 'show'])->name('profile');
        Route::put('/profile', [App\ProfileController::class, 'update'])->name('profile.update');
        Route::put('/profile/password', [App\ProfileController::class, 'password'])->name('profile.password');

        Route::resource('products', App\ProductController::class)->except('show');
        Route::post('/uploads/presign', [App\UploadController::class, 'presign'])->middleware('throttle:60,1')->name('uploads.presign');
        Route::post('/uploads/complete', [App\UploadController::class, 'complete'])->middleware('throttle:60,1')->name('uploads.complete');
    });
});
