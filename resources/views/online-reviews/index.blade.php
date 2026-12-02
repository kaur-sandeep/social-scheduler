@extends('layouts.app')

@section('title', 'Online Review Tracking')
@section('subtitle', 'Manually record and review cumulative ratings for your projects')

@section('content')
<section class="card border-0 shadow-sm">
    <div class="card-body p-4">
        <div class="d-flex align-items-center justify-content-between gap-3 mb-3"><div><h2 class="h5 mb-1">Online Review Tracking</h2><p class="text-muted small mb-0">Manually maintained cumulative review counts.</p></div><span class="rounded-circle bg-warning-subtle text-warning d-inline-flex align-items-center justify-content-center" style="width:44px;height:44px"><i class="bi bi-star fs-5"></i></span></div>
        @if($trackings->isEmpty())
            <p class="text-muted mb-0">No online review tracking has been configured yet.</p>
        @else
            <div class="table-responsive"><table class="table table-hover align-middle mb-0">
                <thead><tr><th>Project Name</th><th>Account Type</th><th class="text-end">Total Reviews</th><th class="text-end">Added Today</th><th class="text-end">Last 7 Days</th><th class="text-end">Actions</th></tr></thead>
                <tbody>@foreach($trackings as $tracking)<tr>
                    <td class="fw-semibold">{{ $tracking->project?->name }}</td><td><span class="badge rounded-pill text-bg-light border">{{ ['google_review' => 'Google Review', 'tripadvisor' => 'Tripadvisor'][$tracking->account_type] ?? $tracking->account_type }}</span></td>
                    <td class="text-end">{{ number_format($tracking->total_reviews) }}</td><td class="text-end">{{ number_format($tracking->reviews_added_today) }}</td><td class="text-end">{{ number_format($tracking->reviews_added_last_7_days) }}</td>
                    <td class="text-end text-nowrap"><button type="button" class="btn btn-sm btn-outline-primary js-edit-review-tracking" data-project="{{ $tracking->project_id }}" data-account="{{ $tracking->account_type }}"><i class="bi bi-pencil-square"></i> Edit</button> <a class="btn btn-sm btn-outline-secondary" href="{{ route('online-reviews.history', $tracking->id) }}"><i class="bi bi-clock-history"></i> History</a></td>
                </tr>@endforeach</tbody>
            </table></div>
        @endif
    </div>
</section>

<div class="modal fade" id="reviewTrackingModal" tabindex="-1" aria-labelledby="reviewTrackingTitle" aria-hidden="true"><div class="modal-dialog">
    <form method="post" action="{{ route('online-reviews.store') }}" class="modal-content border-0 shadow">@csrf
        <div class="modal-header"><div><h2 class="modal-title h5" id="reviewTrackingTitle">Add Review Tracking</h2><p class="text-muted small mb-0">Choose a project and review platform.</p></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body">
            <div class="mb-3"><label for="review_project_id" class="form-label">Project Name <span class="text-danger">*</span></label><select id="review_project_id" name="project_id" class="form-select" required><option value="">Select project</option>@include('comment-reports.partials.project-options', ['projectOptionValue' => 'id', 'selectedProject' => old('project_id')])</select></div>
            <div class="mb-3"><label for="review_account_type" class="form-label">Account Type <span class="text-danger">*</span></label><select id="review_account_type" name="account_type" class="form-select" required><option value="">Select account type</option><option value="google_review" @selected(old('account_type') === 'google_review')>Google Review</option><option value="tripadvisor" @selected(old('account_type') === 'tripadvisor')>Tripadvisor</option></select></div>
            <div id="reviewLookupStatus" class="small text-muted" aria-live="polite"></div>
            <div id="reviewInitialFields" class="d-none"><label for="initial_total_reviews" class="form-label">Initial Total Reviews <span class="text-danger">*</span></label><input type="number" min="0" step="1" id="initial_total_reviews" name="initial_total_reviews" class="form-control" value="{{ old('initial_total_reviews') }}"><div class="form-text">This baseline is not counted as today's additions.</div></div>
            <div id="reviewDailyFields" class="d-none"><div class="mb-3"><label for="previous_total_reviews" class="form-label">Previous Total Reviews</label><input type="text" id="previous_total_reviews" class="form-control" readonly></div><div><label for="reviews_added" class="form-label">How many reviews were added today?</label><input type="number" min="0" step="1" id="reviews_added" name="reviews_added" class="form-control" value="{{ old('reviews_added', 0) }}"></div></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary" id="saveReviewTracking" disabled><i class="bi bi-check2-circle me-1"></i> Save Tracking</button></div>
    </form>
