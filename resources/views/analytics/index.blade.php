@extends('layouts.app')
@section('title', 'Analytics Overview')
@section('subtitle', 'Combined Meta account performance · '.$since.' to '.$until)
@section('content')
@php
    $metricValue = fn ($metric) => is_numeric(data_get($metric, 'total_value.value'))
        ? data_get($metric, 'total_value.value')
        : collect($metric['values'] ?? [])->sum(fn ($point) => is_numeric($point['value'] ?? null) ? $point['value'] : 0);
    $reportFollowers = function ($report) use ($metricValue) {
        $followers = data_get($report, 'data.account.followers_count');
        if (($report['platform'] ?? null) === 'instagram') {
            $followerInsight = collect(data_get($report, 'data.insights', []))->firstWhere('name', 'follower_count');
            $insightFollowers = $followerInsight ? $metricValue($followerInsight) : null;
            if (is_numeric($insightFollowers) && $insightFollowers > 0) return $insightFollowers;
        }
        if (is_numeric($followers)) return $followers;
        if (($report['platform'] ?? null) === 'instagram' && isset($insightFollowers) && is_numeric($insightFollowers)) return $insightFollowers;
        return null;
    };
    $facebookFollowers = collect($reports)->filter(fn ($report) => ($report['platform'] ?? null) === 'facebook')->sum(fn ($report) => is_numeric($reportFollowers($report)) ? $reportFollowers($report) : 0);
    $instagramFollowers = collect($reports)->filter(fn ($report) => ($report['platform'] ?? null) === 'instagram')->sum(fn ($report) => is_numeric($reportFollowers($report)) ? $reportFollowers($report) : 0);
    $metricTotal = fn ($name) => collect($reports)->sum(fn ($report) => collect(data_get($report, 'data.insights', []))->where('name', $name)->sum(fn ($metric) => $metricValue($metric)));
    $contentTotal = collect($reports)->sum(fn ($report) => $report['published_count'] ?? 0);
