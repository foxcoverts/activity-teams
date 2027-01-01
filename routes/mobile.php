<?php

declare(strict_types=1);

use App\Http\Controllers\Mobile\AcknowledgeBookingPersonContactController;
use App\Http\Controllers\Mobile\AddBookingDebriefAttendeeController;
use App\Http\Controllers\Mobile\BookingController;
use App\Http\Controllers\Mobile\BookingDebriefController;
use App\Http\Controllers\Mobile\BookingPersonController;
use App\Http\Controllers\Mobile\BookingRollcallController;
use App\Http\Controllers\Mobile\BookingsController;
use App\Http\Controllers\Mobile\CompleteBookingDebriefController;
use App\Http\Controllers\Mobile\ConfirmBookingAttendanceController;
use App\Http\Controllers\Mobile\Data\BookingController as BookingDataController;
use App\Http\Controllers\Mobile\Data\BookingPersonController as BookingPersonDataController;
use App\Http\Controllers\Mobile\Data\BookingsController as BookingsDataController;
use App\Http\Controllers\Mobile\Data\InboxController as InboxDataController;
use App\Http\Controllers\Mobile\Data\KeyController as KeyDataController;
use App\Http\Controllers\Mobile\Data\KeysController as KeysDataController;
use App\Http\Controllers\Mobile\Data\NewsController as NewsDataController;
use App\Http\Controllers\Mobile\Data\NewsPostController as NewsPostDataController;
use App\Http\Controllers\Mobile\Data\QualificationsController as QualificationsDataController;
use App\Http\Controllers\Mobile\Data\SyncPersonalDataAcknowledgementsController;
use App\Http\Controllers\Mobile\Data\TaskController as TaskDataController;
use App\Http\Controllers\Mobile\Data\TasksController as TasksDataController;
use App\Http\Controllers\Mobile\EmailBookingInviteController;
use App\Http\Controllers\Mobile\EmailTaskInviteController;
use App\Http\Controllers\Mobile\FullSiteController;
use App\Http\Controllers\Mobile\HomeController;
use App\Http\Controllers\Mobile\InboxController;
use App\Http\Controllers\Mobile\InboxNotificationController;
use App\Http\Controllers\Mobile\KeyController;
use App\Http\Controllers\Mobile\KeysController;
use App\Http\Controllers\Mobile\MoreAccountController;
use App\Http\Controllers\Mobile\MoreController;
use App\Http\Controllers\Mobile\MoreTeamsController;
use App\Http\Controllers\Mobile\NewsController;
use App\Http\Controllers\Mobile\NewsPostController;
use App\Http\Controllers\Mobile\OfflinePageController;
use App\Http\Controllers\Mobile\OfflineShellController;
use App\Http\Controllers\Mobile\OkController;
use App\Http\Controllers\Mobile\PassKeyController;
use App\Http\Controllers\Mobile\PostBookingCommentController;
use App\Http\Controllers\Mobile\PostTaskCommentController;
use App\Http\Controllers\Mobile\QualificationsController;
use App\Http\Controllers\Mobile\RemoveCommentController;
use App\Http\Controllers\Mobile\RespondToBookingController;
use App\Http\Controllers\Mobile\RespondToTaskController;
use App\Http\Controllers\Mobile\SettingsController;
use App\Http\Controllers\Mobile\StartTaskController;
use App\Http\Controllers\Mobile\TaskController;
use App\Http\Controllers\Mobile\TasksController;
use App\Http\Controllers\Mobile\ToggleTaskCompletionController;
use App\Http\Controllers\Mobile\UpdateCommentController;
use App\Http\Controllers\Mobile\WebManifestController;
use App\Http\Middleware\ClearStickyFullSite;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Documents the service worker caches must never carry a session, cookies or a CSRF token.
 */
$withoutSession = [
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    ShareErrorsFromSession::class,
    PreventRequestForgery::class,
];

Route::get('/m/offline', OfflineShellController::class)
    ->name('mobile.offline')
    ->withoutMiddleware($withoutSession);

Route::get('/offline.html', OfflinePageController::class)
    ->name('offline')
    ->withoutMiddleware($withoutSession);

Route::get('/site.webmanifest', WebManifestController::class)
    ->name('mobile.manifest')
    ->withoutMiddleware($withoutSession);

