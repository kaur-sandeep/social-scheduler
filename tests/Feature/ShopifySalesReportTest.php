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
        $this->assertSame([], $report['details']);
    }
}
