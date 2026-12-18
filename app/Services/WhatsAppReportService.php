<?php

namespace App\Services;

use App\Models\WhatsAppMessage;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class WhatsAppReportService
{
    public function isConfigured(): bool
    {
        return (bool) config('services.whatsapp.enabled')
            && filled(config('services.whatsapp.test_recipient'))
            && filled(config('services.whatsapp.test_template_name'))
            && app(WhatsAppService::class)->isConfigured();
    }

    public function send(array $report, ?int $userId = null, bool $test = false): WhatsAppMessage
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('WhatsApp report delivery is not configured. Set WHATSAPP_ENABLED=true, WHATSAPP_TEST_RECIPIENT, and an approved WHATSAPP_TEST_TEMPLATE_NAME.');
        }

        $recipient = (string) config('services.whatsapp.test_recipient');
        $messageBody = $this->format($report);
        // Meta limits each template text parameter. Keep a safety margin and avoid
        // cutting a multibyte character in the middle.
        if (mb_strlen($messageBody, 'UTF-8') > 900) {
            $messageBody = rtrim(mb_substr($messageBody, 0, 897, 'UTF-8')).'...';
        }
        $result = app(WhatsAppService::class)->sendTemplateMessageWithBody(
            $recipient,
            (string) config('services.whatsapp.test_template_name'),
            (string) config('services.whatsapp.test_template_language', 'en_US'),
            $messageBody,
        );

        $message = WhatsAppMessage::create([
            'user_id' => $userId,
            'message_id' => $result['message_id'],
            'recipient_masked' => '***'.substr(preg_replace('/\D/', '', $recipient) ?: '', -4),
            'message_type' => $test ? 'report_test' : 'report',
            'status' => 'accepted',
            'api_status' => $result['status'],
        ]);
        app(WhatsAppMessageStatusService::class)->applyPending($message);

        Log::info('WhatsApp analytics report accepted by Meta.', [
            'report_date' => $report['report_date'] ?? null,
            'message_id' => $message->message_id,
            'recipient' => $message->recipient_masked,
            'message_type' => $message->message_type,
            'api_status' => $result['status'],
            'success' => true,
        ]);

        return $message;
    }

    public function format(array $report): string
    {
        $displayAmount = static function (mixed $value): string {
            return is_numeric($value) ? '$'.number_format((float) $value, 2) : 'Unavailable';
        };
        $displayCount = static function (mixed $value): string {
            return is_numeric($value) ? number_format((float) $value) : 'Unavailable';
        };
        $specificTraffic = collect(data_get($report, 'specific_url_traffic.entries', []))->keyBy('name');
        $specificCount = static function (string $name) use ($specificTraffic, $displayCount): string {
            $entry = $specificTraffic->get($name);
            if (! is_array($entry) || isset($entry['errors']['yesterday'])) {
                return 'Unavailable';
            }

            return $displayCount(data_get($entry, 'sessions.yesterday'));
        };
        $reportDate = data_get($report, 'report_date');
        $formattedDate = is_string($reportDate) && strtotime($reportDate) !== false
            ? date('m-d-Y', strtotime($reportDate))
            : now()->format('m-d-Y');
        $websiteSessions = data_get($report, 'ga4_traffic.businesses.Tourist Point.metrics.yesterday.total');

        return implode("\n", [
            'Daily Report - '.$formattedDate,
            'SALES: The Tourist Point Sales: '.$displayAmount(data_get($report, 'shopify_sales.total_sales')),
            'Wheels Belize Sales: '.$displayAmount(data_get($report, 'kotina_sales.total_sales')),
            'TRAFFIC: Website: '.$displayCount($websiteSessions),
            'Alaia: '.$specificCount('Alaia Page'),
            'Airport Middle Ad: '.$specificCount('Airport Middle Ad Page'),
            'Airport Full Ad: '.$specificCount('Airport Full Ad Page'),
            'Tourist Point App Downloads: Android: '.$displayCount(data_get($report, 'app_downloads.android.downloads')),
            'iOS: '.$displayCount(data_get($report, 'app_downloads.ios.downloads')),
        ]);
    }
}
