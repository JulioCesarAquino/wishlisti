<?php

namespace Tests\Feature\Premium;

use App\Enums\Premium\Feature;
use App\Filament\Resources\Events\Events\Pages\ManageEventCoHosts;
use App\Filament\Resources\Events\Events\Schemas\EventAppearanceForm;
use App\Models\Events\Event;
use App\Models\Premium\PremiumPurchase;
use App\Models\User;
use App\Notifications\Events\FreeGalleryExpiringNotification;
use App\Services\Premium\PremiumPurchaseStoreService;
use App\Support\PlatformSettings;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * What the Premium adds beyond the party: the page kept for good, no
 * signature, the special fonts, more co-hosts.
 */
class PremiumExtrasTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now('America/Sao_Paulo')->setDate(2026, 6, 1)->setTime(12, 0));
        PlatformSettings::set(['photo_retention_started_on' => '2026-01-01']);

        // Ends (90 days after) on 2026-05-30: two days ago.
        $this->event = Event::factory()->withLocation()->create(['event_date' => '2026-03-01', 'is_published' => true]);
    }

    public function test_past_its_days_a_free_page_leaves_the_air_for_guests(): void
    {
        $this->assertTrue($this->event->hasExpired());

        $this->get("/{$this->event->slug}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('events/expired')->where('ended_on', '29/05/2026'));

        $this->post("/{$this->event->slug}/rsvp", [
            'guest' => ['name' => 'Ana', 'whatsapp' => '(11) 98888-7777'],
            'attending' => true,
            'guests_count' => 1,
        ])->assertNotFound();
    }

    public function test_the_hosts_still_see_it_with_the_way_back(): void
    {
        $this->actingAs($this->event->user)
            ->get("/{$this->event->slug}")
            ->assertInertia(fn ($page) => $page
                ->component('events/show')
                ->where('is_preview', true)
                ->where('expired.since', '30/05/2026'));
    }

    public function test_an_event_that_had_the_premium_stays_on_the_air(): void
    {
        $this->event->grantFeature(Feature::Guestbook);
        $this->event->featureGrants()->update(['expires_at' => now()->subMonth()]);

        $this->assertFalse($this->event->fresh()->hasExpired());
        $this->get("/{$this->event->slug}")->assertInertia(fn ($page) => $page->component('events/show'));
    }

    public function test_the_premium_can_be_bought_after_the_event_to_keep_it(): void
    {
        $this->assertNull(PremiumPurchaseStoreService::cannotBuyReason($this->event));

        PremiumPurchase::query()->forceCreate([
            'event_id' => $this->event->id,
            'user_id' => $this->event->user_id,
            'amount' => 39.90,
            'event_date' => '2026-03-01',
            'status' => PremiumPurchase::STATUS_PAID,
            'paid_at' => now(),
        ]);
        $event = $this->event->fresh();

        $this->assertFalse($event->hasExpired());
        // Nothing left to buy for it.
        $this->assertStringContainsString('já teve o Premium', (string) PremiumPurchaseStoreService::cannotBuyReason($event));
    }

    public function test_the_hosts_are_warned_about_the_page_even_without_photos(): void
    {
        Notification::fake();
        $this->event->update(['event_date' => '2026-03-05']);
        // Ends on 2026-06-03: within the warning days.

        $this->artisan('gallery:purge-free')->assertSuccessful();

        Notification::assertSentTo($this->event->user, FreeGalleryExpiringNotification::class);
    }

    public function test_the_signature_goes_with_the_premium_design(): void
    {
        $this->travelBack();
        $event = Event::factory()->create(['is_published' => true]);

        $this->get("/{$event->slug}")->assertInertia(fn ($page) => $page->where('event.show_signature', true));

        $event->grantFeature(Feature::Design);

        $this->get("/{$event->slug}")->assertInertia(fn ($page) => $page->where('event.show_signature', false));
    }

    public function test_special_fonts_are_premium_but_a_page_keeps_the_one_it_has(): void
    {
        $this->assertSame(['default'], EventAppearanceForm::allowedFonts($this->event, null));
        $this->assertSame(['default', 'script'], EventAppearanceForm::allowedFonts($this->event, 'script'));

        $this->event->grantFeature(Feature::Design);

        $this->assertSame(['default', 'script', 'serif', 'classic'], EventAppearanceForm::allowedFonts($this->event, null));
    }

    public function test_a_free_event_has_one_co_host(): void
    {
        $this->travelBack();
        $owner = $this->event->user;
        [$first, $second] = User::factory()->count(2)->create();
        $this->actingAs($owner);

        $page = Livewire::test(ManageEventCoHosts::class, ['record' => $this->event->getRouteKey()]);
        $page->callAction(TestAction::make('addCoHost')->table(), ['email' => $first->email]);
        $page->callAction(TestAction::make('addCoHost')->table(), ['email' => $second->email])
            ->assertNotified('No plano gratuito, o evento tem um co-anfitrião. Mais pessoas fazem parte do Premium.');

        $this->assertSame([$first->id], $this->event->coHosts()->pluck('users.id')->all());

        $this->event->grantFeature(Feature::CoHosts);

        Livewire::test(ManageEventCoHosts::class, ['record' => $this->event->getRouteKey()])
            ->callAction(TestAction::make('addCoHost')->table(), ['email' => $second->email]);

        $this->assertSame(2, $this->event->coHosts()->count());
    }

    public function test_the_new_features_come_with_the_premium_plan(): void
    {
        foreach ([Feature::Design, Feature::CoHosts] as $feature) {
            $this->assertContains($feature, config('premium.event_features'));
        }
    }
}
