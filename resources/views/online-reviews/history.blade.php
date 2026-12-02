@extends('layouts.app')

@section('title', 'Online Review History')
@section('subtitle', 'Daily manually recorded review additions')

@section('content')
<section class="card border-0 shadow-sm">
    <div class="card-body p-4">
        <div class="d-flex justify-content-between align-items-start mb-3"><div><h2 class="h5 mb-1">{{ $tracking->project->name }} - {{ $accountTypes[$tracking->account_type] }}</h2><p class="text-muted small mb-0">Starting baseline: {{ number_format($tracking->initial_total_reviews) }}</p></div><a href="{{ route('online-reviews.index') }}" class="btn btn-outline-secondary">Back to Online Reviews</a></div>
        @if($days->isEmpty())
            <p class="text-muted mb-0">No daily review additions have been saved yet.</p>
        @else
            <div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>Report Date</th><th class="text-end">Reviews Added</th><th class="text-end">Updated</th></tr></thead><tbody>
                @foreach($days as $day)<tr><td>{{ $day->report_date->format('M d, Y') }}</td><td class="text-end"><form method="post" action="{{ route('online-reviews.history.update', [$tracking->id, $day->id]) }}" class="d-flex justify-content-end gap-2">@csrf @method('PUT')<input class="form-control form-control-sm text-end" style="max-width:110px" type="number" name="reviews_added" min="0" step="1" value="{{ $day->reviews_added }}" aria-label="Reviews added on {{ $day->report_date->format('M d, Y') }}"><button class="btn btn-sm btn-outline-primary" type="submit">Save</button></form></td><td class="text-end">{{ $day->updated_at->format('M d, Y g:i A') }}</td></tr>@endforeach
            </tbody></table></div>
            <div class="mt-3">{{ $days->links() }}</div>
        @endif
    </div>
</section>
@endsection

