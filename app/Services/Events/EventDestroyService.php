<?php

namespace App\Services\Events;

use App\Models\Catalog\EventProduct;
use App\Models\Events\Event;
use App\Models\Guests\Guest;
use App\Models\Orders\Order;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class EventDestroyService
{
    /**
     * Deletes the event for good with everything under it — including its
     * orders, which the database otherwise refuses to let go of. Only the
     * admin gets to do this; hosts archive events that have paid orders.
     *
     * A paid Premium purchase is the platform's sales record and stays: an
     * event holding one can't be deleted for good (see hasPaidPremium()).
     * Unpaid ones (abandoned, refused) go with it.
     */
    public function execute(Event $event): void
    {
        if ($event->hasPaidPremium()) {
            throw new RuntimeException("Event {$event->id} has a paid Premium purchase and can't be deleted for good.");
        }

        DB::transaction(function () use ($event): void {
            // Order items go with their orders (cascade).
            Order::where('event_id', $event->id)->delete();
            Guest::withTrashed()->where('event_id', $event->id)->forceDelete();
            EventProduct::withTrashed()->where('event_id', $event->id)->forceDelete();
            $event->featureGrants()->delete();
            $event->premiumPurchases()->delete();

            $event->forceDelete();
        });
    }
}
