<?php

namespace App\Notifications\Events;

use App\Filament\Resources\Events\Events\EventResource;
use App\Models\Events\Event;
use App\Models\User;
use App\Notifications\Concerns\BuildsWishlistiMail;
use App\Support\PlatformSettings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * To each host, some days before a free event's page and photos leave the
 * air (see FreeGalleryPurgeService): when, and how to keep them — the
 * Premium, which can be bought after the event too.
 */
class FreeGalleryExpiringNotification extends Notification
{
    use BuildsWishlistiMail;

    public function __construct(
        public Event $event,
        public Carbon $deleteOn,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $title = $this->event->title;
        $deleteOn = $this->deleteOn->copy();
        $deleteOn->setLocale('pt_BR');
        $date = $deleteOn->isoFormat('D [de] MMMM');
        $count = $this->event->photoCount();
        $price = number_format(PlatformSettings::premiumPrice(), 2, ',', '.');

        $photos = $count > 0 ? " e as {$count} fotos" : '';

        return $this->wishlistiMail($notifiable, ['mail.alert', 'mail.alert-text'], [
            'subject' => "A página de {$title} sai do ar em {$date}",
            'preheader' => 'Libere o Premium para guardar a página e as fotos para sempre.',
            'badge' => 'Lembrança do evento',
            'intro' => 'No plano gratuito, a página e as fotos ficam no ar por '.PlatformSettings::freePhotoRetentionDays()
                ." dias depois do evento. A página de {$title}{$photos} saem do ar em {$date}. "
                ."Com o Premium (R$ {$price}, pagamento único), tudo fica guardado para sempre, como lembrança."
                .($count > 0 ? ' Se preferir, baixe as fotos antes dessa data.' : ''),
            'items' => [],
            'more' => 0,
            'buttonLabel' => 'Guardar para sempre com o Premium',
            'link' => EventResource::getUrl('premium', ['record' => $this->event]),
            'reason' => 'Você recebeu este e-mail porque é anfitrião deste evento em',
        ]);
    }
}
