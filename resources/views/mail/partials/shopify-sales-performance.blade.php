<section style="border:1px solid #e1e7f0;border-radius:10px;padding:12px;margin:12px 0 18px;background:#fbfcfe">
    <h2 style="font-size:18px;margin:0 0 8px">Shopify Sales Performance</h2>
    <h3 style="font-size:15px;margin:8px 0">{{ $shopify['store_name'] }}</h3>
    @if($shopify['total_orders'] === 0)
        <p style="margin:0 0 12px;color:#68778b;font-size:12px">No Shopify orders were received for this reporting date.</p>
    @else
        <p style="margin:0 0 12px;color:#35465e;font-size:12px">Total Sales: {{ $shopify['currency'] }} {{ number_format($shopify['total_sales'], 2) }} &nbsp;|&nbsp; Total Orders: {{ $shopify['total_orders'] }}
            @foreach(['gross_sales' => 'Gross Sales', 'discounts' => 'Discounts', 'refunds' => 'Refunds', 'net_sales' => 'Net Sales'] as $key => $label)
                @if($shopify[$key] !== null) &nbsp;|&nbsp; {{ $label }}: {{ $shopify['currency'] }} {{ number_format($shopify[$key], 2) }} @endif
            @endforeach
        </p>
        <div style="overflow-x:auto;border:1px solid #dce4f0;border-radius:8px;margin-bottom:12px"><table style="border-collapse:collapse;width:100%;min-width:600px;font-size:12px">
            <thead><tr>@foreach(['Order','Payment Method','Product','Quantity','Sales','Fulfillment Status'] as $heading)<th style="background:#edf3fb;text-align:left;padding:9px;border-bottom:1px solid #dce4f0">{{ $heading }}</th>@endforeach</tr></thead>
            <tbody>@foreach($shopify['details'] as $detail)<tr><td style="padding:9px;border-bottom:1px solid #edf1f7">{{ $detail['order'] }}</td><td style="padding:9px;border-bottom:1px solid #edf1f7">{{ $detail['payment_method'] }}</td><td style="padding:9px;border-bottom:1px solid #edf1f7">{{ $detail['product'] }}{{ $detail['variant'] ? ' — '.$detail['variant'] : '' }}</td><td style="padding:9px;border-bottom:1px solid #edf1f7">{{ $detail['quantity'] }}</td><td style="padding:9px;border-bottom:1px solid #edf1f7">{{ $detail['currency'] }} {{ $detail['sales'] === null ? 'Unavailable' : number_format((float) $detail['sales'], 2) }}</td><td style="padding:9px;border-bottom:1px solid #edf1f7">{{ ucfirst(strtolower(str_replace('_', ' ', $detail['fulfillment_status']))) }}</td></tr>@endforeach</tbody>
        </table></div>
    @endif
</section>
