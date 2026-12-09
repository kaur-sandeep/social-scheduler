<?php

namespace Tests\Feature;

use App\Services\KotinaSalesReportService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class KotinaSalesReportTest extends TestCase
{
    public function test_it_returns_booking_sales_without_customer_personal_data(): void
    {
        config(['services.kotina.user_id' => 'user-id', 'services.kotina.company_id' => 'company-id']);
        Http::fake(['*GetTodaySalesReport' => Http::response(['pager' => ['totalItems' => 1], 'data' => [
            ['BookingNumber' => 'Sher1069491', 'Email' => 'private@example.com', 'Number' => '+15555555555', 'Name' => 'Private Customer', 'Property' => 'Golf Cart', 'CartNumber' => 'Cart 03', 'BookingStatus' => 'Checkout', 'PaymentStatus' => 'Pending', 'Arrives' => '12-09-2026', 'PickupTime' => '7:15 AM', 'Departure' => '12-09-2026', 'ReturnTime' => '9:15 AM', 'basePrice' => 28, 'taxAmount' => 3.5, 'Insurance' => 2.8, 'AdditionalDiscount' => 0, 'totalPrices' => 34.3],
            ['isSummary' => true, 'summary' => ['TotalSales' => 34.3, 'CartOutOnRentToday' => 0]],
        ]], 200)]);

        $report = app(KotinaSalesReportService::class)->getDailySalesReport();
        $this->assertSame(1, $report['total_bookings']);
        $this->assertSame(34.3, $report['total_sales']);
        $this->assertSame('Sher1069491', $report['bookings'][0]['booking_number']);
        $this->assertSame('12-09-2026 7:15 AM', $report['bookings'][0]['pickup_date_time']);
        $this->assertSame('12-09-2026 9:15 AM', $report['bookings'][0]['return_date_time']);
        $this->assertArrayNotHasKey('Email', $report['bookings'][0]);
        $this->assertArrayNotHasKey('Name', $report['bookings'][0]);
        Http::assertSent(fn ($request) => $request->hasHeader('Accept', 'application/json') && $request['userId'] === 'user-id' && $request['companyId'] === 'company-id');
    }
}
