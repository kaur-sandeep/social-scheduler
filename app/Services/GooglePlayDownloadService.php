<?php

namespace App\Services;

use Google\Cloud\Storage\StorageClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

class GooglePlayDownloadService
{
    public function dailyDownloads(string $date): array
    {
        return $this->dailyDownloadsForDates([$date])[$date] ?? ['downloads' => null, 'status' => 'unavailable'];
    }

    /** Fetch a group of dates while downloading each monthly CSV at most once. */
    public function dailyDownloadsForDates(array $dates): array
    {
        $config = config('services.app_downloads.google_play');
        $unavailable = ['downloads' => null, 'status' => 'unavailable'];
        $results = array_fill_keys($dates, $unavailable);
        if (blank($config['service_account_json'] ?? null) || ! is_file($config['service_account_json'])) {
            Log::notice('Google Play download report unavailable: service account JSON is not configured or readable.');
            return $results;
        }
        if (blank($config['package_name'] ?? null) || blank($config['bucket'] ?? null)) {
            Log::notice('Google Play download report unavailable: package name or bucket is blank.');
            return $results;
        }

        try {
            $client = new StorageClient(['keyFilePath' => $config['service_account_json'], 'scopes' => [StorageClient::READ_ONLY_SCOPE]]);
            $bucket = $client->bucket($config['bucket']);
            $monthDates = [];
            foreach ($dates as $date) {
                foreach ([Carbon::parse($date), Carbon::parse($date)->subMonthNoOverflow()] as $month) {
                    $monthDates[$month->format('Ym')][] = $date;
                }
            }
            $checkedObjects = [];
            foreach ($monthDates as $yearMonth => $monthReportDates) {
                $objectName = sprintf('stats/installs/installs_%s_%s_overview.csv', $config['package_name'], $yearMonth);
                $object = $bucket->object($objectName);
                $exists = $object->exists();
                $checkedObjects[] = ['name' => $objectName, 'exists' => $exists];
                if (! $exists) continue;
                $raw = $object->downloadAsString();
                foreach (array_unique($monthReportDates) as $date) {
                    if ($results[$date]['downloads'] !== null) continue;
                    $result = $this->parseCsv($raw, $date);
                    if ($result['downloads'] !== null) $results[$date] = $result;
                }
            }
            Log::info('Google Play daily installs history checked.', [
                'report_dates' => $dates,
                'bucket' => $config['bucket'],
                'package_name' => $config['package_name'],
                'objects_checked' => $checkedObjects,
                'dates_with_data' => array_keys(array_filter($results, fn ($result) => $result['downloads'] !== null)),
            ]);
        } catch (Throwable $exception) {
            Log::warning('Google Play daily installs could not be retrieved.', [
                'report_dates' => $dates,
                'bucket' => $config['bucket'] ?? null,
                'error' => class_basename($exception),
                'error_code' => $exception->getCode(),
                'error_message' => $exception->getMessage(),
            ]);
        }
        return $results;
    }

    public function parseCsv(string $raw, string $date): array
    {
        if (str_starts_with($raw, "\xFF\xFE") || str_starts_with($raw, "\xFE\xFF")) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'UTF-16');
        } elseif (str_contains($raw, "\0")) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'UTF-16LE');
        } elseif (! mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'UTF-16LE');
        }
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $raw);
        rewind($stream);
        $headers = fgetcsv($stream);
        if (! is_array($headers)) return ['downloads' => null, 'status' => 'unavailable'];
        $headers = array_map(fn ($v) => mb_strtolower(trim((string) $v)), $headers);
        $dateIndex = array_search('date', $headers, true);
        $countIndex = array_search('daily user installs', $headers, true);
        if ($dateIndex === false || $countIndex === false) {
            fclose($stream);
            Log::warning('Google Play installs CSV did not contain the required Date and Daily User Installs columns.');
            return ['downloads' => null, 'status' => 'unavailable'];
        }
        while (($row = fgetcsv($stream)) !== false) {
            if (! isset($row[$dateIndex], $row[$countIndex]) || trim((string) $row[$dateIndex]) === '') continue;
            try { $rowDate = Carbon::parse(trim((string) $row[$dateIndex]))->toDateString(); }
            catch (Throwable) { continue; }
            if ($rowDate === $date && is_numeric(str_replace(',', '', (string) $row[$countIndex]))) {
                fclose($stream);
                return ['downloads' => (int) str_replace(',', '', (string) $row[$countIndex]), 'status' => 'available'];
            }
        }
        fclose($stream);
        Log::info('Google Play installs CSV has no numeric Daily User Installs value for the requested date.', ['report_date' => $date]);
        return ['downloads' => null, 'status' => 'unavailable'];
    }
}
