<?php

namespace App\Services;

use Google\Cloud\Storage\StorageClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

class GooglePlayDownloadService
{
    private array $diagnostics = [];

    public function diagnostics(): array
    {
        return $this->diagnostics;
    }

    public function dailyDownloads(string $date): array
    {
        return $this->dailyDownloadsForDates([$date])[$date] ?? ['downloads' => null, 'status' => 'unavailable'];
    }

    /** Read the latest active device installs snapshot from available monthly reports. */
    public function activeDeviceInstalls(): array
    {
        $this->diagnostics = [];
        $config = config('services.app_downloads.google_play');
        if (blank($config['service_account_json'] ?? null) || ! is_file($config['service_account_json'])
            || blank($config['package_name'] ?? null) || blank($config['bucket'] ?? null)) {
            $this->diagnostics[] = ['status' => 'configuration error', 'message' => 'Google Play credentials, package name, or bucket are missing.'];
            return ['downloads' => null, 'status' => 'unavailable'];
        }

        try {
            $client = new StorageClient(['keyFilePath' => $config['service_account_json'], 'scopes' => [StorageClient::READ_ONLY_SCOPE]]);
            $bucket = $client->bucket($config['bucket']);
            $prefix = sprintf('stats/installs/installs_%s_', $config['package_name']);
            $latest = null;
            $matchedReports = 0;

            foreach ($bucket->objects(['prefix' => $prefix]) as $object) {
                if (! preg_match('/^'.preg_quote($prefix, '/').'\d{6}_overview\.csv$/', $object->name())) continue;
                $matchedReports++;
                $candidate = $this->latestActiveDeviceInstallsCsv($object->downloadAsString(), $object->name());
                if ($candidate !== null && ($latest === null || $candidate['date'] > $latest['date'])) $latest = $candidate;
            }

            $this->diagnostics[] = [
                'status' => $latest !== null ? 'active device installs found' : 'active device installs missing',
                'bucket' => $config['bucket'],
                'reports_found' => $matchedReports,
                'report_date' => $latest['date'] ?? null,
                'message' => $latest === null ? 'No overview report row had a numeric Active Device Installs value.' : null,
            ];

            return $latest !== null
                ? ['downloads' => $latest['count'], 'report_date' => $latest['date'], 'status' => 'available']
                : ['downloads' => null, 'status' => 'unavailable'];
        } catch (Throwable $exception) {
            $this->diagnostics[] = ['status' => 'request failed', 'message' => $exception->getMessage()];
            Log::warning('Google Play current user installs could not be retrieved.', [
                'error' => class_basename($exception),
                'error_message' => $exception->getMessage(),
            ]);

            return ['downloads' => null, 'status' => 'unavailable'];
        }
    }

