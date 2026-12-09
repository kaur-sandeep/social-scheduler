<?php

namespace Tests\Feature;

use App\Models\GoogleAnalyticsAccount;
use App\Models\GoogleAnalyticsProperty;
use App\Models\User;
use App\Services\GoogleAnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleAnalyticsSpecificUrlTrafficTest extends TestCase
{
    use RefreshDatabase;

    private function property(): GoogleAnalyticsProperty
    {
        $user = User::factory()->create();
        $account = GoogleAnalyticsAccount::create(['user_id' => $user->id, 'email' => 'ga@example.com', 'access_token' => 'token', 'token_expires_at' => now()->addHour(), 'status' => 'connected']);
        return GoogleAnalyticsProperty::create(['google_analytics_account_id' => $account->id, 'property_id' => '123456', 'name' => 'Tourist Point GA4', 'status' => 'connected']);
    }

    public function test_campaign_filters_are_exact_and_keep_airport_campaigns_separate(): void
    {
        $property = $this->property();
        Http::fake(['*runReport' => function ($request) {
            $campaign = collect(data_get($request->data(), 'dimensionFilter.andGroup.expressions', []))
                ->first(fn ($expression) => data_get($expression, 'filter.fieldName') === 'sessionCampaignName');
            $name = data_get($campaign, 'filter.stringFilter.value');
            return Http::response(['rows' => [['metricValues' => [['value' => $name === 'airport_full_ad' ? '7' : '3']]]]], 200);
        }]);
        $service = app(GoogleAnalyticsService::class);
        $middle = $service->sessionsForLandingPage($property, '2026-12-01', '2026-12-07', [
            'landingPage' => ['matchType' => 'FULL_REGEXP', 'value' => '^/download-app/?$'],
            'sessionCampaignName' => 'airport_middle_ad',
        ]);
        $full = $service->sessionsForLandingPage($property, '2026-12-01', '2026-12-07', [
            'landingPage' => ['matchType' => 'FULL_REGEXP', 'value' => '^/download-app/?$'],
            'sessionCampaignName' => 'airport_full_ad',
        ]);
        $this->assertSame(3, $middle);
        $this->assertSame(7, $full);
        Http::assertSentCount(2);
    }

    public function test_successful_empty_ga4_result_is_zero_and_uses_requested_date_range(): void
    {
        $property = $this->property();
        Http::fake(['*runReport' => Http::response(['rows' => []], 200)]);
        $sessions = app(GoogleAnalyticsService::class)->sessionsForLandingPage($property, '2026-12-01', '2026-12-01', ['landingPage' => ['matchType' => 'FULL_REGEXP', 'value' => '^/alaia/?$']]);
        $this->assertSame(0, $sessions);
        Http::assertSent(fn ($request) => data_get($request->data(), 'dateRanges.0.startDate') === '2026-12-01' && data_get($request->data(), 'dateRanges.0.endDate') === '2026-12-01');
    }
}
