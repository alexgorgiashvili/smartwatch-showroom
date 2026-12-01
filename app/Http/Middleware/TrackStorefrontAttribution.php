<?php

namespace App\Http\Middleware;

use App\Models\Product;
use App\Services\Analytics\StorefrontAttribution;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TrackStorefrontAttribution
{
    private const PAGE_ROUTES = [
        'home', 'products.index', 'products.show', 'contact', 'faq', 'about', 'blog.index', 'blog.show',
        'landing.age', 'landing.city', 'landing.sim-guide', 'landing.gift-guide',
        'gift-builder.show', 'gift-builder.boxes', 'gift-boxes.show', 'gifts.show', 'cart.index', 'checkout.index',
    ];

    private const ACTION_ROUTES = ['cart.add', 'gift-builder.add-to-cart', 'gift-boxes.add-to-cart', 'payment.validate'];

    public function __construct(private readonly StorefrontAttribution $attribution) {}

    public function handle(Request $request, Closure $next): Response
    {
        $route = preg_replace('/^en\./', '', (string) $request->route()?->getName());
        $page = $request->isMethod('GET') && in_array($route, self::PAGE_ROUTES, true);
        $action = $request->isMethod('POST') && in_array($route, self::ACTION_ROUTES, true);

        if ($page || $action) {
            $this->attribution->start($request);
        }

        $response = $next($request);

        if ($page && $response->isSuccessful() && str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            $this->attribution->record($request, 'page_view');
            if ($route === 'products.show') {
                $product = $request->route('product');
                $this->attribution->record($request, 'view_item', $product instanceof Product ? $product->id : null);
            }
            if ($route === 'checkout.index') {
                $this->attribution->record($request, 'begin_checkout');
            }
        }

        return $response;
    }
}
