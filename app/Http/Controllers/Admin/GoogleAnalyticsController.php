<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GoogleAnalyticsAccount;
use App\Models\GoogleAnalyticsProperty;
use App\Models\Project;
use App\Services\GoogleAnalyticsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class GoogleAnalyticsController extends Controller
{
    private function admin(Request $request): void { abort_unless($request->user()->is_admin, 403); }

    public function index(Request $request): View
    {
        $this->admin($request);
        return view('google-analytics.index', [
            'accounts' => GoogleAnalyticsAccount::with('properties.project')->where('user_id', $request->user()->id)->orderBy('email')->get(),
            'projects' => Project::query()->orderBy('name')->get(),
        ]);
    }

    public function connect(Request $request, GoogleAnalyticsService $google): RedirectResponse
    {
        $this->admin($request);
        abort_unless(config('google.analytics.client_id') && config('google.analytics.client_secret') && config('google.analytics.redirect_uri'), 503, 'Google Analytics OAuth is not configured.');
        $state = Str::random(48);
        $request->session()->put('google_analytics_oauth', ['state' => $state, 'account_id' => null]);
        return redirect()->away($google->authorizationUrl($state));
    }

    public function reconnect(Request $request, GoogleAnalyticsAccount $account, GoogleAnalyticsService $google): RedirectResponse
    {
        $this->admin($request);
        abort_unless($account->user_id === $request->user()->id, 404);
        $state = Str::random(48);
        $request->session()->put('google_analytics_oauth', ['state' => $state, 'account_id' => $account->id]);
        return redirect()->away($google->authorizationUrl($state));
    }

    public function callback(Request $request, GoogleAnalyticsService $google): RedirectResponse
    {
        $this->admin($request);
        $pending = $request->session()->pull('google_analytics_oauth');
        if (!$pending || !hash_equals($pending['state'], (string) $request->query('state')) || !$request->filled('code')) {
            return redirect()->route('google-analytics.index')->with('error', 'Google authorization was cancelled or could not be validated.');
        }
        try {
            $tokens = $google->exchange($request->query('code'));
            $identity = $google->identity($tokens['access_token']);
            $account = $pending['account_id'] ? GoogleAnalyticsAccount::where('user_id', $request->user()->id)->findOrFail($pending['account_id']) : GoogleAnalyticsAccount::firstOrNew(['user_id' => $request->user()->id, 'email' => $identity['email']]);
            $account->fill(['email' => $identity['email'], 'access_token' => $tokens['access_token'], 'refresh_token' => $tokens['refresh_token'] ?? $account->refresh_token,
                'token_expires_at' => now()->addSeconds((int) ($tokens['expires_in'] ?? 3600)), 'status' => 'connected']);
            $account->save();
            $this->syncProperties($account, $google);
            return redirect()->route('google-analytics.index')->with('success', 'Google account connected and GA4 properties refreshed.');
        } catch (Throwable $e) {
            report($e);
            return redirect()->route('google-analytics.index')->with('error', 'Google account connection failed. Check OAuth setup and Analytics permissions.');
        }
    }

    private function syncProperties(GoogleAnalyticsAccount $account, GoogleAnalyticsService $google): void
    {
        $seen = [];
        foreach ($google->properties($account) as $data) {
            $seen[] = $data['property_id'];
            GoogleAnalyticsProperty::updateOrCreate(['property_id' => $data['property_id']], ['google_analytics_account_id' => $account->id, 'name' => $data['name'], 'account_name' => $data['account_name'], 'website_url' => $data['website_url']]);
        }
        $account->properties()->whereNotIn('property_id', $seen ?: [''])->update(['status' => 'unavailable']);
        $account->update(['last_checked_at' => now(), 'status' => 'connected']);
    }

    public function refresh(Request $request, GoogleAnalyticsAccount $account, GoogleAnalyticsService $google): RedirectResponse
    {
        $this->admin($request); abort_unless($account->user_id === $request->user()->id, 404);
        try { $this->syncProperties($account, $google); return back()->with('success', 'GA4 properties refreshed.'); }
        catch (Throwable $e) { report($e); return back()->with('error', 'Properties could not be refreshed. Check account access and reconnect if needed.'); }
    }

    public function assign(Request $request, GoogleAnalyticsProperty $property): RedirectResponse
    {
        $this->admin($request); abort_unless($property->account->user_id === $request->user()->id, 404);
        $data = $request->validate(['project_id' => ['nullable', 'integer', 'exists:projects,id']]);
        if (!empty($data['project_id'])) {
            $duplicate = GoogleAnalyticsProperty::where('project_id', $data['project_id'])->whereKeyNot($property->id)->exists();
            if ($duplicate) return back()->withErrors(['project_id' => 'This project already has a GA4 property assigned.']);
        }
        $property->update(['project_id' => $data['project_id'] ?? null]);
        return back()->with('success', 'GA4 property assignment saved.');
    }

    public function test(Request $request, GoogleAnalyticsProperty $property, GoogleAnalyticsService $google): RedirectResponse
    {
        $this->admin($request); abort_unless($property->account->user_id === $request->user()->id, 404);
        try { $google->test($property); return back()->with('success', 'GA4 property connection succeeded.'); }
        catch (Throwable $e) { report($e); $property->update(['status' => 'error']); return back()->with('error', 'GA4 property check failed. Confirm access or reconnect the Google account.'); }
    }

    public function disconnect(Request $request, GoogleAnalyticsAccount $account): RedirectResponse
    {
        $this->admin($request); abort_unless($account->user_id === $request->user()->id, 404);
        $account->delete();
        return back()->with('success', 'Google account disconnected.');
    }
}
