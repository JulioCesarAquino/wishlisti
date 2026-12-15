<?php

namespace App\Filament\Pages;

use App\Services\Premium\PremiumValidityService;
use App\Support\PlatformSettings;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * The platform's own settings, for the admin: the Premium's price and how
 * long it lasts, and the free plan's photo limit — changed here, not in
 * the server's .env.
 *
 * @property-read Schema $form
 */
class PlatformSettingsPage extends Page
{
    protected static ?string $slug = 'configuracoes';

    protected static ?string $title = 'Configurações';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?int $navigationSort = 90;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public function mount(): void
    {
        $this->form->fill([
            'premium_price' => PlatformSettings::premiumPrice(),
            'premium_grace_days' => PlatformSettings::premiumGraceDays(),
            'premium_date_window_days' => PlatformSettings::premiumDateWindowDays(),
            'free_photo_limit' => PlatformSettings::freePhotoLimit(),
            'free_photo_retention_days' => PlatformSettings::freePhotoRetentionDays(),
            'premium_photo_limit' => PlatformSettings::premiumPhotoLimit(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Premium')
                    ->description('Vale para as próximas compras; a carência vale também para as já feitas.')
                    ->columns(3)
                    ->components([
                        TextInput::make('premium_price')
                            ->label('Preço')
                            ->prefix('R$')
                            ->numeric()
                            ->minValue(1)
                            ->step('0.01')
                            ->required(),
                        TextInput::make('premium_grace_days')
                            ->label('Carência após o evento')
                            ->suffix('dias')
                            ->integer()
                            ->minValue(0)
                            ->required()
                            ->helperText('Por quantos dias depois da data do evento os recursos Premium continuam liberados. Mudar aqui recalcula o fim do Premium de todos os eventos.'),
                        TextInput::make('premium_date_window_days')
                            ->label('Ajuste de data pelo anfitrião')
                            ->suffix('dias')
                            ->integer()
                            ->minValue(0)
                            ->required()
                            ->helperText('Até quantos dias, para mais ou para menos, o anfitrião pode mudar a data de um evento Premium. Além disso, só o admin muda.'),
                        TextInput::make('premium_photo_limit')
                            ->label('Fotos no Premium')
                            ->suffix('fotos')
                            ->integer()
                            ->minValue(1)
                            ->required()
                            ->helperText('Quantas fotos um evento Premium pode ter, somando todos os álbuns. Evita que a galeria vire um armazenamento de arquivos. Eventos que já têm mais continuam com as que têm, só não enviam novas.'),
                    ]),
                Section::make('Plano gratuito')
                    ->description('O que um evento sem o Premium pode ter.')
                    ->columns(3)
                    ->components([
                        TextInput::make('free_photo_limit')
                            ->label('Fotos na galeria')
                            ->suffix('fotos')
                            ->integer()
                            ->minValue(0)
                            ->required()
                            ->helperText('Quantas fotos um evento gratuito pode ter na galeria. Eventos que já têm mais continuam com as fotos que têm, só não enviam novas.'),
                        TextInput::make('free_photo_retention_days')
                            ->label('Página e fotos no ar após o evento')
                            ->suffix('dias')
                            ->integer()
                            ->minValue(1)
                            ->required()
                            ->helperText('Depois desse prazo, a página dos eventos que nunca foram Premium sai do ar para os convidados e as fotos são apagadas. Os anfitriões recebem um e-mail 7 dias antes e podem comprar o Premium mesmo depois do evento. Eventos sem data não expiram.'),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label('Salvar')->submit('save'),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $graceChanged = (int) $data['premium_grace_days'] !== PlatformSettings::premiumGraceDays();

        PlatformSettings::set([
            'premium_price' => round((float) $data['premium_price'], 2),
            'premium_grace_days' => (int) $data['premium_grace_days'],
            'premium_date_window_days' => (int) $data['premium_date_window_days'],
            'free_photo_limit' => (int) $data['free_photo_limit'],
            'free_photo_retention_days' => (int) $data['free_photo_retention_days'],
            'premium_photo_limit' => (int) $data['premium_photo_limit'],
        ]);

        if ($graceChanged) {
            app(PremiumValidityService::class)->syncAll();
        }

        Notification::make()->success()->title('Configurações salvas')->send();
    }
}
