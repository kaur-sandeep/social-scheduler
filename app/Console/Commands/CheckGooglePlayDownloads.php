<?php

namespace App\Console\Commands;

use App\Services\GooglePlayDownloadService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

class CheckGooglePlayDownloads extends Command
{
    protected $signature = 'app-downloads:check-android {date? : Reporting date in YYYY-MM-DD format}';
    protected $description = 'Check Google Play daily installs for a date without sending the daily report';

    public function handle(GooglePlayDownloadService $downloads): int
    {
        try {
            $date = $this->argument('date')
                ? Carbon::parse($this->argument('date'))->toDateString()
                : now(config('social_reports.timezone', 'Asia/Kolkata'))->toDateString();
        } catch (Throwable) {
            $this->error('Provide a valid date in YYYY-MM-DD format.');
            return self::FAILURE;
        }

        $config = config('services.app_downloads.google_play');
        $path = $config['service_account_json'] ?? null;
        $this->line('Report date: '.$date);
        $this->line('Package: '.($config['package_name'] ?? '(blank)'));
        $this->line('Bucket: '.($config['bucket'] ?? '(blank)'));
        $this->line('Service account file: '.(filled($path) && is_file($path) && is_readable($path) ? 'readable' : 'missing or unreadable'));

        $result = $downloads->dailyDownloads($date);
        if (($result['status'] ?? null) !== 'available') {
            $this->warn('Android downloads: Unavailable. Check the Google Play entries in storage/logs/laravel.log.');
            return self::FAILURE;
        }

        $this->info('Android daily user installs: '.number_format((int) $result['downloads']));
        return self::SUCCESS;
    }
}
