<?php

namespace App\Filament\Resources\Events\Events\Pages;

use App\Enums\Premium\Feature;
use App\Filament\Resources\Events\Events\EventResource;
use App\Filament\Resources\Events\Events\Pages\Concerns\HasEventHeaderActions;
use App\Models\Events\Event;
use App\Models\Premium\PremiumPurchase;
use App\Services\Premium\PremiumPurchaseStoreService;
use App\Services\Premium\PremiumPurchaseUpdateService;
use App\Services\Premium\PremiumValidityService;
use App\Support\MercadoPagoPayments;
use App\Support\MercadoPagoPlatform;
use App\Support\PlatformSettings;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

/**
 * Where a host learns what the premium plan offers and buys it for the
 * event, paying the platform through the Mercado Pago Payment Brick.
 */
class PurchaseEventPremium extends Page
{
    use HasEventHeaderActions;
    use InteractsWithRecord;

    protected static string $resource = EventResource::class;

    protected static ?string $title = 'Premium';

    protected static ?string $navigationLabel = 'Premium';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    /**
     * The host chose to drop the open payment and pay some other way (the
     * open one is cancelled when the new one is made).
     */
    public bool $payAnotherWay = false;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    /**
     * @param  array<string, mixed>  $urlParameters
     */
    public static function getNavigationItems(array $urlParameters = []): array
    {
        $items = parent::getNavigationItems($urlParameters);
        $record = $urlParameters['record'] ?? null;

        if ($record instanceof Event && app(PremiumPurchaseUpdateService::class)->hasEverything($record)) {
            foreach ($items as $item) {
                $item->badge('Ativo', 'success');
            }
        }

        return $items;
    }

    public static function formattedPrice(): string
    {
        return 'R$ '.number_format(PlatformSettings::premiumPrice(), 2, ',', '.');
    }

    protected function event(): Event
    {
        /** @var Event $event */
        $event = $this->getRecord();

        return $event;
    }

    protected function hasEverything(): bool
    {
        return app(PremiumPurchaseUpdateService::class)->hasEverything($this->event());
    }

    /**
     * A payment still open — not a Pix past its expiration, which can no
     * longer be paid (Mercado Pago cancels it soon after).
     */
    protected function pendingPurchase(): ?PremiumPurchase
    {
        return PremiumPurchase::query()
            ->where('event_id', $this->event()->id)
            ->where('status', PremiumPurchase::STATUS_PENDING)
            ->whereNotNull('payment_id')
            ->where(fn ($query) => $query
                ->where('payment_method', '!=', 'pix')
                ->orWhereNull('payment_method')
                ->orWhere('created_at', '>', now()->subMinutes(MercadoPagoPayments::PIX_EXPIRATION_MINUTES)))
            ->latest('id')
            ->first();
    }

    public function content(Schema $schema): Schema
    {
        $event = $this->event();

        return $schema->components([
            $this->statusCallout($event),
            Grid::make(1)
                ->schema(array_map(fn (Feature $feature) => $this->featureCard($feature, $event), [
                    ...config('premium.event_features'),
                    ...config('premium.host_features'),
                ])),
            ...$this->checkoutComponents(),
        ]);
    }

    /**
     * Whether the event is Premium — and until when, since it ends some days
     * after the event — or what buying it gets.
     */
    private function statusCallout(Event $event): Callout
    {
        $endsAt = app(PremiumValidityService::class)->endsAt($event)?->timezone(Event::TIMEZONE);
        $graceDays = PlatformSettings::premiumGraceDays();

        if ($this->hasEverything()) {
            return Callout::make('Este evento é Premium')
                ->description(($endsAt ? "Os recursos abaixo estão liberados até {$endsAt->format('d/m/Y')}, {$graceDays} dias depois do evento. " : 'Todos os recursos abaixo estão liberados. ').'Obrigado por apoiar o Wishlisti!')
                ->icon(Heroicon::OutlinedCheckBadge)
                ->success();
        }

        if ($endsAt?->isPast()) {
            return Callout::make("O Premium deste evento terminou em {$endsAt->format('d/m/Y')}")
                ->description('A página continua no ar, sem os recursos Premium. Vai fazer outra festa? Crie um novo evento para ela.')
                ->icon(Heroicon::OutlinedClock)
                ->color('gray');
        }

        // After the event: what's left to buy is the keepsake.
        if ($event->hasEnded() && ! $event->keepsPhotos()) {
            $endsOn = $event->photosDeleteOn();

            return Callout::make('Guarde a lembrança do evento por '.self::formattedPrice())
                ->description(($event->hasExpired()
                    ? "A página saiu do ar para os convidados em {$endsOn?->format('d/m/Y')}. "
                    : ($endsOn ? "No plano gratuito, a página e as fotos saem do ar em {$endsOn->format('d/m/Y')}. " : ''))
                    .'Com o Premium, a página e as fotos ficam no ar para sempre. Pagamento único, sem mensalidade.')
                ->icon(Heroicon::OutlinedHeart)
                ->warning();
        }

        return Callout::make('Wishlisti Premium por '.self::formattedPrice())
            ->description("Pagamento único para este evento, sem mensalidade. Os recursos são liberados assim que o pagamento é aprovado e valem até {$graceDays} dias depois da data do evento. A página e as fotos ficam guardadas para sempre.")
            ->icon(Heroicon::OutlinedSparkles)
            ->warning();
    }

