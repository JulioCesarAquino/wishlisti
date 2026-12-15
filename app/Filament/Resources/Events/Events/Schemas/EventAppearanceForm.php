<?php

namespace App\Filament\Resources\Events\Events\Schemas;

use App\Enums\Premium\Feature;
use App\Filament\Forms\Components\TextareaWithVariables;
use App\Filament\Support\PremiumLock;
use App\Models\Events\Event;
use App\Models\Events\EventAppearance;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Slider;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class EventAppearanceForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Imagens')
                    ->columns(2)
                    ->columnSpanFull()
                    ->components([
                        FileUpload::make('cover_image')
                            ->label('Imagem de capa')
                            ->image()
                            ->disk('public')
                            ->imageEditor()
                            ->imagePreviewHeight('160')
                            ->directory('events/covers'),
                        FileUpload::make('share_image')
                            ->label('Imagem do link compartilhado')
                            ->helperText('A foto que aparece quando o link do evento é enviado no WhatsApp, Instagram ou Facebook. Fica no formato retangular desses cartões (1200×630). Sem ela, usamos a capa.')
                            ->image()
                            ->disk('public')
                            ->imageEditor()
                            ->imageCropAspectRatio('40:21')
                            ->imageResizeMode('cover')
                            ->imageResizeTargetWidth('1200')
                            ->imageResizeTargetHeight('630')
                            ->imagePreviewHeight('160')
                            ->directory('events/share'),
                    ]),
                Section::make('Mensagem do WhatsApp')
                    ->description('O texto que já vem escrito quando alguém toca em compartilhar no WhatsApp: na página do evento, no botão "Convidar pelo WhatsApp" do painel ou no convite enviado a um convidado.')
                    ->columnSpanFull()
                    ->components([
                        Group::make()
                            ->hidden(fn (?Event $record): bool => ! $record || $record->hasFeature(Feature::GuestList))
                            ->schema(fn (?Event $record): array => [
                                auth()->user()?->isAdmin()
                                    ? PremiumLock::notGrantedNotice(Feature::GuestList)
                                    : PremiumLock::callout(Feature::GuestList, $record),
                            ]),
                        TextareaWithVariables::make('share_message')
                            ->variables(Event::sharePlaceholders())
                            ->hiddenLabel()
                            ->rows(10)
                            ->maxLength(1500)
                            ->disabled(fn (?Event $record): bool => $record && ! $record->hasFeature(Feature::GuestList) && ! auth()->user()?->isAdmin())
                            ->placeholder("Oi, {nome}! Tudo bem? 😊\n\nQueremos muito você com a gente nesse dia tão especial! 🎉\n\nConfirme sua presença por aqui:\n👉 {link_confirmacao}\n\nTodos os detalhes e a localização estão no convite.")
                            ->helperText('Digite { para ver as variáveis. Use {link} para o link do convite. Para abrir direto numa aba: {link_confirmacao}, {link_localizacao}, {link_presentes} ou {link_recados} (a aba precisa estar visível na página; senão, vai o link do convite). Sem nenhum link, o do convite vai no final. {nome} vira o primeiro nome do convidado quando você envia o convite a alguém pela lista de convidados (no compartilhamento geral, ele some). Para negrito, use *asteriscos*, como no WhatsApp. Em branco, vai só o nome do evento e o link.'),
                    ]),
                Section::make('Estilo')
                    ->relationship('appearance')
                    ->columns(2)
                    ->columnSpanFull()
                    ->components([
                        Slider::make('cover_effect_intensity')
                            ->label('Intensidade do efeito de desfoque na capa')
                            ->helperText('100 é o efeito completo (foto embaçada até o convidado passar o mouse ou tocar). 0 exibe a foto normalmente, sem nenhum efeito.')
                            ->range(minValue: 0, maxValue: 100)
                            ->step(5)
                            ->tooltips()
                            ->default(100)
                            ->columnSpanFull(),
                        Select::make('font_family')
                            ->label('Fonte')
                            ->options(EventAppearance::FONTS)
                            // The special fonts are premium; a page already
                            // using one keeps it.
                            ->disableOptionWhen(fn (string $value, ?EventAppearance $record, $livewire): bool => ! in_array($value, self::allowedFonts(self::event($livewire), $record?->font_family), true))
                            ->in(fn (?EventAppearance $record, $livewire): array => self::allowedFonts(self::event($livewire), $record?->font_family))
                            ->helperText(fn ($livewire): ?string => self::event($livewire)?->hasFeature(Feature::Design) ? null : 'As fontes Manuscrita, Elegante e Clássica fazem parte do Premium.')
                            ->default('default')
                            ->native(false)
                            ->columnSpanFull(),
                        Fieldset::make('Cores da página')
                            ->columnSpanFull()
                            ->components([
                                ColorPicker::make('primary_color')
                                    ->label('Cor primária')
                                    ->helperText('Tom de fundo geral da página.'),
                                ColorPicker::make('secondary_color')
                                    ->label('Cor secundária')
                                    ->helperText('Usada nos botões em geral, no menu e nos detalhes decorativos.'),
                            ]),
                        Fieldset::make('Cores das fontes')
                            ->columnSpanFull()
                            ->components([
                                ColorPicker::make('font_color_primary')
                                    ->label('Cor da fonte principal')
                                    ->helperText('Usada no nome do casal e títulos.'),
                                ColorPicker::make('font_color_secondary')
                                    ->label('Cor da fonte secundária')
                                    ->helperText('Usada nos textos e menu.'),
                            ]),
                        Fieldset::make('Cor dos botões de presente')
                            ->columnSpanFull()
                            ->components([
                                ColorPicker::make('button_color')
                                    ->label('Cor dos botões de presente')
                                    ->placeholder(EventAppearance::DEFAULT_BUTTON_COLOR)
                                    ->helperText('Só nos botões de presentes e do carrinho (presentear, contribuir, pagar, reservar), para que se destaquem. Os demais botões seguem a cor secundária. Prefira uma cor viva: o texto fica branco ou escuro sozinho, conforme a cor. Em branco, usamos o verde.')
                                    ->live()
                                    // Highlights the ready-made color below when
                                    // the picked one is among them.
                                    ->afterStateUpdated(fn (?string $state, Set $set) => $set('button_color_preset', self::preset($state))),
                                ToggleButtons::make('button_color_preset')
                                    ->label('Cores prontas')
                                    ->helperText('Um clique preenche a cor dos botões.')
                                    ->options(EventAppearance::BUTTON_COLOR_PRESETS)
                                    ->inline()
                                    ->dehydrated(false)
                                    ->afterStateHydrated(fn (ToggleButtons $component, Get $get) => $component->state(self::preset($get('button_color'))))
                                    ->afterStateUpdated(fn (?string $state, Set $set) => $set('button_color', $state))
                                    ->live(),
                            ]),
                    ]),
            ]);
    }

    /**
     * The ready-made color matching the given one, if any — anything else
     * would fail the buttons' validation.
     */
    private static function preset(?string $color): ?string
    {
        $color = strtolower((string) $color);

        return array_key_exists($color, EventAppearance::BUTTON_COLOR_PRESETS) ? $color : null;
    }

    /** The event being edited (the fields above sit on its appearance). */
    private static function event(mixed $livewire): ?Event
    {
        $record = is_object($livewire) && method_exists($livewire, 'getRecord') ? $livewire->getRecord() : null;

        return $record instanceof Event ? $record : null;
    }

    /**
     * The fonts the host can pick: all of them with the Premium; otherwise
     * the default one, and the one the page already uses.
     *
     * @return array<int, string>
     */
    public static function allowedFonts(?Event $event, ?string $current): array
    {
        if ($event?->hasFeature(Feature::Design)) {
            return array_keys(EventAppearance::FONTS);
        }

        return array_values(array_unique(array_filter(['default', $current])));
    }
}
