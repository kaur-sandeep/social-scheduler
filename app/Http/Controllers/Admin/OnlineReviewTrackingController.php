<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OnlineReviewTracking;
use App\Models\Project;
use App\Services\OnlineReviewTrackingSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OnlineReviewTrackingController extends Controller
{
    private const ACCOUNT_TYPES = ['google_review' => 'Google Review', 'tripadvisor' => 'Tripadvisor'];

    public function index(Request $request): View
    {
        $today = Carbon::now(config('social_reports.timezone', 'Asia/Kolkata'))->toDateString();

        return view('online-reviews.index', [
            'trackings' => app(OnlineReviewTrackingSummary::class)->forDate($today, $request->user()->id),
            'projects' => Project::where('user_id', $request->user()->id)->orderBy('name')->get(),
        ]);
    }

    public function lookup(Request $request): JsonResponse
    {
        $data = $request->validate([
            'project_id' => ['required', 'integer', Rule::exists('projects', 'id')->where(fn ($query) => $query->where('user_id', $request->user()->id)->whereNull('deleted_at'))],
            'account_type' => ['required', Rule::in(array_keys(self::ACCOUNT_TYPES))],
        ]);
        $date = Carbon::now(config('social_reports.timezone', 'Asia/Kolkata'))->toDateString();
        $tracking = OnlineReviewTracking::where('project_id', $data['project_id'])->where('account_type', $data['account_type'])->first();

        if (! $tracking) {
            return response()->json(['configured' => false, 'today' => $date]);
        }

        $addedToday = $tracking->days()->whereDate('report_date', $date)->value('reviews_added');
        $previousTotal = $tracking->initial_total_reviews + (int) $tracking->days()->whereDate('report_date', '<', $date)->sum('reviews_added');

        return response()->json([
            'configured' => true,
            'today' => $date,
            'previous_total_reviews' => $previousTotal,
            'reviews_added_today' => (int) ($addedToday ?? 0),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'project_id' => ['required', 'integer', Rule::exists('projects', 'id')->where(fn ($query) => $query->where('user_id', $request->user()->id)->whereNull('deleted_at'))],
            'account_type' => ['required', Rule::in(array_keys(self::ACCOUNT_TYPES))],
            'initial_total_reviews' => ['nullable', 'integer', 'min:0'],
            'reviews_added' => ['nullable', 'integer', 'min:0'],
        ]);
        $date = Carbon::now(config('social_reports.timezone', 'Asia/Kolkata'))->toDateString();

        DB::transaction(function () use ($data, $date): void {
            $project = Project::whereKey($data['project_id'])->lockForUpdate()->firstOrFail();
            $tracking = OnlineReviewTracking::where('project_id', $project->id)->where('account_type', $data['account_type'])->lockForUpdate()->first();

            if (! $tracking) {
                validator($data, ['initial_total_reviews' => ['required', 'integer', 'min:0']])->validate();
                OnlineReviewTracking::create([
                    'project_id' => $project->id,
                    'account_type' => $data['account_type'],
                    'initial_total_reviews' => $data['initial_total_reviews'],
                ]);
                return;
            }

            validator($data, ['reviews_added' => ['required', 'integer', 'min:0']])->validate();
            $day = $tracking->days()->whereDate('report_date', $date)->first();
            if ($day) {
                $day->update(['reviews_added' => $data['reviews_added']]);
            } else {
                $tracking->days()->create(['report_date' => $date, 'reviews_added' => $data['reviews_added']]);
            }
        });

        return redirect()->route('online-reviews.index')->with('success', 'Online review tracking saved successfully.');
    }

    public function history(Request $request, int $tracking): View
    {
        $reviewTracking = OnlineReviewTracking::whereHas('project', fn ($query) => $query->where('user_id', $request->user()->id))
            ->with('project')
            ->findOrFail($tracking);

        return view('online-reviews.history', [
            'tracking' => $reviewTracking,
            'days' => $reviewTracking->days()->orderByDesc('report_date')->paginate(30)->withQueryString(),
            'accountTypes' => self::ACCOUNT_TYPES,
        ]);
    }

    public function updateDay(Request $request, int $tracking, int $day): RedirectResponse
    {
        $data = $request->validate(['reviews_added' => ['required', 'integer', 'min:0']]);
        $reviewTracking = OnlineReviewTracking::whereHas('project', fn ($query) => $query->where('user_id', $request->user()->id))->findOrFail($tracking);
        $reviewTracking->days()->findOrFail($day)->update(['reviews_added' => $data['reviews_added']]);

        return redirect()->route('online-reviews.history', $tracking)->with('success', 'Review history entry updated.');
    }
}
