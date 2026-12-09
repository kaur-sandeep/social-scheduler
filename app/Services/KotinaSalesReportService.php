<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class KotinaSalesReportService
{
    public function getDailySalesReport(): array
    {
        $userId = config('services.kotina.user_id');
        $companyId = config('services.kotina.company_id');
        if (blank($userId) || blank($companyId)) throw new RuntimeException('Kotina sales report configuration is incomplete.');

        $page = 0;
        $totalPages = 1;
        $totalItems = null;
        $rows = [];
        $summary = [];
        do {
            try {
                $response = Http::acceptJson()->asJson()->connectTimeout(5)->timeout(20)
                    ->post(config('services.kotina.sales_report_url'), [
                        'search' => null, 'sortColumn' => 'CreatedOn', 'sortDir' => 'DESC',
                        'page' => $page, 'pageSize' => 10000, 'userId' => $userId, 'companyId' => $companyId,
                        'BookingFromDate' => null, 'BookingToDate' => null,
                    ]);
            } catch (\Throwable $exception) {
                Log::warning('Kotina sales report request failed.', ['error' => class_basename($exception)]);
                throw new RuntimeException('Kotina sales report request failed or timed out.');
            }
            if (! $response->successful()) {
                Log::warning('Kotina sales report returned an HTTP error.', ['status' => $response->status()]);
                throw new RuntimeException('Kotina sales report API returned an HTTP error.');
            }
            $body = $response->json();
            if (! is_array($body) || ! is_array($body['data'] ?? null)) throw new RuntimeException('Kotina returned an invalid sales report response.');
            $totalItems ??= data_get($body, 'pager.totalItems');
            $totalPages = max(1, (int) data_get($body, 'pager.totalPages', 1));
            foreach ($body['data'] as $row) {
                if (($row['isSummary'] ?? false) === true) $summary = $row['summary'] ?? $summary;
                elseif (is_array($row)) $rows[] = $row;
            }
            $page++;
        } while ($page < $totalPages);
        $bookings = collect($rows);

        return [
            'total_bookings' => (int) ($totalItems ?? $bookings->count()),
            'total_sales' => data_get($summary, 'TotalSales'),
            'cart_out_on_rent_today' => data_get($summary, 'CartOutOnRentToday'),
            'bookings' => $bookings->map(fn (array $booking) => [
                'booking_number' => $booking['BookingNumber'] ?? '',
                'property' => trim((string) ($booking['Property'] ?? '')),
                'cart_number' => $booking['CartNumber'] ?? '',
                'booking_status' => $booking['BookingStatus'] ?? $booking['Status'] ?? '',
                'payment_status' => $booking['PaymentStatus'] ?? '',
                'pickup_date_time' => trim(implode(' ', array_filter([$booking['Arrives'] ?? null, $booking['PickupTime'] ?? null]))),
                'return_date_time' => trim(implode(' ', array_filter([$booking['Departure'] ?? null, $booking['ReturnTime'] ?? null]))),
                'base_price' => $booking['basePrice'] ?? null,
                'tax_amount' => $booking['taxAmount'] ?? null,
                'insurance' => $booking['Insurance'] ?? null,
                'discount' => $booking['AdditionalDiscount'] ?? null,
                'total_price' => $booking['totalPrices'] ?? $booking['totalPrice'] ?? null,
            ])->values()->all(),
        ];
    }
}