    private function latestActiveDeviceInstallsCsv(string $raw, string $objectName): ?array
    {
        if (str_starts_with($raw, "\xFF\xFE") || str_starts_with($raw, "\xFE\xFF")) $raw = mb_convert_encoding($raw, 'UTF-8', 'UTF-16');
        elseif (str_contains($raw, "\0") || ! mb_check_encoding($raw, 'UTF-8')) $raw = mb_convert_encoding($raw, 'UTF-8', 'UTF-16LE');
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $raw);
        rewind($stream);
        $headers = fgetcsv($stream);
        if (! is_array($headers)) { fclose($stream); return null; }
        $headers = array_map(fn ($value) => mb_strtolower(trim((string) $value)), $headers);
        $dateIndex = array_search('date', $headers, true);
        $countIndex = array_search('active device installs', $headers, true);
        if ($dateIndex === false || $countIndex === false) {
            $this->diagnostics[] = [
                'status' => 'required CSV column missing',
                'object' => $objectName,
                'headers' => $headers,
                'message' => 'Expected Date and Active Device Installs. CSV headers: '.implode(' | ', $headers),
            ];
            fclose($stream);
            return null;
        }
        $latest = null;
        while (($row = fgetcsv($stream)) !== false) {
            if (! isset($row[$dateIndex]) || trim((string) $row[$dateIndex]) === '') continue;
            try { $date = Carbon::parse(trim((string) $row[$dateIndex]))->toDateString(); } catch (Throwable) { continue; }
            $count = str_replace(',', '', (string) ($row[$countIndex] ?? ''));
            if (is_numeric($count) && ($latest === null || $date > $latest['date'])) $latest = ['date' => $date, 'count' => (int) $count];
        }
        fclose($stream);
        return $latest;
    }

    /** Fetch a group of dates while downloading each monthly CSV at most once. */
    public function dailyDownloadsForDates(array $dates): array
    {
        $this->diagnostics = [];
        $config = config('services.app_downloads.google_play');
        $serviceAccountEmail = $this->serviceAccountEmail($config['service_account_json'] ?? null);
        $unavailable = ['downloads' => null, 'status' => 'unavailable'];
        $results = array_fill_keys($dates, $unavailable);
        if (blank($config['service_account_json'] ?? null) || ! is_file($config['service_account_json'])) {
            $this->diagnostics[] = ['status' => 'configuration error', 'service_account_email' => $serviceAccountEmail, 'message' => 'Service account JSON is missing or unreadable.'];
            Log::notice('Google Play download report unavailable: service account JSON is not configured or readable.');
            return $results;
        }
        if (blank($config['package_name'] ?? null) || blank($config['bucket'] ?? null)) {
            $this->diagnostics[] = ['status' => 'configuration error', 'message' => 'Package name or bucket is blank.'];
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
            $objectName = null;
            foreach ($monthDates as $yearMonth => $monthReportDates) {
                $objectName = sprintf('stats/installs/installs_%s_%s_overview.csv', $config['package_name'], $yearMonth);
                $object = $bucket->object($objectName);
                $exists = $object->exists();
                $checkedObjects[] = ['name' => $objectName, 'exists' => $exists];
                $this->diagnostics[] = [
                    'status' => $exists ? 'object found' : 'object not found',
                    'service_account_email' => $serviceAccountEmail,
                    'bucket' => $config['bucket'],
                    'object' => $objectName,
                    'uri' => 'gs://'.$config['bucket'].'/'.$objectName,
                ];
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
            $cause = method_exists($exception, 'getServiceException') ? $exception->getServiceException() : $exception->getPrevious();
            $reason = method_exists($exception, 'getReason') ? $exception->getReason() : null;
            $metadata = method_exists($exception, 'getMetadata') ? $exception->getMetadata() : [];
            $apiResponse = $this->googleApiErrorResponse($exception);
            $reason = $reason ?: data_get($apiResponse, 'errors.0.reason');
            $this->diagnostics[] = [
                'status' => 'request failed',
                'service_account_email' => $serviceAccountEmail,
                'bucket' => $config['bucket'] ?? null,
                'object' => $objectName ?? null,
                'uri' => isset($objectName, $config['bucket']) ? 'gs://'.$config['bucket'].'/'.$objectName : null,
                'exception' => class_basename($exception),
                'code' => $exception->getCode(),
                'message' => $exception->getMessage() ?: (data_get($apiResponse, 'message') ?: ($cause?->getMessage() ?: 'The Google client returned no error message.')),
                'reason' => $reason ?: null,
                'metadata' => is_array($metadata) ? $metadata : [],
                'api_response' => $apiResponse,
            ];
            Log::warning('Google Play daily installs could not be retrieved.', [
                'report_dates' => $dates,
                'bucket' => $config['bucket'] ?? null,
                'service_account_email' => $serviceAccountEmail,
                'error' => class_basename($exception),
                'error_code' => $exception->getCode(),
                'error_message' => $exception->getMessage(),
                'error_reason' => $reason ?: null,
                'service_error_message' => $cause?->getMessage(),
                'error_metadata' => is_array($metadata) ? $metadata : [],
                'api_response' => $apiResponse,
                'object' => $objectName,
            ]);
        }
        return $results;
    }

    private function serviceAccountEmail(?string $path): ?string
    {
        if (! is_string($path) || ! is_readable($path)) return null;

        $credentials = json_decode((string) file_get_contents($path), true);
        $email = is_array($credentials) ? ($credentials['client_email'] ?? null) : null;

        return is_string($email) ? $email : null;
    }

    private function googleApiErrorResponse(Throwable $exception): array
    {
        $pending = [$exception];
        $seen = [];
        while ($pending !== []) {
            $current = array_shift($pending);
            if (isset($seen[spl_object_id($current)])) continue;
            $seen[spl_object_id($current)] = true;

            if (method_exists($current, 'getResponse') && ($response = $current->getResponse())) {
                $status = method_exists($response, 'getStatusCode') ? $response->getStatusCode() : null;
                $body = method_exists($response, 'getBody') ? (string) $response->getBody() : '';
                $decoded = json_decode($body, true);
                $error = is_array($decoded) ? data_get($decoded, 'error', []) : [];
                if (is_array($error)) {
                    return [
                        'http_status' => $status,
                        'message' => data_get($error, 'message'),
                        'status' => data_get($error, 'status'),
                        'errors' => collect(data_get($error, 'errors', []))->map(fn ($item) => [
                            'reason' => data_get($item, 'reason'),
                            'message' => data_get($item, 'message'),
                            'domain' => data_get($item, 'domain'),
                        ])->all(),
                    ];
                }
            }

            if ($current->getPrevious()) $pending[] = $current->getPrevious();
            if (method_exists($current, 'getServiceException') && $current->getServiceException() instanceof Throwable) {
                $pending[] = $current->getServiceException();
            }
        }

        return [];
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
