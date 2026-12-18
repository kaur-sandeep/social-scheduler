<?php

namespace App\Services;

use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class AppStoreDownloadService
{
    private const API = 'https://api.appstoreconnect.apple.com/v1';

    public function dailyDownloads(string $date): array
    {
        return $this->dailyDownloadsForDates([$date])[$date] ?? ['downloads' => null, 'status' => 'unavailable'];
    }

    /** Fetch one analytics report set and count every requested day from it. */
    public function dailyDownloadsForDates(array $dates): array
    {
        $config = config('services.app_downloads.app_store');
        $unavailable = ['downloads' => null, 'status' => 'unavailable'];
        $results = array_fill_keys($dates, $unavailable);
        $keyPath = $config['private_key_path'] ?? null;
        if (blank($config['issuer_id'] ?? null) || blank($config['key_id'] ?? null) || blank($config['app_id'] ?? null) || blank($keyPath) || ! is_readable($keyPath)) {
            Log::notice('App Store downloads unavailable: App Store Connect API credentials are incomplete or unreadable.');
            return $results;
        }

        try {
            $token = JWT::encode(['iss' => $config['issuer_id'], 'iat' => time(), 'exp' => time() + 900, 'aud' => 'appstoreconnect-v1'], file_get_contents($keyPath), 'ES256', $config['key_id'], ['typ' => 'JWT', 'kid' => $config['key_id']]);
            $client = Http::withToken($token)->acceptJson()->timeout(30);
            $requests = $client->get(self::API.'/apps/'.$config['app_id'].'/analyticsReportRequests', ['filter[accessType]' => 'ONGOING'])->throw()->json('data', []);
            $request = collect($requests)->first(fn ($item) => data_get($item, 'attributes.accessType') === 'ONGOING');
            if (! $request) {
                $created = $client->post(self::API.'/analyticsReportRequests', ['data' => ['type' => 'analyticsReportRequests', 'attributes' => ['accessType' => 'ONGOING'], 'relationships' => ['app' => ['data' => ['type' => 'apps', 'id' => $config['app_id']]]]]]);
                if (! $created->successful()) {
                    Log::warning('App Store analytics report request could not be created; check API key role and permissions.', ['status' => $created->status()]);
                    return $unavailable;
                }
                $request = $created->json('data');
            }
            $reports = $client->get(self::API.'/analyticsReportRequests/'.$request['id'].'/reports', ['limit' => 200])->throw()->json('data', []);
            $report = collect($reports)->first(fn ($item) => str_contains(mb_strtolower(data_get($item, 'attributes.name', '')), 'app downloads'));
                if (! $report) return $results;

            $instances = $client->get(self::API.'/analyticsReports/'.$report['id'].'/instances', ['filter[granularity]' => 'DAILY', 'limit' => 200])->throw()->json('data', []);
            $instances = collect($instances)->sortByDesc(fn ($item) => data_get($item, 'attributes.processingDate', ''))->values();
            foreach ($instances as $instance) {
                $segments = $client->get(self::API.'/analyticsReportInstances/'.$instance['id'].'/segments', ['limit' => 200])->throw()->json('data', []);
                $rows = [];
                foreach ($segments as $segment) {
                    $url = data_get($segment, 'attributes.url');
                    if (! $url) continue;
                    $response = Http::timeout(60)->get($url);
                    if (! $response->successful()) throw new \RuntimeException('App Store report segment download failed.');
                    $text = gzdecode($response->body());
                    if ($text === false) throw new \RuntimeException('App Store report segment was not valid gzip data.');
                    $rows = array_merge($rows, $this->parseReport($text));
                }
                foreach ($dates as $date) {
                    if ($results[$date]['downloads'] !== null) continue;
                    $count = $this->countForDate($rows, $date, (string) $config['app_id']);
                    if ($count !== null) $results[$date] = ['downloads' => $count, 'status' => 'available'];
                }
            }
        } catch (Throwable $exception) {
            Log::warning('App Store daily downloads could not be retrieved.', ['report_dates' => $dates, 'error' => class_basename($exception)]);
        }
        return $results;
    }

    public function parseReport(string $text): array
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $text);
        rewind($stream);
        $headers = fgetcsv($stream, 0, "\t");
        if (! is_array($headers)) { fclose($stream); return []; }
        $headers = array_map(fn ($value) => mb_strtolower(trim((string) $value)), $headers);
        $rows = [];
        while (($values = fgetcsv($stream, 0, "\t")) !== false) {
            if (count($values) !== count($headers)) continue;
            $rows[] = array_combine($headers, $values);
        }
        fclose($stream);
        return $rows;
    }

    public function countForDate(array $rows, string $date, string $appId): ?int
    {
        $matches = array_filter($rows, fn ($row) =>
            ($row['date'] ?? null) === $date
            && (string) ($row['app apple identifier'] ?? '') === $appId
            && in_array(mb_strtolower(trim((string) ($row['download type'] ?? ''))), ['first-time download', 'redownload'], true)
            && is_numeric($row['counts'] ?? null)
        );
        if ($matches === []) return null;
        return array_sum(array_map(fn ($row) => (int) $row['counts'], $matches));
    }
}
