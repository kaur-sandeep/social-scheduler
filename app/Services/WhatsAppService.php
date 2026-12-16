<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class WhatsAppService
{
    public function isConfigured(): bool
    {
        return (bool) config('services.whatsapp.enabled')
            && filled(config('services.whatsapp.access_token'))
            && filled(config('services.whatsapp.phone_number_id'))
            && filled(config('services.whatsapp.api_version'));
    }

    /** @return array{message_id: string, status: int, response: array} */
    public function sendTestMessage(string $recipient, string $message): array
    {
        return $this->send($recipient, [
            'type' => 'text',
            'text' => ['preview_url' => false, 'body' => $message],
        ], 'text');
    }

    /** Sends a configured approved template that requires no parameters. */
    public function sendTemplateTestMessage(string $recipient, string $templateName, string $language): array
    {
        return $this->sendTemplateMessageWithBody(
            $recipient,
            $templateName,
            $language,
            'Social Scheduler WhatsApp template test message.'
        );
    }

    /** Sends an approved report template with one text value for body placeholder {{1}}. */
    public function sendTemplateMessageWithBody(string $recipient, string $templateName, string $language, string $body): array
    {
        // WhatsApp template parameters reject line breaks, tabs, and long runs
        // of spaces. Reports are naturally multiline, so flatten them for this
        // single BODY parameter while preserving readable word separators.
        $body = preg_replace('/[\r\n\t]+/u', ' ', $body) ?? $body;
        $body = preg_replace('/ {2,}/u', ' ', $body) ?? $body;
        $body = trim($body);

        return $this->sendTemplate($recipient, $templateName, $language, [[
            'type' => 'body',
            'parameters' => [['type' => 'text', 'text' => $body]],
        ]]);
    }

    private function sendTemplate(string $recipient, string $templateName, string $language, array $components): array
    {
        if (! preg_match('/^[a-z0-9_]+$/', $templateName) || ! preg_match('/^[a-zA-Z]{2,3}(?:_[a-zA-Z0-9]{2,4})?$/', $language)) {
            throw new RuntimeException('WhatsApp test template configuration is invalid.');
        }

        $template = [
            'name' => $templateName,
            'language' => ['code' => $language],
        ];
        if ($components !== []) {
            $template['components'] = $components;
        }

        return $this->send($recipient, [
            'type' => 'template',
            'template' => $template,
        ], 'template');
    }

    /** @return array{message_id: string, status: int, response: array} */
    private function send(string $recipient, array $messagePayload, string $messageType): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('WhatsApp is not configured. Enable it and provide the access token, phone number ID, and API version.');
        }

        $normalizedRecipient = preg_replace('/[\s()+.-]/', '', trim($recipient));
        if (! is_string($normalizedRecipient) || ! preg_match('/^[1-9][0-9]{7,14}$/', $normalizedRecipient)) {
            throw new RuntimeException('The configured WhatsApp test recipient must be a valid international phone number (8 to 15 digits, including country code).');
        }

        $version = (string) config('services.whatsapp.api_version');
        $phoneNumberId = (string) config('services.whatsapp.phone_number_id');
        if (! preg_match('/^v[0-9]+\.[0-9]+$/', $version) || ! preg_match('/^[0-9]+$/', $phoneNumberId)) {
            throw new RuntimeException('WhatsApp API configuration is invalid. Check the API version and phone number ID.');
        }

        try {
            // Do not retry: a timeout after Meta accepts a message must not create a duplicate.
            $response = Http::withToken((string) config('services.whatsapp.access_token'))
                ->acceptJson()
                ->asJson()
                ->connectTimeout(5)
                ->timeout(15)
                ->post("https://graph.facebook.com/{$version}/{$phoneNumberId}/messages", [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $normalizedRecipient,
                    ...$messagePayload,
                ]);
        } catch (ConnectionException) {
            throw new RuntimeException('Could not connect to the WhatsApp API. Please try again later.');
        }

        $accessToken = (string) config('services.whatsapp.access_token');
        $safeResponse = $this->sanitizeResponse((array) $response->json(), $accessToken);
        $rawResponse = $response->body();
        if ($accessToken !== '') {
            $rawResponse = str_replace($accessToken, '[redacted]', $rawResponse);
        }
        $rawResponse = preg_replace('/("(?:access_token|token|authorization)"\s*:\s*")[^"]*/i', '$1[redacted]', $rawResponse) ?? '[unavailable]';
        $rawResponse = preg_replace('/Bearer\s+[^\s",}]+/i', 'Bearer [redacted]', $rawResponse) ?? '[unavailable]';
        Log::info('Meta WhatsApp API response.', [
            'message_type' => $messageType,
            'api_status' => $response->status(),
            'response' => $safeResponse,
            'raw_body' => $rawResponse,
        ]);

        $messageId = $response->json('messages.0.id');
        if ($response->successful() && is_string($messageId) && $messageId !== '') {
            return ['message_id' => $messageId, 'status' => $response->status(), 'response' => $safeResponse];
        }

        $apiError = data_get($safeResponse, 'error.message');
        $errorCode = data_get($safeResponse, 'error.code');
        $errorSubcode = data_get($safeResponse, 'error.error_subcode');
        $errorDetails = data_get($safeResponse, 'error.error_data.details');
        if (in_array((int) $errorCode, [190, 102], true)) {
            $error = 'The WhatsApp access token is invalid or expired. A valid Meta access token is required.';
        } elseif ((int) $errorCode === 132018) {
            $error = 'Meta rejected the WhatsApp template parameters (error 132018). Check that the approved template language matches WHATSAPP_TEST_TEMPLATE_LANGUAGE and that its BODY has exactly one {{1}} placeholder. '.(is_string($errorDetails) && $errorDetails !== '' ? $errorDetails : '');
        } else {
            $error = is_string($apiError) && $apiError !== ''
                ? 'Meta WhatsApp API error: '.$apiError
                : 'Meta WhatsApp API returned an unsuccessful response.';
        }

        if ($errorSubcode !== null) {
            $error .= ' Meta subcode: '.$errorSubcode.'.';
        }

        throw new RuntimeException($error.' (HTTP '.$response->status().')', $response->status());
    }

    private function sanitizeResponse(array $response, string $accessToken): array
    {
        array_walk_recursive($response, function (&$value, $key) use ($accessToken): void {
            if (in_array(strtolower((string) $key), ['access_token', 'token', 'authorization'], true)) {
                $value = '[redacted]';
            } elseif (is_string($value) && $accessToken !== '') {
                $value = str_replace($accessToken, '[redacted]', $value);
            }
        });

        return $response;
    }
}
