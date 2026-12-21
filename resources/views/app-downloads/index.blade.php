@extends('layouts.app')

@section('title', 'Tourist Point App Downloads')
@section('subtitle', 'Check the latest Android and iOS download data returned by each store')

@section('content')
<div class="panel mb-4">
    <div class="panel-header">
        <div>
            <h2>Last 10 days</h2>
            <p>{{ \Illuminate\Support\Carbon::parse($startDate)->format('M j, Y') }} – {{ \Illuminate\Support\Carbon::parse($endDate)->format('M j, Y') }}</p>
        </div>
        <form method="GET" action="{{ route('app-downloads.index') }}" class="d-flex align-items-end gap-2">
            <div>
                <label for="report-date" class="form-label mb-1">End date</label>
                <input id="report-date" class="form-control" type="date" name="date" value="{{ $endDate }}">
            </div>
            <button class="btn btn-primary" type="submit"><i class="bi bi-arrow-clockwise me-1"></i>Refresh</button>
        </form>
    </div>
    <div class="row g-3 mb-3">
        <div class="col-12">
            <div class="border rounded p-3 h-100">
                <div class="text-muted small">Google Play active device installs</div>
                @if(data_get($androidLifetimeTotal, 'status') === 'available')
                    <div class="fs-4 fw-semibold">{{ number_format((int) data_get($androidLifetimeTotal, 'downloads')) }}</div>
                    <div class="text-muted small">Latest available report snapshot: {{ \Illuminate\Support\Carbon::parse(data_get($androidLifetimeTotal, 'report_date'))->format('M j, Y') }}. Counts devices with the app installed that have been active recently.</div>
                @else
                    <div class="text-muted">Unavailable</div>
                    <div class="text-muted small">No active device installs value was found in the available Google Play reports. Check the administrator diagnostics below.</div>
                @endif
            </div>
        </div>
        <div class="col-sm-6">
            <div class="border rounded p-3 h-100">
                <div class="text-muted small">Android downloads in this range</div>
                <div class="fs-4 fw-semibold">{{ number_format($androidTotal) }}</div>
                <div class="text-muted small">Across {{ $androidAvailableCount }} of {{ count($history) }} available days</div>
            </div>
        </div>
        <div class="col-sm-6">
            <div class="border rounded p-3 h-100">
                <div class="text-muted small">iOS downloads in this range</div>
                <div class="fs-4 fw-semibold">{{ number_format($iosTotal) }}</div>
                <div class="text-muted small">Across {{ $iosAvailableCount }} of {{ count($history) }} available days</div>
            </div>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table app-table align-middle mb-0">
            <thead><tr><th>Date</th><th class="text-end">Android</th><th class="text-end">iOS</th></tr></thead>
            <tbody>
            @foreach($history as $day)
                <tr>
                    <td>{{ \Illuminate\Support\Carbon::parse($day['date'])->format('M j, Y') }}</td>
                    <td class="text-end">
                        @if(data_get($day, 'android.status') === 'available')
                            <span class="badge text-bg-success">{{ number_format((int) data_get($day, 'android.downloads')) }}</span>
                        @else
                            <span class="badge text-bg-secondary">Unavailable</span>
                        @endif
                    </td>
                    <td class="text-end">
                        @if(data_get($day, 'ios.status') === 'available')
                            <span class="badge text-bg-success">{{ number_format((int) data_get($day, 'ios.downloads')) }}</span>
                        @else
                            <span class="badge text-bg-secondary">Unavailable</span>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
<p class="text-muted small">“Unavailable” means the store report or its credentials could not provide a count for that date. Google Play reports can be delayed; errors are recorded in the Laravel log.</p>
@if(auth()->user()->is_admin)
<div class="panel mt-4">
    <div class="panel-header">
        <div>
            <h2>Google Play diagnostics</h2>
            <p>Report lookup details for the current installed count. Detailed diagnostics are visible to administrators only.</p>
        </div>
    </div>
    @if($googlePlayDiagnostics === [])
        <p class="text-muted mb-0">No Google Play diagnostics were recorded for this request. Check whether the selected dates were already cached.</p>
    @else
        <div class="table-responsive">
            <table class="table app-table align-middle mb-0">
                <thead><tr><th>Status</th><th>Service account</th><th>Object URI</th><th>API code</th><th>Reason</th><th>Error</th></tr></thead>
                <tbody>
                @foreach($googlePlayDiagnostics as $diagnostic)
                    <tr>
                        <td>{{ data_get($diagnostic, 'status', '—') }}</td>
                        <td class="text-break">{{ data_get($diagnostic, 'service_account_email', 'not available') }}</td>
                        <td class="text-break"><code>{{ data_get($diagnostic, 'uri', '—') }}</code></td>
                        <td>{{ data_get($diagnostic, 'code', '—') }}</td>
                        <td class="text-break">{{ data_get($diagnostic, 'reason', '—') }}</td>
                        <td class="text-break">{{ data_get($diagnostic, 'message', '—') }}</td>
                    </tr>
                    @if(data_get($diagnostic, 'metadata'))
                        <tr><td colspan="6"><details><summary>Google API error metadata</summary><pre class="small mb-0 mt-2">{{ json_encode(data_get($diagnostic, 'metadata'), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre></td></tr>
                    @endif
                    @if(data_get($diagnostic, 'api_response'))
                        <tr><td colspan="6"><details><summary>Google Storage error response</summary><pre class="small mb-0 mt-2">{{ json_encode(data_get($diagnostic, 'api_response'), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre></td></tr>
                    @endif
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endif
@endsection
