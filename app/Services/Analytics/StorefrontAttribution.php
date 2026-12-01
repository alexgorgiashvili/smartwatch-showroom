<?php

namespace App\Services\Analytics;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class StorefrontAttribution
{
    private const SESSION_KEY = 'storefront_attribution_v1';

    private const CONTEXT_KEY = 'storefront_attribution_context';

    public function __construct(private readonly TrafficSourceResolver $resolver) {}

    public function ready(): bool
    {
        if (! config('storefront_analytics.attribution_enabled', false)) {
            return false;
        }

        try {
            return Schema::hasTable('traffic_sessions') && Schema::hasTable('traffic_events')
                && Schema::hasTable('order_attributions');
        } catch (Throwable) {
            return false;
        }
    }

    public function start(Request $request): void
    {
        if (! $request->hasSession() || $request->user()?->is_admin
            || $request->query->has('preview')
            || $this->resolver->isBot($request->userAgent())
            || $request->header('DNT') === '1' || $request->header('Sec-GPC') === '1'
            || ! $this->ready()) {
            return;
        }

        try {
            $now = now();
            $state = $request->session()->get(self::SESSION_KEY, []);
            $touch = $this->resolver->resolve($request);
            $campaign = $this->resolver->resolveCampaign($request);
            $oldLastTouch = $this->freshTouch($state['last_touch'] ?? null);
            $firstTouch = $this->freshTouch($state['first_touch'] ?? null);
            $lastAiTouch = $this->freshTouch($state['last_ai_touch'] ?? null);
            $incoming = $touch['source'] !== 'direct' || $campaign['campaign_source'] !== null;
            $current = $state['current'] ?? null;
            $currentCampaign = $state['campaign'] ?? [
                'campaign_source' => null,
                'campaign_medium' => null,
                'campaign_name' => null,
                'campaign_content' => null,
            ];
            $expired = ! $current || Carbon::parse($state['last_seen_at'])->lte($now->copy()->subMinutes(
                (int) config('storefront_analytics.session_minutes', 30)
            ));
            $campaignChanged = $campaign['campaign_source'] !== null && (
                $currentCampaign['campaign_source'] !== $campaign['campaign_source']
                || $currentCampaign['campaign_name'] !== $campaign['campaign_name']
                || $currentCampaign['campaign_content'] !== $campaign['campaign_content']
            );
            $newSource = $incoming && (! $current || $current['source'] !== $touch['source']
                || $current['evidence'] !== $touch['evidence']
                || $current['referrer_host'] !== $touch['referrer_host']
                || $campaignChanged);

            if ($expired || $newSource) {
                $touch['at'] = $now->toIso8601String();
                $firstTouch ??= $touch;
                $lastTouch = $incoming ? $touch : $oldLastTouch;
                if ($touch['source_is_ai']) {
                    $lastAiTouch = $touch;
                }
                $id = (string) Str::uuid();
                $sessionRow = [
                    'id' => $id,
                    'source' => $touch['source'],
                    'source_is_ai' => $touch['source_is_ai'],
                    'evidence' => $touch['evidence'],
                    'referrer_host' => $touch['referrer_host'],
                    'landing_path' => mb_substr('/'.ltrim($request->path(), '/'), 0, 500),
                    'locale' => $request->is('en', 'en/*') ? 'en' : 'ka',
                    'first_touch' => json_encode($firstTouch, JSON_THROW_ON_ERROR),
                    'last_touch' => $lastTouch ? json_encode($lastTouch, JSON_THROW_ON_ERROR) : null,
                    'last_ai_touch' => $lastAiTouch ? json_encode($lastAiTouch, JSON_THROW_ON_ERROR) : null,
                    'attribution_version' => 1,
                    'started_at' => $now,
                    'last_seen_at' => $now,
                ];
                if ($this->hasCampaignColumns('traffic_sessions')) {
                    $sessionRow = array_merge($sessionRow, $campaign);
                }
                DB::table('traffic_sessions')->insert($sessionRow);
                $state = ['id' => $id, 'current' => $touch, 'campaign' => $campaign, 'first_touch' => $firstTouch,
                    'last_touch' => $lastTouch, 'last_ai_touch' => $lastAiTouch];
            } else {
                $updated = DB::table('traffic_sessions')->where('id', $state['id'])->update(['last_seen_at' => $now]);
                if (! $updated && ! DB::table('traffic_sessions')->where('id', $state['id'])->exists()) {
                    // Retention/deletion must not leave a dangling session or break checkout.
                    $request->session()->forget(self::SESSION_KEY);

                    return;
                }
                $state['last_ai_touch'] = $lastAiTouch;
                $state['last_touch'] = $oldLastTouch;
            }

            $state['last_seen_at'] = $now->toIso8601String();
            $request->session()->put(self::SESSION_KEY, $state);
            $request->attributes->set(self::CONTEXT_KEY, $state);
        } catch (Throwable) {
            // Never include URLs, request input, SQL bindings or customer data in diagnostic logs.
            Log::warning('Storefront attribution capture unavailable');
        }
    }

