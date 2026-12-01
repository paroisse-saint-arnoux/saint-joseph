<?php

namespace App\Filament\Pages;

use App\Enums\PaymentMethod;
use App\Filament\Resources\Sales\SaleResource;
use App\Models\Sale;
use App\Support\Sales;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

/**
 * Caisse : 1. on choisit les articles et les quantités (goodies et bouteilles d'huile), 2. récapitulatif et moyen
 * de paiement (espèces, avec la monnaie à rendre, ou carte), 3. « Encaisser » enregistre la vente et décompte les stocks.
 * Pensée pour un téléphone ou une tablette au stand : grandes zones à toucher.
 */
class Caisse extends Page
{
    /** Droit « Ventes » (cases de la fiche utilisateur). */
    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->canSell();
    }

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static ?string $navigationLabel = 'Caisse';

    protected static string|\UnitEnum|null $navigationGroup = 'Ventes';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Caisse';

    protected static ?string $slug = 'caisse';

    protected string $view = 'filament.pages.caisse';

    /** @var array<string, int> clé de l'article (Sales::catalog) => quantité */
    public array $cart = [];

    /** cart → recap → done */
    public string $step = 'cart';

    public ?string $payment = null;

    /** Montant reçu en espèces (facultatif), pour calculer la monnaie à rendre. */
    public ?string $received = null;

    public ?string $notes = null;

    public ?int $saleId = null;

    public function add(string $key): void
    {
        $item = Sales::catalog()->get($key);
        if (! $item || $this->step === 'done') {
            return;
        }
        $quantity = ($this->cart[$key] ?? 0) + 1;
        if ($quantity > $item['stock']) {
            Notification::make()->title('Plus de stock pour « '.$item['label'].' »')->warning()->send();

            return;
        }
        $this->cart[$key] = $quantity;
    }

    public function remove(string $key): void
    {
        if (($this->cart[$key] ?? 0) <= 1) {
            unset($this->cart[$key]);
            if (! $this->cart && $this->step === 'recap') {
                $this->step = 'cart';
            }

            return;
        }
        $this->cart[$key]--;
    }

    public function clearCart(): void
    {
        $this->reset(['cart', 'payment', 'received', 'notes', 'saleId']);
        $this->step = 'cart';
    }

    public function review(): void
    {
        if ($this->cart) {
            $this->step = 'recap';
        }
    }

    public function back(): void
    {
        $this->step = 'cart';
    }

    public function choosePayment(string $method): void
    {
        $this->payment = PaymentMethod::tryFrom($method)?->value;
    }

    /** Montant reçu en un clic (billets courants). */
    public function setReceived(int $euros): void
    {
        $this->received = (string) $euros;
    }

    public function confirm(): void
    {
        $payment = PaymentMethod::tryFrom((string) $this->payment);
        if ($this->step !== 'recap' || ! $payment) {
            return;
        }

        try {
            $sale = Sales::record($this->cart, $payment, auth()->user(), $this->notes);
        } catch (ValidationException $e) {
            Notification::make()->title('Vente non enregistrée')->body(collect($e->errors())->flatten()->implode(' '))->danger()->persistent()->send();
            $this->step = 'cart';

            return;
        }

        $this->saleId = $sale->id;
        $this->step = 'done';
    }

    public function newSale(): void
    {
        $this->clearCart();
    }

    /** Montant reçu en centimes (« 50 », « 20,50 »), ou null. */
    protected function receivedCents(): ?int
    {
        $value = str_replace([',', ' ', '€'], ['.', '', ''], (string) $this->received);

        return is_numeric($value) && $value >= 0 ? (int) round($value * 100) : null;
    }

    public function getViewData(): array
    {
        $catalog = Sales::catalog();
        $lines = collect($this->cart)
            ->filter(fn ($q, $key) => $catalog->has($key))
            ->map(fn (int $quantity, string $key) => $catalog[$key] + ['quantity' => $quantity, 'total' => $quantity * $catalog[$key]['price_cents']]);
        $total = (int) $lines->sum('total');
        $received = $this->payment === PaymentMethod::Cash->value ? $this->receivedCents() : null;
        $sale = $this->saleId ? Sale::with('items')->find($this->saleId) : null;

        return [
            'catalog' => $catalog,
            'lines' => $lines,
            'count' => (int) $lines->sum('quantity'),
            'total' => $total,
            'received' => $received,
            'change' => $received !== null && $received >= $total ? $received - $total : null,
            'sale' => $sale,
            'saleChange' => $sale && $sale->payment_method === PaymentMethod::Cash && $received !== null && $received >= $sale->total_cents ? $received - $sale->total_cents : null,
            'today' => Sales::totals(Sales::today()),
            'salesUrl' => SaleResource::getUrl(),
        ];
    }
}
