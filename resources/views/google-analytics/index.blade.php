@extends('layouts.app')
@section('title', 'Google Analytics')
@section('subtitle', 'Connect Google accounts and assign GA4 properties to projects')
@section('content')
<div class="d-flex justify-content-end mb-3"><a class="btn btn-primary" href="{{ route('google-analytics.connect') }}"><i class="bi bi-google"></i> Connect Google Account</a></div>
<section class="panel mb-4">
    <h2 class="h5 mb-3">Connected Google Accounts</h2>
    <div class="table-responsive"><table class="table app-table align-middle"><thead><tr><th>Email</th><th>Status</th><th>GA4 properties</th><th>Connected</th><th>Last API check</th><th>Actions</th></tr></thead><tbody>
    @forelse($accounts as $account)
        <tr><td>{{ $account->email }}</td><td><span class="badge text-bg-{{ $account->status === 'connected' ? 'success' : 'warning' }}">{{ str_replace('_', ' ', ucfirst($account->status)) }}</span></td><td>{{ $account->properties->count() }}</td><td>{{ $account->created_at->format('M j, Y') }}</td><td>{{ $account->last_checked_at?->format('M j, Y H:i') ?? 'Never' }}</td><td><div class="d-flex gap-2 flex-wrap">
            <form method="post" action="{{ route('google-analytics.refresh', $account) }}">@csrf<button class="btn btn-sm btn-outline-primary">Refresh properties</button></form>
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('google-analytics.reconnect', $account) }}">Reconnect</a>
            <form method="post" action="{{ route('google-analytics.disconnect', $account) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" data-confirm-delete data-confirm-title="Disconnect Google account" data-confirm-message="Disconnect {{ $account->email }} and remove its property connections?">Disconnect</button></form>
        </div></td></tr>
    @empty<tr><td colspan="6" class="text-muted">No Google accounts connected.</td></tr>@endforelse
    </tbody></table></div>
</section>
<section class="panel">
    <div class="d-flex justify-content-between align-items-center mb-3"><div><h2 class="h5 mb-1">GA4 Properties</h2><p class="text-muted mb-0">Each project can have one assigned property. Assignments can be changed at any time.</p></div></div>
    <div class="table-responsive"><table class="table app-table align-middle"><thead><tr><th>Property</th><th>Property ID</th><th>Google account</th><th>Website URL</th><th>Project assignment</th><th>Status</th><th></th></tr></thead><tbody>
    @php($properties = $accounts->flatMap->properties)
    @forelse($properties as $property)
        <tr><td>{{ $property->name }}<small class="d-block text-muted">{{ $property->account_name }}</small></td><td>{{ $property->property_id }}</td><td>{{ $property->account->email }}</td><td>{{ $property->website_url ?: 'Not provided by Google' }}</td><td><form class="d-flex gap-2" method="post" action="{{ route('google-analytics.assign', $property) }}">@csrf @method('PUT')<select class="form-select form-select-sm" name="project_id"><option value="">Unassigned</option>@foreach($projects as $project)<option value="{{ $project->id }}" @selected($property->project_id === $project->id)>{{ $project->name }}</option>@endforeach</select><button class="btn btn-sm btn-outline-primary">Save</button></form></td><td>{{ ucfirst($property->status) }}</td><td><form method="post" action="{{ route('google-analytics.test', $property) }}">@csrf<button class="btn btn-sm btn-outline-secondary">Test connection</button></form></td></tr>
    @empty<tr><td colspan="7" class="text-muted">No GA4 properties found. Connect an account or refresh its property list.</td></tr>@endforelse
    </tbody></table></div>
</section>
@endsection
