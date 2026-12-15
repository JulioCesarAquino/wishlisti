<?php

namespace App\Http\Controllers\Events;

use App\Enums\Events\PageSection;
use App\Enums\Premium\Feature;
use App\Filament\Resources\Events\Events\EventResource;
use App\Http\Controllers\Controller;
use App\Models\Events\Event;
use App\Models\Events\EventAppearance;
use App\Models\Events\EventGiftSetting;
use App\Models\Events\EventLocation;
use App\Models\Guests\Guest;
use App\Models\Guests\GuestMessage;
use App\Models\Orders\Order;
use App\Services\Events\EventGalleryService;
use App\Services\Events\EventSharePreviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class EventShowController extends Controller
{
    /**
     * Also serves the location links (see routes/web.php): the same page,
     * opened on the location tab.
     */
    public function __invoke(
        Request $request,
        Event $event,
        EventSharePreviewService $sharePreview,
        EventGalleryService $gallery,
        ?EventLocation $location = null,
    ): Response|RedirectResponse {
        // A free event's page, past its days after the event: a short notice
        // for guests (the hosts still see it, in preview).
        if ($event->is_published && ! $event->isArchived() && $event->hasExpired() && ! $event->isManagedBy($request->user())) {
            return Inertia::render('events/expired', [
                'title' => $event->title,
                'slug' => $event->slug,
                'ended_on' => $event->photosDeleteOn()?->copy()->subDay()->format('d/m/Y'),
            ]);
        }

        abort_unless($event->isViewableBy($request->user()), 404);

        // Usually done by the scheduler; here too, for the first visit after midnight.
        $event->closeTabsAfterEvent();

        $event->load(['appearance', 'rsvpSettings', 'paymentSettings', 'giftSettings', 'featureGrants', 'locations', 'sections', 'albums']);

        // A demo shows either moment of an event: before the day, or the
        // keepsake the page turns into after it.
        $demoAfter = $event->is_demo && $request->query('momento') === 'depois';

        if ($event->is_demo) {
            $event->showDemoMoment($demoAfter);
        }

        $onLocationTab = $request->routeIs('events.locations', 'events.location');
        $hasEnded = $event->hasEnded();

        // A location link opened after the event, with the tab off, lands
        // on the page itself.
        if ($onLocationTab && $hasEnded && ! $event->showsSection(PageSection::Location)) {
            return redirect()->route('events.show', ['event' => $event->slug]);
        }

        // Also when the host turned the tab off after sharing the link.
        abort_if($onLocationTab && ! $event->showsSection(PageSection::Location), 404);

        $guest = null;
        $identifier = Guest::identifierFrom($request, $event);

        // Nobody is ever saved on a demo.
        if ($identifier && ! $event->is_demo) {
            $guest = $event->guests()->where('identifier', $identifier)->first();
        }

        $invited = Guest::invitedFrom($request, $event);

        if ($event->shouldCountVisitFor($request->user()) && ! $request->cookie($event->visitCookieName())) {
            $event->increment('visits_count');
            Cookie::queue(Cookie::make($event->visitCookieName(), '1', 60 * 12));
        }

        return Inertia::render('events/show', [
            'event' => [
                'slug' => $event->slug,
                'type' => $event->type,
                'title' => $event->title,
                'event_date' => $event->event_date?->toDateString(),
                // "16h", next to the date; only with a date to go with it.
                'event_time' => $event->event_date ? Event::formatTime($event->event_time) : null,
                // With the offset, so the countdown is right wherever the guest is.
                'starts_at' => $event->startsAt()?->toIso8601String(),
                // Once the event is over, the home tab keeps the story only:
                // the description is the invitation's ("join us…").
                'description' => $hasEnded ? null : $event->description,
                'has_ended' => $hasEnded,
                'cover_image_url' => $event->coverImageUrl(),
                'albums' => $gallery->albums($event),
                'type_label' => $event->typeLabel(),
                'story_title' => $event->storyTitle(),
                'story' => $event->story,
                'url' => route('events.show', ['event' => $event->slug]),
                'whatsapp_share_url' => $event->whatsappShareUrl(),
                'sections' => array_map(fn (PageSection $section) => [
                    'key' => $section->key(),
                    'label' => $section->label(),
                ], $event->visibleSections()),
                // After the event, only while the host keeps the tab on.
                'locations' => $hasEnded && ! $event->showsSection(PageSection::Location) ? [] : $event->locations->map(fn (EventLocation $eventLocation) => [
                    'name' => $eventLocation->name,
                    'start_time' => Event::formatTime($eventLocation->start_time),
                    'slug' => $eventLocation->slug,
                    'address' => $eventLocation->address,
                    'maps_url' => $eventLocation->maps_url,
                    'latitude' => $eventLocation->latitude,
                    'longitude' => $eventLocation->longitude,
                    'url' => $eventLocation->setRelation('event', $event)->publicUrl(),
                ]),
                'primary_color' => $event->appearance->primary_color,
                'secondary_color' => $event->appearance->secondary_color,
                'button_color' => $event->appearance->button_color ?: EventAppearance::DEFAULT_BUTTON_COLOR,
                'font_color_primary' => $event->appearance->font_color_primary,
                'font_color_secondary' => $event->appearance->font_color_secondary,
                'font_family' => $event->appearance->font_family,
                'cover_effect_intensity' => $event->appearance->cover_effect_intensity,
                'show_location_shortcut' => $event->appearance->show_location_shortcut,
                'is_published' => $event->is_published,
                'visits_count' => $event->visits_count,
                'accepts_online_gifts' => $event->acceptsOnlineGifts(),
                'accepts_in_person_gifts' => $event->acceptsInPersonGifts(),
                'accepts_free_amount' => $event->acceptsFreeAmount(),
                'gift_display_mode' => $event->giftDisplayMode(),
                'gift_message' => $event->giftSettings->gift_message ?: EventGiftSetting::DEFAULT_GIFT_MESSAGE,
                'has_guestbook' => $event->hasFeature(Feature::Guestbook),
                // "Feita com Wishlisti" on the footer: off with the Premium's design.
                'show_signature' => ! $event->hasFeature(Feature::Design),
                'mp_public_key' => $event->acceptsOnlineGifts() ? $event->paymentSettings->mp_public_key : null,
                'rsvp_required_fields' => $event->rsvpRequiredFields(),
                // Each field hidden, optional or required (the age too).
                'rsvp_fields' => $event->rsvpFields(),
                'rsvp_companion_fields' => $event->rsvpCompanionFields(),
                'rsvp_child_age_limit' => $event->childAgeLimit(),
                'rsvp_asks_children_count' => $event->asksRsvpChildrenCount(),
                'rsvp_collect_companions' => $event->collectsRsvpCompanions(),
                // For someone without a limit of their own: answering for
                // another person on the same phone, or not on the list yet.
                'rsvp_max_companions' => $event->rsvpCompanionLimit(),
                'rsvp_invite_only' => $event->rsvpIsInviteOnly(),
                // Null without a capacity.
                'rsvp_places_left' => $event->rsvpPlacesLeft(),
                'rsvp_capacity_excludes_children' => $event->capacityExcludesChildren(),
            ],
            'is_preview' => ! $event->is_published || $event->isArchived() || $event->hasExpired(),
            // Why the hosts see it in preview: off the air after the event.
            'expired' => $event->hasExpired() ? [
                'since' => $event->photosDeleteOn()?->format('d/m/Y'),
                'premium_url' => EventResource::getUrl('premium', ['record' => $event]),
            ] : null,
            // The demo's bar: the moment shown and the way to the other one.
            'demo' => $event->is_demo ? [
                'moment' => $demoAfter ? 'after' : 'before',
                'before_url' => route('events.show', ['event' => $event->slug]),
                'after_url' => route('events.show', ['event' => $event->slug, 'momento' => 'depois']),
            ] : null,
            // Where the page opens when the URL carries no #section.
            'initial_section' => $onLocationTab ? 'localizacao' : null,
            'initial_location' => $location?->slug,
            // Also after the Premium has ended: what was approved stays.
            'messages' => $event->showsSection(PageSection::Guestbook)
                ? $event->messages()->approved()->latest('approved_at')->get()->map(fn (GuestMessage $message) => [
                    'id' => $message->id,
                    // Never the real name of an anonymous author: it'd
                    // reach every visitor's browser.
                    'author_name' => $message->authorNameFor(null),
                    'message' => $message->message,
                ])
                : [],
            // Not even sent in the "no gifts" mode.
            'products' => ! $event->showsGiftItems() ? [] : $event->products()
                ->where('is_active', true)
                ->get()
                ->map(fn ($product) => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'description' => $product->description,
                    'image_url' => $product->imageUrl(),
                    'price' => (float) $product->price,
                    'quantity_available' => $product->quantityAvailable(),
                    'is_sold_out' => $product->isSoldOut(),
                ]),
            'guest' => $guest ? [
                // An anonymous giver's placeholder isn't their name: the
                // forms (message, RSVP, gifts) start blank.
                'name' => $guest->name === Guest::ANONYMOUS_GIVER_NAME ? '' : $guest->name,
                'whatsapp' => $guest->whatsapp,
                'email' => $guest->email,
                'cpf' => $guest->cpf,
                'age' => $guest->age,
                'rsvp_status' => $guest->rsvp_status,
                'rsvp_guests_count' => $guest->rsvp_guests_count,
                'rsvp_children_count' => $guest->rsvp_children_count,
                'max_companions' => $guest->setRelation('event', $event)->allowedCompanions(),
                // Opened their personal invitation link on this browser.
                'is_invited' => $guest->is($invited),
                // Places their confirmed party takes: theirs again when
                // they change their answer.
                'rsvp_places' => $event->rsvpCapacity() !== null ? $event->rsvpTakenPlaces($guest) : 0,
                // Gifts they reserved to hand over in person, so they can give
                // up on one from the page.
                'reservations' => $guest->orders()
                    ->where('fulfillment', Order::FULFILLMENT_IN_PERSON)
                    ->whereIn('status', [Order::STATUS_RESERVED, Order::STATUS_RECEIVED])
                    ->with('items.eventProduct')
                    ->latest('id')
                    ->get()
                    ->map(fn (Order $order) => [
                        'id' => $order->id,
                        'status' => $order->status,
                        'is_anonymous' => $order->is_anonymous,
                        'items' => $order->items->map(fn ($item) => "{$item->quantity}x {$item->eventProduct?->name}")->all(),
                    ]),
                'companions' => $guest->companions()
                    ->orderBy('id')
                    ->get(['name', 'whatsapp', 'email', 'cpf', 'age'])
                    ->map(fn (Guest $companion) => [
                        'name' => $companion->name,
                        'whatsapp' => $companion->whatsapp,
                        'email' => $companion->email,
                        'cpf' => $companion->cpf,
                        'age' => $companion->age,
                    ]),
            ] : null,
        ])->withViewData('share', $this->shareCard($request, $event, $location, $sharePreview));
    }

    /**
     * The card WhatsApp and other apps show for the link. They don't run
     * JavaScript, so it goes in the HTML sent by the server.
     *
     * @return array{title: string, description: string, image: ?string, url: string}
     */
    private function shareCard(Request $request, Event $event, ?EventLocation $location, EventSharePreviewService $sharePreview): array
    {
        $date = null;

        if ($event->event_date) {
            $day = Carbon::parse($event->event_date);
            $day->setLocale('pt_BR');
            $date = implode(' · ', array_filter([$day->isoFormat('D [de] MMMM [de] YYYY'), Event::formatTime($event->event_time)]));
        }
        $type = $event->type === 'outro' ? null : $event->typeLabel();

        $description = $location
            ? implode(' · ', array_filter([Event::formatTime($location->start_time), $location->address]))
            : (filled($event->description) ? $event->description : implode(' · ', array_filter([$type, $date])));

        return [
            'title' => $location ? "{$event->title} · {$location->name}" : $event->title,
            'description' => Str::limit(Str::squish((string) $description), 200),
            'image' => $sharePreview->url($event),
            'url' => $request->url(),
        ];
    }
}
