<div style="border:1px solid #e1e7f0;border-radius:10px;padding:12px;margin:12px 0 18px;background:#fbfcfe">
    <h4 style="font-size:15px;margin:2px 0 10px;color:#172b4d">Wheels Belize Daily Sales</h4>
    <p style="margin:0 0 12px;color:#35465e;font-size:12px">
        <strong>Total Number of Bookings:</strong> {{ number_format($sales['total_bookings']) }}
        @if($sales['total_sales'] !== null) &nbsp;|&nbsp; <strong>Total Sales Amount (USD):</strong> ${{ number_format((float) $sales['total_sales'], 2) }} @endif
        @if($sales['cart_out_on_rent_today'] !== null) &nbsp;|&nbsp; <strong>Carts Out on Rent Today (API summary):</strong> {{ number_format((int) $sales['cart_out_on_rent_today']) }} @endif
    </p>
    @if($sales['bookings'] === [])
        <p style="margin:0;color:#68778b;font-size:12px">No bookings were returned for this sales report.</p>
    @else
        <div style="overflow-x:auto;border:1px solid #dce4f0;border-radius:8px;background:#fff">
            <table style="border-collapse:collapse;width:100%;min-width:760px;font-size:12px">
                <thead><tr>@foreach(['Booking ID','Property / Cart','Pickup Date & Time','Return Date & Time','Status','Payment','Base Price','Tax','Insurance','Discount','Total Price'] as $heading)<th style="background:#edf3fb;text-align:left;padding:9px;border-bottom:1px solid #dce4f0;white-space:nowrap">{{ $heading }}</th>@endforeach</tr></thead>
                <tbody>@foreach($sales['bookings'] as $booking)<tr>
                    <td style="padding:9px;border-bottom:1px solid #edf1f7">{{ $booking['booking_number'] }}</td>
                    <td style="padding:9px;border-bottom:1px solid #edf1f7">{{ $booking['property'] }}{{ $booking['cart_number'] ? ' / '.$booking['cart_number'] : '' }}</td>
                    <td style="padding:9px;border-bottom:1px solid #edf1f7;white-space:nowrap">{{ $booking['pickup_date_time'] ?: '—' }}</td>
                    <td style="padding:9px;border-bottom:1px solid #edf1f7;white-space:nowrap">{{ $booking['return_date_time'] ?: '—' }}</td>
                    <td style="padding:9px;border-bottom:1px solid #edf1f7">{{ $booking['booking_status'] }}</td>
                    <td style="padding:9px;border-bottom:1px solid #edf1f7">{{ $booking['payment_status'] }}</td>
                    @foreach(['base_price', 'tax_amount', 'insurance', 'discount', 'total_price'] as $amount)<td style="padding:9px;border-bottom:1px solid #edf1f7;white-space:nowrap">{{ $booking[$amount] === null ? '—' : '$'.number_format((float) $booking[$amount], 2) }}</td>@endforeach
                </tr>@endforeach</tbody>
            </table>
        </div>
    @endif
</div>
