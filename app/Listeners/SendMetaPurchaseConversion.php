<?php

namespace App\Listeners;

use App\Events\OrderCreated;
use App\Events\PaymentCompleted;
use App\Services\Analytics\MetaConversionsApiService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class SendMetaPurchaseConversion implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [10, 60, 300];

    public function __construct(private readonly MetaConversionsApiService $capi) {}

    public function handle(OrderCreated|PaymentCompleted $event): void
    {
        $order = $event->order;

        if ($event instanceof OrderCreated) {
            if ((int) $order->payment_type !== 2 || $order->isCancelled()) {
                return;
            }

            $this->capi->sendPurchase($order, 'cod');

            return;
        }

        if ((int) $order->payment_type === 1 && $order->payment_status === 'completed' && ! $order->isCancelled()) {
            $this->capi->sendPurchase($order, 'card');
        }
    }
}
