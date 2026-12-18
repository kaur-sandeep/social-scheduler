<?php

namespace Tests\Unit;

use App\Services\AppDownloadReportService;
use App\Services\AppStoreDownloadService;
use App\Services\GooglePlayDownloadService;
use Tests\TestCase;

class AppDownloadsTest extends TestCase
{
    public function test_google_play_csv_uses_daily_user_installs_for_requested_date(): void
    {
        $csv = "Date,Total User Installs,Daily User Installs\n2026-12-14,1200,16\n";
        $result = app(GooglePlayDownloadService::class)->parseCsv($csv, '2026-12-14');

        $this->assertSame(['downloads' => 16, 'status' => 'available'], $result);
    }

    public function test_google_play_csv_reports_missing_requested_date_as_unavailable(): void
    {
        $csv = "Date,Total User Installs,Daily User Installs\n2026-12-13,1200,16\n";
        $result = app(GooglePlayDownloadService::class)->parseCsv($csv, '2026-12-14');

        $this->assertSame(['downloads' => null, 'status' => 'unavailable'], $result);
    }

    public function test_google_play_csv_accepts_utf16_data(): void
    {
        $csv = mb_convert_encoding("Date,Daily User Installs\n2026-12-14,9\n", 'UTF-16LE', 'UTF-8');
        $result = app(GooglePlayDownloadService::class)->parseCsv($csv, '2026-12-14');

        $this->assertSame(9, $result['downloads']);
    }

    public function test_app_store_parses_and_sums_matching_download_rows_across_segments(): void
    {
        $service = app(AppStoreDownloadService::class);
        $segmentA = $service->parseReport("Date\tApp Apple Identifier\tDownload Type\tCounts\n2026-12-14\t12345\tFirst-Time Download\t3\n");
        $segmentB = $service->parseReport("Date\tApp Apple Identifier\tDownload Type\tCounts\n2026-12-14\t12345\tRedownload\t4\n");

        $this->assertSame(7, $service->countForDate(array_merge($segmentA, $segmentB), '2026-12-14', '12345'));
    }

    public function test_app_store_download_count_excludes_update_events(): void
    {
        $rows = app(AppStoreDownloadService::class)->parseReport("Date\tApp Apple Identifier\tDownload Type\tCounts\n2026-12-14\t12345\tFirst-Time Download\t3\n2026-12-14\t12345\tManual update\t20\n");

        $this->assertSame(3, app(AppStoreDownloadService::class)->countForDate($rows, '2026-12-14', '12345'));
    }

    public function test_missing_platform_credentials_produce_unavailable_without_fake_zero(): void
    {
        config(['services.app_downloads.google_play.service_account_json' => null]);
        config(['services.app_downloads.app_store' => []]);
        $result = app(AppDownloadReportService::class)->getDailyAppDownloads('2026-12-14');

        $this->assertNull($result['android']['downloads']);
        $this->assertNull($result['ios']['downloads']);
        $this->assertSame('unavailable', $result['android']['status']);
        $this->assertSame('unavailable', $result['ios']['status']);
    }

    public function test_combined_report_keeps_each_platform_value_and_date(): void
    {
        $date = '2026-12-15';
        $google = $this->createMock(GooglePlayDownloadService::class);
        $google->expects($this->once())->method('dailyDownloads')->with($date)->willReturn(['downloads' => 5, 'status' => 'available']);
        $apple = $this->createMock(AppStoreDownloadService::class);
        $apple->expects($this->once())->method('dailyDownloads')->with($date)->willReturn(['downloads' => null, 'status' => 'unavailable']);
        $result = (new AppDownloadReportService($google, $apple))->getDailyAppDownloads($date);

        $this->assertSame($date, $result['report_date']);
        $this->assertSame(5, $result['android']['downloads']);
        $this->assertSame('unavailable', $result['ios']['status']);
    }

    public function test_unavailable_platform_result_is_retried_instead_of_cached(): void
    {
        $date = '2026-12-16';
        $google = $this->createMock(GooglePlayDownloadService::class);
        $google->expects($this->exactly(2))->method('dailyDownloads')->with($date)
            ->willReturnOnConsecutiveCalls(
                ['downloads' => null, 'status' => 'unavailable'],
                ['downloads' => 8, 'status' => 'available'],
            );
        $apple = $this->createMock(AppStoreDownloadService::class);
        $apple->expects($this->exactly(2))->method('dailyDownloads')->with($date)
            ->willReturn(['downloads' => null, 'status' => 'unavailable']);
        $service = new AppDownloadReportService($google, $apple);

        $this->assertSame('unavailable', $service->getDailyAppDownloads($date)['android']['status']);
        $this->assertSame(8, $service->getDailyAppDownloads($date)['android']['downloads']);
    }
}
