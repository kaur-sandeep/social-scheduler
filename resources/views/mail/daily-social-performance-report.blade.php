<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Daily Social Media Performance Report</title>
    <style>@media only screen and (max-width:600px){.sales-tile-cell{display:block!important;width:100%!important;padding:0 0 10px!important}.sales-tiles{width:100%!important}.shopify-period-cell{display:block!important;width:100%!important;padding:0 0 8px!important}}</style>
</head>
<body style="margin:0;background:#fff;font-family:Arial,Helvetica,sans-serif;color:#17243a">
<div style="width:100%;margin:0;padding:0">
    <main style="background:transparent;padding:0;border:0;border-radius:0">
        <p style="margin:0 0 18px;color:#35465e;line-height:1.55">Hello Team,<br>Please find the social media report below.</p>
        @php
            $kotinaBookings = collect(data_get($report, 'kotina_sales.bookings', []))
                ->filter(fn ($booking) => is_array($booking) && (filled($booking['booking_number'] ?? null) || filled($booking['property'] ?? null) || filled($booking['total_price'] ?? null)))
                ->values();
            $shopifyOrders = collect(data_get($report, 'shopify_sales.orders', []));
            $hasKotinaSales = $kotinaBookings->isNotEmpty();
            $kotinaSalesTotal = data_get($report, 'kotina_sales.total_sales');
            $kotinaBookingTotal = is_numeric(data_get($report, 'kotina_sales.total_bookings'))
                ? (int) data_get($report, 'kotina_sales.total_bookings')
                : $kotinaBookings->count();
            $shopifyTotalOrders = $shopifyOrders->count();
            $shopifySalesTotal = data_get($report, 'shopify_sales.total_sales');
            $showShopifyTile = $shopifyOrders->isNotEmpty() || is_numeric($shopifySalesTotal) || is_numeric(data_get($report, 'shopify_sales.total_orders'));
            $salesTileCount = (int) $hasKotinaSales + (int) $showShopifyTile;
            $shopifySevenDayOrders = (int) data_get($report, 'shopify_sales_7_days.total_orders', count(data_get($report, 'shopify_sales_7_days.orders', [])));
            $shopifySevenDaySales = data_get($report, 'shopify_sales_7_days.total_sales');
        @endphp
        @if($salesTileCount > 0)
            <h2 style="font-size:18px;margin:0 0 8px;color:#172b4d">Sales Overview</h2>
            <table role="presentation" class="sales-tiles" style="border-collapse:separate;border-spacing:8px 0;width:calc(100% + 16px);margin:0 0 18px  -8px;table-layout:fixed"><tr>
                @if($hasKotinaSales)
                    <td class="sales-tile-cell" style="width:{{ $showShopifyTile ? '35%' : '100%' }};vertical-align:top;padding:0 4px 8px">
                        <table role="presentation" height="100%" style="width:100%;height:100%;border-collapse:separate;border-spacing:0;background:#eff7ff;border:1px solid #c8def5;border-radius:9px"><tr><td height="100%" style="height:100%;padding:13px">
                            <h3 style="font-size:15px;margin:0 0 10px;color:#173b63">Wheels Belize Sales</h3>
                            <table role="presentation" height="90" style="width:100%;height:90px;border-collapse:separate;border-spacing:0;background:#fff;border:1px solid #c8def5;border-radius:7px"><tr><td style="padding:10px">
                                <table role="presentation" style="width:100%;border-collapse:collapse;font-size:12px;color:#35465e"><tr>
                                    <td style="width:33.33%;vertical-align:top;padding:4px 5px 4px 0">Total Bookings<br><strong style="display:inline-block;margin-top:4px;font-size:18px;color:#172b4d">{{ number_format($kotinaBookingTotal) }}</strong></td>
                                    <td style="width:33.33%;vertical-align:top;padding:4px 5px">Total Sales Amount ($)<br><strong style="display:inline-block;margin-top:4px;font-size:18px;color:#172b4d">{{ is_numeric($kotinaSalesTotal) ? '$'.number_format((float) $kotinaSalesTotal, 2) : 'Unavailable' }}</strong></td>
                                    <td style="width:33.33%;vertical-align:top;padding:4px 0 4px 5px">Carts Out on Rent Yesterday<br><strong style="display:inline-block;margin-top:4px;font-size:18px;color:#172b4d">{{ is_numeric(data_get($report, 'kotina_sales.cart_out_on_rent_today')) ? number_format((int) data_get($report, 'kotina_sales.cart_out_on_rent_today')) : 'Unavailable' }}</strong></td>
                                </tr></table>
                            </td></tr></table>
                        </td></tr></table>
                    </td>
                @endif
                @if($showShopifyTile)
                    <td class="sales-tile-cell" style="width:{{ $hasKotinaSales ? '65%' : '100%' }};vertical-align:top;padding:0 4px 8px">
                        <table role="presentation" style="width:100%;border-collapse:separate;border-spacing:0;background:#effaf3;border:1px solid #c8ead3;border-radius:9px"><tr><td style="padding:13px">
                            <h3 style="font-size:15px;margin:0 0 10px;color:#175b35">The Tourist Point Sales</h3>
                            <table role="presentation" style="width:100%;border-collapse:separate;border-spacing:6px 0;font-size:12px;color:#35465e"><tr>
                                <td class="shopify-period-cell" style="width:50%;vertical-align:top;padding:0 3px 0 0">
                                    <table role="presentation" style="width:100%;border-collapse:separate;border-spacing:0;background:#fff;border:1px solid #c8ead3;border-radius:7px"><tr><td style="padding:10px">
                                        <h4 style="font-size:13px;margin:0 0 8px;color:#175b35">Yesterday</h4>
                                        <table role="presentation" style="width:100%;border-collapse:collapse"><tr>
                                            <td style="width:33.33%;vertical-align:top;padding:4px 5px 4px 0">Total Orders<br><strong style="display:inline-block;margin-top:3px;font-size:16px;color:#172b4d">{{ number_format($shopifyTotalOrders) }}</strong></td>
                                            <td style="width:33.33%;vertical-align:top;padding:4px 5px">Total Sales Amount<br><strong style="display:inline-block;margin-top:3px;font-size:16px;color:#172b4d">{{ is_numeric($shopifySalesTotal) ? '$'.number_format((float) $shopifySalesTotal, 2) : 'Unavailable' }}</strong></td>
                                        </tr>
                                        </table>
                                    </td></tr></table>
                                </td>
                                <td class="shopify-period-cell" style="width:50%;vertical-align:top;padding:0 0 0 3px">
                                    <table role="presentation" style="width:100%;border-collapse:separate;border-spacing:0;background:#fff;border:1px solid #c8ead3;border-radius:7px"><tr><td style="padding:10px">
                                        <h4 style="font-size:13px;margin:0 0 8px;color:#175b35">Last 7 Days</h4>
                                        <table role="presentation" style="width:100%;border-collapse:collapse"><tr>
                                            <td style="width:33.33%;vertical-align:top;padding:4px 5px 4px 0">Total Orders<br><strong style="display:inline-block;margin-top:3px;font-size:16px;color:#172b4d">{{ number_format($shopifySevenDayOrders) }}</strong></td>
                                            <td style="width:33.33%;vertical-align:top;padding:4px 5px">Total Sales Amount<br><strong style="display:inline-block;margin-top:3px;font-size:16px;color:#172b4d">{{ is_numeric($shopifySevenDaySales) ? '$'.number_format((float) $shopifySevenDaySales, 2) : 'Unavailable' }}</strong></td>
                                        </tr>
                                        </table>
                                    </td></tr></table>
                                </td>
                            </table>
                        </td></tr></table>
                    </td>
                @endif
            </tr></table>
        @endif
        @php($androidAppDownloads = data_get($report, 'app_downloads.android_active_device_installs.downloads'))
        <h2 style="font-size:18px;margin:18px 0 8px;color:#172b4d">Tourist Point App Downloads</h2>
        <table role="presentation" style="width:100%;border-collapse:separate;border-spacing:0;background:#eff7ff;border:1px solid #c8def5;border-radius:9px;margin:0 0 18px"><tr><td style="padding:13px">
            <div style="font-size:12px;color:#35465e">Android active device installs</div>
            <strong style="display:inline-block;margin-top:4px;font-size:20px;color:#172b4d">{{ is_numeric($androidAppDownloads) && data_get($report, 'app_downloads.android_active_device_installs.status') === 'available' ? number_format((int) $androidAppDownloads) : 'Unavailable' }}</strong>
            @if(data_get($report, 'app_downloads.android_active_device_installs.status') === 'available')
                <div style="font-size:11px;color:#68778b;margin-top:4px">Latest report: {{ \Illuminate\Support\Carbon::parse(data_get($report, 'app_downloads.android_active_device_installs.report_date'))->format('M j, Y') }}</div>
            @endif
        </td></tr></table>
        @php($hiddenColumnKeys = ['yesterday_unique_views', 'seven_day_unique_views', 'yesterday_likes', 'seven_day_likes', 'yesterday_shares', 'seven_day_shares', 'yesterday_saves', 'seven_day_saves'])
        @php($visibleColumnCount = count($report['columns']) - count($hiddenColumnKeys))
        @foreach($report['table_groups'] as $tableGroup)
            @php($gaTraffic = data_get($report, 'ga4_traffic.businesses.'.$tableGroup['brand']))
            @if(!empty($tableGroup['rows']) || $gaTraffic)
                <h3 style="font-size:15px;margin:18px 0 6px">{{ $tableGroup['brand'] }}</h3>
                @if(!empty($tableGroup['rows']))
                <div style="overflow-x:auto;border:1px solid #dce4f0;border-radius:8px;margin-bottom:12px">
                    <table style="border-collapse:collapse;width:100%;min-width:900px;font-size:12px">
                        <thead><tr>@foreach($report['columns'] as $index => $column)@if(!in_array($report['column_keys'][$index], $hiddenColumnKeys, true))<th style="background:#edf3fb;text-align:left;padding:9px;border-bottom:1px solid #dce4f0;white-space:nowrap">{{ $column }}</th>@endif @endforeach</tr></thead>
                        <tbody>@foreach($tableGroup['rows'] as $row)<tr>@foreach($report['column_keys'] as $key)@if(!in_array($key, $hiddenColumnKeys, true))<td style="padding:9px;border-bottom:1px solid #edf1f7;white-space:nowrap;{{ $key === 'yesterday_net_change' && is_numeric($row[$key] ?? null) ? 'color:'.($row[$key] >= 0 ? '#15803d' : '#b42318').';font-weight:bold;' : '' }}">@php($value=$row[$key]??null){{ $key === 'following' && !is_numeric($value) ? 'Unavailable' : (is_array($value) ? (count($value) ? collect($value)->map(fn($count,$type)=>$type.': '.$count)->join(', ') : '0') : (\App\Support\ReportMetric::isNumericField($key) ? \App\Support\ReportMetric::display($value) : ($value ?? ''))) }}</td>@endif @endforeach</tr>@endforeach</tbody>
                    </table>
                </div>
                @endif
                @if($gaTraffic)
                    <div style="border:1px solid #e1e7f0;border-radius:10px;padding:12px;margin:12px 0 18px;background:#fbfcfe">
                        <h4 style="font-size:14px;margin:2px 0 10px;color:#172b4d">Traffic Progress</h4>
                        @if($gaTraffic['error'])
                            <p style="margin:0;color:#68778b;font-size:12px">{{ $gaTraffic['error'] }}</p>
                        @else
                            <table role="presentation" style="border-collapse:separate;border-spacing:6px 0;width:100%;margin:0 0 12px"><tr>
                                @foreach($report['ga4_traffic']['periods'] as $period => $periodInfo)
                                    <td style="width:33.33%;vertical-align:top;border:1px solid #e1e7f0;border-top:3px solid {{ $loop->first ? '#3567ed' : ($loop->last ? '#14966a' : '#6652e8') }};border-radius:8px;padding:11px;background:#fff">
                                        <small style="font-size:10px;color:#53657d;text-transform:uppercase">{{ $periodInfo['label'] }}</small>
                                        <strong style="display:block;font-size:21px;color:#172b4d;margin-top:5px">{{ number_format($gaTraffic['metrics'][$period]['total'] ?? 0) }}</strong>
                                    </td>
                                @endforeach
                            </tr></table>
                            @if($tableGroup['brand'] === 'Tourist Point' && isset($report['specific_url_traffic']))
                                @php($urlTraffic = $report['specific_url_traffic'])
                                <h4 style="font-size:14px;margin:14px 0 8px;color:#172b4d">Specific URL Traffic Performance</h4>
                                <div style="overflow-x:auto;border:1px solid #e1e7f0;border-radius:7px;background:#fff;margin-bottom:12px">
                                    <table style="border-collapse:collapse;width:100%;min-width:600px;font-size:12px">
                                        <thead><tr><th style="background:#f5f7fb;text-align:left;padding:8px;border-bottom:1px solid #e1e7f0">URL / Campaign</th>@foreach($urlTraffic['periods'] as $period => $label)<th style="background:#f5f7fb;text-align:right;padding:8px;border-bottom:1px solid #e1e7f0">{{ $label }}</th>@endforeach</tr></thead>
                                        <tbody>@foreach($urlTraffic['entries'] as $entry)<tr><td style="padding:8px;border-bottom:1px solid #edf1f7"><strong>{{ $entry['name'] }}</strong></td>@foreach($urlTraffic['periods'] as $period => $label)<td style="padding:8px;text-align:right;border-bottom:1px solid #edf1f7">{{ isset($entry['errors'][$period]) ? 'Unavailable' : number_format($entry['sessions'][$period] ?? 0) }}</td>@endforeach</tr>@endforeach</tbody>
                                    </table>
                                </div>
                            @endif
                            @php($channels = collect(['yesterday','last_7_days','month'])->flatMap(fn($period) => array_keys($gaTraffic['metrics'][$period]['channels'] ?? []))->unique()->sort()->values())
                            <div style="overflow-x:auto;border:1px solid #e1e7f0;border-radius:7px;background:#fff">
                                <table style="border-collapse:collapse;width:100%;min-width:460px;font-size:12px">
                                    <thead><tr><th style="background:#f5f7fb;text-align:left;padding:8px;border-bottom:1px solid #e1e7f0">Channel</th><th style="background:#f5f7fb;text-align:left;padding:8px;border-bottom:1px solid #e1e7f0">Yesterday</th><th style="background:#f5f7fb;text-align:left;padding:8px;border-bottom:1px solid #e1e7f0">Last 7 Days</th><th style="background:#f5f7fb;text-align:left;padding:8px;border-bottom:1px solid #e1e7f0">This Month</th></tr></thead>
                                    <tbody>
                                    @foreach($channels as $channel)<tr><td style="padding:8px;border-bottom:1px solid #edf1f7">{{ $channel }}</td>@foreach(['yesterday','last_7_days','month'] as $period)<td style="padding:8px;text-align:left;border-bottom:1px solid #edf1f7">{{ number_format($gaTraffic['metrics'][$period]['channels'][$channel] ?? 0) }}</td>@endforeach</tr>@endforeach</tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                @endif
                @if($tableGroup['brand'] === 'Wheels Belize' && $hasKotinaSales)
                    @include('mail.partials.kotina-sales-performance', ['sales' => $report['kotina_sales']])
                @endif
            @endif
        @endforeach
        @include('mail.partials.shopify-sales-performance', ['shopify' => $report['shopify_sales'] ?? []])
        <h2 style="font-size:18px;margin:24px 0 8px">Online Review Performance</h2>
        @php($reviewTrackings = $report['online_review_performance'] ?? collect())
        @if($reviewTrackings->isEmpty())
            <p style="margin:0 0 12px;color:#68778b;font-size:12px">No online review tracking has been configured.</p>
        @else
            <div style="overflow-x:auto;border:1px solid #dce4f0;border-radius:8px;margin-bottom:12px">
                <table style="border-collapse:collapse;width:100%;min-width:600px;font-size:12px">
                    <thead><tr><th style="background:#edf3fb;text-align:left;padding:9px;border-bottom:1px solid #dce4f0">Project</th><th style="background:#edf3fb;text-align:left;padding:9px;border-bottom:1px solid #dce4f0">Platform</th><th style="background:#edf3fb;text-align:right;padding:9px;border-bottom:1px solid #dce4f0">Total Reviews</th><th style="background:#edf3fb;text-align:right;padding:9px;border-bottom:1px solid #dce4f0">Added Yesterday</th><th style="background:#edf3fb;text-align:right;padding:9px;border-bottom:1px solid #dce4f0">Last 7 Days</th></tr></thead>
                    <tbody>@foreach($reviewTrackings as $reviewTracking)<tr>
                        <td style="padding:9px;border-bottom:1px solid #edf1f7">{{ $reviewTracking->project?->name }}</td>
                        <td style="padding:9px;border-bottom:1px solid #edf1f7">{{ ['google_review' => 'Google Review', 'tripadvisor' => 'Tripadvisor'][$reviewTracking->account_type] ?? $reviewTracking->account_type }}</td>
                        <td style="padding:9px;text-align:right;border-bottom:1px solid #edf1f7">{{ number_format($reviewTracking->total_reviews) }}</td><td style="padding:9px;text-align:right;border-bottom:1px solid #edf1f7">{{ number_format($reviewTracking->reviews_added_today) }}</td><td style="padding:9px;text-align:right;border-bottom:1px solid #edf1f7">{{ number_format($reviewTracking->reviews_added_last_7_days) }}</td>
                    </tr>@endforeach</tbody>
                </table>
            </div>
        @endif
        @if(collect($report['table_groups'])->every(fn ($group) => empty($group['rows'])) && collect($report['ga4_traffic']['businesses'] ?? [])->every(fn ($business) => !empty($business['error'])))
            <p style="padding:14px;text-align:center;color:#68778b">No active Facebook, Instagram, or TikTok accounts were found.</p>
        @endif
        @if(!empty($report['comment_report_rows']))
        <h2 style="font-size:18px;margin:24px 0 8px">Comments Report Summary</h2>
        <p style="margin:0 0 12px;color:#68778b;font-size:12px">Comments totals are grouped by report date. {{ $report['comment_day_label'] }}: {{ $report['comment_day_date'] }} &nbsp;|&nbsp; Last 7 days: {{ $report['comment_seven_day_label'] }}</p>
        <div style="overflow-x:auto;border:1px solid #dce4f0;border-radius:8px;margin-bottom:12px">
            <table style="border-collapse:collapse;width:100%;min-width:600px;font-size:12px">
                <thead><tr>
                    <th style="background:#edf3fb;text-align:left;padding:10px;border-bottom:1px solid #dce4f0">Project Name</th>
                    <th style="background:#edf3fb;text-align:left;padding:10px;border-bottom:1px solid #dce4f0">Account Type</th>
                    <th style="background:#edf3fb;text-align:right;padding:10px;border-bottom:1px solid #dce4f0">{{ $report['comment_day_label'] }} Comments Count</th>
                    <th style="background:#edf3fb;text-align:right;padding:10px;border-bottom:1px solid #dce4f0">Last 7 Days Comments Count</th>
                </tr></thead>
                <tbody>
                    @foreach($report['comment_report_rows'] as $commentRow)
                        <tr>
                            <td style="padding:10px;border-bottom:1px solid #edf1f7">{{ $commentRow['project_name'] }}</td>
                            <td style="padding:10px;border-bottom:1px solid #edf1f7">{{ $commentRow['account_type'] }}</td>
                            <td style="padding:10px;text-align:right;border-bottom:1px solid #edf1f7">{{ number_format($commentRow['day_comments']) }}</td>
                            <td style="padding:10px;text-align:right;border-bottom:1px solid #edf1f7">{{ number_format($commentRow['seven_day_comments']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
        @if(!empty($report['comment_detail_rows']))
        <h3 style="font-size:15px;margin:18px 0 8px">Comments details and post URLs</h3>
        <div style="overflow-x:auto;border:1px solid #dce4f0;border-radius:8px;margin-bottom:12px">
            <table style="border-collapse:collapse;width:100%;min-width:800px;font-size:12px;table-layout:fixed">
                <thead><tr>
                    <th style="width:105px;background:#edf3fb;text-align:left;padding:10px;border-bottom:1px solid #dce4f0">Report Date</th>
                    <th style="width:140px;background:#edf3fb;text-align:left;padding:10px;border-bottom:1px solid #dce4f0">Project Name</th>
                    <th style="width:100px;background:#edf3fb;text-align:left;padding:10px;border-bottom:1px solid #dce4f0">Account Type</th>
                    <th style="background:#edf3fb;text-align:left;padding:10px;border-bottom:1px solid #dce4f0">Comment</th>
                    <th style="width:190px;background:#edf3fb;text-align:left;padding:10px;border-bottom:1px solid #dce4f0">Post URL</th>
                </tr></thead>
                <tbody>
                    @foreach($report['comment_detail_rows'] as $detailRow)
                        <tr>
                            <td style="vertical-align:top;padding:10px;border-bottom:1px solid #edf1f7">{{ $detailRow['report_date'] }}</td>
                            <td style="vertical-align:top;padding:10px;border-bottom:1px solid #edf1f7;overflow-wrap:anywhere">{{ $detailRow['project_name'] }}</td>
                            <td style="vertical-align:top;padding:10px;border-bottom:1px solid #edf1f7">{{ $detailRow['account_type'] }}</td>
                            <td style="vertical-align:top;padding:10px;border-bottom:1px solid #edf1f7;white-space:pre-wrap;overflow-wrap:anywhere">{{ $detailRow['comment_text'] }}</td>
                            <td style="vertical-align:top;padding:10px;border-bottom:1px solid #edf1f7;overflow-wrap:anywhere"><a href="{{ $detailRow['post_url'] }}" style="color:#1769aa">View post</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
        <h2 style="font-size:18px;margin:24px 0 8px">Performance Summary</h2>
        <p style="margin:0 0 12px;color:#68778b;font-size:12px">Current period: {{ $report['current_period']['label'] }} &nbsp;|&nbsp; Previous period: {{ $report['previous_period']['label'] }}</p>
        @foreach($report['brand_summaries'] as $brandSummary)
            <h3 style="font-size:15px;margin:16px 0 5px">{{ $brandSummary['brand'] }}</h3>
            @php($platformGroups = collect($brandSummary['accounts'])->map(fn ($account) => ['platform' => $account['account_type'] ?? 'Other', 'points' => $account['comparison']['points'] ?? []])->filter(fn ($account) => !empty($account['points']))->groupBy('platform'))
            @foreach($platformGroups as $platform => $accounts)
                <h4 style="font-size:13px;margin:10px 0 3px">{{ $platform }}</h4>
                <ul style="margin:0;padding-left:22px;color:#35465e;line-height:1.6">
                    @foreach($accounts as $account)
                        @foreach($account['points'] as $point)
                            <li style="padding:1px 0">{{ $point }}</li>
                        @endforeach
                    @endforeach
                </ul>
            @endforeach
        @endforeach
        <p style="margin:20px 0 0;color:#35465e;line-height:1.55">Regards,<br>Team Cogniter</p>
    </main>
</div>
</body>
</html>
