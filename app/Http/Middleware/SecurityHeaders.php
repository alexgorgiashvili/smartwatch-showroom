<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SecurityHeaders
{
    /**
     * Handle an incoming request by adding security headers
     */
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        // X-Content-Type-Options: nosniff
        // Prevents browsers from MIME-sniffing and forces them to respect the Content-Type header
        $this->setHeader($response, 'X-Content-Type-Options', 'nosniff');

        // X-Frame-Options: DENY
        // Prevents the page from being displayed in a frame, combating clickjacking attacks
        // Use SAMEORIGIN if you need to allow framing from same origin
        if (config('app.env') !== 'local') {
            $this->setHeader($response, 'X-Frame-Options', 'DENY');
        }

        // Content-Security-Policy
        // Restricts script sources and prevents XSS attacks
        $csp = $this->getContentSecurityPolicy();
        $this->setHeader($response, 'Content-Security-Policy', $csp);

        // X-XSS-Protection: 1; mode=block
        // Enables XSS filtering in older browsers
        $this->setHeader($response, 'X-XSS-Protection', '1; mode=block');

        // Strict-Transport-Security: max-age=31536000; includeSubDomains
        // Forces HTTPS for all future requests
        // Only set in production
        if (config('app.env') === 'production') {
            $this->setHeader($response, 'Strict-Transport-Security', 'max-age=31536000; includeSubDomains; preload');
        } elseif (config('app.env') === 'staging') {
            $this->setHeader($response, 'Strict-Transport-Security', 'max-age=604800; includeSubDomains');
        }

        // Referrer-Policy
        // Controls how much referrer information is sent
        $this->setHeader($response, 'Referrer-Policy', 'strict-origin-when-cross-origin');

        // Permissions-Policy (formerly Feature-Policy)
        // Controls which browser features and APIs can be used
        $this->setHeader($response, 'Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        return $response;
    }

    private function setHeader(mixed $response, string $name, string $value): void
    {
        if (method_exists($response, 'header')) {
            $response->header($name, $value);

            return;
        }

        if (isset($response->headers)) {
            $response->headers->set($name, $value);
        }
    }

    /**
     * Get the Content Security Policy header value
     * Restricts sources for scripts, styles, and other resources
     */
    protected function getContentSecurityPolicy(): string
    {
        $metaTrackingSources = config('storefront_analytics.meta_pixel_id')
            ? ' https://www.facebook.com https://facebook.com'
            : '';

        $localHttpSources = config('app.env') === 'local'
            ? " http://127.0.0.1:* http://localhost:*"
            : '';

        $localSocketSources = config('app.env') === 'local'
            ? " http://127.0.0.1:* http://localhost:* ws://127.0.0.1:* ws://localhost:*"
            : '';

        $clarityScriptSources = config('storefront_analytics.clarity_project_id')
            ? ' https://www.clarity.ms https://scripts.clarity.ms'
            : '';

        $policies = [
            // Default policy for all resource types not explicitly specified
            "default-src 'self'",

            // Script policy
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://www.googletagmanager.com https://connect.facebook.net{$clarityScriptSources}{$localSocketSources}",

            // Style policy
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://fonts.bunny.net https://cdnjs.cloudflare.com{$localHttpSources}",

            // Image policy
            "img-src 'self' data: https:{$localHttpSources}",

            // Font policy
            "font-src 'self' data: https://fonts.gstatic.com https://fonts.bunny.net{$localHttpSources}",

            // Connect policy (AJAX, WebSocket, etc.)
            "connect-src 'self' https: ws: wss:{$localSocketSources}",

            // Frame/iframe policy
            "frame-src 'self' https://www.googletagmanager.com https://www.facebook.com https://facebook.com",

            // Object/embed policy
            "object-src 'none'",

            // Media policy (audio/video)
            "media-src 'self'",

            // Manifest policy
            "manifest-src 'self'",

            // Base URI restriction
            "base-uri 'self'",

            // Form action restriction (where forms can submit)
            "form-action 'self'{$metaTrackingSources}",

            // Frame ancestors (who can frame this page)
            config('app.env') === 'local' ? "frame-ancestors *" : "frame-ancestors 'none'",

            // Upgrade insecure requests
            "upgrade-insecure-requests",

            // Block subresources over HTTP in HTTPS contexts
            "block-all-mixed-content",
        ];

        return implode('; ', $policies);
    }
}
