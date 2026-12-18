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
@endsection