    private function featureCard(Feature $feature, Event $event): Section
    {
        $active = $feature->appliesTo() === Event::class
            ? $event->hasFeature($feature)
            : $event->user->hasFeature($feature);

        return Section::make($feature->label())
            ->description($feature->headline())
            ->icon($feature->icon())
            ->iconColor('primary')
            ->aside()
            ->afterHeader($active ? [Text::make('Ativo')->badge()->color('success')] : [])
            ->schema([
                ...array_map(fn (string $benefit) => Text::make("✓  {$benefit}"), $feature->benefits()),
                ...($feature->appliesTo() === Event::class ? [] : [
                    Text::make('Vale para todos os seus eventos.')->badge()->color('gray'),
                ]),
            ]);
    }

    /**
     * @return array<int, Callout|Section>
     */
    private function checkoutComponents(): array
    {
        if ($this->hasEverything()) {
            return [];
        }

        if ($reason = PremiumPurchaseStoreService::cannotBuyReason($this->event())) {
            return [
                Callout::make('Antes de comprar')
                    ->description($reason)
                    ->icon(Heroicon::OutlinedCalendar)
                    ->warning()
                    ->actions([
                        Action::make('editDate')
                            ->label('Editar o evento')
                            ->url(EventResource::getUrl('edit', ['record' => $this->event()])),
                    ]),
            ];
        }

        if (! MercadoPagoPlatform::isConfigured()) {
            return [
                Callout::make('Pagamento indisponível no momento')
                    ->description('Fale com o administrador do Wishlisti para liberar o Premium neste evento.')
                    ->icon(Heroicon::OutlinedExclamationTriangle)
                    ->danger(),
            ];
        }

        $components = [];

        if ($pending = $this->pendingPurchase()) {
            // The payment itself first (QR code, code to copy, validity), as
            // the guests see it; what the host can do about it, below.
            if (! $this->payAnotherWay) {
                $components[] = Section::make('Seu pagamento')
                    ->icon(Heroicon::OutlinedClock)
                    ->schema([
                        View::make('filament.premium.payment-status')->viewData([
                            'publicKey' => MercadoPagoPlatform::publicKey(),
                            'paymentId' => $pending->payment_id,
                        ]),
                    ]);
            }

            $components[] = Callout::make('Pagamento aguardando confirmação')
                ->key('pendingPayment')
                ->description($pending->payment_method === 'pix'
                    ? 'Seu Pix vale por '.MercadoPagoPayments::PIX_EXPIRATION_MINUTES.' minutos. A liberação acontece assim que o Mercado Pago confirmar. Já pagou? Verifique agora. Para não pagar duas vezes, use o mesmo código em vez de gerar outro.'
                    : 'A liberação acontece assim que o Mercado Pago confirmar. Já pagou? Verifique agora.')
                ->icon(Heroicon::OutlinedClock)
                ->info()
                ->actions(array_values(array_filter([
                    Action::make('checkPayment')
                        ->label('Verificar pagamento')
                        ->action(fn () => $this->checkPayment($pending)),
                    $pending->payment_url ? Action::make('openPayment')
                        ->label($pending->payment_method === 'pix' ? 'Ver o código Pix' : 'Ver o boleto')
                        ->color('gray')
                        ->url($pending->payment_url, shouldOpenInNewTab: true) : null,
                    $this->payAnotherWay ? null : Action::make('payAnotherWay')
                        ->label('Pagar de outro jeito')
                        ->color('gray')
                        ->action(fn () => $this->payAnotherWay = true),
                    Action::make('cancelPayment')
                        ->label($pending->payment_method === 'pix' ? 'Cancelar o Pix' : 'Cancelar o pagamento')
                        ->color('danger')
                        ->link()
                        ->requiresConfirmation()
                        ->modalHeading('Cancelar este pagamento?')
                        ->modalDescription('O código deixa de funcionar e não poderá mais ser pago. Se você já pagou, não cancele: use "Verificar pagamento".')
                        ->modalSubmitActionLabel('Sim, cancelar')
                        ->action(fn () => $this->cancelPayment($pending)),
                ])));

            // One payment open at a time: the form only comes back if the
            // host asks for it (and then the open one is cancelled).
            if (! $this->payAnotherWay) {
                return $components;
            }

            $components[] = Callout::make('Ao pagar de outro jeito, o pagamento em aberto é cancelado')
                ->description('Assim ele não pode mais ser pago, e você não paga duas vezes.')
                ->icon(Heroicon::OutlinedInformationCircle)
                ->warning();
        }

        $components[] = Section::make('Pagamento')
            ->description('Pague com Pix, cartão ou boleto. Processado com segurança pelo Mercado Pago.')
            ->icon(Heroicon::OutlinedLockClosed)
            ->schema([
                View::make('filament.premium.checkout')->viewData([
                    'publicKey' => MercadoPagoPlatform::publicKey(),
                    'amount' => PlatformSettings::premiumPrice(),
                    'payerEmail' => auth()->user()?->email,
                ]),
            ]);

        return $components;
    }