    public function record(Request $request, string $event, ?int $productId = null, ?int $variantId = null): void
    {
        $state = $request->attributes->get(self::CONTEXT_KEY);
        if (! $state || ! in_array($event, ['page_view', 'view_item', 'add_to_cart', 'begin_checkout'], true)) {
            return;
        }

        try {
            DB::table('traffic_events')->insert([
                'traffic_session_id' => $state['id'], 'event_type' => $event,
                'product_id' => $productId, 'variant_id' => $variantId, 'created_at' => now(),
            ]);
        } catch (Throwable) {
            Log::warning('Storefront attribution event unavailable');
        }
    }

    public function attachOrder(Request $request, Order $order): void
    {
        $state = $request->attributes->get(self::CONTEXT_KEY);
        if (! $state) {
            return;
        }

        try {
            // Snapshot once; later visits must not rewrite the source of an existing order.
            $orderRow = [
                'order_id' => $order->id, 'traffic_session_id' => $state['id'],
                'source' => $state['current']['source'], 'source_is_ai' => $state['current']['source_is_ai'],
                'evidence' => $state['current']['evidence'],
                'first_touch' => json_encode($state['first_touch'], JSON_THROW_ON_ERROR),
                'last_touch' => $state['last_touch'] ? json_encode($state['last_touch'], JSON_THROW_ON_ERROR) : null,
                'last_ai_touch' => $state['last_ai_touch'] ? json_encode($state['last_ai_touch'], JSON_THROW_ON_ERROR) : null,
                'ai_assisted' => $this->freshTouch($state['last_ai_touch']) !== null,
                'attribution_version' => 1, 'created_at' => now(),
            ];
            if ($this->hasCampaignColumns('order_attributions')) {
                $campaign = is_array($state['campaign'] ?? null) ? $state['campaign'] : [];
                $orderRow['campaign_source'] = $campaign['campaign_source'] ?? null;
                $orderRow['campaign_medium'] = $campaign['campaign_medium'] ?? null;
                $orderRow['campaign_name'] = $campaign['campaign_name'] ?? null;
                $orderRow['campaign_content'] = $campaign['campaign_content'] ?? null;
            }
            DB::table('order_attributions')->insertOrIgnore($orderRow);
        } catch (Throwable) {
            Log::warning('Storefront order attribution unavailable');
        }
    }

    private function hasCampaignColumns(string $table): bool
    {
        try {
            return Schema::hasColumn($table, 'campaign_source');
        } catch (Throwable) {
            return false;
        }
    }

    private function freshTouch(?array $touch): ?array
    {
        return $touch && Carbon::parse($touch['at'])->gt(now()->subDays((int) config('storefront_analytics.touch_days', 30)))
            ? $touch : null;
    }
}
