<?php

use App\Filament\Support\ImageUpload;
use App\Http\Controllers\Account\BookingController;
use App\Http\Controllers\Account\DashboardController;
use App\Http\Controllers\Account\DeleteAccountController;
use App\Http\Controllers\Account\NotificationPreferenceController;
use App\Http\Controllers\Account\SupportTicketController;
use App\Http\Controllers\Account\TicketAttachmentController;
use App\Http\Controllers\ArticleController;
use App\Http\Controllers\BookingRequestController;
use App\Http\Controllers\ChatbotController;
use App\Http\Controllers\EnquiryController;
use App\Http\Controllers\ExploreController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\PublicMediaController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SitePageController;
use App\Http\Middleware\EnsureAdminMfaForTicketAttachments;
use App\Support\Settings;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/services', [SitePageController::class, 'services'])->name('services.index');
Route::get('/services/{slug}', [SitePageController::class, 'service'])->name('services.show');
Route::get('/approach', [SitePageController::class, 'approach'])->name('approach');
Route::get('/booking', [SitePageController::class, 'booking'])->name('booking');
Route::get('/contact', [SitePageController::class, 'contact'])->name('contact');
Route::get('/site-assets/{key}', [PublicMediaController::class, 'branding'])
    ->whereIn('key', Settings::BRANDING_FILES)
    ->name('site-assets.show');
Route::get('/media/pages/{file}', [PublicMediaController::class, 'page'])
    ->where('file', '[A-Za-z0-9_-]+\.(webp|png|jpe?g|gif|mp4|webm)')
    ->name('page-media.show');
Route::get('/media/articles/{record}', [PublicMediaController::class, 'article'])
    ->whereNumber('record')
    ->name('article-images.show');
Route::get('/samples/{type}/{record}', [PublicMediaController::class, 'sample'])
    ->whereIn('type', ['project', 'service'])
    ->whereNumber('record')
    ->name('samples.show');

Route::get('/explore', ExploreController::class)->name('explore');

Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
Route::get('/projects/{project}', [ProjectController::class, 'show'])->name('projects.show');

Route::get('/articles', [ArticleController::class, 'index'])->name('articles.index');
Route::get('/articles/{article}', [ArticleController::class, 'show'])->name('articles.show');

Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

Route::post('/enquiries', [EnquiryController::class, 'store'])
    ->middleware('throttle:enquiries')
    ->name('enquiries.store');

Route::post('/booking-requests', [BookingRequestController::class, 'store'])
    ->middleware('throttle:enquiries')
    ->name('booking-requests.store');
Route::get('/booking/track', [BookingRequestController::class, 'track'])->name('booking.track');
Route::post('/booking/track', [BookingRequestController::class, 'track'])
    ->middleware('throttle:booking-track')
    ->name('booking.track.lookup');
Route::post('/chatbot/messages', [ChatbotController::class, 'store'])
    ->middleware('throttle:chatbot')
    ->name('chatbot.messages');

// Public pages required by app stores.
Route::get('/privacy', [LegalController::class, 'privacy'])->name('privacy');
Route::get('/account/delete', [LegalController::class, 'deleteAccount'])->name('account.delete-info');

// Deleting an account does not require a verified email.
Route::delete('/account', DeleteAccountController::class)->middleware(['auth', 'throttle:6,1'])->name('account.destroy');

Route::middleware(['auth', 'verified'])->prefix('account')->name('account.')->group(function (): void {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('/bookings', [BookingController::class, 'index'])->name('bookings.index');

    Route::get('/tickets', [SupportTicketController::class, 'index'])->name('tickets.index');
    Route::get('/tickets/create', [SupportTicketController::class, 'create'])->name('tickets.create');
    Route::get('/tickets/{ticket}', [SupportTicketController::class, 'show'])->whereNumber('ticket')->name('tickets.show');
    Route::get('/ticket-replies/{reply}/attachments/{attachment}', TicketAttachmentController::class)
        ->whereNumber(['reply', 'attachment'])
        ->middleware(EnsureAdminMfaForTicketAttachments::class)
        ->name('tickets.attachments.download');

    Route::middleware('throttle:tickets')->group(function (): void {
        Route::post('/tickets', [SupportTicketController::class, 'store'])->name('tickets.store');
        Route::post('/tickets/{ticket}/replies', [SupportTicketController::class, 'reply'])->whereNumber('ticket')->name('tickets.reply');
    });

    Route::put('/notifications', [NotificationPreferenceController::class, 'update'])->name('notifications.update');
});

// Browser push subscriptions for administrators (managed from Notification settings in the admin panel).
Route::middleware(['auth', 'throttle:20,1'])->prefix('admin/push-subscriptions')->name('admin.push-subscriptions.')->group(function (): void {
    Route::post('/', [PushSubscriptionController::class, 'store'])->name('store');
    Route::delete('/', [PushSubscriptionController::class, 'destroy'])->name('destroy');
});

// Previews of saved images in admin forms.
Route::get('/admin/stored-images/{path}', [PublicMediaController::class, 'adminPreview'])
    ->where('path', ImageUpload::PATH_PATTERN)
    ->middleware('auth')
    ->name('admin.stored-images.show');
