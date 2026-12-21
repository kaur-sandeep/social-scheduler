<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AppDownloadReportService;
use App\Services\GooglePlayDownloadService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class AppDownloadController extends Controller
{
    public function index(Request $request, AppDownloadReportService $downloads, GooglePlayDownloadService $googlePlay): View
    {
        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $timezone = config('social_reports.timezone', 'Asia/Kolkata');
        $endDate = $validated['date'] ?? now($timezone)->toDateString();
        $history = $downloads->getRecentDailyAppDownloads($endDate, 10);
        $androidAvailableDays = collect($history)->filter(fn ($day) => data_get($day, 'android.status') === 'available');
        $iosAvailableDays = collect($history)->filter(fn ($day) => data_get($day, 'ios.status') === 'available');

        return view('app-downloads.index', [
            'endDate' => $endDate,
            'startDate' => Carbon::parse($endDate, $timezone)->subDays(9)->toDateString(),
            'history' => $history,
            'androidLifetimeTotal' => $googlePlay->activeDeviceInstalls(),
            'androidTotal' => $androidAvailableDays->sum(fn ($day) => (int) data_get($day, 'android.downloads')),
            'androidAvailableCount' => $androidAvailableDays->count(),
            'iosTotal' => $iosAvailableDays->sum(fn ($day) => (int) data_get($day, 'ios.downloads')),
            'iosAvailableCount' => $iosAvailableDays->count(),
            'googlePlayDiagnostics' => $request->user()->is_admin ? $googlePlay->diagnostics() : [],
        ]);
    }
}