@endphp
<style>.overview-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:14px;margin-bottom:18px}.overview-card{background:#fff;border:1px solid #e7ebf0;border-radius:12px;padding:18px}.overview-card small{color:#667085}.overview-card strong{display:block;font-size:1.6rem;margin:6px 0}</style>
<div class="panel mb-3"><form method="get" class="d-flex flex-wrap align-items-end gap-3"><div><label class="form-label">Platform</label><select class="form-select" name="platform"><option value="all" @selected($platform==='all')>All Platforms</option><option value="facebook" @selected($platform==='facebook')>Facebook</option><option value="instagram" @selected($platform==='instagram')>Instagram</option></select></div><div><label class="form-label">Period</label><select class="form-select" name="range">@foreach(['today'=>'Today','yesterday'=>'Yesterday','last_7_days'=>'Last 7 Completed Days','last_30_days'=>'Last 30 Days','this_month'=>'This Month','last_month'=>'Last Month'] as $key=>$label)<option value="{{ $key }}" @selected($range===$key)>{{ $label }}</option>@endforeach</select></div><button class="btn btn-primary">Apply</button></form></div>
@if(auth()->user()->is_admin)
<div class="d-flex justify-content-end flex-wrap gap-2 mb-3"><form id="send-test-report-form" method="post" action="{{ route('analytics.send-test-report') }}">@csrf<button id="send-test-report-button" class="btn btn-outline-primary" type="submit"><i class="bi bi-envelope-check me-1"></i> <span>Send Test Report</span></button></form><form id="send-whatsapp-test-form" method="post" action="{{ route('analytics.send-whatsapp-test') }}">@csrf<button id="send-whatsapp-test-button" class="btn btn-outline-success" type="submit"><i class="bi bi-whatsapp me-1"></i> <span>Send Test WhatsApp Message</span></button></form>
@if(filled(config('services.whatsapp.test_template_name')))<form id="send-whatsapp-template-test-form" method="post" action="{{ route('analytics.send-whatsapp-template-test') }}">@csrf<button id="send-whatsapp-template-test-button" class="btn btn-outline-success" type="submit"><i class="bi bi-whatsapp me-1"></i> <span>Send Template Test</span></button></form>@endif</div>
@if(config('services.whatsapp.enabled') && filled(config('services.whatsapp.test_recipient')) && filled(config('services.whatsapp.test_template_name')))<div class="d-flex justify-content-end mb-3"><form id="send-whatsapp-report-test-form" method="post" action="{{ route('analytics.send-whatsapp-report-test') }}">@csrf<button id="send-whatsapp-report-test-button" class="btn btn-success" type="submit"><i class="bi bi-whatsapp me-1"></i> <span>Send WhatsApp Report Test</span></button></form></div>@endif
<div id="send-test-report-notice" class="alert d-none" role="status" aria-live="polite"></div>
<div id="send-whatsapp-test-notice" class="alert d-none" role="status" aria-live="polite"></div>
@endif
<div class="alert alert-info">Combined audience is the sum of connected account follower totals. It does not represent unique people. Reach and views remain separated by platform and account.</div>
<div class="overview-grid"><div class="overview-card"><small>Facebook followers</small><strong>{{ number_format($facebookFollowers) }}</strong><small>Current followers across connected Facebook Pages</small></div><div class="overview-card"><small>Facebook views · selected period</small><strong>{{ number_format($metricTotal('page_media_view')) }}</strong><small>Metric totals across Facebook accounts</small></div><div class="overview-card"><small>Instagram followers</small><strong>{{ number_format($instagramFollowers) }}</strong><small>Current followers across connected Instagram accounts</small></div><div class="overview-card"><small>Instagram views · selected period</small><strong>{{ number_format($metricTotal('views')) }}</strong><small>Metric totals across Instagram accounts</small></div><div class="overview-card"><small>Published posts in period</small><strong>{{ number_format($contentTotal) }}</strong><small>Counts from the connected Facebook and Instagram APIs</small></div></div>
<style>
.ga-traffic{border:1px solid #e5eaf1;border-radius:14px;padding:20px;background:#fff;margin-bottom:18px}
.ga-traffic-heading{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:14px}
.ga-traffic-heading h2,.ga-business h3{font-size:1rem;font-weight:700;margin:0}
.ga-period-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}
.ga-period-card{border:1px solid #e5eaf1;border-top:3px solid #3567ed;border-radius:12px;padding:15px;background:#fff}
.ga-period-card:nth-child(2){border-top-color:#6652e8}.ga-period-card:nth-child(3){border-top-color:#14966a}
.ga-period-card small{color:#53657d;text-transform:uppercase;font-size:.72rem}.ga-period-card strong{display:block;font-size:1.55rem;margin-top:5px;color:#172b4d}
.ga-businesses{display:grid;grid-template-columns:repeat(auto-fit,minmax(290px,1fr));gap:14px;margin-top:16px}
.ga-business{border:1px solid #e5eaf1;border-radius:12px;padding:15px;min-width:0}.ga-business h3{margin-bottom:4px}.ga-business .ga-property{font-size:.77rem;color:#667085;margin-bottom:12px}
.ga-business table{font-size:.82rem;margin-bottom:0}.ga-business th{color:#667085;font-weight:600;white-space:nowrap}
@media(max-width:680px){.ga-period-grid{grid-template-columns:1fr}.ga-traffic{padding:14px}}
</style>
<section class="ga-traffic">
    <div class="ga-traffic-heading"><div><h2>Traffic Progress</h2><div class="text-muted small">GA4 sessions across assigned or matching connected properties</div></div><span class="text-muted small">Source: Google Analytics 4</span></div>
    <div class="ga-period-grid">
        @foreach($trafficLabels as $key => $label)
            <div class="ga-period-card"><small>{{ $label }}</small><strong>{{ number_format($trafficTotals[$key] ?? 0) }}</strong></div>
        @endforeach
    </div>
    <div class="ga-businesses">
        @foreach($trafficBusinesses as $business => $businessData)
            <article class="ga-business">
                <h3>{{ $business }}</h3>
                @if($businessData['property'])
                    <div class="ga-property">{{ $businessData['property']->name }} · Property {{ $businessData['property']->property_id }}</div>
                    @if($businessData['error'])<div class="text-warning small">{{ $businessData['error'] }}</div>
                    @else
                        <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Channel</th><th>Yesterday</th><th>Last 7 days</th><th>This month</th></tr></thead><tbody>
                            <tr class="fw-bold"><td>Total sessions</td>@foreach(['yesterday','last_7_days','month'] as $period)<td>{{ number_format($businessData['metrics'][$period]['total'] ?? 0) }}</td>@endforeach</tr>
                            @php($channels = collect(['yesterday','last_7_days','month'])->flatMap(fn($period) => array_keys($businessData['metrics'][$period]['channels'] ?? []))->unique()->sort()->values())
                            @foreach($channels as $channel)<tr><td>{{ $channel }}</td>@foreach(['yesterday','last_7_days','month'] as $period)<td>{{ number_format($businessData['metrics'][$period]['channels'][$channel] ?? 0) }}</td>@endforeach</tr>@endforeach
                        </tbody></table></div>
                    @endif
                @else
                    <div class="text-muted small">No connected GA4 property matched this business. Assign its property in Integrations → Google Analytics.</div>
                @endif
            </article>
        @endforeach
    </div>
</section>
<div class="row g-3">
@forelse($reports as $report)
    <div class="col-12 col-xl-6"><div class="panel h-100">
        <div class="d-flex justify-content-between align-items-start"><div><h2>{{ $report['platform']==='facebook' ? 'Facebook' : 'Instagram' }}</h2><div class="text-muted">{{ $report['platform']==='instagram' ? '@'.($report['page']->instagram_username ?: $report['page']->page_name) : $report['page']->page_name }}</div></div><a class="btn btn-sm btn-outline-primary" href="{{ route('accounts.analytics',['page'=>$report['page'],'platform'=>$report['platform'],'range'=>$range]) }}">Open report</a></div>
        @if($report['error'])<div class="alert alert-warning mt-3">{{ $report['error'] }}</div>@else
            <div class="d-flex flex-wrap gap-4 mt-3"><span>Followers: <strong>{{ is_numeric($reportFollowers($report)) ? number_format($reportFollowers($report)) : 'Not available' }}</strong></span><span>Published posts in period: <strong>{{ number_format($report['published_count'] ?? 0) }}</strong></span></div>
            <div class="d-flex flex-wrap gap-2 mt-3">@foreach($report['data']['insights'] as $insight)<span class="badge text-bg-light">{{ str($insight['title'] ?? $insight['name'])->replace('_',' ')->title() }} · selected period: {{ is_numeric($metricValue($insight)) ? number_format($metricValue($insight)) : 'Not available' }}</span>@endforeach</div>
        @endif
    </div></div>
@empty
    <div class="col-12"><div class="panel text-muted">No active Facebook or Instagram accounts are connected for this user.</div></div>
@endforelse
</div>
<div class="text-muted small mt-3">Generated {{ now()->timezone(auth()->user()->timezone ?: config('app.timezone'))->format('M d, Y h:i A') }}. Metric availability depends on account type, Graph API version, and granted permissions.</div>
@if(auth()->user()->is_admin)
@push('scripts')<script>
(() => {
    const form = document.getElementById('send-test-report-form');
    const button = document.getElementById('send-test-report-button');
    const notice = document.getElementById('send-test-report-notice');
    const whatsappForm = document.getElementById('send-whatsapp-test-form');
    const whatsappButton = document.getElementById('send-whatsapp-test-button');
    const whatsappNotice = document.getElementById('send-whatsapp-test-notice');
    const templateForm = document.getElementById('send-whatsapp-template-test-form');
    const reportTestForm = document.getElementById('send-whatsapp-report-test-form');
    if (!form || !button || !notice) return;
    let sending = false;
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (sending) return;
        if (!window.confirm('Are you sure you want to generate and send the daily social media analytics report to the configured manager email address?')) return;
        sending = true;
        button.disabled = true;
        button.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span><span>Sending Report...</span>';
        notice.className = 'alert d-none';
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
                body: new FormData(form),
                credentials: 'same-origin'
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(result.message || 'The report email could not be sent.');
            notice.textContent = result.message || 'Daily social media analytics report has been generated and sent successfully.';
            notice.className = 'alert alert-success';
        } catch (error) {
            notice.textContent = error.message || 'The report email could not be sent. Please check the application log.';
            notice.className = 'alert alert-danger';
        } finally {
            sending = false;
            button.disabled = false;
            button.innerHTML = '<i class="bi bi-envelope-check me-1"></i> <span>Send Test Report</span>';
        }
    });

    const statusLabels = {accepted: 'Message accepted by Meta. Delivery is still unconfirmed.', sent: 'Sent by WhatsApp.', delivered: 'Delivered to the recipient.', read: 'Read by the recipient.', failed: 'Message failed.'};
    const attachWhatsAppTest = (testForm, testButton, defaultLabel) => {
        if (!testForm || !testButton) return;
        let sendingWhatsApp = false;
        testForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (sendingWhatsApp) return;
            sendingWhatsApp = true;
            testButton.disabled = true;
            testButton.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span><span>Sending WhatsApp Message...</span>';
            whatsappNotice.className = 'alert d-none';
            try {
                const response = await fetch(testForm.action, {method: 'POST', headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, body: new FormData(testForm), credentials: 'same-origin'});
                const result = await response.json().catch(() => ({}));
                if (!response.ok) throw new Error(result.message || 'The WhatsApp test message could not be sent.');
                whatsappNotice.className = 'alert alert-success';
                const statusUrl = result.record_id ? @json(url('/analytics-overview/whatsapp-test')) + '/' + result.record_id : null;
                const showStatus = (data) => {
                    const label = statusLabels[data.status] || statusLabels.accepted;
                    whatsappNotice.textContent = label + (data.wamid ? ' Message ID: ' + data.wamid : '');
                    if (data.status === 'failed' && data.failure_description) whatsappNotice.textContent += ' ' + data.failure_description + (data.failure_code ? ' (Code ' + data.failure_code + ')' : '');
                    whatsappNotice.className = data.status === 'failed' ? 'alert alert-danger' : 'alert alert-success';
                };
                showStatus({status: result.status || 'accepted', wamid: result.message_id});
                if (statusUrl && result.status === 'accepted') {
                    for (let attempt = 0; attempt < 15; attempt++) {
                        await new Promise(resolve => setTimeout(resolve, 2000));
                        const statusResponse = await fetch(statusUrl, {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'});
                        if (!statusResponse.ok) break;
                        const current = await statusResponse.json();
                        showStatus({...current, wamid: result.message_id});
                        if (current.status !== 'accepted') break;
                    }
                }
            } catch (error) {
                whatsappNotice.textContent = error.message || 'The WhatsApp test message could not be sent. Please check the application log.';
                whatsappNotice.className = 'alert alert-danger';
            } finally {
                sendingWhatsApp = false;
                testButton.disabled = false;
                testButton.innerHTML = defaultLabel;
            }
        });
    };
    attachWhatsAppTest(whatsappForm, whatsappButton, '<i class="bi bi-whatsapp me-1"></i> <span>Send Test WhatsApp Message</span>');
    attachWhatsAppTest(templateForm, document.getElementById('send-whatsapp-template-test-button'), '<i class="bi bi-whatsapp me-1"></i> <span>Send Template Test</span>');
    attachWhatsAppTest(reportTestForm, document.getElementById('send-whatsapp-report-test-button'), '<i class="bi bi-whatsapp me-1"></i> <span>Send WhatsApp Report Test</span>');
})();
</script>@endpush
@endif
@endsection
