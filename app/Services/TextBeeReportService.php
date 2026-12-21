<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class TextBeeReportService
{
    public function isConfigured(): bool
    {
        return (bool) config('services.textbee.enabled')
            && filled(config('services.textbee.api_key'))
            && is_array(config('services.textbee.recipients'))
            && config('services.textbee.recipients') !== [];
    }

    /** Send the report's dynamic values in one TextBee request to all configured recipients. */
    public function send(array $report): void
    {
        $recipients = config('services.textbee.recipients', []);
        if (! $this->isConfigured()) {
            throw new RuntimeException('TextBee is not configured. Set TEXTBEE_ENABLED, TEXTBEE_API_KEY, and TEXTBEE_RECIPIENTS.');
        }

        foreach ($recipients as $recipient) {
            if (! is_string($recipient) || ! preg_match('/^\+[1-9][0-9]{7,14}$/', $recipient)) {
                throw new RuntimeException('Each TextBee recipient must be an international phone number with 8 to 15 digits.');
            }
        }

        $response = Http::acceptJson()
            ->asJson()
            ->withHeaders(['x-api-key' => (string) config('services.textbee.api_key')])
            ->connectTimeout(5)
            ->timeout(max(1, (int) config('services.textbee.timeout', 30)))
            ->post('https://api.textbee.dev/api/v1/gateway/send-sms', [
                'recipients' => array_values($recipients),
                'message' => $this->format($report),
            ]);

        if (! $response->successful()) {
            Log::error('TextBee report request failed.', [
                'report_date' => $report['report_date'] ?? null,
                'recipients' => array_map($this->maskRecipient(...), $recipients),
                'http_status' => $response->status(),
                'timestamp' => now()->toIso8601String(),
            ]);

            throw new RuntimeException('TextBee did not accept the report request (HTTP '.$response->status().').');
        }

        Log::info('TextBee accepted the daily report request.', [
            'report_date' => $report['report_date'] ?? null,
            'recipients' => array_map($this->maskRecipient(...), $recipients),
            'http_status' => $response->status(),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function format(array $report): string
    {
        $displayAmount = static fn (mixed $value): string => is_numeric($value)
            ? '$'.number_format((float) $value, 2)
            : 'Unavailable';
        $displayCount = static fn (mixed $value): string => is_numeric($value)
            ? number_format((float) $value)
            : 'Unavailable';
        $specificTraffic = collect(data_get($report, 'specific_url_traffic.entries', []))->keyBy('name');
        $specificCount = static function (string $name, string $period) use ($specificTraffic, $displayCount): string {
            $entry = $specificTraffic->get($name);
            if (! is_array($entry) || isset($entry['errors'][$period])) {
                return 'Unavailable';
            }

            return $displayCount(data_get($entry, 'sessions.'.$period));
        };
        $reportDate = data_get($report, 'report_date');
        $formattedDate = is_string($reportDate) && strtotime($reportDate) !== false
            ? date('m-d-Y', strtotime($reportDate))
            : now()->format('m-d-Y');

        return implode("\n", [
            'Daily Social Media Performance Report - '.$formattedDate,
            '',
            'SALES:',
            'The Tourist Point Sales: '.$displayAmount(data_get($report, 'shopify_sales.total_sales')),
            'Wheels Belize Sales: '.$displayAmount(data_get($report, 'kotina_sales.total_sales')),
            '',
            'TODAY TRAFFIC:',
            'Website: '.$displayCount(data_get($report, 'ga4_traffic.businesses.Tourist Point.metrics.yesterday.total')),
            'Alaia: '.$specificCount('Alaia Page', 'yesterday'),
            'Airport Middle Ad: '.$specificCount('Airport Middle Ad Page', 'yesterday'),
            'Airport Full Ad: '.$specificCount('Airport Full Ad Page', 'yesterday'),
            '',
            'LAST 7 DAYS TRAFFIC:',
            'Website: '.$displayCount(data_get($report, 'ga4_traffic.businesses.Tourist Point.metrics.last_7_days.total')),
            'Alaia: '.$specificCount('Alaia Page', 'last_7_days'),
            'Airport Middle Ad: '.$specificCount('Airport Middle Ad Page', 'last_7_days'),
            'Airport Full Ad: '.$specificCount('Airport Full Ad Page', 'last_7_days'),
            '',
            'TOURIST POINT APP DOWNLOADS:',
            'Android: '.$displayCount(data_get($report, 'app_downloads.android_active_device_installs.downloads')),
        ]);
    }

    private function maskRecipient(string $recipient): string
    {
        return '***'.substr(preg_replace('/\D/', '', $recipient) ?: '', -4);
    }
}
