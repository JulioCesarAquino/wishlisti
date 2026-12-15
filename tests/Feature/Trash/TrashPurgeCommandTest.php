<?php

namespace Tests\Feature\Trash;

use App\Filament\Resources\Events\Events\Pages\EditEvent;
use App\Models\Catalog\EventProduct;
use App\Models\Events\Event;
use App\Models\Guests\Guest;
use App\Models\Orders\Order;
use App\Models\Orders\OrderItem;
use App\Models\Premium\PremiumPurchase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TrashPurgeCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_purges_only_old_trash_without_paid_orders(): void
    {
        $event = Event::factory()->create();

        $old = Guest::factory()->create(['event_id' => $event->id]);
        $recent = Guest::factory()->create(['event_id' => $event->id]);
        $giver = Guest::factory()->create(['event_id' => $event->id]);
        $abandonedCheckout = Guest::factory()->create(['event_id' => $event->id]);

        $soldProduct = EventProduct::factory()->create(['event_id' => $event->id]);
        $unsoldProduct = EventProduct::factory()->create(['event_id' => $event->id]);

        $paid = Order::factory()->create(['event_id' => $event->id, 'guest_id' => $giver->id, 'status' => Order::STATUS_PAID]);
        OrderItem::factory()->create(['order_id' => $paid->id, 'event_product_id' => $soldProduct->id]);
        Order::factory()->create(['event_id' => $event->id, 'guest_id' => $abandonedCheckout->id, 'status' => Order::STATUS_PENDING]);

        $this->travelTo(now()->subDays(31), function () use ($old, $giver, $abandonedCheckout, $soldProduct, $unsoldProduct) {
            $old->delete();
            $giver->delete();
            $abandonedCheckout->delete();
            $soldProduct->delete();
            $unsoldProduct->delete();
        });
        $recent->delete();

        $this->artisan('trash:purge')->assertSuccessful();

        $this->assertNull(Guest::withTrashed()->find($old->id));
        $this->assertNull(Guest::withTrashed()->find($abandonedCheckout->id));
        $this->assertNotNull(Guest::withTrashed()->find($recent->id));
        $this->assertNotNull(Guest::withTrashed()->find($giver->id));

        $this->assertNull(EventProduct::withTrashed()->find($unsoldProduct->id));
        $this->assertNotNull(EventProduct::withTrashed()->find($soldProduct->id));

        $this->assertSame(1, Order::count());
    }

    public function test_it_purges_old_trashed_events_with_everything_under_them(): void
    {
        $event = Event::factory()->create();
        Guest::factory()->create(['event_id' => $event->id]);
        EventProduct::factory()->create(['event_id' => $event->id]);

        $this->travelTo(now()->subDays(31), fn () => $event->delete());

        $this->artisan('trash:purge')->assertSuccessful();

        $this->assertNull(Event::withTrashed()->find($event->id));
        $this->assertSame(0, Guest::withTrashed()->count());
        $this->assertSame(0, EventProduct::withTrashed()->count());
    }

    private function purchase(Event $event, string $status): PremiumPurchase
    {
        return PremiumPurchase::query()->forceCreate([
            'event_id' => $event->id,
            'user_id' => $event->user_id,
            'amount' => 39.90,
            'event_date' => '2026-10-01',
            'status' => $status,
        ]);
    }

    public function test_an_event_with_a_paid_premium_stays_in_the_trash(): void
    {
        $event = Event::factory()->create();
        $this->purchase($event, PremiumPurchase::STATUS_PAID);
        $this->travelTo(now()->subDays(31), fn () => $event->delete());

        $this->artisan('trash:purge')->assertSuccessful();

        $this->assertNotNull(Event::withTrashed()->find($event->id));
        $this->assertSame(1, PremiumPurchase::count());
    }

    public function test_unpaid_premium_purchases_go_with_the_event(): void
    {
        $event = Event::factory()->create();
        $this->purchase($event, PremiumPurchase::STATUS_FAILED);
        $this->travelTo(now()->subDays(31), fn () => $event->delete());

        $this->artisan('trash:purge')->assertSuccessful();

        $this->assertNull(Event::withTrashed()->find($event->id));
        $this->assertSame(0, PremiumPurchase::count());
    }

    public function test_the_admin_cannot_delete_for_good_an_event_with_a_paid_premium(): void
    {
        $event = Event::factory()->create();
        $this->purchase($event, PremiumPurchase::STATUS_PAID);
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()])
            ->callAction('forceDelete')
            ->assertNotified('Este evento não pode ser excluído definitivamente');

        $this->assertNotNull(Event::withTrashed()->find($event->id));
    }
}
