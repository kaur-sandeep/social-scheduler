<?php

namespace Tests\Feature;

use App\Services\ShopifySalesReportService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ShopifySalesReportTest extends TestCase
{
    public function test_it_fetches_orders_and_formats_multi_product_details_in_reporting_timezone(): void
    {
        config(['services.shopify.store_domain' => 'example.myshopify.com', 'services.shopify.client_id' => 'client', 'services.shopify.client_secret' => 'secret', 'services.shopify.enabled' => true,
            'social_reports.timezone' => 'America/Belize']);
        Http::fake([ '*access_token' => Http::response(['access_token' => 'generated-token', 'expires_in' => 3600], 200), '*graphql.json' => Http::response(['data' => ['orders' => ['pageInfo' => ['hasNextPage' => false], 'nodes' => [[
            'name' => '#1001', 'currencyCode' => 'USD', 'displayFulfillmentStatus' => 'PARTIALLY_FULFILLED', 'paymentGatewayNames' => ['Cash on Delivery (COD)'],
            'totalPriceSet' => ['shopMoney' => ['amount' => '90.00']], 'subtotalPriceSet' => ['shopMoney' => ['amount' => '100.00']],
            'totalDiscountsSet' => ['shopMoney' => ['amount' => '10.00']], 'totalRefundedSet' => ['shopMoney' => ['amount' => '5.00']],
            'lineItems' => ['nodes' => [['title' => 'Hat', 'variantTitle' => 'Blue', 'quantity' => 1, 'discountedTotalSet' => ['shopMoney' => ['amount' => '40.00', 'currencyCode' => 'USD']]], ['title' => 'Shirt', 'variantTitle' => 'Large', 'quantity' => 2, 'discountedTotalSet' => ['shopMoney' => ['amount' => '50.00', 'currencyCode' => 'USD']]]]],
        ]]]]], 200)]);

        $report = app(ShopifySalesReportService::class)->getDailySalesReport('2026-12-08');
        $this->assertSame(1, $report['total_orders']);
        $this->assertSame(90.0, $report['total_sales']);
        $this->assertSame(10.0, $report['discounts']);
        $this->assertSame(5.0, $report['refunds']);
        $this->assertCount(2, $report['details']);
        $this->assertSame('Cash on Delivery (COD)', $report['details'][0]['payment_method']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'graphql.json') && str_contains($request->data()['variables']['query'], '2026-12-08T06:00:00Z'));
    }

    public function test_empty_orders_return_zero_count_and_empty_details(): void
    {
        config(['services.shopify.enabled' => true, 'services.shopify.store_domain' => 'example.myshopify.com', 'services.shopify.client_id' => 'client', 'services.shopify.client_secret' => 'secret']);
        Http::fake(['*access_token' => Http::response(['access_token' => 'generated-token', 'expires_in' => 3600], 200), '*graphql.json' => Http::response(['data' => ['orders' => ['pageInfo' => ['hasNextPage' => false], 'nodes' => []]]], 200)]);
        $report = app(ShopifySalesReportService::class)->getDailySalesReport('2026-12-08');
        $this->assertSame(0, $report['total_orders']);
        $this->assertSame(0.0, $report['total_sales']);
        $this->assertSame([], $report['details']);
    }

    public function test_custom_day_ranges_use_selected_date_boundaries_in_utc(): void
    {
        config(['services.shopify.timezone' => 'America/Belize', 'services.shopify.enabled' => true, 'services.shopify.store_domain' => 'example.myshopify.com', 'services.shopify.client_id' => 'client', 'services.shopify.client_secret' => 'secret']);
        Http::fake(['*access_token' => Http::response(['access_token' => 'generated-token', 'expires_in' => 3600], 200), '*graphql.json' => Http::response(['data' => ['orders' => ['pageInfo' => ['hasNextPage' => false], 'nodes' => []]]], 200)]);
        $service = app(ShopifySalesReportService::class);

        $service->getDailySalesReport('2026-12-10');
        $service->getDailySalesReport('2026-12-10', 7);
        $service->getDailySalesReport('2026-12-10', 30);

        $queries = Http::recorded()->filter(fn ($request) => str_contains($request[0]->url(), 'graphql.json'))->map(fn ($request) => $request[0]->data()['variables']['query'])->values()->all();
        $this->assertStringContainsString('created_at:>=2026-12-10T06:00:00Z created_at:<2026-12-11T06:00:00Z', $queries[0]);
        $this->assertStringContainsString('created_at:>=2026-12-04T06:00:00Z created_at:<2026-12-11T06:00:00Z', $queries[1]);
        $this->assertStringContainsString('created_at:>=2026-11-11T06:00:00Z created_at:<2026-12-11T06:00:00Z', $queries[2]);
    }

    public function test_shopify_pagination_collects_orders_from_every_page(): void
    {
        config(['services.shopify.enabled' => true, 'services.shopify.store_domain' => 'example.myshopify.com', 'services.shopify.client_id' => 'client', 'services.shopify.client_secret' => 'secret']);
        $order = fn (string $name, string $amount) => [
            'name' => $name, 'currencyCode' => 'USD',
            'totalPriceSet' => ['shopMoney' => ['amount' => $amount]],
            'subtotalPriceSet' => ['shopMoney' => ['amount' => $amount]],
            'totalDiscountsSet' => ['shopMoney' => ['amount' => '0']],
            'totalRefundedSet' => ['shopMoney' => ['amount' => '0']],
        ];
        Http::fake([
            '*access_token' => Http::response(['access_token' => 'generated-token', 'expires_in' => 3600], 200),
            '*graphql.json' => Http::sequence()
                ->push(['data' => ['orders' => ['pageInfo' => ['hasNextPage' => true, 'endCursor' => 'cursor-1'], 'nodes' => [$order('#1', '10')]]]])
                ->push(['data' => ['orders' => ['pageInfo' => ['hasNextPage' => false], 'nodes' => [$order('#2', '20')]]]]),
        ]);

        $report = app(ShopifySalesReportService::class)->getDailySalesReport('2026-12-08');
        $this->assertSame(2, $report['total_orders']);
        $this->assertSame(30.0, $report['total_sales']);
        $graphqlRequests = Http::recorded()->filter(fn ($request) => str_contains($request[0]->url(), 'graphql.json'));
        $this->assertCount(2, $graphqlRequests);
        $this->assertSame('cursor-1', $graphqlRequests->last()[0]->data()['variables']['cursor']);
    }
}
