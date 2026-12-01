<?php

namespace App\Services\Analytics;

use Illuminate\Http\Request;

class TrafficSourceResolver
{
    public function resolve(Request $request): array
    {
        $host = $this->hostname($request->headers->get('referer'));
        $internal = $host !== null && preg_replace('/^www\./', '', $host)
            === preg_replace('/^www\./', '', strtolower($request->getHost()));
        $utm = $request->query('utm_source');
        $utm = is_string($utm) && preg_match('/\A[a-z0-9._-]{1,80}\z/i', $utm)
            ? strtolower($utm) : null;

        if ($utm !== null) {
            foreach (config('storefront_analytics.ai_sources', []) as $source => $rules) {
                if (in_array($utm, $rules['aliases'], true)) {
                    return $this->result($source, true, 'utm', $internal ? null : $host);
                }
            }

            // Arbitrary campaign values can contain personal data; retain only the category.
            return $this->result('other_campaign', false, 'utm', $internal ? null : $host);
        }

        // Bank returns and internal links are continuation signals, never acquisition sources.
        if ($host === null || $internal || $this->matches($host, 'bog.ge')) {
            return $this->result('direct', false, 'unknown', null);
        }

        foreach (config('storefront_analytics.ai_sources', []) as $source => $rules) {
            foreach ($rules['hosts'] as $allowedHost) {
                if ($this->matches($host, $allowedHost)) {
                    return $this->result($source, true, 'referrer', $host);
                }
            }
        }

        return $this->result('other_referral', false, 'referrer', $host);
    }

    /**
     * Extract sanitized ad/campaign attribution fields (UTM + Meta/social click signals).
     *
     * @return array{campaign_source: ?string, campaign_medium: ?string, campaign_name: ?string, campaign_content: ?string}
     */
    public function resolveCampaign(Request $request): array
    {
        $utmSource = $this->sanitizeIdentifier($request->query('utm_source'), 60);
        $utmMedium = $this->sanitizeIdentifier($request->query('utm_medium'), 60);
        $utmCampaign = $this->sanitizeLabel($request->query('utm_campaign'), 160);
        $utmContent = $this->sanitizeLabel($request->query('utm_content'), 160);
        $hasFbclid = is_string($request->query('fbclid')) && trim((string) $request->query('fbclid')) !== '';
        $hasGclid = is_string($request->query('gclid')) && trim((string) $request->query('gclid')) !== '';

        // Skip pure AI UTM links that carry no campaign/ad parameters.
        if ($utmSource !== null && $utmMedium === null && $utmCampaign === null && $utmContent === null) {
            foreach (config('storefront_analytics.ai_sources', []) as $rules) {
                if (in_array($utmSource, $rules['aliases'], true)) {
                    return [
                        'campaign_source' => null,
                        'campaign_medium' => null,
                        'campaign_name' => null,
                        'campaign_content' => null,
                    ];
                }
            }
        }

        $source = $utmSource;
        $medium = $utmMedium;

        if ($source === null) {
            $host = $this->hostname($request->headers->get('referer'));
            if ($hasFbclid) {
                $source = $host && $this->matches($host, 'instagram.com') ? 'instagram' : 'meta';
                $medium ??= 'paid_social';
            } elseif ($hasGclid) {
                $source = 'google';
                $medium ??= 'cpc';
            } elseif ($host !== null) {
                if ($this->matches($host, 'facebook.com') || $this->matches($host, 'fb.com')) {
                    $source = 'facebook';
                    $medium ??= 'social_referral';
                } elseif ($this->matches($host, 'instagram.com')) {
                    $source = 'instagram';
                    $medium ??= 'social_referral';
                } elseif ($this->matches($host, 'tiktok.com')) {
                    $source = 'tiktok';
                    $medium ??= 'social_referral';
                }
            }
        }

        return [
            'campaign_source' => $source,
            'campaign_medium' => $source !== null ? $medium : null,
            'campaign_name' => $source !== null ? $utmCampaign : null,
            'campaign_content' => $source !== null ? $utmContent : null,
        ];
    }

    public function isBot(?string $agent): bool
    {
        return ! $agent || (class_exists(AiBotRegistry::class) && app(AiBotRegistry::class)->detect($agent) !== null) || (bool) preg_match(
            '/bot\b|crawler|spider|ChatGPT-User|Claude-User|Claude-Web|Perplexity-User|Perplexity-AI|anthropic-ai|cohere-ai|GoogleOther|Google-Extended|Meta-ExternalAgent|MistralAI|BingPreview|facebookexternalhit|curl\/|wget\//i',
            $agent
        );
    }

    private function hostname(?string $url): ?string
    {
        if (! $url || ! in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            return null;
        }

        $host = strtolower(rtrim((string) parse_url($url, PHP_URL_HOST), '.'));

        return strlen($host) <= 253 && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            ? $host : null;
    }

    private function matches(string $host, string $allowed): bool
    {
        return $host === $allowed || str_ends_with($host, '.'.$allowed);
    }

    private function result(string $source, bool $ai, string $evidence, ?string $host): array
    {
        return ['source' => $source, 'source_is_ai' => $ai, 'evidence' => $evidence, 'referrer_host' => $host];
    }

    private function sanitizeIdentifier(mixed $value, int $maxLength): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = strtolower(trim($value));
        if ($trimmed === '' || strlen($trimmed) > $maxLength || ! preg_match('/\A[a-z0-9._-]+\z/', $trimmed)) {
            return null;
        }

        return $trimmed;
    }

    private function sanitizeLabel(mixed $value, int $maxLength): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $cleaned = preg_replace('/[\x00-\x1F\x7F]+/', ' ', trim($value)) ?? '';
        $cleaned = preg_replace('/\s+/u', ' ', trim($cleaned)) ?? '';
        if ($cleaned === '' || str_contains($cleaned, '@')) {
            return null;
        }

        return mb_substr($cleaned, 0, $maxLength);
    }
}
