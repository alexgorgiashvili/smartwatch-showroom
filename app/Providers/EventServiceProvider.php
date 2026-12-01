<?php

namespace App\Providers;

use App\Events\OrderCreated;
use App\Events\PaymentCompleted;
use App\Listeners\SendMetaPurchaseConversion;
use App\Listeners\SendOrderSmsNotification;
use App\Listeners\SendOrderTelegramNotification;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event to listener mappings for the application.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        Registered::class => [
            SendEmailVerificationNotification::class,
        ],
        OrderCreated::class => [
            SendOrderSmsNotification::class,
            SendOrderTelegramNotification::class,
            SendMetaPurchaseConversion::class,
        ],
        PaymentCompleted::class => [
            SendOrderSmsNotification::class,
            SendOrderTelegramNotification::class,
            SendMetaPurchaseConversion::class,
        ],
    ];

    /**
     * Register any events for your application.
     */
    public function boot(): void
    {
        //
    }

    /**
     * Determine if events and listeners should be automatically discovered.
     */
    public function shouldDiscoverEvents(): bool
    {
        return false;
    }
}
