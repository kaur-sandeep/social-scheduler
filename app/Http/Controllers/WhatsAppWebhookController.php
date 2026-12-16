<?php

namespace App\Http\Controllers;

use App\Services\WhatsAppMessageStatusService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WhatsAppWebhookController extends Controller
{
    public function verify(Request $request)
    {
        $verifyToken = (string) config('services.whatsapp.webhook_verify_token', '');
        $providedToken = (string) $request->query('hub_verify_token', $request->query('hub.verify_token', ''));
        $mode = (string) $request->query('hub_mode', $request->query('hub.mode', ''));
        $challenge = (string) $request->query('hub_challenge', $request->query('hub.challenge', ''));

        abort_unless($mode === 'subscribe' && $verifyToken !== '' && hash_equals($verifyToken, $providedToken), 403);

        return response($challenge, 200)->header('Content-Type', 'text/plain');
    }

    public function receive(Request $request, WhatsAppMessageStatusService $statuses)
    {
        $appSecret = (string) config('services.whatsapp.app_secret', '');
        $signature = (string) $request->header('X-Hub-Signature-256', '');
        abort_unless($appSecret !== '' && preg_match('/^sha256=[a-f0-9]{64}$/i', $signature), 401);

        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $appSecret);
        abort_unless(hash_equals($expected, $signature), 401);

        $processed = 0;
        foreach ((array) $request->input('entry', []) as $entry) {
            foreach ((array) data_get($entry, 'changes', []) as $change) {
                if (data_get($change, 'field') !== 'messages') {
                    continue;
                }
                foreach ((array) data_get($change, 'value.statuses', []) as $status) {
                    if ($statuses->record((array) $status)) {
                        $processed++;
                    }
                }
            }
        }

        Log::info('WhatsApp webhook notification processed.', ['status_events' => $processed]);

        return response()->json(['received' => true]);
    }
}
