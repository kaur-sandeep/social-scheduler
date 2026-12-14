<section style="border:1px solid #e1e7f0;border-radius:10px;padding:12px;margin:12px 0 18px;background:#fbfcfe">
    @php
        $shopifyCurrency = data_get($shopify, 'currency') ?: 'USD';
        $shopifyDetails = collect(data_get($shopify, 'details', []));
        $shopifyTotalOrders = (int) data_get($shopify, 'total_orders', 0);
    @endphp
    <h3 style="font-size:15px;margin:8px 0">The Tourist Point - San Pedro</h3>
    <p style="margin:0 0 12px;color:#35465e;font-size:12px">Total Sales: {{ is_numeric(data_get($shopify, 'total_sales')) ? $shopifyCurrency.' '.number_format((float) data_get($shopify, 'total_sales'), 2) : 'Unavailable' }} &nbsp;|&nbsp; Total Orders: {{ $shopifyTotalOrders }}
        @foreach(['gross_sales' => 'Gross Sales', 'discounts' => 'Discounts', 'refunds' => 'Refunds', 'net_sales' => 'Net Sales'] as $key => $label)
            @if(is_numeric(data_get($shopify, $key))) &nbsp;|&nbsp; {{ $label }}: {{ $shopifyCurrency }} {{ number_format((float) data_get($shopify, $key), 2) }} @endif
        @endforeach
    </p>
    <div style="overflow-x:auto;border:1px solid #dce4f0;border-radius:8px;margin-bottom:12px"><table style="border-collapse:collapse;width:100%;min-width:600px;font-size:12px">
        <thead><tr>@foreach(['Order','Payment Method','Product','Quantity','Sales','Fulfillment Status'] as $heading)<th style="background:#edf3fb;text-align:left;padding:9px;border-bottom:1px solid #dce4f0">{{ $heading }}</th>@endforeach</tr></thead>
        <tbody>
            @forelse($shopifyDetails as $detail)
                <tr>
                    <td style="padding:9px;border-bottom:1px solid #edf1f7">{{ $detail['order'] ?? '-' }}</td>
                    <td style="padding:9px;border-bottom:1px solid #edf1f7">{{ $detail['payment_method'] ?? '-' }}</td>
                    <td style="padding:9px;border-bottom:1px solid #edf1f7">{{ $detail['product'] ?? '-' }}{{ !empty($detail['variant']) ? ' - '.$detail['variant'] : '' }}</td>
                    <td style="padding:9px;border-bottom:1px solid #edf1f7">{{ $detail['quantity'] ?? '-' }}</td>
                    <td style="padding:9px;border-bottom:1px solid #edf1f7">{{ $detail['currency'] ?? $shopifyCurrency }} {{ is_numeric($detail['sales'] ?? null) ? number_format((float) $detail['sales'], 2) : '-' }}</td>
                    <td style="padding:9px;border-bottom:1px solid #edf1f7">{{ isset($detail['fulfillment_status']) ? ucfirst(strtolower(str_replace('_', ' ', $detail['fulfillment_status']))) : '-' }}</td>
                </tr>
            @empty
                <tr>@foreach(range(1, 6) as $column)<td style="padding:9px;border-bottom:1px solid #edf1f7">-</td>@endforeach</tr>
            @endforelse
        </tbody>
    </table></div>
</section>
