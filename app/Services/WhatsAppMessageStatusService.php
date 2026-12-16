<?php

namespace App\Services;

use App\Models\WhatsAppMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class WhatsAppMessageStatusService
{
    private const STATUSES = ['sent', 'delivered', 'read', 'failed'];

    public function record(array $status): bool
    {
        $messageId = $status['id'] ?? null;
        $state = $status['status'] ?? null;
        if (! is_string($messageId) || $messageId === '' || ! in_array($state, self::STATUSES, true)) {
            return false;
        }

        $timestamp = isset($status['timestamp']) && ctype_digit((string) $status['timestamp'])
            ? Carbon::createFromTimestamp((int) $status['timestamp'], 'UTC')
            : null;
        $error = $state === 'failed' ? ($status['errors'][0] ?? []) : [];
        $failureCode = isset($error['code']) ? (string) $error['code'] : null;
        $failureDescription = collect([
            data_get($error, 'title'),
            data_get($error, 'message'),
            data_get($error, 'error_data.details'),
        ])->filter(fn ($part) => is_string($part) && $part !== '')->unique()->implode(' ');
        $failureDescription = $failureDescription !== '' ? $failureDescription : null;

        return DB::transaction(function () use ($messageId, $state, $timestamp, $failureCode, $failureDescription): bool {
            $event = DB::table('whatsapp_message_status_events')->insertOrIgnore([
                'message_id' => $messageId,
                'status' => $state,
                'failure_code' => $failureCode,
                'failure_description' => $failureDescription,
                'status_timestamp' => $timestamp,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $message = WhatsAppMessage::where('message_id', $messageId)->lockForUpdate()->first();
            if ($message) {
                $this->apply($message, $state, $timestamp, $failureCode, $failureDescription);
            }

            return $event > 0;
        });
    }

    public function applyPending(WhatsAppMessage $message): void
    {
        DB::table('whatsapp_message_status_events')->where('message_id', $message->message_id)
            ->orderByRaw('status_timestamp IS NULL')->orderByDesc('status_timestamp')->orderByDesc('id')
            ->limit(1)->get()->each(function ($event) use ($message): void {
                $this->apply(
                    $message,
                    $event->status,
                    $event->status_timestamp ? Carbon::parse($event->status_timestamp) : null,
                    $event->failure_code,
                    $event->failure_description,
                );
            });
    }

    private function apply(WhatsAppMessage $message, string $state, ?Carbon $timestamp, ?string $code, ?string $description): void
    {
        if ($timestamp && $message->status_timestamp && $timestamp->lessThan($message->status_timestamp)) {
            return;
        }
        $rank = ['accepted' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3, 'failed' => 4];
        if (($rank[$state] ?? 0) < ($rank[$message->status] ?? 0)) {
            return;
        }

        $message->status = $state;
        $message->failure_code = $state === 'failed' ? $code : null;
        $message->failure_description = $state === 'failed' ? $description : null;
        $message->status_timestamp = $timestamp;
        $message->save();
    }
}
