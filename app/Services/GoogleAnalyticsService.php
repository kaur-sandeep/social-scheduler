<?php

namespace App\Services;

use App\Models\GoogleAnalyticsAccount;
use App\Models\GoogleAnalyticsProperty;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class GoogleAnalyticsService
{
    public function authorizationUrl(string $state): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('google.analytics.client_id'), 'redirect_uri' => config('google.analytics.redirect_uri'),
            'response_type' => 'code', 'scope' => 'https://www.googleapis.com/auth/analytics.readonly openid email profile',
            'access_type' => 'offline', 'prompt' => 'consent', 'include_granted_scopes' => 'true', 'state' => $state,
        ]);
    }

    public function exchange(string $code): array
    {
        $response = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'code' => $code, 'client_id' => config('google.analytics.client_id'), 'client_secret' => config('google.analytics.client_secret'),
            'redirect_uri' => config('google.analytics.redirect_uri'), 'grant_type' => 'authorization_code',
        ]);
        if (!$response->successful()) throw new RuntimeException('Google authorization could not be completed.');
        return $response->json();
    }

    public function identity(string $token): array
    {
        $response = Http::withToken($token)->get('https://openidconnect.googleapis.com/v1/userinfo');
        if (!$response->successful() || blank($response->json('email'))) throw new RuntimeException('Google did not return an account email.');
        return $response->json();
    }

    public function refresh(GoogleAnalyticsAccount $account): string
    {
        if ($account->token_expires_at?->isFuture()) return $account->access_token;
        if (!$account->refresh_token) {
            $account->update(['status' => 'reconnect_required']);
            throw new RuntimeException('This Google account needs to be reconnected.');
        }
        $response = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'client_id' => config('google.analytics.client_id'), 'client_secret' => config('google.analytics.client_secret'),
            'refresh_token' => $account->refresh_token, 'grant_type' => 'refresh_token',
        ]);
        if (!$response->successful()) {
            $account->update(['status' => 'reconnect_required']);
            throw new RuntimeException('Google authorization expired or was revoked. Reconnect this account.');
        }
        $tokens = $response->json();
        $account->update(['access_token' => $tokens['access_token'], 'token_expires_at' => now()->addSeconds((int) $tokens['expires_in']), 'status' => 'connected']);
        return $tokens['access_token'];
    }

    public function properties(GoogleAnalyticsAccount $account): array
    {
        $token = $this->refresh($account);
        $summaries = [];
        $pageToken = null;
        do {
            $query = ['pageSize' => 200];
            if ($pageToken) $query['pageToken'] = $pageToken;
            $response = Http::withToken($token)->get('https://analyticsadmin.googleapis.com/v1beta/accountSummaries', $query);
            if (!$response->successful()) {
                $error = $response->json('error', []);
                $code = $error['status'] ?? $response->status();
                $message = substr((string) ($error['message'] ?? 'No error details returned by Google.'), 0, 400);
                throw new RuntimeException("Google Analytics account/property lookup failed (HTTP {$response->status()}, {$code}): {$message}");
            }
            array_push($summaries, ...$response->json('accountSummaries', []));
            $pageToken = $response->json('nextPageToken');
        } while ($pageToken);

        $result = [];
        foreach ($summaries as $summary) foreach ($summary['propertySummaries'] ?? [] as $property) {
            $propertyId = str_replace('properties/', '', $property['property']);
            $details = Http::withToken($token)->get('https://analyticsadmin.googleapis.com/v1beta/properties/'.$propertyId);
            $result[] = ['property_id' => $propertyId, 'name' => $property['displayName'], 'account_name' => $summary['displayName'], 'website_url' => $details->successful() ? $details->json('websiteUri') : null];
        }
        return $result;
    }

    public function test(GoogleAnalyticsProperty $property): void
    {
        $token = $this->refresh($property->account);
        $response = Http::withToken($token)->get('https://analyticsdata.googleapis.com/v1beta/properties/'.$property->property_id.':runReport', [
            'dateRanges' => [['startDate' => 'yesterday', 'endDate' => 'yesterday']], 'metrics' => [['name' => 'sessions']],
        ]);
        if (!$response->successful()) throw new RuntimeException('GA4 property check failed. Confirm access to this property.');
        $property->update(['status' => 'connected', 'last_checked_at' => now()]);
        $property->account->update(['last_checked_at' => now(), 'status' => 'connected']);
    }

    public function report(GoogleAnalyticsProperty $property, string $startDate, string $endDate): array
    {
        $token = $this->refresh($property->account);
        $response = Http::withToken($token)->post('https://analyticsdata.googleapis.com/v1beta/properties/'.$property->property_id.':runReport', [
            'dateRanges' => [['startDate' => $startDate, 'endDate' => $endDate]],
            'metrics' => [['name' => 'sessions']], 'dimensions' => [['name' => 'sessionDefaultChannelGroup'], ['name' => 'sessionSourceMedium']],
        ]);
        if (!$response->successful()) {
            $error = $response->json('error', []);
            $code = $error['status'] ?? $response->status();
            $message = substr((string) ($error['message'] ?? 'No error details returned by Google.'), 0, 400);
            throw new RuntimeException("GA4 report request failed (HTTP {$response->status()}, {$code}): {$message}");
        }
        return $response->json();
    }

    public function sessionsByChannel(GoogleAnalyticsProperty $property, string $startDate, string $endDate): array
    {
        $report = $this->report($property, $startDate, $endDate);
        $channels = [];
        foreach ($report['rows'] ?? [] as $row) {
            $channel = $row['dimensionValues'][0]['value'] ?? 'Unassigned';
            $sessions = (int) ($row['metricValues'][0]['value'] ?? 0);
            $channels[$channel] = ($channels[$channel] ?? 0) + $sessions;
        }
        arsort($channels);
        return ['total' => array_sum($channels), 'channels' => $channels];
    }

    /** Return session totals for one specific landing page/campaign combination. */
    public function sessionsForLandingPage(GoogleAnalyticsProperty $property, string $startDate, string $endDate, array $filters): int
    {
        $token = $this->refresh($property->account);
        $expressions = [];
        foreach ($filters as $dimension => $filter) {
            $filter = is_array($filter) ? $filter : ['value' => $filter, 'matchType' => 'EXACT'];
            $expressions[] = ['filter' => ['fieldName' => $dimension, 'stringFilter' => ['matchType' => $filter['matchType'], 'value' => $filter['value'], 'caseSensitive' => false]]];
        }
        $response = Http::withToken($token)->post('https://analyticsdata.googleapis.com/v1beta/properties/'.$property->property_id.':runReport', [
            'dateRanges' => [['startDate' => $startDate, 'endDate' => $endDate]],
            'metrics' => [['name' => 'sessions']],
            'dimensions' => array_map(fn ($name) => ['name' => $name], array_keys($filters)),
            'dimensionFilter' => count($expressions) === 1 ? $expressions[0] : ['andGroup' => ['expressions' => $expressions]],
        ]);
        if (! $response->successful()) {
            $error = $response->json('error', []);
            Log::warning('GA4 specific URL report request failed.', [
                'http_status' => $response->status(),
                'api_status' => $error['status'] ?? null,
                'api_message' => is_string($error['message'] ?? null) ? mb_substr($error['message'], 0, 500) : null,
            ]);
            throw new RuntimeException('GA4 specific URL report failed (HTTP '.$response->status().', '.($error['status'] ?? $response->status()).').');
        }
        return array_sum(array_map(fn ($row) => (int) ($row['metricValues'][0]['value'] ?? 0), $response->json('rows', [])));
    }
}
