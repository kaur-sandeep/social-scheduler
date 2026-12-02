<?php

namespace App\Services;

use App\Models\OnlineReviewTracking;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class OnlineReviewTrackingSummary
{
    public function forDate(string $date, ?int $userId = null): Collection
    {
        $timezone = config('social_reports.timezone', 'Asia/Kolkata');
        $day = Carbon::parse($date, $timezone)->toDateString();
        $weekStart = Carbon::parse($day, $timezone)->subDays(6)->toDateString();

        return OnlineReviewTracking::query()
            ->with('project')
            ->when($userId, fn ($query) => $query->whereHas('project', fn ($projectQuery) => $projectQuery->where('user_id', $userId)))
            ->withSum('days as total_reviews_added', 'reviews_added')
            ->withSum(['days as reviews_added_today' => fn ($query) => $query->whereDate('report_date', $day)], 'reviews_added')
            ->withSum(['days as reviews_added_last_7_days' => fn ($query) => $query->whereDate('report_date', '>=', $weekStart)->whereDate('report_date', '<=', $day)], 'reviews_added')
            ->orderBy('project_id')
            ->orderBy('account_type')
            ->get()
            ->each(function (OnlineReviewTracking $tracking): void {
                $tracking->total_reviews = $tracking->initial_total_reviews + (int) ($tracking->total_reviews_added ?? 0);
                $tracking->reviews_added_today = (int) ($tracking->reviews_added_today ?? 0);
                $tracking->reviews_added_last_7_days = (int) ($tracking->reviews_added_last_7_days ?? 0);
            });
    }
}
