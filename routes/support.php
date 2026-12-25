<?php
use App\Http\Controllers\SupportController as S;
use Illuminate\Support\Facades\Route;

$chat = function (): void {
    Route::get('/tickets/{ticket}', [S::class, 'show'])->whereUuid('ticket')->name('show');
    Route::post('/tickets/{ticket}/send', [S::class, 'send'])->middleware('throttle:40,1,support-send')->name('send');
    Route::post('/tickets/{ticket}/presign', [S::class, 'presign'])->middleware('throttle:20,1,support-file')->name('presign');
    Route::post('/tickets/{ticket}/action', [S::class, 'action'])->name('action');
    Route::get('/files/{message}', [S::class, 'file'])->whereUuid('message')->name('file');
};

// No plan check: someone with a payment problem must still reach support.
Route::middleware(['web', 'auth:web', 'not.suspended', 'verified'])->prefix('app/support')->name('app.support.')->group(function () use ($chat) {
    $chat();
    Route::get('/tickets', [S::class, 'index'])->name('index');
    Route::get('/help', [S::class, 'help'])->middleware('throttle:60,1,support-help')->name('help');
    Route::post('/tickets/{ticket}/forms/{message}', [S::class, 'answer'])->whereUuid(['ticket', 'message'])->middleware('throttle:10,1,support-form')->name('answer');
    Route::post('/tickets', [S::class, 'store'])->middleware('throttle:5,10,support-new')->name('store');
});

$admin = Route::middleware(['web', 'admin.access', 'auth:admin'])->name('admin.support.');
config('shopbridge.admin_host') ? $admin->domain(config('shopbridge.admin_host'))->prefix('support') : $admin->prefix('admin/support');
$admin->group(function () use ($chat) {
    Route::get('/', [S::class, 'page'])->name('page');
    Route::get('/chats/{ticket}', [S::class, 'chat'])->whereUuid('ticket')->name('chat');
    $chat();
});
