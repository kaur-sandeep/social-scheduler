<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SocialPage;
use App\Models\GoogleAnalyticsProperty;
use App\Models\WhatsAppMessage;
use App\Services\GoogleAnalyticsService;
use App\Services\WhatsAppService;
use App\Services\WhatsAppMessageStatusService;
use App\Services\WhatsAppReportService;
use App\Services\TextBeeReportService;
use App\Services\Social\MetaAnalyticsService;
use App\Services\Social\InstagramLoginService;
use Illuminate\Http\Request;
use App\Services\Social\TikTokService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AnalyticsController extends Controller
{
    public function sendWhatsAppTest(Request $request, WhatsAppService $whatsApp)
    {
        return $this->sendConfiguredWhatsAppTest($request, $whatsApp, false);
    }

    public function sendWhatsAppTemplateTest(Request $request, WhatsAppService $whatsApp)
    {
        abort_unless($request->user()->is_admin, 403);
        abort_unless(filled(config('services.whatsapp.test_template_name')), 404);

        return $this->sendConfiguredWhatsAppTest($request, $whatsApp, true);
    }

    public function whatsappTestStatus(Request $request, WhatsAppMessage $message)
    {
        abort_unless($request->user()->is_admin && $message->user_id === $request->user()->id, 403);

        return response()->json([
            'message_id' => $message->message_id,
            'status' => $message->status,
            'failure_code' => $message->failure_code,
            'failure_description' => $message->failure_description,
            'status_timestamp' => $message->status_timestamp?->toIso8601String(),
        ]);
    }

    public function sendWhatsAppReportTest(Request $request, WhatsAppReportService $whatsAppReport)
    {
        abort_unless($request->user()->is_admin, 403);
        if (! $whatsAppReport->isConfigured()) {
            return response()->json(['message' => 'WhatsApp report delivery is not configured. Check WHATSAPP_ENABLED, WHATSAPP_TEST_RECIPIENT, and WHATSAPP_TEST_TEMPLATE_NAME.'], 422);
        }

        $lock = Cache::lock('manual-whatsapp-report:'.$request->user()->id, 600);
        if (! $lock->get()) {
            return response()->json(['message' => 'A WhatsApp report is already being generated. Please wait before trying again.'], 429);
        }

        try {
            $exitCode = Artisan::call('report:send-daily-social-summary', [
                '--manual' => true,
                '--whatsapp-only' => true,
                '--user-id' => $request->user()->id,
            ]);
            if ($exitCode !== 0) {
                $output = trim(Artisan::output());
                return response()->json([
                    'message' => $output !== '' ? $output : 'The WhatsApp report could not be generated or sent. Check the application log.',
                ], 502);
            }

            $message = WhatsAppMessage::query()
                ->where('user_id', $request->user()->id)
                ->where('message_type', 'report_test')
                ->latest('id')
                ->first();
            if (! $message) {
                return response()->json(['message' => 'The WhatsApp report completed without a stored message ID. Check the application log.'], 502);
            }

            return response()->json([
                'message' => 'Report accepted by Meta. Delivery status will update when the webhook is available.',
                'message_id' => $message->message_id,
                'record_id' => $message->id,
                'status' => $message->status,
            ]);
        } catch (Throwable $exception) {
            Log::error('Manual WhatsApp report test failed.', [
                'user_id' => $request->user()->id,
                'message' => $exception->getMessage(),
            ]);

            return response()->json(['message' => 'The WhatsApp report could not be generated or sent. Check the application log.'], 500);
        } finally {
            try {
                $lock->release();
            } catch (Throwable $exception) {
                Log::warning('Could not release the manual WhatsApp report lock; it will expire automatically.', [
                    'user_id' => $request->user()->id,
                    'message' => $exception->getMessage(),
                ]);
            }
        }
    }

    public function sendTextBeeReportTest(Request $request, TextBeeReportService $textBee)
    {
        abort_unless($request->user()->is_admin, 403);
        if (! $textBee->isConfigured()) {
            return response()->json(['message' => 'TextBee report delivery is not configured. Set TEXTBEE_ENABLED=true and provide TEXTBEE_API_KEY and TEXTBEE_RECIPIENTS.'], 422);
        }

        $lock = Cache::lock('manual-textbee-report:'.$request->user()->id, 600);
        if (! $lock->get()) {
            return response()->json(['message' => 'A TextBee report is already being generated. Please wait before trying again.'], 429);
        }

        try {
            $exitCode = Artisan::call('report:send-daily-social-summary', [
                '--manual' => true,
                '--textbee-only' => true,
                '--user-id' => $request->user()->id,
            ]);
            if ($exitCode !== 0) {
                Log::warning('Manual TextBee report test failed.', [
                    'user_id' => $request->user()->id,
                    'exit_code' => $exitCode,
                    'output' => trim(Artisan::output()),
                ]);

                return response()->json(['message' => 'TextBee did not accept the report. Check the application log.'], 502);
            }

            return response()->json([
                'message' => 'TextBee accepted the report request for '.count(config('services.textbee.recipients', [])).' recipient(s).',
            ]);
        } catch (Throwable $exception) {
            Log::error('Manual TextBee report test failed.', [
                'user_id' => $request->user()->id,
                'message' => $exception->getMessage(),
            ]);

            return response()->json(['message' => 'The report could not be sent through TextBee. Check the application log.'], 500);
        } finally {
            try {
                $lock->release();
            } catch (Throwable $exception) {
                Log::warning('Could not release the manual TextBee report lock; it will expire automatically.', [
                    'user_id' => $request->user()->id,
                    'message' => $exception->getMessage(),
                ]);
            }
        }
    }

    private function sendConfiguredWhatsAppTest(Request $request, WhatsAppService $whatsApp, bool $useTemplate)
    {
        abort_unless($request->user()->is_admin, 403);
        $recipient = (string) config('services.whatsapp.test_recipient', '');
        $maskedRecipient = $recipient === '' ? null : '***'.substr(preg_replace('/\D/', '', $recipient) ?: '', -4);

        try {
            if (! $whatsApp->isConfigured()) {
                throw new \RuntimeException('WhatsApp is not configured. Set WHATSAPP_ENABLED=true and provide the required credentials.');
            }
            if ($recipient === '') {
                throw new \RuntimeException('No WhatsApp test recipient is configured. Set WHATSAPP_TEST_RECIPIENT in the server environment.');
            }

            $result = $useTemplate
                ? $whatsApp->sendTemplateTestMessage(
                    $recipient,
                    (string) config('services.whatsapp.test_template_name'),
                    (string) config('services.whatsapp.test_template_language', 'en_US'),
                )
                : $whatsApp->sendTestMessage(
                    $recipient,
                    'Hello! WhatsApp integration with Social Scheduler is working successfully.',
                );

            $message = WhatsAppMessage::create([
                'user_id' => $request->user()->id,
                'message_id' => $result['message_id'],
                'recipient_masked' => $maskedRecipient,
                'message_type' => $useTemplate ? 'template' : 'text',
                'status' => 'accepted',
                'api_status' => $result['status'],
            ]);
            app(WhatsAppMessageStatusService::class)->applyPending($message);

            Log::info('WhatsApp test message accepted by Meta.', [
                'user_id' => $request->user()->id,
                'recipient' => $maskedRecipient,
                'message_id' => $result['message_id'],
                'api_status' => $result['status'],
                'success' => true,
                'timestamp' => now()->toIso8601String(),
            ]);

            return response()->json([
                'message' => 'Message accepted by Meta. Delivery is still unconfirmed.',
                'message_id' => $message->message_id,
                'record_id' => $message->id,
                'status' => $message->status,
            ]);
        } catch (Throwable $exception) {
            $errorMessage = $exception->getMessage();
            $token = (string) config('services.whatsapp.access_token', '');
            if ($token !== '') {
                $errorMessage = str_replace($token, '[redacted]', $errorMessage);
            }
            Log::warning('WhatsApp test message failed.', [
                'user_id' => $request->user()->id,
                'recipient' => $maskedRecipient,
                'api_status' => $exception->getCode() > 0 ? $exception->getCode() : null,
                'success' => false,
                'error' => $errorMessage,
                'timestamp' => now()->toIso8601String(),
            ]);

            return response()->json(['message' => $errorMessage], 502);
        }
    }

    public function sendTestReport(Request $request)
    {
        abort_unless($request->user()->is_admin, 403);
        if (config('social_reports.recipients', []) === []) {
            return response()->json(['message' => 'No manager email recipients are configured.'], 422);
        }

        $lock = Cache::lock('manual-daily-social-report:'.now(config('social_reports.timezone', 'Asia/Kolkata'))->toDateString(), 600);
        if (! $lock->get()) {
            return response()->json(['message' => 'A report is already being generated. Please wait before trying again.'], 429);
        }

        $lockReleased = false;
        $releaseLock = static function () use ($lock, &$lockReleased): void {
            if ($lockReleased) return;
            $lockReleased = true;

            try {
                $lock->release();
            } catch (Throwable $exception) {
                Log::warning('Could not release the manual daily report lock; it will expire automatically.', [
                    'message' => $exception->getMessage(),
                ]);
            }
        };

        // finally handles normal returns and exceptions; the shutdown callback
        // also handles PHP fatal errors and execution-timeout termination.
        register_shutdown_function($releaseLock);

        try {
            // Fixed server-side command; request data cannot select a command or recipient.
            $exitCode = Artisan::call('report:send-daily-social-summary', ['--manual' => true]);
            if ($exitCode !== 0) {
                Log::warning('Manual daily social report command returned a failure status.', ['user_id' => $request->user()->id, 'exit_code' => $exitCode]);
                return response()->json(['message' => 'The report email could not be sent. Check the mail configuration and application log.'], 502);
            }

            return response()->json(['message' => 'Daily social media analytics report has been generated and sent successfully.']);
        } catch (Throwable $exception) {
            Log::error('Manual daily social report request failed.', ['user_id' => $request->user()->id, 'message' => $exception->getMessage(), 'exception' => $exception]);
            return response()->json(['message' => 'The report email could not be sent. Check the mail configuration and application log.'], 500);
        } finally {
            // The email may already have been sent; release failures must not
            // turn successful delivery into an HTTP error that encourages a resend.
            $releaseLock();
        }
    }

    public function index(Request $request, MetaAnalyticsService $analytics, InstagramLoginService $instagram , TikTokService $tiktok, GoogleAnalyticsService $googleAnalytics): View
    {
        $request->validate(['range' => ['nullable', 'in:today,yesterday,last_7_days,last_30_days,this_month,last_month'], 'platform' => ['nullable', 'in:all,facebook,instagram,tiktok']]);
        $timezone = $request->user()->timezone ?: config('app.timezone');
        $now = now($timezone);
        $range = $request->string('range', 'last_7_days')->toString();
        [$since, $until] = match ($range) {
            'today' => [$now->toDateString(), $now->toDateString()],
            'yesterday' => [$now->copy()->subDay()->toDateString(), $now->copy()->subDay()->toDateString()],
            'last_30_days' => [$now->copy()->subDays(29)->toDateString(), $now->toDateString()],
            'this_month' => [$now->copy()->startOfMonth()->toDateString(), $now->toDateString()],
            'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(), $now->copy()->subMonthNoOverflow()->endOfMonth()->toDateString()],
            default => [$now->copy()->subDays(7)->toDateString(), $now->copy()->subDay()->toDateString()],
        };
        $platform = $request->string('platform', 'all')->toString();
        $pages = SocialPage::query()->with('account')->whereIn('provider', ['facebook', 'instagram', 'tiktok'])->where('status', 'active')
            ->whereHas('account', fn ($q) => $q->where('user_id', $request->user()->id)->where('status', 'active'))
            ->orderBy('page_name')->get();
        $reports = [];
        foreach ($pages as $page) {
            foreach ($page->provider === 'instagram' ? ['instagram'] : ($page->provider === 'tiktok'
                ? ['tiktok'] : ['facebook', 'instagram']) as $channel) {
                if ($page->provider === 'facebook' && $channel === 'instagram' && ! $page->instagram_business_id) continue;
                if ($platform !== 'all' && $platform !== $channel) continue;
                try {
                    if ($page->provider === 'instagram') {
                        $data = $instagram->dashboard($page, $since, $until);
                        $postCount = count($data['media'] ?? []);
                    } elseif ($page->provider === 'tiktok') {
                        $data = $tiktok->dashboard($page, $since, $until);
                        $postCount = count($data['media'] ?? []);
                    } else {
                        $data = $analytics->dashboard($page, $channel, $since, $until);
                        $postCount = $analytics->publishedPostCounts($page, $channel, $since, $until, $until, $timezone, data_get($data, 'account.media_count'))['period'];
                    }
                    $postCounts = ['period' => $postCount];
                    $reports[] = ['page' => $page, 'platform' => $channel, 'data' => $data, 'published_count' => $postCounts['period'], 'error' => null];
                } catch (Throwable $e) {
                    $reports[] = ['page' => $page, 'platform' => $channel, 'data' => null, 'error' => $e->getMessage()];
                }
            }
        }
        $businesses = [
            'Belize On Top' => 'belizeontop',
            'Wheels Belize' => 'wheelsbelize',
            'Tourist Point Belize' => 'touristpoint',
        ];
        $trafficAsOf = $now->copy()->subDay();
        $trafficRanges = [
            'yesterday' => [$trafficAsOf->toDateString(), $trafficAsOf->toDateString()],
            'last_7_days' => [$trafficAsOf->copy()->subDays(6)->toDateString(), $trafficAsOf->toDateString()],
            'month' => [$trafficAsOf->copy()->startOfMonth()->toDateString(), $trafficAsOf->toDateString()],
        ];
        $gaProperties = GoogleAnalyticsProperty::with(['account', 'project'])
            ->whereHas('account', fn ($query) => $query->where('user_id', $request->user()->id))
            ->where('status', '!=', 'unavailable')->get();
        $trafficBusinesses = [];
        foreach ($businesses as $business => $needle) {
            $property = $gaProperties->filter(function (GoogleAnalyticsProperty $candidate) use ($needle): bool {
                $projectName = strtolower(preg_replace('/[^a-z0-9]/i', '', $candidate->project?->name ?? ''));
                return str_contains($projectName, $needle);
            })->first();
            $property ??= $gaProperties->filter(function (GoogleAnalyticsProperty $candidate) use ($needle): bool {
                $propertyName = strtolower(preg_replace('/[^a-z0-9]/i', '', $candidate->name));
                return str_contains($propertyName, $needle);
            })->first();
            $metrics = [];
            $error = null;
            if ($property) foreach ($trafficRanges as $key => [$start, $end]) {
                try {
                    $metrics[$key] = $googleAnalytics->sessionsByChannel($property, $start, $end);
                } catch (Throwable $e) {
                    $error = 'GA4 traffic is temporarily unavailable.';
                    Log::warning('GA4 dashboard traffic lookup failed.', ['business' => $business, 'property_id' => $property->property_id, 'message' => $e->getMessage()]);
                    break;
                }
            }
            $trafficBusinesses[$business] = ['property' => $property, 'metrics' => $metrics, 'error' => $error];
        }
        $trafficTotals = [];
        foreach (array_keys($trafficRanges) as $key) {
            $trafficTotals[$key] = collect($trafficBusinesses)->sum(fn ($business) => data_get($business, "metrics.{$key}.total", 0));
        }
        $trafficLabels = [
            'yesterday' => 'Yesterday Traffic ('.$trafficAsOf->format('M j').')',
            'last_7_days' => 'Last 7 Days Traffic',
            'month' => 'This Month Traffic ('.$trafficAsOf->format('M').')',
        ];
        return view('analytics.index', compact('reports', 'range', 'since', 'until', 'platform', 'trafficBusinesses', 'trafficTotals', 'trafficLabels'));
    }
    //comment this code on 09/11/2026 //
    // public function show(Request $request, SocialPage $page, string $platform, MetaAnalyticsService $analytics, InstagramLoginService $instagram): View|RedirectResponse|StreamedResponse
    // {
    //     abort_unless(in_array($platform, ['facebook', 'instagram'], true), 404);
    //     abort_unless(($page->provider === 'facebook' && ($platform === 'facebook' || $page->instagram_business_id)) || ($page->provider === 'instagram' && $platform === 'instagram'), 404);
    //     abort_unless($page->status === 'active' && $page->account()
    //         ->where('user_id', $request->user()->id)
    //         ->whereIn('status', $page->provider === 'instagram' ? ['active', 'reauthorization_required'] : ['active'])
    //         ->when($request->filled('project_id'), fn ($query) => $query->where('project_id', $request->integer('project_id')))
    //         ->exists(), 404);
    //     $timezone = $request->user()->timezone ?: config('app.timezone');
    //     $request->validate(['range' => ['nullable', 'in:today,yesterday,last_7_days,last_30_days,this_month,last_month,custom'], 'since' => ['nullable', 'date'], 'until' => ['nullable', 'date', 'after_or_equal:since'], 'q' => ['nullable', 'string', 'max:200'], 'type' => ['nullable', 'string', 'max:40']]);
    //     $range = $request->string('range', 'last_7_days')->toString();
    //     $now = now($timezone);
    //     [$since, $until] = match ($range) {
    //         'today' => [$now->toDateString(), $now->toDateString()],
    //         'yesterday' => [$now->copy()->subDay()->toDateString(), $now->copy()->subDay()->toDateString()],
    //         'last_30_days' => [$now->copy()->subDays(29)->toDateString(), $now->toDateString()],
    //         'this_month' => [$now->copy()->startOfMonth()->toDateString(), $now->toDateString()],
    //         'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(), $now->copy()->subMonthNoOverflow()->endOfMonth()->toDateString()],
    //         'custom' => [$request->input('since', $now->toDateString()), $request->input('until', $now->toDateString())],
    //         default => [$now->copy()->subDays(7)->toDateString(), $now->copy()->subDay()->toDateString()],
    //     };
    //     abort_if(Carbon::parse($since)->diffInDays(Carbon::parse($until)) > 366, 422, 'Choose a date range of 367 days or less.');
    //     $projectId = $page->account->project_id;
    //     $accounts = SocialPage::query()->with('account')->where('status', 'active')
    //         ->whereHas('account', fn ($q) => $q->where('user_id', $request->user()->id)->where('project_id', $projectId)->where('status', 'active'))
    //         ->where(function ($q) use ($platform) {
    //             if ($platform === 'instagram') {
    //                 $q->where(fn ($linked) => $linked->where('provider', 'facebook')->whereNotNull('instagram_business_id'))
    //                     ->orWhere('provider', 'instagram');
    //             } else {
    //                 $q->where('provider', 'facebook');
    //             }
    //         })
    //         ->orderBy('page_name')->get();
    //     if ($request->filled('account_id')) {
    //         $selected = $accounts->firstWhere('id', $request->integer('account_id'));
    //         abort_unless($selected, 404);
    //         if (! $selected->is($page)) {
    //             return redirect()->route('accounts.analytics', ['page' => $selected, 'platform' => $platform, 'project_id' => $projectId, 'range' => $range, 'since' => $since, 'until' => $until]);
    //         }
    //     }
    //     $days = Carbon::parse($since)->diffInDays(Carbon::parse($until)) + 1;
    //     $previousUntil = Carbon::parse($since)->subDay();
    //     $previousSince = $previousUntil->copy()->subDays($days - 1);
    //     $data = null; $previous = null; $previousPublishedPostCount = null; $error = null;
    //     try {
    //         if ($page->provider === 'instagram') {
    //             $data = $instagram->dashboard($page, $since, $until);
    //             $data['published_post_count'] = ! empty($data['media_unavailable']) ? null : count($data['media'] ?? []);
    //         } else {
    //             $data = $analytics->dashboard($page, $platform, $since, $until);
    //             $postCounts = $analytics->publishedPostCounts($page, $platform, $since, $until, $until, $timezone, data_get($data, 'account.media_count'));
    //             $data['published_post_count'] = $postCounts['period'];
    //         }
    //     } catch (Throwable $e) {
    //         $error = $e->getMessage();
    //     }
    //     if ($data) {
    //         try {
    //             if ($page->provider === 'instagram') {
    //                 $previous = $instagram->dashboard($page, $previousSince->toDateString(), $previousUntil->toDateString());
    //                 $previousPublishedPostCount = ! empty($previous['media_unavailable']) ? null : count($previous['media'] ?? []);
    //             } else {
    //                 $previous = $analytics->dashboard($page, $platform, $previousSince->toDateString(), $previousUntil->toDateString());
    //                 $previousPublishedPostCount = $analytics->publishedPostCounts(
    //                     $page,
    //                     $platform,
    //                     $previousSince->toDateString(),
    //                     $previousUntil->toDateString(),
    //                     $previousUntil->toDateString(),
    //                     $timezone,
    //                     data_get($previous, 'account.media_count'),
    //                 )['period'];
    //             }
    //         } catch (Throwable) {
    //             // Previous-period data is supplementary; the selected report remains usable.
    //         }
    //     }
    //     if ($request->boolean('csv') && $data) {
    //         $filename = strtolower($platform).'-analytics-'.$since.'-to-'.$until.'.csv';
    //         $data['media'] = collect($data['media'])->filter(function ($item) use ($request) {
    //             $matchesText = ! $request->filled('q') || str_contains(mb_strtolower($item['text'] ?? ''), mb_strtolower($request->string('q')->toString()));
    //             $matchesType = ! $request->filled('type') || ($item['type'] ?? '') === $request->string('type')->toString();
    //             return $matchesText && $matchesType;
    //         })->values()->all();
    //         return Response::streamDownload(function () use ($data, $page, $platform, $since, $until) {
    //             $out = fopen('php://output', 'w');
    //             fputcsv($out, ['Report summary']);
    //             fputcsv($out, ['Platform', 'Account', 'Period', 'Current followers', 'Facebook page likes', 'Published content']);
    //             fputcsv($out, [ucfirst($platform), $page->page_name, "$since to $until", data_get($data, 'account.followers_count', $platform === 'facebook' ? data_get($data, 'account.fan_count') : ''), $platform === 'facebook' ? data_get($data, 'account.fan_count', '') : '', $data['published_post_count'] ?? 0]);
    //             fputcsv($out, []);
    //             fputcsv($out, ['Daily account insights']);
    //             fputcsv($out, ['Date', 'Metric', 'Value']);
    //             foreach ($data['insights'] as $insight) {
    //                 foreach ($insight['values'] ?? [] as $point) {
    //                     fputcsv($out, [isset($point['end_time']) ? Carbon::parse($point['end_time'])->toDateString() : '', $insight['name'] ?? 'Metric', $point['value'] ?? '']);
    //                 }
    //             }
    //             fputcsv($out, []);
    //             fputcsv($out, ['Platform', 'Account', 'Period', 'Post', 'Type', 'Published', 'Metric', 'Value']);
    //             foreach ($data['media'] as $item) {
    //                 $metrics = $item['metrics'] ?: ['unavailable' => 'Not available'];
    //                 foreach ($metrics as $metric => $value) {
    //                     $caption = (string) ($item['text'] ?? '');
    //                     if (preg_match('/^[=+@\-\t\r]/', $caption)) $caption = "'".$caption;
    //                     fputcsv($out, [ucfirst($platform), $page->page_name, "$since to $until", $caption, $item['type'], $item['published_at'], $metric, $value]);
    //                 }
    //             }
    //             fclose($out);
    //         }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    //     }
    //     return view('analytics.professional', compact('page', 'platform', 'range', 'since', 'until', 'data', 'previous', 'previousPublishedPostCount', 'previousSince', 'previousUntil', 'error', 'accounts'));
    // }

 //comment this code on 10/11/2026 //
// public function show(Request $request, SocialPage $page, string $platform, MetaAnalyticsService $analytics, InstagramLoginService $instagram, TikTokService $tiktok): View|RedirectResponse|StreamedResponse
// {
//     abort_unless(in_array($platform, ['facebook', 'instagram', 'tiktok'], true), 404);
//     abort_unless(
//         ($page->provider === 'facebook' && ($platform === 'facebook' || $page->instagram_business_id))
//         || ($page->provider === 'instagram' && $platform === 'instagram')
//         || ($page->provider === 'tiktok' && $platform === 'tiktok'),
//         404
//     );
//     abort_unless($page->status === 'active' && $page->account()
//         ->where('user_id', $request->user()->id)
//         ->whereIn('status', in_array($page->provider, ['instagram', 'tiktok'], true) ? ['active', 'reauthorization_required'] : ['active'])
//         ->when($request->filled('project_id'), fn ($query) => $query->where('project_id', $request->integer('project_id')))
//         ->exists(), 404);
//     $timezone = $request->user()->timezone ?: config('app.timezone');
//     $request->validate(['range' => ['nullable', 'in:today,yesterday,last_7_days,last_30_days,this_month,last_month,custom'], 'since' => ['nullable', 'date'], 'until' => ['nullable', 'date', 'after_or_equal:since'], 'q' => ['nullable', 'string', 'max:200'], 'type' => ['nullable', 'string', 'max:40']]);
//     $range = $request->string('range', 'last_7_days')->toString();
//     $now = now($timezone);
//     [$since, $until] = match ($range) {
//         'today' => [$now->toDateString(), $now->toDateString()],
//         'yesterday' => [$now->copy()->subDay()->toDateString(), $now->copy()->subDay()->toDateString()],
//         'last_30_days' => [$now->copy()->subDays(29)->toDateString(), $now->toDateString()],
//         'this_month' => [$now->copy()->startOfMonth()->toDateString(), $now->toDateString()],
//         'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(), $now->copy()->subMonthNoOverflow()->endOfMonth()->toDateString()],
//         'custom' => [$request->input('since', $now->toDateString()), $request->input('until', $now->toDateString())],
//         default => [$now->copy()->subDays(7)->toDateString(), $now->copy()->subDay()->toDateString()],
//     };
//     abort_if(Carbon::parse($since)->diffInDays(Carbon::parse($until)) > 366, 422, 'Choose a date range of 367 days or less.');
//     $projectId = $page->account->project_id;
//     $accounts = SocialPage::query()->with('account')->where('status', 'active')
//         ->whereHas('account', fn ($q) => $q->where('user_id', $request->user()->id)->where('project_id', $projectId)->where('status', 'active'))
//         ->where(function ($q) use ($platform) {
//             if ($platform === 'instagram') {
//                 $q->where(fn ($linked) => $linked->where('provider', 'facebook')->whereNotNull('instagram_business_id'))
//                     ->orWhere('provider', 'instagram');
//             } elseif ($platform === 'tiktok') {
//                 $q->where('provider', 'tiktok');
//             } else {
//                 $q->where('provider', 'facebook');
//             }
//         })
//         ->orderBy('page_name')->get();
//     if ($request->filled('account_id')) {
//         $selected = $accounts->firstWhere('id', $request->integer('account_id'));
//         abort_unless($selected, 404);
//         if (! $selected->is($page)) {
//             return redirect()->route('accounts.analytics', ['page' => $selected, 'platform' => $platform, 'project_id' => $projectId, 'range' => $range, 'since' => $since, 'until' => $until]);
//         }
//     }
//     $days = Carbon::parse($since)->diffInDays(Carbon::parse($until)) + 1;
//     $previousUntil = Carbon::parse($since)->subDay();
//     $previousSince = $previousUntil->copy()->subDays($days - 1);
//     $data = null; $previous = null; $previousPublishedPostCount = null; $error = null;
//     try {
//         if ($page->provider === 'instagram') {
//             $data = $instagram->dashboard($page, $since, $until);
//             $data['published_post_count'] = ! empty($data['media_unavailable']) ? null : count($data['media'] ?? []);
//         } elseif ($page->provider === 'tiktok') {
//             $data = $tiktok->dashboard($page, $since, $until);
//             $data['published_post_count'] = ! empty($data['media_unavailable']) ? null : count($data['media'] ?? []);
//         } else {
//             $data = $analytics->dashboard($page, $platform, $since, $until);
//             $postCounts = $analytics->publishedPostCounts($page, $platform, $since, $until, $until, $timezone, data_get($data, 'account.media_count'));
//             $data['published_post_count'] = $postCounts['period'];
//         }
//     } catch (Throwable $e) {
//         $error = $e->getMessage();
//     }
//     if ($data) {
//         try {
//             if ($page->provider === 'instagram') {
//                 $previous = $instagram->dashboard($page, $previousSince->toDateString(), $previousUntil->toDateString());
//                 $previousPublishedPostCount = ! empty($previous['media_unavailable']) ? null : count($previous['media'] ?? []);
//             } elseif ($page->provider === 'tiktok') {
//                 $previous = $tiktok->dashboard($page, $previousSince->toDateString(), $previousUntil->toDateString());
//                 $previousPublishedPostCount = ! empty($previous['media_unavailable']) ? null : count($previous['media'] ?? []);
//             } else {
//                 $previous = $analytics->dashboard($page, $platform, $previousSince->toDateString(), $previousUntil->toDateString());
//                 $previousPublishedPostCount = $analytics->publishedPostCounts(
//                     $page,
//                     $platform,
//                     $previousSince->toDateString(),
//                     $previousUntil->toDateString(),
//                     $previousUntil->toDateString(),
//                     $timezone,
//                     data_get($previous, 'account.media_count'),
//                 )['period'];
//             }
//         } catch (Throwable) {
//             // Previous-period data is supplementary; the selected report remains usable.
//         }
//     }
//     if ($request->boolean('csv') && $data) {
//         $filename = strtolower($platform).'-analytics-'.$since.'-to-'.$until.'.csv';
//         $data['media'] = collect($data['media'])->filter(function ($item) use ($request) {
//             $matchesText = ! $request->filled('q') || str_contains(mb_strtolower($item['text'] ?? ''), mb_strtolower($request->string('q')->toString()));
//             $matchesType = ! $request->filled('type') || ($item['type'] ?? '') === $request->string('type')->toString();
//             return $matchesText && $matchesType;
//         })->values()->all();
//         return Response::streamDownload(function () use ($data, $page, $platform, $since, $until) {
//             $out = fopen('php://output', 'w');
//             fputcsv($out, ['Report summary']);
//             fputcsv($out, ['Platform', 'Account', 'Period', 'Current followers', 'Facebook page likes', 'Published content']);
//             fputcsv($out, [ucfirst($platform), $page->page_name, "$since to $until", data_get($data, 'account.followers_count', $platform === 'facebook' ? data_get($data, 'account.fan_count') : ''), $platform === 'facebook' ? data_get($data, 'account.fan_count', '') : '', $data['published_post_count'] ?? 0]);
//             fputcsv($out, []);
//             fputcsv($out, ['Daily account insights']);
//             fputcsv($out, ['Date', 'Metric', 'Value']);
//             foreach ($data['insights'] as $insight) {
//                 foreach ($insight['values'] ?? [] as $point) {
//                     fputcsv($out, [isset($point['end_time']) ? Carbon::parse($point['end_time'])->toDateString() : '', $insight['name'] ?? 'Metric', $point['value'] ?? '']);
//                 }
//             }
//             fputcsv($out, []);
//             fputcsv($out, ['Platform', 'Account', 'Period', 'Post', 'Type', 'Published', 'Metric', 'Value']);
//             foreach ($data['media'] as $item) {
//                 $metrics = $item['metrics'] ?: ['unavailable' => 'Not available'];
//                 foreach ($metrics as $metric => $value) {
//                     $caption = (string) ($item['text'] ?? '');
//                     if (preg_match('/^[=+@\-\t\r]/', $caption)) $caption = "'".$caption;
//                     fputcsv($out, [ucfirst($platform), $page->page_name, "$since to $until", $caption, $item['type'], $item['published_at'], $metric, $value]);
//                 }
//             }
//             fclose($out);
//         }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
//     }
//     return view('analytics.professional', compact('page', 'platform', 'range', 'since', 'until', 'data', 'previous', 'previousPublishedPostCount', 'previousSince', 'previousUntil', 'error', 'accounts'));
// }



public function show(Request $request, SocialPage $page, string $platform, MetaAnalyticsService $analytics, InstagramLoginService $instagram, TikTokService $tiktok): View|RedirectResponse|StreamedResponse
{
    abort_unless(in_array($platform, ['facebook', 'instagram', 'tiktok'], true), 404); // CHANGED
    abort_unless(
        ($page->provider === 'facebook' && ($platform === 'facebook' || $page->instagram_business_id))
        || ($page->provider === 'instagram' && $platform === 'instagram')
        || ($page->provider === 'tiktok' && $platform === 'tiktok'), // CHANGED
        404
    );
    abort_unless($page->status === 'active' && $page->account()
        ->where('user_id', $request->user()->id)
        ->whereIn('status', in_array($page->provider, ['instagram', 'tiktok'], true) ? ['active', 'reauthorization_required'] : ['active']) // CHANGED
        ->when($request->filled('project_id'), fn ($query) => $query->where('project_id', $request->integer('project_id')))
        ->exists(), 404);
    $timezone = $request->user()->timezone ?: config('app.timezone');
    $request->validate(['range' => ['nullable', 'in:today,yesterday,last_7_days,last_30_days,this_month,last_month,custom'], 'since' => ['nullable', 'date'], 'until' => ['nullable', 'date', 'after_or_equal:since'], 'q' => ['nullable', 'string', 'max:200'], 'type' => ['nullable', 'string', 'max:40']]);
    $range = $request->string('range', 'last_7_days')->toString();
    $now = now($timezone);
    [$since, $until] = match ($range) {
        'today' => [$now->toDateString(), $now->toDateString()],
        'yesterday' => [$now->copy()->subDay()->toDateString(), $now->copy()->subDay()->toDateString()],
        'last_30_days' => [$now->copy()->subDays(29)->toDateString(), $now->toDateString()],
        'this_month' => [$now->copy()->startOfMonth()->toDateString(), $now->toDateString()],
        'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(), $now->copy()->subMonthNoOverflow()->endOfMonth()->toDateString()],
        'custom' => [$request->input('since', $now->toDateString()), $request->input('until', $now->toDateString())],
        default => [$now->copy()->subDays(7)->toDateString(), $now->copy()->subDay()->toDateString()],
    };
    abort_if(Carbon::parse($since)->diffInDays(Carbon::parse($until)) > 366, 422, 'Choose a date range of 367 days or less.');
    $projectId = $page->account->project_id;
    $accounts = SocialPage::query()->with('account')->where('status', 'active')
        ->whereHas('account', fn ($q) => $q->where('user_id', $request->user()->id)->where('project_id', $projectId)->where('status', 'active'))
        ->where(function ($q) use ($platform) {
            if ($platform === 'instagram') {
                $q->where(fn ($linked) => $linked->where('provider', 'facebook')->whereNotNull('instagram_business_id'))
                    ->orWhere('provider', 'instagram');
            } elseif ($platform === 'tiktok') { // CHANGED
                $q->where('provider', 'tiktok');
            } else {
                $q->where('provider', 'facebook');
            }
        })
        ->orderBy('page_name')->get();
    if ($request->filled('account_id')) {
        $selected = $accounts->firstWhere('id', $request->integer('account_id'));
        abort_unless($selected, 404);
        if (! $selected->is($page)) {
            return redirect()->route('accounts.analytics', ['page' => $selected, 'platform' => $platform, 'project_id' => $projectId, 'range' => $range, 'since' => $since, 'until' => $until]);
        }
    }
    $days = Carbon::parse($since)->diffInDays(Carbon::parse($until)) + 1;
    $previousUntil = Carbon::parse($since)->subDay();
    $previousSince = $previousUntil->copy()->subDays($days - 1);
    $data = null; $previous = null; $previousPublishedPostCount = null; $error = null;
    try {
        if ($page->provider === 'instagram') {
            $data = $instagram->dashboard($page, $since, $until);
            $data['published_post_count'] = ! empty($data['media_unavailable']) ? null : count($data['media'] ?? []);
        } elseif ($page->provider === 'tiktok') { // CHANGED
            $data = $tiktok->dashboard($page, $since, $until);
            $data['published_post_count'] = ! empty($data['media_unavailable']) ? null : count($data['media'] ?? []);
        } else {
            $data = $analytics->dashboard($page, $platform, $since, $until);
            $postCounts = $analytics->publishedPostCounts($page, $platform, $since, $until, $until, $timezone, data_get($data, 'account.media_count'));
            $data['published_post_count'] = $postCounts['period'];
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
    if ($data) {
        try {
            if ($page->provider === 'instagram') {
                $previous = $instagram->dashboard($page, $previousSince->toDateString(), $previousUntil->toDateString());
                $previousPublishedPostCount = ! empty($previous['media_unavailable']) ? null : count($previous['media'] ?? []);
            } elseif ($page->provider === 'tiktok') { // CHANGED
                $previous = $tiktok->dashboard($page, $previousSince->toDateString(), $previousUntil->toDateString());
                $previousPublishedPostCount = ! empty($previous['media_unavailable']) ? null : count($previous['media'] ?? []);
            } else {
                $previous = $analytics->dashboard($page, $platform, $previousSince->toDateString(), $previousUntil->toDateString());
                $previousPublishedPostCount = $analytics->publishedPostCounts(
                    $page,
                    $platform,
                    $previousSince->toDateString(),
                    $previousUntil->toDateString(),
                    $previousUntil->toDateString(),
                    $timezone,
                    data_get($previous, 'account.media_count'),
                )['period'];
            }
        } catch (Throwable) {
            // Previous-period data is supplementary; the selected report remains usable.
        }
    }
    if ($request->boolean('csv') && $data) {
        $filename = strtolower($platform).'-analytics-'.$since.'-to-'.$until.'.csv';
        $data['media'] = collect($data['media'])->filter(function ($item) use ($request) {
            $matchesText = ! $request->filled('q') || str_contains(mb_strtolower($item['text'] ?? ''), mb_strtolower($request->string('q')->toString()));
            $matchesType = ! $request->filled('type') || ($item['type'] ?? '') === $request->string('type')->toString();
            return $matchesText && $matchesType;
        })->values()->all();
        return Response::streamDownload(function () use ($data, $page, $platform, $since, $until) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Report summary']);
            fputcsv($out, ['Platform', 'Account', 'Period', 'Current followers', 'Facebook page likes', 'Published content']);
            fputcsv($out, [ucfirst($platform), $page->page_name, "$since to $until", data_get($data, 'account.followers_count', $platform === 'facebook' ? data_get($data, 'account.fan_count') : ''), $platform === 'facebook' ? data_get($data, 'account.fan_count', '') : '', $data['published_post_count'] ?? 0]);
            fputcsv($out, []);
            fputcsv($out, ['Daily account insights']);
            fputcsv($out, ['Date', 'Metric', 'Value']);
            foreach ($data['insights'] as $insight) {
                foreach ($insight['values'] ?? [] as $point) {
                    fputcsv($out, [isset($point['end_time']) ? Carbon::parse($point['end_time'])->toDateString() : '', $insight['name'] ?? 'Metric', $point['value'] ?? '']);
                }
            }
            fputcsv($out, []);
            fputcsv($out, ['Platform', 'Account', 'Period', 'Post', 'Type', 'Published', 'Metric', 'Value']);
            foreach ($data['media'] as $item) {
                $metrics = $item['metrics'] ?: ['unavailable' => 'Not available'];
                foreach ($metrics as $metric => $value) {
                    $caption = (string) ($item['text'] ?? '');
                    if (preg_match('/^[=+@\-\t\r]/', $caption)) $caption = "'".$caption;
                    fputcsv($out, [ucfirst($platform), $page->page_name, "$since to $until", $caption, $item['type'], $item['published_at'], $metric, $value]);
                }
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
    return view('analytics.professional', compact('page', 'platform', 'range', 'since', 'until', 'data', 'previous', 'previousPublishedPostCount', 'previousSince', 'previousUntil', 'error', 'accounts'));
}


}
