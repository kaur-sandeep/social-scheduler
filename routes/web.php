<?php

use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\CalendarController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\LogController;
use App\Http\Controllers\Admin\PostController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\FacebookController;
use App\Http\Controllers\InstagramController;
use App\Http\Controllers\YouTubeController;
use App\Http\Controllers\LinkedInController;
use App\Http\Controllers\TwitterController;
use App\Http\Controllers\PinterestController;
use App\Http\Controllers\TikTokController;
use App\Http\Controllers\Admin\ProjectSettingsController;
use App\Http\Controllers\Admin\PostImportController;
use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\CommentReportController;
use App\Http\Controllers\Admin\OnlineReviewTrackingController;
use App\Http\Controllers\Admin\GoogleAnalyticsController;
use App\Http\Controllers\Admin\AppDownloadController;
use App\Http\Controllers\WhatsAppWebhookController;

Route::get('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify'])->name('whatsapp.webhook.verify');
Route::post('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'receive'])->name('whatsapp.webhook.receive');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->name('login.store');
});
// Route::get('/', function () {
//     return redirect()->route('login');
// });
Route::get('/', function () {
    return view('home');
})->name('home');

Route::get('/terms-and-conditions', function () {
    return view('legal.terms');
})->name('terms');

Route::get('/privacy-policy', function () {
    return view('legal.privacy');
})->name('privacy');
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/calendar', [CalendarController::class, 'index'])->name('calendar.index');
    Route::get('/calendar/events', [CalendarController::class, 'events'])->name('calendar.events');

    Route::get('/accounts', [AccountController::class, 'index'])->name('accounts.index');
    Route::get('/accounts/{page}/analytics/{platform}', [AnalyticsController::class, 'show'])->name('accounts.analytics');
    Route::get('/facebook/login', [FacebookController::class, 'redirect'])->name('facebook.redirect');
    Route::get('/facebook/callback', [FacebookController::class, 'callback'])->name('facebook.callback');
    Route::post('/facebook/accounts/{account}/disconnect', [FacebookController::class, 'disconnect'])->name('facebook.disconnect');
    Route::get('/instagram/login', [InstagramController::class, 'redirect'])->name('instagram.redirect');
    Route::get('/instagram/callback', [InstagramController::class, 'callback'])->name('instagram.callback');
    Route::post('/instagram/accounts/{account}/disconnect', [InstagramController::class, 'disconnect'])->name('instagram.disconnect');
    Route::get('/youtube/login', [YouTubeController::class, 'redirect'])->name('youtube.redirect');
    Route::get('/youtube/callback', [YouTubeController::class, 'callback'])->name('youtube.callback');
    Route::post('/youtube/accounts/{account}/disconnect', [YouTubeController::class, 'disconnect'])->name('youtube.disconnect');
    Route::get('/linkedin/login', [LinkedInController::class, 'redirect'])->name('linkedin.redirect');
    Route::get('/linkedin/callback', [LinkedInController::class, 'callback'])->name('linkedin.callback');
    Route::post('/linkedin/accounts/{account}/disconnect', [LinkedInController::class, 'disconnect'])->name('linkedin.disconnect');
    Route::get('/twitter/login', [TwitterController::class, 'redirect'])->name('twitter.redirect');
    Route::get('/twitter/callback', [TwitterController::class, 'callback'])->name('twitter.callback');
    Route::post('/twitter/accounts/{account}/disconnect', [TwitterController::class, 'disconnect'])->name('twitter.disconnect');
    Route::get('/pinterest/login', [PinterestController::class, 'redirect'])->name('pinterest.redirect');
    Route::get('/pinterest/callback', [PinterestController::class, 'callback'])->name('pinterest.callback');
    Route::post('/pinterest/accounts/{account}/disconnect', [PinterestController::class, 'disconnect'])->name('pinterest.disconnect');
    Route::get('/tiktok/login', [TikTokController::class, 'redirect'])->name('tiktok.redirect');
    Route::get('/tiktok/callback', [TikTokController::class, 'callback'])->name('tiktok.callback');
    Route::post('/tiktok/accounts/{account}/disconnect', [TikTokController::class, 'disconnect'])->name('tiktok.disconnect');

    Route::get('/posts/review', [PostController::class, 'review'])->name('posts.review');
    Route::post('/posts/review/publish', [PostController::class, 'confirmPublish'])->name('posts.review.publish');
    Route::resource('posts', PostController::class)->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);
    Route::post('/posts/{post}/metrics/refresh', [PostController::class, 'refreshMetrics'])->name('posts.metrics.refresh');
    Route::get('/posts/deleted', [PostController::class, 'deleted'])->name('posts.deleted');
    Route::patch('/posts/{post}/restore', [PostController::class, 'restore'])->name('posts.restore');
    Route::delete('/posts/{post}/permanent', [PostController::class, 'forceDestroy'])->name('posts.force-destroy');
    Route::get('/posts/pages', [PostController::class, 'pages'])->name('posts.pages');
    Route::patch('/posts/{post}/move', [PostController::class, 'move'])->name('posts.move');
    Route::get('/posts/import', [PostImportController::class, 'index'])->name('posts.imports.index');
    Route::post('/posts/import', [PostImportController::class, 'store'])->name('posts.imports.store');
    Route::get('/posts/import/template', [PostImportController::class, 'template'])->name('posts.imports.template');
    Route::get('/posts/import/{import}/progress', [PostImportController::class, 'progress'])->name('posts.imports.progress');
    Route::get('/posts/import/{import}/errors', [PostImportController::class, 'errors'])->name('posts.imports.errors');

    Route::get('/logs', [LogController::class, 'index'])->name('logs.index');
    Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics.index');
    Route::get('/app-downloads', [AppDownloadController::class, 'index'])->name('app-downloads.index');
    Route::get('/comment-reports', [CommentReportController::class, 'index'])->name('comment-reports.index');
    Route::post('/comment-reports', [CommentReportController::class, 'store'])->name('comment-reports.store');
    Route::get('/comment-reports/{commentReport}/edit', [CommentReportController::class, 'edit'])->name('comment-reports.edit');
    Route::put('/comment-reports/{commentReport}', [CommentReportController::class, 'update'])->name('comment-reports.update');
    Route::delete('/comment-reports/{commentReport}', [CommentReportController::class, 'destroy'])->name('comment-reports.destroy');
    Route::get('/online-reviews', [OnlineReviewTrackingController::class, 'index'])->name('online-reviews.index');
    Route::get('/online-reviews/lookup', [OnlineReviewTrackingController::class, 'lookup'])->name('online-reviews.lookup');
    Route::post('/online-reviews', [OnlineReviewTrackingController::class, 'store'])->name('online-reviews.store');
    Route::get('/online-reviews/{tracking}/history', [OnlineReviewTrackingController::class, 'history'])->name('online-reviews.history');
    Route::put('/online-reviews/{tracking}/history/{day}', [OnlineReviewTrackingController::class, 'updateDay'])->name('online-reviews.history.update');
    Route::post('/admin/analytics/send-test-report', [AnalyticsController::class, 'sendTestReport'])->name('analytics.send-test-report');
    Route::post('/analytics-overview/send-whatsapp-test', [AnalyticsController::class, 'sendWhatsAppTest'])->name('analytics.send-whatsapp-test');
    Route::get('/analytics-overview/whatsapp-test/{message}', [AnalyticsController::class, 'whatsappTestStatus'])->name('analytics.whatsapp-test-status');
    Route::post('/analytics-overview/send-whatsapp-template-test', [AnalyticsController::class, 'sendWhatsAppTemplateTest'])->name('analytics.send-whatsapp-template-test');
    Route::post('/analytics-overview/send-whatsapp-report-test', [AnalyticsController::class, 'sendWhatsAppReportTest'])->name('analytics.send-whatsapp-report-test');
    Route::post('/analytics-overview/send-textbee-report-test', [AnalyticsController::class, 'sendTextBeeReportTest'])->name('analytics.send-textbee-report-test');
    Route::view('/media-library', 'media.index')->name('media.index');
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::get('/project-settings', [ProjectSettingsController::class, 'index'])->name('project-settings.index');
    Route::prefix('/admin/integrations/google-analytics')->name('google-analytics.')->group(function (): void {
        Route::get('/', [GoogleAnalyticsController::class, 'index'])->name('index');
        Route::get('/connect', [GoogleAnalyticsController::class, 'connect'])->name('connect');
        Route::get('/callback', [GoogleAnalyticsController::class, 'callback'])->name('callback');
        Route::get('/accounts/{account}/reconnect', [GoogleAnalyticsController::class, 'reconnect'])->name('reconnect');
        Route::post('/accounts/{account}/refresh', [GoogleAnalyticsController::class, 'refresh'])->name('refresh');
        Route::delete('/accounts/{account}', [GoogleAnalyticsController::class, 'disconnect'])->name('disconnect');
        Route::put('/properties/{property}/assignment', [GoogleAnalyticsController::class, 'assign'])->name('assign');
        Route::post('/properties/{property}/test', [GoogleAnalyticsController::class, 'test'])->name('test');
    });
    Route::post('/project-settings/projects', [ProjectSettingsController::class, 'store'])->name('project-settings.store');
    Route::put('/project-settings/{project}', [ProjectSettingsController::class, 'update'])->name('project-settings.update');
    Route::delete('/project-settings/{project}', [ProjectSettingsController::class, 'destroy'])->name('project-settings.destroy');
    Route::patch('/project-settings/{project}/restore', [ProjectSettingsController::class, 'restore'])->name('project-settings.restore');
    Route::delete('/project-settings/{project}/permanent', [ProjectSettingsController::class, 'forceDestroy'])->name('project-settings.force-destroy');
    Route::post(
    '/posts/imports/ai/generate',
    [PostImportController::class, 'generateAiBulkPosts']
)->name('posts.imports.ai.generate');
});
