<?php

namespace App\Services\Analytics;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CampaignAttributionReport
{
    public function build(CarbonImmutable $from, CarbonImmutable $to, ?string $campaignSource = null): array
    {
        $available = Schema::hasTable('traffic_sessions')
            && Schema::hasTable('traffic_events')
            && Schema::hasTable('order_attributions')
            && Schema::hasColumn('traffic_sessions', 'campaign_source');

        $report = [
            'available' => $available,
            'rows' => [],
            'recent_orders' => [],
            'sources' => [],
        ];

        if (! $available) {
            return $report;
        }

        $report['sources'] = DB::table('traffic_sessions')
            ->whereNotNull('campaign_source')
            ->distinct()
            ->orderBy('campaign_source')
            ->pluck('campaign_source')
            ->values()
            ->all();

        $sessions = fn (): Builder => DB::table('traffic_sessions as s')
            ->whereNotNull('s.campaign_source')
            ->whereBetween('s.started_at', [$from, $to])
            ->when($campaignSource, fn (Builder $q) => $q->where('s.campaign_source', $campaignSource));

        $groupRows = $sessions()
            ->select('s.campaign_source', 's.campaign_medium', 's.campaign_name', 's.campaign_content')
            ->selectRaw('COUNT(*) as sessions')
            ->groupBy('s.campaign_source', 's.campaign_medium', 's.campaign_name', 's.campaign_content')
            ->orderByDesc('sessions')
            ->limit(100)
            ->get();

        if ($groupRows->isEmpty()) {
            return $report;
        }

        $keyOf = static fn (?string $src, ?string $med, ?string $name, ?string $content): string => implode("\0", [
            (string) $src,
            (string) $med,
            (string) $name,
            (string) $content,
        ]);

        $events = $sessions()
            ->join('traffic_events as e', 'e.traffic_session_id', '=', 's.id')
            ->select('s.campaign_source', 's.campaign_medium', 's.campaign_name', 's.campaign_content', 'e.event_type')
            ->selectRaw('COUNT(*) as events, COUNT(DISTINCT s.id) as sessions')
            ->groupBy('s.campaign_source', 's.campaign_medium', 's.campaign_name', 's.campaign_content', 'e.event_type')
            ->get()
            ->groupBy(fn ($r) => $keyOf($r->campaign_source, $r->campaign_medium, $r->campaign_name, $r->campaign_content));

        $ordersBase = fn (): Builder => $sessions()
            ->join('order_attributions as a', 'a.traffic_session_id', '=', 's.id')
            ->join('orders as o', 'o.id', '=', 'a.order_id');

        $orderCounts = $ordersBase()
            ->select('s.campaign_source', 's.campaign_medium', 's.campaign_name', 's.campaign_content')
            ->selectRaw('COUNT(DISTINCT o.id) as orders, COUNT(DISTINCT s.id) as ordering_sessions')
            ->selectRaw("SUM(CASE WHEN o.payment_type = 2 AND o.status != 'cancelled' THEN 1 ELSE 0 END) as cod_orders")
            ->selectRaw("SUM(CASE WHEN o.payment_status = 'completed' THEN 1 ELSE 0 END) as paid_orders")
            ->selectRaw("SUM(CASE WHEN o.status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_orders")
            ->selectRaw("SUM(CASE WHEN o.status != 'cancelled' THEN o.total_amount ELSE 0 END) as gross_order_value")
            ->selectRaw("SUM(CASE WHEN o.payment_status = 'completed' THEN o.total_amount ELSE 0 END) as gross_paid")
            ->groupBy('s.campaign_source', 's.campaign_medium', 's.campaign_name', 's.campaign_content')
            ->get()
            ->keyBy(fn ($r) => $keyOf($r->campaign_source, $r->campaign_medium, $r->campaign_name, $r->campaign_content));

        foreach ($groupRows as $row) {
            $key = $keyOf($row->campaign_source, $row->campaign_medium, $row->campaign_name, $row->campaign_content);
            $eventRows = $events->get($key, collect())->keyBy('event_type');
            $counts = $orderCounts->get($key);
            $sessionCount = (int) $row->sessions;
            $orderingSessions = (int) ($counts->ordering_sessions ?? 0);

            $report['rows'][] = [
                'campaign_source' => $row->campaign_source,
                'campaign_medium' => $row->campaign_medium,
                'campaign_name' => $row->campaign_name,
                'campaign_content' => $row->campaign_content,
                'sessions' => $sessionCount,
                'page_views' => (int) ($eventRows->get('page_view')->events ?? 0),
                'product_views' => (int) ($eventRows->get('view_item')->events ?? 0),
                'cart_sessions' => (int) ($eventRows->get('add_to_cart')->sessions ?? 0),
                'checkout_sessions' => (int) ($eventRows->get('begin_checkout')->sessions ?? 0),
                'orders' => (int) ($counts->orders ?? 0),
                'cod_orders' => (int) ($counts->cod_orders ?? 0),
                'paid_orders' => (int) ($counts->paid_orders ?? 0),
                'cancelled_orders' => (int) ($counts->cancelled_orders ?? 0),
                'order_conversion' => $sessionCount > 0 ? round(100 * $orderingSessions / $sessionCount, 1) : 0.0,
                'gross_order_value' => round((float) ($counts->gross_order_value ?? 0), 2),
                'gross_paid' => round((float) ($counts->gross_paid ?? 0), 2),
            ];
        }

        $report['recent_orders'] = $ordersBase()
            ->select(
                'o.id',
                'o.order_number',
                'o.payment_type',
                'o.status',
                'o.payment_status',
                'o.currency',
                'o.total_amount',
                'o.created_at',
                's.campaign_source',
                's.campaign_name',
                's.campaign_content'
            )
            ->orderByDesc('o.created_at')
            ->orderByDesc('o.id')
            ->limit(20)
            ->get()
            ->map(fn ($r): array => (array) $r)
            ->values()
            ->all();

        return $report;
    }
}
