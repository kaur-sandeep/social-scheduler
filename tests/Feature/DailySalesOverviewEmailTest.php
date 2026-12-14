<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DailySalesOverviewEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_both_sales_tiles_render_when_booking_and_order_records_exist(): void
    {
        $html = $this->renderReport([
            'kotina_sales' => ['bookings' => [['booking_number' => 'WB-1']], 'total_bookings' => 1, 'total_sales' => 40, 'cart_out_on_rent_today' => 1],
            'shopify_sales' => ['orders' => [['id' => 'gid://shopify/Order/1']], 'total_orders' => 1, 'total_sales' => 80, 'currency' => 'USD'],
        ]);

        $this->assertStringContainsString('Sales Overview', $html);
        $this->assertStringContainsString('Wheels Belize Sales', $html);
        $this->assertStringContainsString('The Tourist Point Sales</h3>', $html);
        $this->assertStringContainsString('USD 80.00', $html);
    }

    public function test_only_wheels_tile_renders_when_only_bookings_exist(): void
    {
        $html = $this->renderReport(['kotina_sales' => ['bookings' => [['booking_number' => 'WB-1']]]]);

        $this->assertStringContainsString('Wheels Belize Sales', $html);
        $this->assertStringNotContainsString('The Tourist Point Sales</h3>', $html);
    }

    public function test_only_shopify_tile_renders_when_only_orders_exist(): void
    {
        $html = $this->renderReport(['shopify_sales' => ['orders' => [['id' => 'order-1']], 'total_sales' => 75, 'currency' => 'USD']]);

        $this->assertStringContainsString('The Tourist Point Sales</h3>', $html);
        $this->assertStringNotContainsString('Wheels Belize Sales', $html);
        $this->assertStringContainsString('75.00', $html);
    }

    public function test_empty_or_missing_sales_data_hides_overview_and_null_metrics_are_safe(): void
    {
        $emptyHtml = $this->renderReport([
            'kotina_sales' => ['bookings' => [], 'total_bookings' => 0],
            'shopify_sales' => ['orders' => [], 'total_orders' => 0],
        ]);
        $missingMetricsHtml = $this->renderReport([
            'kotina_sales' => ['bookings' => [['booking_number' => 'WB-1']]],
            'shopify_sales' => ['orders' => [['id' => 'order-1']], 'total_sales' => null, 'currency' => null],
        ]);

        $this->assertStringContainsString('Sales Overview', $emptyHtml);
        $this->assertStringNotContainsString('Average Order Value', $emptyHtml);
        $this->assertStringContainsString('Unavailable', $missingMetricsHtml);
        $this->assertStringNotContainsString('Average Order Value', $missingMetricsHtml);
        $this->assertStringContainsString('Unavailable', $emptyHtml);
    }

    public function test_shopify_displays_today_and_seven_day_sales_without_average_order_value(): void
    {
        $html = $this->renderReport([
            'shopify_sales' => ['orders' => [['id' => 'order-1'], ['id' => 'order-2']], 'total_orders' => 2, 'total_sales' => 80, 'currency' => 'USD'],
            'shopify_sales_7_days' => ['orders' => [['id' => 'order-1']], 'total_orders' => 1, 'total_sales' => 25, 'currency' => 'USD'],
        ]);
        $this->assertStringContainsString('The Tourist Point Sales</h3>', $html);
        $this->assertStringContainsString('Today', $html);
        $this->assertStringContainsString('Last 7 Days', $html);
        $this->assertSame(1, substr_count($html, 'The Tourist Point Sales</h3>'));
        $this->assertStringNotContainsString('Average Order Value', $html);
        $this->assertStringContainsString('$80.00', $html);
        $this->assertStringContainsString('$25.00', $html);

        $zeroOrdersHtml = $this->renderReport(['shopify_sales' => ['orders' => [], 'total_orders' => 0, 'total_sales' => 0]]);
        $this->assertStringContainsString('$0.00', $zeroOrdersHtml);

        $unavailableSalesHtml = $this->renderReport(['shopify_sales' => ['orders' => [], 'total_orders' => 0, 'total_sales' => null]]);
        $this->assertStringContainsString('Unavailable', $unavailableSalesHtml);
    }

    private function renderReport(array $sales = []): string
    {
        $report = array_merge([
            'columns' => [], 'column_keys' => [], 'table_groups' => [], 'ga4_traffic' => ['businesses' => []],
            'online_review_performance' => collect(), 'comment_report_rows' => [], 'comment_detail_rows' => [],
            'brand_summaries' => [], 'current_period' => ['label' => 'Today'], 'previous_period' => ['label' => 'Yesterday'],
            'rows' => [],
        ], $sales);

        return view('mail.daily-social-performance-report', ['report' => $report])->render();
    }
}
