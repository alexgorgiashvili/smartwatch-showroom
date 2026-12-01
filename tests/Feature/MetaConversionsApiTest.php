<?php

namespace Tests\Feature;

use App\Events\OrderCreated;
use App\Events\PaymentCompleted;
use App\Listeners\SendMetaPurchaseConversion;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Analytics\MetaConversionsApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MetaConversionsApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'storefront_analytics.meta_pixel_id' => '1542257184290459',
            'storefront_analytics.meta_capi_access_token' => 'test-capi-token',
            'storefront_analytics.meta_capi_api_version' => 'v21.0',
            'storefront_analytics.meta_capi_test_event_code' => 'TEST12345',
        ]);
    }

    private function createOrderWithItem(array $overrides = []): Order
    {
        $product = Product::query()->create([
            'name_en' => 'Gift Watch',
            'name_ka' => 'სასაჩუქრე საათი',
            'slug' => 'capi-watch-' . uniqid(),
            'price' => 149.00,
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'name' => 'Blue',
        ]);

        $order = Order::query()->create(array_merge([
            'order_number' => 'ORD-CAPI-' . uniqid(),
            'customer_name' => 'Nino Beridze',
            'customer_phone' => '599123456',
            'delivery_address' => 'Rustaveli 1',
            'city' => 'Tbilisi',
            'payment_type' => 2,
            'status' => 'pending',
            'payment_status' => 'pending',
            'total_amount' => 149.00,
            'currency' => 'GEL',
            'meta_tracking_context' => [
                'fbp' => 'fb.1.1700000000.1234567890',
                'fbc' => 'fb.1.1700000000.IwAR0TestClick',
                'client_ip_address' => '185.10.20.30',
                'client_user_agent' => 'Mozilla/5.0 TestAgent',
                'event_source_url' => 'https://mytechnic.ge/checkout',
            ],
        ], $overrides));

        OrderItem::query()->create([
            'order_id' => $order->id,
            'product_variant_id' => $variant->id,
            'product_name' => 'Gift Watch',
            'variant_name' => 'Blue',
            'quantity' => 1,
            'unit_price' => 149.00,
            'subtotal' => 149.00,
        ]);

        return $order;
    }

    public function test_cod_order_created_sends_deduplicated_capi_purchase(): void
    {
        Http::fake([
            'https://graph.facebook.com/v21.0/1542257184290459/events*' => Http::response(['events_received' => 1], 200),
        ]);

        $order = $this->createOrderWithItem(['payment_type' => 2, 'order_number' => 'ORD-CAPI-COD-1']);

        $listener = app(SendMetaPurchaseConversion::class);
        $listener->handle(new OrderCreated($order));

        Http::assertSent(function (HttpClientRequest $request) use ($order): bool {
            $data = $request['data'][0] ?? [];
            $userData = $data['user_data'] ?? [];
            $customData = $data['custom_data'] ?? [];

            return str_contains($request->url(), '/v21.0/1542257184290459/events')
                && $request['test_event_code'] === 'TEST12345'
                && $data['event_name'] === 'Purchase'
                && $data['event_id'] === 'order_ORD-CAPI-COD-1'
                && $data['action_source'] === 'website'
                && $userData['ph'] === [hash('sha256', '995599123456')]
                && $userData['fn'] === [hash('sha256', 'nino')]
                && $userData['ln'] === [hash('sha256', 'beridze')]
                && $userData['ct'] === [hash('sha256', 'tbilisi')]
                && $userData['country'] === [hash('sha256', 'ge')]
                && $userData['fbp'] === 'fb.1.1700000000.1234567890'
                && $userData['fbc'] === 'fb.1.1700000000.IwAR0TestClick'
                && $customData['currency'] === 'GEL'
                && (float) $customData['value'] === 149.0
                && $customData['payment_method'] === 'cash_on_delivery'
                && $customData['order_id'] === $order->order_number;
        });
    }

    public function test_bank_card_order_only_sends_capi_on_payment_completed(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200),
        ]);

        $order = $this->createOrderWithItem([
            'payment_type' => 1,
            'payment_status' => 'pending',
            'order_number' => 'ORD-CAPI-CARD-1',
        ]);

        $listener = app(SendMetaPurchaseConversion::class);
        $listener->handle(new OrderCreated($order));
        Http::assertNothingSent();

        $order->update(['payment_status' => 'completed', 'status' => 'confirmed']);
        $listener->handle(new PaymentCompleted($order->fresh()));

        Http::assertSent(function (HttpClientRequest $request): bool {
            $data = $request['data'][0] ?? [];

            return $data['event_id'] === 'payment_ORD-CAPI-CARD-1'
                && ($data['custom_data']['payment_method'] ?? null) === 'bank_card';
        });
    }

    public function test_capi_fails_open_when_meta_graph_returns_error(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['error' => ['message' => 'Invalid token']], 400),
        ]);

        $order = $this->createOrderWithItem(['payment_type' => 2]);
        $sent = app(MetaConversionsApiService::class)->sendPurchase($order, 'cod');

        $this->assertFalse($sent);
    }
}
