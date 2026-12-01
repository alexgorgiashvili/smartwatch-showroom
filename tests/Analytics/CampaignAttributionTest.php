<?php

namespace Tests\Analytics;

use App\Models\Order;
use App\Services\Analytics\CampaignAttributionReport;
use App\Services\Analytics\StorefrontAttribution;
use App\Services\Analytics\TrafficSourceResolver;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;

class CampaignAttributionTest extends AnalyticsTestCase
{
    private function makeSession(): Store
    {
        $session = new Store('campaign-test', new ArraySessionHandler(120));
        $session->start();

        return $session;
    }

    private function request(Store $session, string $uri = '/gift-box-builder', ?string $referrer = null, string $method = 'GET'): Request
    {
        $request = Request::create('https://shop.test' . $uri, $method, [], [], [], ['HTTP_USER_AGENT' => 'Mozilla/5.0 Chrome/130.0']);
        $request->setLaravelSession($session);
        if ($referrer) {
            $request->headers->set('referer', $referrer);
        }
        $request->setUserResolver(fn () => null);

        return $request;
    }

    private function order(array $values = []): Order
    {
        $id = DB::table('orders')->insertGetId(array_merge([
            'order_number' => 'CAMP-' . (DB::table('orders')->count() + 1),
            'payment_type' => 2,
            'status' => 'pending',
            'payment_status' => 'pending',
            'total_amount' => 120,
            'currency' => 'GEL',
            'created_at' => now(),
            'updated_at' => now(),
        ], $values));

        return (new Order)->forceFill(['id' => $id]);
    }

    public function test_resolver_extracts_meta_utm_and_fbclid_and_social_referrers(): void
    {
        $resolver = app(TrafficSourceResolver::class);

        $utm = $resolver->resolveCampaign($this->request(
            $this->makeSession(),
            '/gift-box-builder?utm_source=meta&utm_medium=paid_social&utm_campaign=GiftBox_V1&utm_content=Reels_01'
        ));
        $this->assertSame('meta', $utm['campaign_source']);
        $this->assertSame('paid_social', $utm['campaign_medium']);
        $this->assertSame('GiftBox_V1', $utm['campaign_name']);
        $this->assertSame('Reels_01', $utm['campaign_content']);

        $fbclid = $resolver->resolveCampaign($this->request(
            $this->makeSession(),
            '/gift-box-builder?fbclid=IwAR12345'
        ));
        $this->assertSame('meta', $fbclid['campaign_source']);
        $this->assertSame('paid_social', $fbclid['campaign_medium']);

        $fbRef = $resolver->resolveCampaign($this->request(
            $this->makeSession(),
            '/gift-box-builder',
            'https://l.facebook.com/l.php'
        ));
        $this->assertSame('facebook', $fbRef['campaign_source']);
        $this->assertSame('social_referral', $fbRef['campaign_medium']);
    }

    public function test_campaign_report_aggregates_funnel_and_cod_vs_paid_orders(): void
    {
        $tracker = app(StorefrontAttribution::class);
        $session = $this->makeSession();

        $landing = $this->request(
            $session,
            '/gift-box-builder?utm_source=meta&utm_medium=paid_social&utm_campaign=GiftBox_V1&utm_content=Reels_01'
        );
        $tracker->start($landing);
        $tracker->record($landing, 'page_view');
        $tracker->record($landing, 'add_to_cart');
        $tracker->record($landing, 'begin_checkout');

        $tracker->attachOrder($landing, $this->order(['payment_type' => 2, 'status' => 'pending', 'payment_status' => 'pending', 'total_amount' => 120]));
        $tracker->attachOrder($landing, $this->order(['payment_type' => 1, 'status' => 'confirmed', 'payment_status' => 'completed', 'total_amount' => 180]));

        $report = app(CampaignAttributionReport::class)->build(
            CarbonImmutable::parse('2026-10-15')->startOfDay(),
            CarbonImmutable::parse('2026-10-15')->endOfDay()
        );

        $this->assertTrue($report['available']);
        $this->assertCount(1, $report['rows']);
        $row = $report['rows'][0];
        $this->assertSame('meta', $row['campaign_source']);
        $this->assertSame('GiftBox_V1', $row['campaign_name']);
        $this->assertSame('Reels_01', $row['campaign_content']);
        $this->assertSame(1, $row['sessions']);
        $this->assertSame(1, $row['cart_sessions']);
        $this->assertSame(1, $row['checkout_sessions']);
        $this->assertSame(2, $row['orders']);
        $this->assertSame(1, $row['cod_orders']);
        $this->assertSame(1, $row['paid_orders']);
        $this->assertSame(300.0, $row['gross_order_value']);
        $this->assertSame(180.0, $row['gross_paid']);
        $this->assertCount(2, $report['recent_orders']);
    }
}
