<?php

namespace Tests\Feature\Filament;

use App\Enums\Premium\Feature;
use App\Filament\Resources\Events\Events\Pages\CreateEvent;
use App\Filament\Resources\Events\Events\Pages\EditEventLocation;
use App\Models\Events\Event;
use App\Models\User;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class EventLocationFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Repeater::fake();
    }

    public function test_an_address_is_required_to_create_an_event(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => false]));

        Livewire::test(CreateEvent::class)
            ->fillForm([
                'type' => 'aniversario',
                'title' => 'Festa da Maria',
                'locations' => [['name' => 'Local do evento', 'address' => '']],
            ])
            ->call('create')
            ->assertHasFormErrors(['locations.0.address' => 'required']);

        $this->assertSame(0, Event::count());
    }

    public function test_an_event_needs_at_least_one_location(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => false]));

        Livewire::test(CreateEvent::class)
            ->fillForm([
                'type' => 'aniversario',
                'title' => 'Festa da Maria',
                'locations' => [],
            ])
            ->call('create')
            ->assertHasFormErrors(['locations']);

        $this->assertSame(0, Event::count());
    }

    public function test_latitude_requires_longitude_and_vice_versa(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => false]));

        Livewire::test(CreateEvent::class)
            ->fillForm([
                'type' => 'aniversario',
                'title' => 'Festa da Maria',
                'locations' => [[
                    'name' => 'Local do evento',
                    'address' => 'Rua das Flores, 123',
                    'latitude' => -23.5613,
                    'longitude' => '',
                ]],
            ])
            ->call('create')
            ->assertHasFormErrors(['locations.0.longitude' => 'required_with']);
    }

    public function test_an_event_can_be_created_with_a_full_location(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => false]));

        Livewire::test(CreateEvent::class)
            ->fillForm([
                'type' => 'aniversario',
                'title' => 'Festa da Maria',
                'locations' => [[
                    'name' => 'Local do evento',
                    'address' => 'Rua das Flores, 123, São Paulo - SP',
                    'maps_url' => 'https://maps.app.goo.gl/abc',
                    'latitude' => -23.5613,
                    'longitude' => -46.6565,
                ]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $location = Event::first()->locations->sole();

        $this->assertSame('Rua das Flores, 123, São Paulo - SP', $location->address);
        $this->assertSame('https://maps.app.goo.gl/abc', $location->maps_url);
        $this->assertSame('local-do-evento', $location->slug);
        $this->assertEqualsWithDelta(-23.5613, $location->latitude, 0.0001);
        $this->assertEqualsWithDelta(-46.6565, $location->longitude, 0.0001);
    }

    public function test_a_host_can_have_several_locations_in_their_own_order(): void
    {
        $host = User::factory()->create(['is_admin' => false]);
        $event = Event::factory()->withLocation()->create(['user_id' => $host->id]);
        $event->grantFeature(Feature::Locations);

        $this->actingAs($host);

        Livewire::test(EditEventLocation::class, ['record' => $event->getRouteKey()])
            ->fillForm(['locations' => [
                ['name' => 'Cerimônia', 'address' => 'Igreja Matriz'],
                ['name' => 'Festa', 'slug' => 'a-festa', 'address' => 'Salão Azul'],
            ]])
            ->call('save')
            ->assertHasNoFormErrors();

        $locations = $event->fresh()->locations;

        $this->assertSame(['Cerimônia', 'Festa'], $locations->pluck('name')->all());
        $this->assertSame(['cerimonia', 'a-festa'], $locations->pluck('slug')->all());
    }

    public function test_two_locations_cannot_share_a_link(): void
    {
        $host = User::factory()->create(['is_admin' => false]);
        $event = Event::factory()->withLocation()->create(['user_id' => $host->id]);

        $this->actingAs($host);

        Livewire::test(EditEventLocation::class, ['record' => $event->getRouteKey()])
            ->fillForm(['locations' => [
                ['name' => 'Cerimônia', 'slug' => 'local', 'address' => 'Igreja Matriz'],
                ['name' => 'Festa', 'slug' => 'local', 'address' => 'Salão Azul'],
            ]])
            ->call('save')
            ->assertHasFormErrors(['locations.0.slug', 'locations.1.slug']);
    }

    public function test_locations_with_the_same_name_get_distinct_links(): void
    {
        $event = Event::factory()->create();
        $event->grantFeature(Feature::Locations);

        $first = $event->locations()->create(['name' => 'Festa', 'address' => 'Salão Azul']);
        $second = $event->locations()->create(['name' => 'Festa', 'address' => 'Salão Verde']);

        $this->assertSame('festa', $first->slug);
        $this->assertSame('festa-2', $second->slug);
    }

    public function test_the_host_can_hide_the_location_button_on_the_home_tab(): void
    {
        $host = User::factory()->create(['is_admin' => false]);
        $event = Event::factory()->withLocation()->create(['user_id' => $host->id, 'is_published' => true]);

        $this->get("/{$event->slug}")->assertInertia(fn ($page) => $page->where('event.show_location_shortcut', true));

        $this->actingAs($host);

        Livewire::test(EditEventLocation::class, ['record' => $event->getRouteKey()])
            ->assertFormSet(['appearance.show_location_shortcut' => true])
            ->fillForm(['appearance.show_location_shortcut' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        auth()->logout();

        $this->get("/{$event->slug}")->assertInertia(fn ($page) => $page->where('event.show_location_shortcut', false));
    }

    public function test_a_free_event_has_a_single_location(): void
    {
        $host = User::factory()->create(['is_admin' => false]);
        $event = Event::factory()->withLocation()->create(['user_id' => $host->id]);
        $this->actingAs($host);

        Livewire::test(EditEventLocation::class, ['record' => $event->getRouteKey()])
            ->fillForm(['locations' => [
                ['name' => 'Cerimônia', 'address' => 'Igreja Matriz'],
                ['name' => 'Festa', 'address' => 'Salão Azul'],
            ]])
            ->call('save')
            ->assertHasFormErrors(['locations']);

        $this->assertSame(1, $event->locations()->count());
    }

    public function test_the_server_refuses_a_second_location_without_the_premium(): void
    {
        $event = Event::factory()->withLocation()->create();

        $this->expectException(ValidationException::class);

        $event->locations()->create(['name' => 'Festa', 'address' => 'Salão Azul']);
    }

    public function test_locations_from_the_premium_stay_after_it_ends_but_no_new_ones(): void
    {
        $event = Event::factory()->create();
        $event->grantFeature(Feature::Locations);
        $event->locations()->create(['name' => 'Cerimônia', 'address' => 'Igreja']);
        $event->locations()->create(['name' => 'Festa', 'address' => 'Salão']);
        $event->featureGrants()->update(['expires_at' => now()->subDay()]);
        $event = $event->fresh();

        $this->assertSame(2, $event->locationLimit());
        $this->assertFalse($event->canAddLocation());
    }

    public function test_the_feature_comes_with_the_premium_plan(): void
    {
        $this->assertContains(Feature::Locations, config('premium.event_features'));
    }
}
