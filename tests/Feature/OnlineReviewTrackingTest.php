<?php

namespace Tests\Feature;

use App\Models\OnlineReviewTracking;
use App\Models\OnlineReviewTrackingDay;
use App\Models\Project;
use App\Models\User;
use App\Services\OnlineReviewTrackingSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class OnlineReviewTrackingTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        config(['social_reports.timezone' => 'Asia/Kolkata']);
        Carbon::setTestNow(Carbon::parse('2026-12-01 12:00:00', 'Asia/Kolkata'));
        $this->user = User::factory()->create();
        $this->project = Project::create(['user_id' => $this->user->id, 'name' => 'Wheels Belize']);
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_it_creates_a_baseline_without_recording_additions(): void
    {
        $this->post(route('online-reviews.store'), [
            'project_id' => $this->project->id,
            'account_type' => 'google_review',
            'initial_total_reviews' => 125,
        ])->assertRedirect(route('online-reviews.index'));

        $tracking = OnlineReviewTracking::firstOrFail();
        $this->assertSame(125, $tracking->initial_total_reviews);
        $this->assertDatabaseCount('online_review_tracking_days', 0);
        $summary = app(OnlineReviewTrackingSummary::class)->forDate('2026-12-01')->first();
        $this->assertSame(125, $summary->total_reviews);
        $this->assertSame(0, $summary->reviews_added_today);
        $this->assertSame(0, $summary->reviews_added_last_7_days);
    }

    public function test_online_reviews_page_shows_scoped_review_tracking_ui(): void
    {
        $this->get(route('online-reviews.index'))->assertOk()->assertSee('Add Review Tracking')->assertSee('Online Review Tracking')->assertSee('Wheels Belize');
        $this->get(route('comment-reports.index'))->assertOk()->assertDontSee('Add Review Tracking')->assertDontSee('Online Review Tracking');
    }

    public function test_saving_again_replaces_today_value_instead_of_adding_it_twice(): void
    {
        $tracking = OnlineReviewTracking::create(['project_id' => $this->project->id, 'account_type' => 'google_review', 'initial_total_reviews' => 125]);
        foreach ([3, 4] as $added) {
            $this->post(route('online-reviews.store'), ['project_id' => $this->project->id, 'account_type' => 'google_review', 'reviews_added' => $added])->assertRedirect();
        }

        $this->assertDatabaseCount('online_review_tracking_days', 1);
        $this->assertDatabaseHas('online_review_tracking_days', ['online_review_tracking_id' => $tracking->id, 'report_date' => '2026-12-01 00:00:00', 'reviews_added' => 4]);
        $summary = app(OnlineReviewTrackingSummary::class)->forDate('2026-12-01')->first();
        $this->assertSame(129, $summary->total_reviews);
        $this->assertSame(4, $summary->reviews_added_today);
        $this->getJson(route('online-reviews.lookup', ['project_id' => $this->project->id, 'account_type' => 'google_review']))
            ->assertOk()->assertJson(['previous_total_reviews' => 125, 'reviews_added_today' => 4]);
    }

    public function test_seven_day_summary_includes_today_and_excludes_older_entries(): void
    {
        $tracking = OnlineReviewTracking::create(['project_id' => $this->project->id, 'account_type' => 'tripadvisor', 'initial_total_reviews' => 100]);
        foreach ([['2026-11-24', 99], ['2026-11-25', 2], ['2026-11-26', 1], ['2026-11-27', 0], ['2026-11-28', 3], ['2026-11-29', 1], ['2026-11-30', 2], ['2026-12-01', 3]] as [$date, $count]) {
            OnlineReviewTrackingDay::create(['online_review_tracking_id' => $tracking->id, 'report_date' => $date, 'reviews_added' => $count]);
        }

        $summary = app(OnlineReviewTrackingSummary::class)->forDate('2026-12-01')->first();
        $this->assertSame(12, $summary->reviews_added_last_7_days);
        $this->assertSame(3, $summary->reviews_added_today);
        $this->assertSame(211, $summary->total_reviews);
    }

    public function test_summary_keeps_multiple_projects_and_platforms_separate(): void
    {
        $secondProject = Project::create(['user_id' => $this->user->id, 'name' => 'Tourist Point']);
        OnlineReviewTracking::create(['project_id' => $this->project->id, 'account_type' => 'google_review', 'initial_total_reviews' => 10]);
        OnlineReviewTracking::create(['project_id' => $this->project->id, 'account_type' => 'tripadvisor', 'initial_total_reviews' => 20]);
        OnlineReviewTracking::create(['project_id' => $secondProject->id, 'account_type' => 'tripadvisor', 'initial_total_reviews' => 30]);

        $summary = app(OnlineReviewTrackingSummary::class)->forDate('2026-12-01', $this->user->id);
        $this->assertCount(3, $summary);
        $this->assertSame([10, 20, 30], $summary->pluck('total_reviews')->values()->all());
        $this->assertSame([0, 0, 0], $summary->pluck('reviews_added_today')->values()->all());
    }

    public function test_projects_and_history_are_scoped_to_the_signed_in_user(): void
    {
        $other = User::factory()->create();
        $otherProject = Project::create(['user_id' => $other->id, 'name' => 'Private Project']);
        $this->post(route('online-reviews.store'), ['project_id' => $otherProject->id, 'account_type' => 'google_review', 'initial_total_reviews' => 10])->assertSessionHasErrors('project_id');

        $tracking = OnlineReviewTracking::create(['project_id' => $otherProject->id, 'account_type' => 'tripadvisor', 'initial_total_reviews' => 10]);
        $this->get(route('online-reviews.history', $tracking->id))->assertNotFound();
    }

    public function test_history_can_correct_an_existing_day_without_adding_another_record(): void
    {
        $tracking = OnlineReviewTracking::create(['project_id' => $this->project->id, 'account_type' => 'google_review', 'initial_total_reviews' => 12]);
        $day = OnlineReviewTrackingDay::create(['online_review_tracking_id' => $tracking->id, 'report_date' => '2026-11-30', 'reviews_added' => 2]);

        $this->put(route('online-reviews.history.update', [$tracking->id, $day->id]), ['reviews_added' => 5])->assertRedirect();
        $this->assertDatabaseCount('online_review_tracking_days', 1);
        $this->assertDatabaseHas('online_review_tracking_days', ['id' => $day->id, 'reviews_added' => 5]);
    }
}

