<?php

namespace App\Enums\Premium;

use App\Models\Events\Event;
use App\Models\User;
use App\Support\PlatformSettings;
use Filament\Support\Icons\Heroicon;

/**
 * Premium features. Each one is unlocked for a single event or for a host
 * (see appliesTo()) by a FeatureGrant — today given by the admin, later
 * also bought by the host.
 */
enum Feature: string
{
    /** Formerly "gift_givers" (seeing who gave each gift), which it absorbed. */
    case Payments = 'payments';
    case GuestList = 'guest_list';
    case FullGiftList = 'full_gift_list';
    case Guestbook = 'guestbook';
    case Albums = 'albums';
    case Locations = 'locations';
    case Design = 'design';
    case CoHosts = 'co_hosts';
    case Contacts = 'contacts';

    public function label(): string
    {
        return match ($this) {
            self::Payments => 'Receber presentes online',
            self::GuestList => 'Lista nominal de convidados',
            self::FullGiftList => 'Lista de presentes completa',
            self::Guestbook => 'Mural de recados',
            self::Albums => 'Álbuns de fotos',
            self::Locations => 'Vários locais',
            self::Design => 'Personalização completa',
            self::CoHosts => 'Vários coanfitriões',
            self::Contacts => 'Agenda de contatos',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Payments => 'Convidados presenteiam com Pix, cartão ou boleto, e o dinheiro cai direto na conta Mercado Pago do anfitrião.',
            self::GuestList => 'Link pessoal de convite para cada convidado, que já o reconhece na página, e a escolha dos dados obrigatórios na confirmação de presença, com os dados de cada acompanhante.',
            self::Guestbook => 'Os convidados deixam recados de carinho na página, com ou sem presente, e o anfitrião escolhe quais aparecem para todos.',
            self::FullGiftList => 'Presentes personalizados (nome, foto e descrição livres), cotas com várias unidades e quantos itens quiser. No gratuito, a lista usa só itens do catálogo, uma unidade cada, até '.config('premium.free_gift_limit').' presentes.',
            self::Albums => 'Organize as fotos do evento em álbuns, com capa e nome, e até '.PlatformSettings::premiumPhotoLimit().' fotos. No gratuito, as fotos ficam numa galeria só, com até '.PlatformSettings::freePhotoLimit().' fotos.',
            self::Locations => 'Cerimônia, festa, recepção: cada local com nome, horário, mapa e link próprio. No gratuito, o evento tem um local só.',
            self::Design => 'Fontes especiais (manuscrita, elegante e clássica) e a página sem a assinatura "Feita com Wishlisti" no rodapé. No gratuito, a página usa a fonte padrão e leva a assinatura.',
            self::CoHosts => 'Divida o evento com quantas pessoas quiser. No gratuito, o evento tem um coanfitrião além do dono.',
            self::Contacts => 'Agenda própria do anfitrião para guardar os convidados e reaproveitá-los nos próximos eventos.',
        };
    }

    /**
     * Sales copy for the premium page: a short promise...
     */
    public function headline(): string
    {
        return match ($this) {
            self::Payments => 'Receba seus presentes em dinheiro, por Pix, cartão ou boleto',
            self::GuestList => 'Lista de convidados com nome e contato de cada pessoa',
            self::FullGiftList => 'Monte a lista de presentes do seu jeito, sem limites',
            self::Guestbook => 'Guarde o carinho de cada convidado',
            self::Albums => 'Todas as fotos do evento, organizadas em álbuns',
            self::Locations => 'Cerimônia num lugar, festa em outro: todos na página',
            self::Design => 'Uma página com a cara do seu evento, sem a nossa marca',
            self::CoHosts => 'Organize o evento junto com quem você quiser',
            self::Contacts => 'Sua agenda de convidados pronta para o próximo evento',
        };
    }

    /**
     * ...and what the host concretely gets.
     *
     * @return array<int, string>
     */
    public function benefits(): array
    {
        return match ($this) {
            self::Payments => [
                'O dinheiro cai direto na sua conta Mercado Pago',
                'Veja quem deu cada presente e leia a mensagem que deixou',
                'Aceite contribuições de qualquer valor, sem o convidado precisar escolher um item',
                'Quem preferir pode presentear anonimamente, e você recebe do mesmo jeito',
            ],
            self::GuestList => [
                'Link pessoal de convite para cada convidado: quem abre já é reconhecido na página',
                'Escolha os dados obrigatórios: telefone, e-mail e/ou CPF',
                'Receba o nome e o contato de cada acompanhante, não só a quantidade',
                'Ideal para lista de portaria, buffet e controle de entrada',
            ],
            self::FullGiftList => [
                'Crie presentes personalizados, com nome, foto e descrição próprios',
                'Ofereça cotas com várias unidades, como "noites da lua de mel"',
                'Quantos presentes quiser na lista, sem o limite do plano gratuito',
            ],
            self::Guestbook => [
                'Convidados deixam recados na página do evento, com ou sem presente',
                'Você aprova quais recados aparecem para todos',
                'Uma lembrança para guardar depois do grande dia',
            ],
            self::Albums => [
                'Separe as fotos em álbuns, como "Cerimônia", "Festa" e "Making of"',
                'Escolha a capa de cada álbum e a ordem em que aparecem',
                'Até '.PlatformSettings::premiumPhotoLimit().' fotos no evento, bem além das '.PlatformSettings::freePhotoLimit().' do plano gratuito',
                'Convidados baixam as fotos em alta qualidade',
            ],
            self::Locations => [
                'Cadastre quantos locais precisar, cada um com nome e horário',
                'A programação aparece na tela inicial ("Cerimônia 16h · Festa 18h30")',
                'Cada local tem mapa, "Como chegar" e um link próprio para compartilhar',
            ],
            self::Design => [
                'Fontes manuscrita, elegante e clássica para títulos e textos',
                'Página sem a assinatura "Feita com Wishlisti" no rodapé',
            ],
            self::CoHosts => [
                'Quantos coanfitriões quiser: noivos, pais, cerimonialista',
                'Cada um com o próprio acesso ao painel do evento',
            ],
            self::Contacts => [
                'Guarde os convidados de todos os seus eventos em um só lugar',
                'Importe a lista de um evento com um clique',
                'Convide as mesmas pessoas no próximo evento sem digitar tudo de novo',
            ],
        };
    }

    public function icon(): Heroicon
    {
        return match ($this) {
            self::Payments => Heroicon::OutlinedBanknotes,
            self::GuestList => Heroicon::OutlinedClipboardDocumentList,
            self::FullGiftList => Heroicon::OutlinedSquaresPlus,
            self::Guestbook => Heroicon::OutlinedChatBubbleLeftRight,
            self::Albums => Heroicon::OutlinedPhoto,
            self::Locations => Heroicon::OutlinedMapPin,
            self::Design => Heroicon::OutlinedPaintBrush,
            self::CoHosts => Heroicon::OutlinedUserGroup,
            self::Contacts => Heroicon::OutlinedBookOpen,
        };
    }

    /**
     * @return class-string<Event|User>
     */
    public function appliesTo(): string
    {
        return match ($this) {
            self::Payments, self::GuestList, self::FullGiftList, self::Guestbook, self::Albums, self::Locations, self::Design, self::CoHosts => Event::class,
            self::Contacts => User::class,
        };
    }

    /**
     * @param  class-string<Event|User>  $model
     * @return array<int, self>
     */
    public static function for(string $model): array
    {
        return array_values(array_filter(self::cases(), fn (self $feature) => $feature->appliesTo() === $model));
    }
}