Route::middleware(['auth', ClearStickyFullSite::class])->prefix('m')->name('mobile.')->group(function (): void {
    Route::get('/', HomeController::class)->name('home');
    Route::get('/bookings', BookingsController::class)->name('bookings');
    Route::get('/bookings/{booking}', BookingController::class)->name('booking');
    Route::post('/bookings/{booking}/respond', RespondToBookingController::class)->name('booking.respond');
    Route::get('/bookings/{booking}/rollcall', BookingRollcallController::class)->name('booking.rollcall');
    Route::post('/bookings/{booking}/rollcall', ConfirmBookingAttendanceController::class)->name('booking.rollcall.store');
    Route::get('/bookings/{booking}/debrief', BookingDebriefController::class)->name('booking.debrief');
    Route::post('/bookings/{booking}/debrief/add-attendee', AddBookingDebriefAttendeeController::class)
        ->name('booking.debrief.add-attendee');
    Route::post('/bookings/{booking}/debrief', CompleteBookingDebriefController::class)->name('booking.debrief.store');
    Route::post('/bookings/{booking}/comments', PostBookingCommentController::class)->name('booking.comments.store');
    Route::post('/bookings/{booking}/email-invite', EmailBookingInviteController::class)->name('booking.email-invite');
    Route::post('/comments/{comment}', UpdateCommentController::class)->name('comments.update');
    Route::post('/comments/{comment}/remove', RemoveCommentController::class)->name('comments.remove')->withTrashed();
    Route::get('/bookings/{booking}/people/{user}', BookingPersonController::class)->name('booking.person');
    Route::post('/bookings/{booking}/people/{user}/acknowledge', AcknowledgeBookingPersonContactController::class)
        ->name('booking.person.acknowledge');
    Route::get('/inbox', InboxController::class)->name('inbox');
    Route::get('/inbox/{notification}', InboxNotificationController::class)->name('inbox.show');
    Route::get('/more', MoreController::class)->name('more');
    Route::get('/more/account', MoreAccountController::class)->name('more.account');
    Route::get('/more/teams', MoreTeamsController::class)->name('more.teams');
    Route::get('/tasks', TasksController::class)->name('tasks');
    Route::get('/tasks/{task}', TaskController::class)->name('task');
    Route::post('/tasks/{task}/respond', RespondToTaskController::class)->name('task.respond');
    Route::post('/tasks/{task}/complete', ToggleTaskCompletionController::class)->name('task.complete');
    Route::post('/tasks/{task}/start', StartTaskController::class)->name('task.start');
    Route::post('/tasks/{task}/comments', PostTaskCommentController::class)->name('task.comments.store');
    Route::post('/tasks/{task}/email-invite', EmailTaskInviteController::class)->name('task.email-invite');
    Route::get('/news', NewsController::class)->name('news');
    Route::get('/news/{team}/{newsPost}', NewsPostController::class)->name('news.show')->scopeBindings();
    Route::get('/qualifications', QualificationsController::class)->name('qualifications');
    Route::get('/keys', KeysController::class)->name('keys');
    Route::get('/keys/{key}', KeyController::class)->name('keys.show');
    Route::post('/keys/{key}/pass', PassKeyController::class)->name('keys.pass');
    Route::get('/settings', SettingsController::class)->name('settings');
    Route::get('/full-site', FullSiteController::class)->name('full-site');
    Route::get('/api/ok', OkController::class)->name('api.ok')->middleware('cache.headers:private;no_store');

    Route::prefix('data')->name('data.')->middleware('cache.headers:private;no_store')->group(function (): void {
        Route::get('/bookings', BookingsDataController::class)->name('bookings');
        Route::get('/bookings/{booking}', BookingDataController::class)->name('booking');
        Route::get('/bookings/{booking}/people/{user}', BookingPersonDataController::class)->name('booking.person');
        Route::post('/acknowledgements', SyncPersonalDataAcknowledgementsController::class)->name('acknowledgements');
        Route::get('/inbox', InboxDataController::class)->name('inbox');
        Route::get('/tasks', TasksDataController::class)->name('tasks');
        Route::get('/tasks/{task}', TaskDataController::class)->name('task');
        Route::get('/news', NewsDataController::class)->name('news');
        Route::get('/news/{team}/{newsPost}', NewsPostDataController::class)->name('news.show')->scopeBindings();
        Route::get('/qualifications', QualificationsDataController::class)->name('qualifications');
        Route::get('/keys', KeysDataController::class)->name('keys');
        Route::get('/keys/{key}', KeyDataController::class)->name('keys.show');
    });
});