</div></div>

@endsection

@push('scripts')
<script>
(() => {
    const reviewModal = document.getElementById('reviewTrackingModal');
    const projectSelect = document.getElementById('review_project_id');
    const accountSelect = document.getElementById('review_account_type');
    const initialFields = document.getElementById('reviewInitialFields');
    const dailyFields = document.getElementById('reviewDailyFields');
    const status = document.getElementById('reviewLookupStatus');
    const saveButton = document.getElementById('saveReviewTracking');
    const lookupUrl = @json(route('online-reviews.lookup'));
    let requestVersion = 0;
    async function loadReviewTracking() {
        const version = ++requestVersion;
        initialFields.classList.add('d-none'); dailyFields.classList.add('d-none'); saveButton.disabled = true; status.textContent = '';
        if (!projectSelect.value || !accountSelect.value) return;
        status.textContent = 'Loading tracking details…';
        try {
            const query = new URLSearchParams({project_id: projectSelect.value, account_type: accountSelect.value});
            const response = await fetch(`${lookupUrl}?${query}`, {headers: {'Accept': 'application/json'}, credentials: 'same-origin'});
            if (!response.ok) throw new Error("Unable to load tracking details.");
            const result = await response.json();
            if (version !== requestVersion) return;
            if (result.configured) {
                document.getElementById('previous_total_reviews').value = Number(result.previous_total_reviews).toLocaleString();
                document.getElementById('reviews_added').value = result.reviews_added_today;
                dailyFields.classList.remove('d-none'); status.textContent = `Tracking is configured. Today is ${result.today}.`;
            } else {
                document.getElementById('initial_total_reviews').value = '';
                initialFields.classList.remove('d-none'); status.textContent = 'Set the current total as the starting baseline.';
            }
            saveButton.disabled = false;
        } catch (error) { if (version === requestVersion) status.textContent = error.message; }
    }
    projectSelect.addEventListener('change', () => { document.getElementById('initial_total_reviews').value = ''; loadReviewTracking(); });
    accountSelect.addEventListener('change', () => { document.getElementById('initial_total_reviews').value = ''; loadReviewTracking(); });
    document.querySelectorAll('.js-edit-review-tracking').forEach(button => button.addEventListener('click', () => {
        projectSelect.value = button.dataset.project; accountSelect.value = button.dataset.account;
        bootstrap.Modal.getOrCreateInstance(reviewModal).show(); loadReviewTracking();
    }));
    reviewModal.addEventListener('hidden.bs.modal', () => { requestVersion++; projectSelect.value = ''; accountSelect.value = ''; status.textContent = ''; initialFields.classList.add('d-none'); dailyFields.classList.add('d-none'); document.getElementById('initial_total_reviews').value = ''; });
    @if($errors->any())
        projectSelect.value = @json(old('project_id', '')); accountSelect.value = @json(old('account_type', ''));
        bootstrap.Modal.getOrCreateInstance(reviewModal).show();
        (async () => {
            await loadReviewTracking();
            @if($errors->has('initial_total_reviews')) document.getElementById('initial_total_reviews').value = @json(old('initial_total_reviews')); initialFields.classList.remove('d-none'); saveButton.disabled = false; @endif
            @if($errors->has('reviews_added')) document.getElementById('reviews_added').value = @json(old('reviews_added')); dailyFields.classList.remove('d-none'); saveButton.disabled = false; @endif
        })();
    @endif
})();
</script>
@endpush
