<?php

namespace App\Services;

use Illuminate\Support\Carbon;

class ShopifySalesReportService
{
    public function __construct(private ShopifyService $shopify) {}

    public function getDailySalesReport(string $date, int $days = 1): array
    {
        $timezone = config('services.shopify.timezone', 'America/Belize');
        $end = Carbon::parse($date, $timezone)->startOfDay()->addDay();
        $start = $end->copy()->subDays(max(1, $days));
        $orders = $this->shopify->orders($start->copy()->utc()->format('Y-m-d\\TH:i:s\\Z'), $end->copy()->utc()->format('Y-m-d\\TH:i:s\\Z'));
        $currency = null;
        $sum = ['gross_sales' => 0.0, 'discounts' => 0.0, 'refunds' => 0.0, 'total_sales' => 0.0];
        $available = ['gross_sales' => true, 'discounts' => true, 'refunds' => true, 'total_sales' => true];
        $details = [];
        foreach ($orders as $order) {
            $currency ??= data_get($order, 'currencyCode');
            foreach (['gross_sales' => 'subtotalPriceSet', 'discounts' => 'totalDiscountsSet', 'refunds' => 'totalRefundedSet'] as $key => $field) {
                $amount = data_get($order, $field.'.shopMoney.amount');
                if ($amount === null) $available[$key] = false; else $sum[$key] += (float) $amount;
            }
            $total = data_get($order, 'totalPriceSet.shopMoney.amount');
            if ($total === null) $available['total_sales'] = false; else $sum['total_sales'] += (float) $total;
            foreach (data_get($order, 'lineItems.nodes', []) as $item) {
                $details[] = ['order' => $order['name'] ?? '', 'product' => $item['title'] ?? '', 'variant' => $item['variantTitle'] ?? '', 'quantity' => $item['quantity'] ?? null,
                    'sales' => data_get($item, 'discountedTotalSet.shopMoney.amount'), 'currency' => data_get($item, 'discountedTotalSet.shopMoney.currencyCode') ?: $currency,
                    'fulfillment_status' => $order['displayFulfillmentStatus'] ?? 'UNFULFILLED',
                    'payment_method' => implode(', ', $order['paymentGatewayNames'] ?? []) ?: 'Not provided'];
            }
        }
        foreach ($available as $key => $isAvailable) if (! $isAvailable) $sum[$key] = null;
        return ['store_name' => 'The Tourist Point', 'currency' => $currency, 'total_orders' => count($orders), 'total_sales' => $sum['total_sales'],
            'gross_sales' => $sum['gross_sales'], 'discounts' => $sum['discounts'], 'refunds' => $sum['refunds'],
            'net_sales' => $available['total_sales'] && $available['refunds'] ? $sum['total_sales'] - $sum['refunds'] : null,
            'orders' => $orders, 'details' => $details];
    }
}
