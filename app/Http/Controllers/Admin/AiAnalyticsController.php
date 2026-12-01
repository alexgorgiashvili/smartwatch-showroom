<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Analytics\CampaignAttributionReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AiAnalyticsController extends Controller
{
    public function index(Request $request)
    {
        $from = CarbonImmutable::parse($request->query('from', now()->subDays(29)->toDateString()))->startOfDay();
        $to = CarbonImmutable::parse($request->query('to', now()->toDateString()))->endOfDay();
        $campaignSource = is_string($request->query('campaign_source')) && preg_match('/\A[a-z0-9._-]{1,60}\z/i', (string) $request->query('campaign_source'))
            ? strtolower((string) $request->query('campaign_source'))
            : null;
        $campaignReport = app(CampaignAttributionReport::class)->build($from, $to, $campaignSource);
        $today = now()->startOfDay();
        $weekAgo = now()->subWeek();
        $monthAgo = now()->subMonth();

        $stats = [
            'total_visits' => DB::table('ai_traffic')->count(),
            'today_visits' => DB::table('ai_traffic')->where('created_at', '>=', $today)->count(),
            'week_visits' => DB::table('ai_traffic')->where('created_at', '>=', $weekAgo)->count(),
            'month_visits' => DB::table('ai_traffic')->where('created_at', '>=', $monthAgo)->count(),
        ];

        $visitsByFamily = DB::table('ai_traffic')
            ->select('ai_family', DB::raw('count(*) as count'))
            ->groupBy('ai_family')
            ->orderByDesc('count')
            ->get()
            ->pluck('count', 'ai_family')
            ->toArray();

        $topBots = DB::table('ai_traffic')
            ->select('ai_bot', 'ai_family', DB::raw('count(*) as count'))
            ->groupBy('ai_bot', 'ai_family')
            ->orderByDesc('count')
            ->limit(10)
            ->get()
            ->toArray();

        $topPaths = DB::table('ai_traffic')
            ->select('path', DB::raw('count(*) as count'))
            ->groupBy('path')
            ->orderByDesc('count')
            ->limit(10)
            ->get()
            ->toArray();

        $recentVisits = DB::table('ai_traffic')
            ->orderByDesc('created_at')
            ->limit(20)
            ->get()
            ->toArray();

        $view = view('admin.ai-analytics.index', [
            'stats' => $stats,
            'visitsByFamily' => $visitsByFamily,
            'topBots' => $topBots,
            'topPaths' => $topPaths,
            'recentVisits' => $recentVisits,
            'campaignReport' => $campaignReport,
        ]);

        return $this->renderPjaxView($request, $view);
    }
}
