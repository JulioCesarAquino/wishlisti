<?php

namespace App\Models\Events;

use App\Enums\Events\PageSection;
use App\Enums\Premium\Feature;
use App\Models\Catalog\EventProduct;
use App\Models\Concerns\HasFeatureGrants;
use App\Models\Guests\Guest;
use App\Models\Guests\GuestMessage;
use App\Models\Orders\Order;
use App\Models\Premium\PremiumPurchase;
use App\Models\User;
use App\Services\Premium\PremiumValidityService;
use App\Support\PlatformSettings;
use Database\Factories\Events\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int $user_id
 * @property string $slug
 * @property string $type
 * @property string $title
 * @property Carbon|null $event_date
 * @property Carbon|null $tabs_closed_after_event_at
 * @property Carbon|null $photos_purge_warned_at when the hosts were told the free gallery's photos would go
 * @property Carbon|null $photos_purged_at when the free gallery's photos went (see photosDeleteOn())
 * @property string|null $event_time HH:MM:SS, Brasília time
 * @property string|null $cover_image
 * @property string|null $share_image
 * @property string|null $share_message the WhatsApp invitation; "{link}" marks where the link goes
 * @property string|null $description
 * @property string|null $story_title the story section's title, when the host wrote one
 * @property string|null $story
 * @property bool $is_published
 * @property bool $is_demo a demonstration, shown on the home page (see showDemoMoment())
 * @property Carbon|null $archived_at
 * @property Carbon|null $deleted_at
 * @property int $visits_count
 * @property-read EventAppearance $appearance
 * @property-read EventRsvpSetting $rsvpSettings
 * @property-read EventPaymentSetting $paymentSettings
 * @property-read EventGiftSetting $giftSettings
 * @property-read Collection<int, EventLocation> $locations
 * @property-read Collection<int, EventAlbum> $albums
 * @property-read Collection<int, EventSection> $sections
 * @property-read Collection<int, User> $coHosts
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'user_id', 'slug', 'type', 'title', 'event_date', 'event_time', 'cover_image', 'share_image',
    'share_message', 'description', 'story_title', 'story', 'is_published', 'archived_at',
])]
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    use HasFeatureGrants, LogsActivity, SoftDeletes;

    public const TYPE_LABELS = [
        'casamento' => 'Casamento',
        'noivado' => 'Noivado',
        'cha_bebe' => 'Chá de bebê',
        'cha_revelacao' => 'Chá revelação',
        'cha_panela' => 'Chá de panela',
        'aniversario' => 'Aniversário',
        'batizado' => 'Batizado',
        'formatura' => 'Formatura',
        'churrasco' => 'Churrasco',
        'futebol' => 'Futebol',
        'confraternizacao' => 'Confraternização',
        'outro' => 'Outro',
    ];

    /**
     * The title of the story section, by type, while the host doesn't write
     * one: "Nossa história" only fits a couple.
     */
    public const STORY_TITLES = [
        'casamento' => 'Nossa história',
        'noivado' => 'Nossa história',
        'cha_bebe' => 'Esperando por você',
        'cha_revelacao' => 'Esperando por você',
        'cha_panela' => 'Nossa história',
        'aniversario' => 'Sobre o aniversário',
        'batizado' => 'Sobre o batizado',
        'formatura' => 'Nossa trajetória',
    ];

    /**
     * Addresses an event can't take: the site's own pages and the demos'
     * (see DemoCatalog). An event there would never be reached.
     */
    public const RESERVED_SLUGS = [
        'admin', 'cadastro', 'entrar', 'solicitar-convite', 'webhooks', 'storage', 'build', 'livewire', 'up',
        'demo-casamento', 'demo-cha-de-bebe', 'demo-aniversario',
    ];

    /** How far ahead of today a demo's date stays, so its countdown always runs. */
    public const DEMO_DAYS_AHEAD = 40;

    /** How long ago a demo's day went by, when shown as a keepsake. */
    public const DEMO_DAYS_AFTER = 3;

    /** Dates and times of events are typed, and shown, in Brasília time. */
    public const TIMEZONE = 'America/Sao_Paulo';

    /**
     * "16h", "18h30" — how a time ("16:00:00", "18:30") reads in Portuguese.
     */
    public static function formatTime(?string $time): ?string
    {
        if (blank($time)) {
            return null;
        }

        [$hours, $minutes] = array_map('intval', explode(':', $time));

        return $minutes === 0 ? "{$hours}h" : sprintf('%dh%02d', $hours, $minutes);
    }

    /**
     * What the host can write in the WhatsApp message: the invitation's
     * link, the links straight to a tab (RSVP, location, gifts, guestbook)
     * and the guest's first name.
     */
    public const SHARE_LINK_PLACEHOLDER = '{link}';

    /** Links straight to a tab of the page. */
    public const SHARE_SECTION_LINK_PLACEHOLDERS = [
        '{link_confirmacao}' => PageSection::Rsvp,
        '{link_localizacao}' => PageSection::Location,
        '{link_presentes}' => PageSection::Gifts,
        '{link_recados}' => PageSection::Guestbook,
    ];

    public const SHARE_NAME_PLACEHOLDER = '{nome}';

    /**
     * Every variable the host can use in the WhatsApp message, with what it
     * turns into — the suggestions shown while typing it.
     *
     * @return array<string, string>
     */
    public static function sharePlaceholders(): array
    {
        return [
            self::SHARE_NAME_PLACEHOLDER => 'Primeiro nome do convidado, ao enviar o convite a alguém da lista',
            self::SHARE_LINK_PLACEHOLDER => 'Link do convite',
            ...array_map(
                fn (PageSection $section): string => "Link que abre direto em \"{$section->label()}\"",
                self::SHARE_SECTION_LINK_PLACEHOLDERS,
            ),
        ];
    }

    /**
     * What comes already written when the event is shared on WhatsApp: the
     * host's message (guest list premium), or just the title and the link.
     *
     * The links go where the host put them, or the invitation's link at the
     * end. "{nome}" becomes the guest's first name when inviting someone in
     * particular; otherwise it's left out along with the comma or space
     * before it ("Oi, {nome}!" → "Oi!").
     */
    public function shareText(?Guest $guest = null): string
    {
        $url = route('events.show', ['event' => $this->slug]);
        // Someone in particular gets their personal link (guest list
        // premium): the page opens already knowing who they are.
        $guestUrl = $guest && $this->hasFeature(Feature::GuestList)
            ? $guest->setRelation('event', $this)->inviteUrl()
            : $url;
        $message = trim((string) $this->share_message);

        if ($message === '' || ! $this->hasFeature(Feature::GuestList)) {
            return "{$this->title} — {$guestUrl}";
        }

        // A tab the page doesn't show falls back to the invitation's link.
        $links = [self::SHARE_LINK_PLACEHOLDER => $guestUrl];

        foreach (self::SHARE_SECTION_LINK_PLACEHOLDERS as $placeholder => $section) {
            $links[$placeholder] = match (true) {
                ! $this->showsSection($section) => $guestUrl,
                $section === PageSection::Location => route('events.locations', ['event' => $this->slug]),
                // The browser keeps the #tab through the personal link's
                // redirect.
                default => $guestUrl.'#'.$section->key(),
            };
        }

        $placesLinks = Str::contains($message, array_keys($links));

        $firstName = $guest ? Str::before(trim($guest->name), ' ') : '';

        $message = $firstName !== ''
            ? str_replace(self::SHARE_NAME_PLACEHOLDER, $firstName, $message)
            : (string) preg_replace(['/[ \t]*,?[ \t]*'.preg_quote(self::SHARE_NAME_PLACEHOLDER, '/').'/u', '/^[ \t,]+/mu'], '', $message);

        $message = strtr($message, $links);

        return $placesLinks ? $message : "{$message}\n\n{$guestUrl}";
    }

    /**
     * WhatsApp's link to start a conversation with shareText() written —
     * straight to the guest's chat when we know their number.
     */
    public function whatsappShareUrl(?Guest $guest = null): string
    {
        $number = preg_replace('/\D+/', '', (string) $guest?->whatsapp);

        // Brazilian numbers are typed without the country code.
        if (in_array(strlen((string) $number), [10, 11], true)) {
            $number = '55'.$number;
        }

        return 'https://wa.me/'.$number.'?text='.rawurlencode($this->shareText($guest));
    }

    /** "Casamento", "Churrasco"… — "Evento" when it's another kind. */
    public function typeLabel(): string
    {
        return $this->type === 'outro' ? 'Evento' : (self::TYPE_LABELS[$this->type] ?? 'Evento');
    }

    /** The story section's title: the host's, or the one for the type. */
    public function storyTitle(): string
    {
        return filled($this->story_title) ? $this->story_title : self::defaultStoryTitle($this->type);
    }

    public static function defaultStoryTitle(?string $type): string
    {
        return self::STORY_TITLES[$type] ?? 'Sobre o evento';
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('event')
            ->logOnly([
                'title', 'type', 'event_date', 'event_time', 'description', 'story_title', 'story', 'cover_image', 'share_image', 'share_message',
                'is_published', 'archived_at',
            ])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->setDescriptionForEvent(fn (string $event) => match ($event) {
                'created' => 'criou o evento',
                'updated' => 'atualizou o evento',
                'deleted' => $this->isForceDeleting() ? 'excluiu definitivamente o evento' : 'moveu o evento para a lixeira',
                'restored' => 'restaurou o evento',
                default => $event,
            });
    }

    protected static function booted(): void
    {
        static::creating(function (Event $event): void {
            if (blank($event->slug)) {
                $event->slug = $event->generateUniqueSlug($event->title);
            }
        });

        // A new date that hasn't gone by yet: the tabs close again after it.
        static::saving(function (Event $event): void {
            if ($event->isDirty('event_date') && ! $event->hasEnded()) {
                $event->tabs_closed_after_event_at = null;
            }

            // A new date, a new deadline for the free gallery: a new warning.
            if ($event->isDirty('event_date')) {
                $event->photos_purge_warned_at = null;
            }
        });

        // The Premium ends some days after the event's date.
        static::updated(function (Event $event): void {
            if ($event->wasChanged('event_date')) {
                app(PremiumValidityService::class)->eventDateChanged($event, byAdmin: (bool) auth()->user()?->isAdmin());
            }
        });
    }

    protected function generateUniqueSlug(string $title): string
    {
        $base = Str::slug($title);
        $slug = $base;
        $suffix = 1;

        // Events in the trash still hold their slug (it's unique in the DB).
        while (in_array($slug, self::RESERVED_SLUGS, true) || static::withTrashed()->where('slug', $slug)->exists()) {
            $suffix++;
            $slug = "{$base}-{$suffix}";
        }

        return $slug;
    }

    /**
     * When the event starts, in Brasília time: what the countdown counts down
     * to. Midnight of the day while the host hasn't set a time.
     */
    public function startsAt(): ?Carbon
    {
        if (! $this->event_date) {
            return null;
        }

        return Carbon::parse($this->event_date->toDateString().' '.($this->event_time ?? '00:00:00'), self::TIMEZONE);
    }

    protected function casts(): array
    {
        return [
            'event_date' => 'date',
            'is_published' => 'boolean',
            'is_demo' => 'boolean',
            'archived_at' => 'datetime',
            'tabs_closed_after_event_at' => 'datetime',
            'photos_purge_warned_at' => 'datetime',
            'photos_purged_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The owner and the co-hosts: who's told about what needs them (a
     * message waiting for approval…).
     *
     * @return SupportCollection<int, User>
     */
    public function hosts(): SupportCollection
    {
        return collect([$this->user])
            ->merge($this->coHosts)
            ->filter()
            ->unique('id')
            ->values();
    }

    /**
     * Users who manage the event alongside its owner.
     *
     * @return BelongsToMany<User, $this>
     */
    public function coHosts(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'event_user')->withTimestamps();
    }

    /**
     * @return HasMany<PremiumPurchase, $this>
     */
    public function premiumPurchases(): HasMany
    {
        return $this->hasMany(PremiumPurchase::class);
    }

    /**
     * Where the event happens, in the order the host chose.
     *
     * @return HasMany<EventLocation, $this>
     */
    public function locations(): HasMany
    {
        return $this->hasMany(EventLocation::class)->orderBy('position')->orderBy('id');
    }

    /**
     * The gallery's albums, in the order the host chose.
     *
     * @return HasMany<EventAlbum, $this>
     */
    public function albums(): HasMany
    {
        return $this->hasMany(EventAlbum::class)->orderBy('position')->orderBy('id');
    }

    /**
     * How many photos the gallery can hold, in the whole event: the
     * Premium's limit with the albums, the free one otherwise (both on
     * Configurações).
     */
    public function photoLimit(): ?int
    {
        return $this->hasFeature(Feature::Albums) ? PlatformSettings::premiumPhotoLimit() : PlatformSettings::freePhotoLimit();
    }

    /** Photos in all the albums — but the given one, as it's being saved. */
    public function photoCount(?EventAlbum $except = null): int
    {
        return (int) $this->albums()
            ->when($except?->exists, fn ($query) => $query->whereKeyNot($except->getKey()))
            ->get(['id', 'photos'])
            ->sum(fn (EventAlbum $album) => count($album->photoPaths()));
    }

    public function canAddPhotos(int $count = 1): bool
    {
        $limit = $this->photoLimit();

        return $limit === null || $this->photoCount() + $count <= $limit;
    }

    /**
     * Whether the gallery stays for good: the event has, or had, the
     * Premium — bought (and not refunded) or given by the admin, expired
     * or not. The demos too.
     */
    public function keepsPhotos(): bool
    {
        return $this->is_demo
            || $this->featureGrants()->exists()
            || $this->premiumPurchases()->where('status', PremiumPurchase::STATUS_PAID)->exists();
    }

    /**
     * The day a free event's photos are deleted: some days after the event
     * (Configurações, 90 by default) — or after the day the rule began, for
     * events already past then. Never for Premium events or events without
     * a date.
     */
    public function photosDeleteOn(): ?Carbon
    {
        if (! $this->event_date || $this->keepsPhotos()) {
            return null;
        }

        $from = Carbon::parse($this->event_date->toDateString(), self::TIMEZONE);
        $startedOn = PlatformSettings::photoRetentionStartedOn();

        if ($startedOn && $from->toDateString() < $startedOn) {
            $from = Carbon::parse($startedOn, self::TIMEZONE);
        }

        return $from->addDays(PlatformSettings::freePhotoRetentionDays());
    }

    /**
     * Free events have a single location; more are premium. Locations
     * added while the event was premium stay after it ends — just no new
     * ones.
     */
    public function canAddLocation(): bool
    {
        return $this->hasFeature(Feature::Locations) || $this->locations()->doesntExist();
    }

    /**
     * Free events have one co-host besides the owner; more are premium.
     * Co-hosts added while the event was premium stay.
     */
    public function canAddCoHost(): bool
    {
        return $this->hasFeature(Feature::CoHosts) || $this->coHosts()->count() < 1;
    }

    /**
     * How many locations the location form takes: any number with the
     * Premium; otherwise one, or the ones the event already has.
     */
    public function locationLimit(): ?int
    {
        return $this->hasFeature(Feature::Locations) ? null : max(1, $this->locations()->count());
    }

    /**
     * A free event's page goes off the air on the same day as its photos
     * (photosDeleteOn()): guests see a short notice, the hosts still see
     * the page. With the Premium — bought before or after — it stays.
     */
    public function hasExpired(): bool
    {
        $endsOn = $this->photosDeleteOn();

        return $endsOn !== null && Carbon::now(self::TIMEZONE)->startOfDay()->gte($endsOn);
    }

    /**
     * Free events keep a single album (the plain gallery); more are
     * premium. Albums made while the event had the Premium stay after it
     * ends, as a keepsake — just no new ones.
     */
    public function canCreateAlbum(): bool
    {
        return $this->hasFeature(Feature::Albums) || $this->albums()->doesntExist();
    }

    /**
     * The event is over once its day has gone by, in Brasília: the page
     * turns into a keepsake (no location, no description). Not while it's
     * happening — late guests still need the way there.
     */
    public function hasEnded(): bool
    {
        return $this->event_date !== null
            && $this->event_date->toDateString() < Carbon::now(self::TIMEZONE)->toDateString();
    }

    /**
     * The day after the event, the tabs nobody needs anymore — the way
     * there, confirming presence — are turned off, once: the host can turn
     * them back on in the page's tabs and they stay on. Returns whether it
     * closed them now.
     */
    public function closeTabsAfterEvent(): bool
    {
        // A demo's date only moves in memory (see showDemoMoment()).
        if ($this->is_demo || ! $this->hasEnded() || $this->tabs_closed_after_event_at !== null) {
            return false;
        }

        // Claimed in the database: two requests at once close them once.
        $claimed = static::withTrashed()
            ->whereKey($this->getKey())
            ->whereNull('tabs_closed_after_event_at')
            ->update(['tabs_closed_after_event_at' => $now = Carbon::now()]);

        $this->tabs_closed_after_event_at = $now;
        $this->syncOriginalAttribute('tabs_closed_after_event_at');

        if ($claimed === 0) {
            return false;
        }

        $this->ensureSections();
        $this->sections()
            ->whereIn('type', array_map(fn (PageSection $section) => $section->value, PageSection::closedAfterEvent()))
            ->get()
            ->each(fn (EventSection $section) => $section->update(['is_active' => false]));
        $this->unsetRelation('sections');

        return true;
    }

    /**
     * Shows a demo before its day — 40 days from today, so the countdown
     * runs — or after it, as the keepsake the page becomes: the date a few
     * days ago and the location and RSVP tabs off, as closeTabsAfterEvent()
     * leaves them. Only in memory: nothing is saved.
     */
    public function showDemoMoment(bool $after): void
    {
        $today = Carbon::now(self::TIMEZONE)->startOfDay();

        $this->event_date = $after
            ? $today->subDays(self::DEMO_DAYS_AFTER)
            : $today->addDays(self::DEMO_DAYS_AHEAD);

        if (! $after) {
            return;
        }

        $closed = PageSection::closedAfterEvent();

        $this->setRelation('sections', new Collection($this->pageSections()
            ->map(function (EventSection $section) use ($closed): EventSection {
                if (! in_array($section->type, $closed, true)) {
                    return $section;
                }

                $section = clone $section;
                $section->is_active = false;

                return $section;
            })
            ->all()));
    }

    /**
     * The tabs the host configured (see pageSections()).
     *
     * @return HasMany<EventSection, $this>
     */
    public function sections(): HasMany
    {
        return $this->hasMany(EventSection::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Every tab of the public page, in the host's order. Tabs without a saved
     * row (all of them, on events nobody configured) are on, after the saved
     * ones, in the default order.
     *
     * @return SupportCollection<int, EventSection>
     */
    public function pageSections(): SupportCollection
    {
        $saved = $this->sections->keyBy(fn (EventSection $section) => $section->type->value);
        $next = (int) $this->sections->max('position') + ($saved->isEmpty() ? 0 : 1);

        return collect(PageSection::cases())
            ->map(function (PageSection $type) use ($saved, &$next): EventSection {
                return $saved->get($type->value) ?? new EventSection([
                    'type' => $type,
                    'is_active' => true,
                    'position' => $next++,
                ]);
            })
            ->sortBy('position')
            ->values();
    }

    /**
     * Saves a row for every tab, so the host can configure all of them.
     */
    public function ensureSections(): void
    {
        $this->pageSections()
            ->reject(fn (EventSection $section) => $section->exists)
            ->each(fn (EventSection $section) => $this->sections()->save($section));

        $this->unsetRelation('sections');
    }

    /**
     * The tabs in the page's menu: the ones the host left on that also have
     * something to show. The page opens on the first. Should none be left
     * (the only tabs on had nothing to show), the home tab stands in.
     *
     * @return array<int, PageSection>
     */
    public function visibleSections(): array
    {
        $sections = $this->pageSections()
            ->filter(fn (EventSection $section) => $section->is_active && $this->hasContentFor($section->type))
            ->map(fn (EventSection $section) => $section->type)
            ->values()
            ->all();

        return $sections ?: [PageSection::Home];
    }

    public function showsSection(PageSection $section): bool
    {
        return in_array($section, $this->visibleSections(), true);
    }

    /**
     * Whether the host left the tab on — regardless of it having anything
     * to show.
     */
    public function isSectionEnabled(PageSection $section): bool
    {
        $row = $this->pageSections()->first(fn (EventSection $row) => $row->type === $section);

        return $row === null || $row->is_active;
    }

    protected function hasContentFor(PageSection $section): bool
    {
        return match ($section) {
            // In the other display modes, gifts live in the home tab.
            PageSection::Gifts => $this->giftDisplayMode() === EventGiftSetting::DISPLAY_LIST,
            // After the Premium, the approved messages stay, as a keepsake;
            // after the event, the tab only shows with messages to read.
            PageSection::Guestbook => $this->messages()->approved()->exists()
                || ($this->hasFeature(Feature::Guestbook) && ! $this->hasEnded()),
            // After the event, the tab is turned off once (closeTabsAfterEvent());
            // the host may turn it back on.
            PageSection::Location => $this->locations->isNotEmpty(),
            default => true,
        };
    }

    /**
     * Events created before these settings existed (or by factories) may
     * have no row yet, so each falls back to an unsaved one holding the
     * defaults.
     *
     * @return HasOne<EventAppearance, $this>
     */
    public function appearance(): HasOne
    {
        return $this->hasOne(EventAppearance::class)->withDefault();
    }

    /**
     * @return HasOne<EventRsvpSetting, $this>
     */
    public function rsvpSettings(): HasOne
    {
        return $this->hasOne(EventRsvpSetting::class)->withDefault();
    }

    /**
     * @return HasOne<EventPaymentSetting, $this>
     */
    public function paymentSettings(): HasOne
    {
        return $this->hasOne(EventPaymentSetting::class)->withDefault();
    }

    /**
     * @return HasOne<EventGiftSetting, $this>
     */
    public function giftSettings(): HasOne
    {
        return $this->hasOne(EventGiftSetting::class)->withDefault();
    }

    /**
     * @return HasMany<EventProduct, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(EventProduct::class);
    }

    /**
     * @return HasMany<Guest, $this>
     */
    public function guests(): HasMany
    {
        return $this->hasMany(Guest::class);
    }

    /**
     * @return HasMany<GuestMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(GuestMessage::class);
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * What the RSVP form asks of the guest and of each companion, besides
     * the always-required name: each field hidden, optional or required.
     * Customising it is a premium feature; without it the form keeps its
     * original shape (WhatsApp required, e-mail optional).
     *
     * @return array<string, string>
     */
    public function rsvpFields(): array
    {
        return $this->chosenFields($this->rsvpSettings->fields, EventRsvpSetting::DEFAULT_FIELDS);
    }

    /**
     * What the form asks of each companion — of their own, so the children
     * a guest brings don't need a WhatsApp. Premium, like the companions.
     *
     * @return array<string, string>
     */
    public function rsvpCompanionFields(): array
    {
        return $this->chosenFields($this->rsvpSettings->companion_fields, EventRsvpSetting::DEFAULT_COMPANION_FIELDS);
    }

    /**
     * @param  array<string, string>|null  $chosen
     * @param  array<string, string>  $defaults
     * @return array<string, string>
     */
    private function chosenFields(?array $chosen, array $defaults): array
    {
        $chosen = $this->hasFeature(Feature::GuestList) ? ($chosen ?? []) : [];

        foreach (EventRsvpSetting::FIELDS as $field) {
            if (in_array($chosen[$field] ?? null, [EventRsvpSetting::FIELD_HIDDEN, EventRsvpSetting::FIELD_OPTIONAL, EventRsvpSetting::FIELD_REQUIRED], true)) {
                $defaults[$field] = $chosen[$field];
            }
        }

        return $defaults;
    }

    /**
     * The contact fields alone (no age) — how a guest is identified on the
     * gift cart too.
     *
     * @return array<string, string>
     */
    public function rsvpContactFields(): array
    {
        return array_intersect_key($this->rsvpFields(), array_flip(Guest::CONTACT_FIELDS));
    }

    /**
     * The contact fields the form requires.
     *
     * @return array<int, string>
     */
    public function rsvpRequiredFields(): array
    {
        return array_keys(array_filter($this->rsvpContactFields(), fn (string $mode) => $mode === EventRsvpSetting::FIELD_REQUIRED));
    }

    /**
     * Under this age a guest counts as a child — any event, free or premium.
     */
    public function childAgeLimit(): ?int
    {
        return $this->rsvpSettings->child_age_limit ?: null;
    }

    /**
     * Whether the form asks how many of the guest's party are children:
     * whenever there's an age limit and each person's age can't tell —
     * companions not listed one by one, or not asked their age.
     */
    public function asksRsvpChildrenCount(): bool
    {
        return $this->childAgeLimit() !== null
            && ! ($this->collectsRsvpCompanions() && $this->rsvpCompanionFields()['age'] !== EventRsvpSetting::FIELD_HIDDEN);
    }

    /**
     * Who's coming, for the host: people confirmed and, with a children's
     * age, how many of them are children — from each person's age, or from
     * the count a guest gave for their party. With a guest, just their
     * party: them and the companions they listed.
     *
     * @return array{people: int, children: int|null}
     */
    public function rsvpHeadcount(?Guest $party = null): array
    {
        $confirmed = $this->guests()
            ->where('rsvp_status', Guest::RSVP_CONFIRMED)
            ->when($party, fn ($query) => $query->where(fn ($query) => $query
                ->whereKey($party->getKey())
                ->orWhere('companion_of_guest_id', $party->getKey())))
            ->get();
        $people = (int) $confirmed->sum('rsvp_guests_count');
        $limit = $this->childAgeLimit();

        if ($limit === null) {
            return ['people' => $people, 'children' => null];
        }

        $isChild = fn (Guest $guest): bool => $guest->age !== null && $guest->age < $limit;

        // A party whose size came with how many children it has is counted
        // by that number, even after the host names its people.
        $countedByParty = $confirmed
            ->filter(fn (Guest $guest): bool => $guest->companion_of_guest_id === null && $guest->rsvp_children_count !== null)
            ->modelKeys();

        $children = $confirmed->sum(fn (Guest $guest): int => match (true) {
            in_array($guest->id, $countedByParty, true) => (int) $guest->rsvp_children_count,
            in_array($guest->companion_of_guest_id, $countedByParty, true) => 0,
            default => (int) $isChild($guest),
        });

        return ['people' => $people, 'children' => (int) $children];
    }

    /**
     * Whether the RSVP form asks for each companion's details instead of
     * just a headcount — also premium-only.
     */
    public function collectsRsvpCompanions(): bool
    {
        return $this->hasFeature(Feature::GuestList) && $this->rsvpSettings->collect_companions;
    }

    /**
     * How many companions a guest may bring when the host gave them no
     * limit of their own — any event, free or premium.
     */
    public function rsvpCompanionLimit(): int
    {
        return $this->rsvpSettings->max_companions ?? Guest::MAX_PARTY_SIZE - 1;
    }

    /**
     * How many people fit in the event, guests and companions — any event,
     * free or premium.
     */
    public function rsvpCapacity(): ?int
    {
        return $this->rsvpSettings->capacity ?: null;
    }

    /**
     * Children under the age limit don't take a place: only while there is
     * an age limit to tell them apart.
     */
    public function capacityExcludesChildren(): bool
    {
        return $this->rsvpSettings->capacity_excludes_children && $this->childAgeLimit() !== null;
    }

    /**
     * The places taken by who confirmed — or by one guest's party.
     */
    public function rsvpTakenPlaces(?Guest $party = null): int
    {
        $headcount = $this->rsvpHeadcount($party);

        return $headcount['people'] - ($this->capacityExcludesChildren() ? (int) $headcount['children'] : 0);
    }

    /**
     * Places still free, without a capacity null. Never below zero, even
     * when the host lowered the capacity after people confirmed.
     */
    public function rsvpPlacesLeft(): ?int
    {
        $capacity = $this->rsvpCapacity();

        return $capacity === null ? null : max(0, $capacity - $this->rsvpTakenPlaces());
    }

    /**
     * Whether only someone who opened their personal invitation link can
     * confirm — also premium-only.
     */
    public function rsvpIsInviteOnly(): bool
    {
        return $this->hasFeature(Feature::GuestList) && $this->rsvpSettings->invite_only;
    }

    public function coverImageUrl(): ?string
    {
        return $this->cover_image ? Storage::disk('public')->url($this->cover_image) : null;
    }

    public function isViewableBy(?User $user): bool
    {
        if ($this->is_published && ! $this->isArchived() && ! $this->hasExpired()) {
            return true;
        }

        return $this->isManagedBy($user);
    }

    /**
     * Who runs the event: the admin, its owner and its co-hosts. Co-hosts
     * can do everything but add or remove co-hosts and trash the event.
     */
    public function isManagedBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->isAdmin() || $this->isOwnedBy($user) || $this->coHosts()->whereKey($user->getKey())->exists();
    }

    public function isOwnedBy(?User $user): bool
    {
        return $user !== null && $user->id === $this->user_id;
    }

    /**
     * Events the user runs, as owner or co-host (not every event for the
     * admin: callers keep their own admin check).
     *
     * @param  Builder<Event>  $query
     */
    public function scopeManagedBy(Builder $query, User|int|string|null $user): void
    {
        $userId = $user instanceof User ? $user->id : $user;

        $query->where(fn (Builder $query) => $query
            ->where('user_id', $userId)
            ->orWhereHas('coHosts', fn (Builder $coHosts) => $coHosts->whereKey($userId)));
    }

    /**
     * Guests can pay for gifts online: a premium feature, and it needs the
     * host's Mercado Pago credentials to be set up.
     */
    public function acceptsOnlineGifts(): bool
    {
        // A demo's checkout is pretend: nothing reaches Mercado Pago.
        if ($this->is_demo) {
            return $this->hasFeature(Feature::Payments);
        }

        return $this->hasFeature(Feature::Payments)
            && filled($this->paymentSettings->mp_access_token)
            && filled($this->paymentSettings->mp_public_key);
    }

    /**
     * Guests can reserve gifts and hand them over in person. Always the case
     * on free events (it's their only way to give); premium events can
     * turn it off to take online gifts only.
     */
    public function acceptsInPersonGifts(): bool
    {
        return ! $this->hasFeature(Feature::Payments) || $this->giftSettings->allow_in_person;
    }

    /**
     * How many gifts the list can hold: unlimited with the premium feature,
     * config('premium.free_gift_limit') otherwise.
     */
    public function giftLimit(): ?int
    {
        return $this->hasFeature(Feature::FullGiftList) ? null : (int) config('premium.free_gift_limit');
    }

    public function canAddGifts(int $count = 1): bool
    {
        $limit = $this->giftLimit();

        return $limit === null || $this->products()->count() + $count <= $limit;
    }

    public function giftDisplayMode(): string
    {
        return $this->giftSettings->display_mode ?: EventGiftSetting::DISPLAY_LIST;
    }

    /**
     * Guests can contribute any amount without picking an item: goes
     * through the online checkout, so it needs online gifts.
     */
    public function acceptsFreeAmount(): bool
    {
        return $this->acceptsOnlineGifts() && $this->giftSettings->allow_free_amount;
    }

    /**
     * Items can be given at all (they're hidden in the "no gifts" mode).
     */
    public function showsGiftItems(): bool
    {
        return $this->giftDisplayMode() !== EventGiftSetting::DISPLAY_NONE;
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * Events with paid orders are part of the host's financial history:
     * the host can archive them, and only the admin can delete them.
     */
    /**
     * A paid Premium purchase is the platform's own sales record: the
     * event that holds it is never deleted for good.
     */
    public function hasPaidPremium(): bool
    {
        return $this->premiumPurchases()->where('status', PremiumPurchase::STATUS_PAID)->exists();
    }

    public function hasPaidOrders(): bool
    {
        return $this->orders()->where('status', Order::STATUS_PAID)->exists();
    }

    public function visitCookieName(): string
    {
        return "wishlisti_visited_{$this->id}";
    }

    public function shouldCountVisitFor(?User $user): bool
    {
        if ($this->is_demo || ! $this->is_published || $this->isArchived()) {
            return false;
        }

        return ! $this->isManagedBy($user);
    }
}
