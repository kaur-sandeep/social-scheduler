<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class AppDownloadReportService
{
    public function __construct(private GooglePlayDownloadService $googlePlay, private AppStoreDownloadService $appStore) {}

    public function googlePlayDiagnostics(): array
    {
        return $this->googlePlay->diagnostics();
    }

    public function getDailyAppDownloads(string $date): array
    {
        $android = $this->platformDownloads('android', $date, fn () => $this->googlePlay->dailyDownloads($date));
        $ios = $this->platformDownloads('ios', $date, fn () => $this->appStore->dailyDownloads($date));

        return [
            'android' => $android,
            'android_active_device_installs' => $this->googlePlay->activeDeviceInstalls(),
            'ios' => $ios,
            'report_date' => $date,
        ];
    }

    /** Return per-day platform counts ending on the supplied report date. */
    public function getRecentDailyAppDownloads(string $endDate, int $days = 10): array
    {
        $dates = collect(range(0, max(0, $days - 1)))
            ->map(fn ($offset) => Carbon::parse($endDate)->subDays($offset)->toDateString())
            ->all();
        $android = $this->fetchHistory('android', $dates, fn (array $missing) => $this->googlePlay->dailyDownloadsForDates($missing));
        $ios = $this->fetchHistory('ios', $dates, fn (array $missing) => $this->appStore->dailyDownloadsForDates($missing));

        return array_map(fn ($date) => [
            'date' => $date,
            'android' => $android[$date] ?? ['downloads' => null, 'status' => 'unavailable'],
            'ios' => $ios[$date] ?? ['downloads' => null, 'status' => 'unavailable'],
        ], $dates);
    }

    private function fetchHistory(string $platform, array $dates, callable $fetch): array
    {
        $results = [];
        $missing = [];
        foreach ($dates as $date) {
            $cached = Cache::get('daily-app-downloads:'.$platform.':'.$date);
            if (is_array($cached)) $results[$date] = $cached;
            else $missing[] = $date;
        }

        if ($missing !== []) {
            foreach ($fetch($missing) as $date => $result) {
                $results[$date] = $result;
                if (($result['status'] ?? null) === 'available') {
                    Cache::put('daily-app-downloads:'.$platform.':'.$date, $result, now()->addHours(6));
                }
            }
        }

        return $results;
    }

    private function platformDownloads(string $platform, string $date, callable $fetch): array
    {
        $key = 'daily-app-downloads:'.$platform.':'.$date;
        $cached = Cache::get($key);
        if (is_array($cached)) return $cached;

        $result = $fetch();
        // Store successful values only; delayed reports and configuration fixes
        // should be retried on the next report instead of remaining stale.
        if (($result['status'] ?? null) === 'available') {
            Cache::put($key, $result, now()->addHours(6));
        }

        return $result;
    }
}