    /**
     * Called by the Payment Brick when the host submits the form.
     *
     * @param  array<string, mixed>  $formData
     * @return array{payment_id?: string|null, status?: string, error?: string}
     */
    public function pay(array $formData): array
    {
        if (blank($formData['payment_method_id'] ?? null)) {
            return ['error' => 'Escolha uma forma de pagamento.'];
        }

        try {
            $purchase = app(PremiumPurchaseStoreService::class)->execute($this->event(), auth()->user(), $formData);
        } catch (ValidationException $exception) {
            return ['error' => (string) collect($exception->errors())->flatten()->first()];
        }

        if ($purchase->status === PremiumPurchase::STATUS_PAID) {
            Notification::make()->success()->title('Premium ativado!')->body('Os recursos já estão liberados neste evento.')->send();
        }

        return ['payment_id' => $purchase->payment_id, 'status' => $purchase->status];
    }

    /**
     * Drops the open payment: Mercado Pago cancels it, so the code can't be
     * paid later. If it won't, the payment most likely went through.
     */
    protected function cancelPayment(PremiumPurchase $purchase): void
    {
        $cancelled = app(MercadoPagoPayments::class)->cancel(
            (string) $purchase->payment_id,
            MercadoPagoPlatform::requestOptions(),
            ['premium_purchase_id' => $purchase->id],
        );

        if ($cancelled) {
            $purchase->update(['status' => PremiumPurchase::STATUS_CANCELLED]);
            $this->payAnotherWay = false;

            Notification::make()->success()->title('Pagamento cancelado')->body('O código não pode mais ser pago. Quando quiser, é só pagar de novo.')->send();

            $this->reloadPage();

            return;
        }

        $this->checkPayment($purchase);
    }

    /**
     * The page's content is put together once per request: reloading shows
     * the purchase as it is now (the notification goes along).
     */
    protected function reloadPage(): void
    {
        $this->redirect(static::getUrl(['record' => $this->getRecord()]), navigate: true);
    }

    protected function checkPayment(PremiumPurchase $purchase): void
    {
        app(PremiumPurchaseUpdateService::class)->execute((string) $purchase->payment_id);

        $purchase->refresh();
        $this->event()->unsetRelation('featureGrants');

        $purchase->status === PremiumPurchase::STATUS_PAID
            ? Notification::make()->success()->title('Pagamento confirmado — Premium ativado!')->send()
            : Notification::make()->warning()->title('O pagamento ainda não foi confirmado')->body('Tente de novo em alguns minutos.')->send();

        $this->reloadPage();
    }
}
