<?php

namespace App\Services\Analytics;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class MetaConversionsApiService
{
    public function isConfigured(): bool
    {
        return filled(config('storefront_analytics.meta_pixel_id'))
            && filled(config('storefront_analytics.meta_capi_access_token'));
    }

    /**
     * Capture browser/network attribution signals at checkout submission time so
     * asynchronous bank callbacks can still send high-EMQ CAPI events.
     *
     * @return array<string, string>
     */
    public function captureRequestContext(Request $request): array
    {
        $fbp = $this->sanitizeCookie($request->cookie('_fbp'), 120);
        $fbc = $this->sanitizeCookie($request->cookie('_fbc'), 255);
        $referer = $request->headers->get('referer');
        $eventSourceUrl = is_string($referer) && filter_var($referer, FILTER_VALIDATE_URL)
            ? mb_substr(strtok($referer, '?') ?: $referer, 0, 500)
            : mb_substr($request->url(), 0, 500);

        return array_filter([
            'fbp' => $fbp,
            'fbc' => $fbc,
            'client_ip_address' => is_string($request->ip()) ? mb_substr($request->ip(), 0, 64) : null,
            'client_user_agent' => is_string($request->userAgent()) ? mb_substr($request->userAgent(), 0, 500) : null,
            'event_source_url' => $eventSourceUrl,
        ], static fn (?string $value): bool => $value !== null && $value !== '');
    }

    public function sendPurchase(Order $order, string $trigger = 'card'): bool
    {
        if (! $this->isConfigured() || (float) $order->total_amount <= 0 || $order->isCancelled()) {
            return false;
        }

        $order->loadMissing('items');

        $isCod = $trigger === 'cod' || (int) $order->payment_type === 2;
        $eventId = ($isCod ? 'order_' : 'payment_') . $order->order_number;
        $context = is_array($order->meta_tracking_context) ? $order->meta_tracking_context : [];

        $eventData = [
            'event_name' => 'Purchase',
            'event_time' => ($order->updated_at ?? $order->created_at ?? now())->timestamp,
            'event_id' => $eventId,
            'action_source' => 'website',
            'event_source_url' => $context['event_source_url'] ?? rtrim((string) config('app.url'), '/') . '/checkout',
            'user_data' => $this->buildUserData($order, $context),
            'custom_data' => $this->buildCustomData($order, $isCod ? 'cash_on_delivery' : 'bank_card'),
        ];

        $payload = [
            'data' => [$eventData],
        ];

        if (filled(config('storefront_analytics.meta_capi_test_event_code'))) {
            $payload['test_event_code'] = (string) config('storefront_analytics.meta_capi_test_event_code');
        }

        $pixelId = (string) config('storefront_analytics.meta_pixel_id');
        $version = (string) config('storefront_analytics.meta_capi_api_version', 'v21.0');
        $token = (string) config('storefront_analytics.meta_capi_access_token');
        $endpoint = sprintf('https://graph.facebook.com/%s/%s/events', $version, rawurlencode($pixelId));

        try {
            $response = Http::timeout(5)
                ->acceptJson()
                ->asJson()
                ->withQueryParameters(['access_token' => $token])
                ->post($endpoint, $payload);

            if (! $response->successful()) {
                Log::warning('Meta CAPI Purchase request failed', [
                    'order_id' => $order->id,
                    'event_id' => $eventId,
                    'status' => $response->status(),
                    'error' => $response->json('error.message') ?? mb_substr($response->body(), 0, 200),
                ]);

                return false;
            }

            return true;
        } catch (Throwable $exception) {
            Log::warning('Meta CAPI Purchase request exception', [
                'order_id' => $order->id,
                'event_id' => $eventId,
                'message' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function buildUserData(Order $order, array $context): array
    {
        $userData = [
            'external_id' => [$this->hashValue((string) $order->id)],
            'country' => [$this->hashValue('ge')],
        ];

        $phone = $this->normalizePhone($order->customer_phone);
        if ($phone !== null) {
            $userData['ph'] = [$this->hashValue($phone)];
        }

        if (filled($order->customer_email)) {
            $userData['em'] = [$this->hashValue(mb_strtolower(trim((string) $order->customer_email)))];
        }

        $nameParts = preg_split('/\s+/u', trim((string) $order->customer_name)) ?: [];
        if (! empty($nameParts[0])) {
            $userData['fn'] = [$this->hashValue(mb_strtolower($nameParts[0]))];
        }
        if (count($nameParts) > 1) {
            $userData['ln'] = [$this->hashValue(mb_strtolower((string) end($nameParts)))];
        }

        if (filled($order->city)) {
            $userData['ct'] = [$this->hashValue(mb_strtolower(trim((string) $order->city)))];
        }

        foreach (['fbp', 'fbc', 'client_ip_address', 'client_user_agent'] as $key) {
            if (! empty($context[$key]) && is_string($context[$key])) {
                $userData[$key] = $context[$key];
            }
        }

        return $userData;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildCustomData(Order $order, string $paymentMethod): array
    {
        $contentIds = $order->items
            ->map(fn ($item): string => (string) ($item->product_variant_id ?? $item->id))
            ->filter()
            ->values()
            ->all();

        $contents = $order->items
            ->map(fn ($item): array => [
                'id' => (string) ($item->product_variant_id ?? $item->id),
                'quantity' => (int) $item->quantity,
                'item_price' => (float) $item->unit_price,
            ])
            ->values()
            ->all();

        return [
            'currency' => strtoupper($order->currency ?: 'GEL'),
            'value' => round((float) $order->total_amount, 2),
            'order_id' => $order->order_number,
            'content_type' => 'product',
            'content_ids' => $contentIds,
            'contents' => $contents,
            'num_items' => (int) $order->items->sum('quantity'),
            'payment_method' => $paymentMethod,
        ];
    }

    private function normalizePhone(?string $phone): ?string
    {
        if (! is_string($phone) || trim($phone) === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if ($digits === '') {
            return null;
        }

        if (strlen($digits) === 9 && str_starts_with($digits, '5')) {
            $digits = '995' . $digits;
        }

        return $digits;
    }

    private function sanitizeCookie(mixed $value, int $maxLength): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '' || strlen($trimmed) > $maxLength || ! preg_match('/\A[a-zA-Z0-9._-]+\z/', $trimmed)) {
            return null;
        }

        return $trimmed;
    }

    private function hashValue(string $value): string
    {
        return hash('sha256', $value);
    }
}
