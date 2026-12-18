<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AppDownloadReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class AppDownloadController extends Controller
{
    public function index(Request $request, AppDownloadReportService $downloads): View
    {
        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $timezone = config('social_reports.timezone', 'Asia/Kolkata');
        $endDate = $validated['date'] ?? now($timezone)->toDateString();

        return view('app-downloads.index', [
            'endDate' => $endDate,
            'startDate' => Carbon::parse($endDate, $timezone)->subDays(9)->toDateString(),
            'history' => $downloads->getRecentDailyAppDownloads($endDate, 10),
        ]);
    }
}
