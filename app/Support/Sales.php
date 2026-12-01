<?php

namespace App\Support;

use App\Enums\PaymentMethod;
use App\Models\OilProduct;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Caisse de l'admin : goodies (table products) et bouteilles d'huile (stock des réservations, oil_products),
 * encaissement en espèces ou par carte, décompte des stocks, annulation, chiffres et export Excel.
 *
 * Panier : [clé => quantité], clé « p12 » pour le goodie 12, « o3 » pour le format d'huile 3.
 */
class Sales
{
    /**
     * Ce que la caisse propose : goodies actifs, puis formats d'huile.
     *
     * @return Collection<string, array{key: string, label: string, price_cents: int, stock: int, oil: bool}>
     */
    public static function catalog(): Collection
    {
        $goodies = Product::where('is_active', true)->ordered()->get()->map(fn (Product $p) => [
            'key' => 'p'.$p->id, 'label' => $p->name, 'price_cents' => $p->price_cents, 'stock' => $p->stock, 'oil' => false,
        ]);
        $oil = OilProduct::ordered()->get()->map(fn (OilProduct $p) => [
            'key' => 'o'.$p->id, 'label' => self::oilLabel($p), 'price_cents' => $p->price_cents, 'stock' => $p->stock, 'oil' => true,
        ]);

        return $goodies->concat($oil)->keyBy('key');
    }

    public static function oilLabel(OilProduct $product): string
    {
        return 'Huile '.$product->label;
    }

    /**
     * Enregistre la vente et décompte les stocks, d'un seul tenant (deux caisses ne peuvent pas vendre le même
     * dernier article). Les bouteilles d'huile sont prises sur celles qui restent disponibles à la réservation.
     *
     * @throws ValidationException panier vide, article inconnu ou stock insuffisant
     */
    public static function record(array $cart, PaymentMethod $payment, ?User $user = null, ?string $notes = null): Sale
    {
        $cart = array_filter(array_map('intval', $cart), fn (int $q) => $q > 0);
        if (! $cart) {
            throw ValidationException::withMessages(['cart' => 'Le panier est vide.']);
        }

        $ids = fn (string $prefix) => collect(array_keys($cart))->filter(fn ($k) => str_starts_with($k, $prefix))->map(fn ($k) => (int) substr($k, 1))->values();

        return DB::transaction(function () use ($cart, $payment, $user, $notes, $ids) {
            $goodies = Product::whereIn('id', $ids('p'))->lockForUpdate()->get()->keyBy('id');
            $oil = OilProduct::whereIn('id', $ids('o'))->lockForUpdate()->get()->keyBy('id');

            $lines = [];
            $errors = [];
            foreach ($cart as $key => $quantity) {
                $id = (int) substr($key, 1);
                $model = match ($key[0] ?? '') {
                    'p' => $goodies->get($id),
                    'o' => $oil->get($id),
                    default => null,
                };
                if (! $model) {
                    $errors["cart.$key"] = 'Article introuvable : rechargez la caisse.';

                    continue;
                }
                $label = $model instanceof OilProduct ? self::oilLabel($model) : $model->name;
                if ($quantity > $model->stock) {
                    $errors["cart.$key"] = $model->stock > 0
                        ? 'Stock insuffisant : il ne reste que '.$model->stock.' « '.$label.' ».'
                        : '« '.$label.' » : plus de stock.';

                    continue;
                }
                $lines[] = [$model, $label, $quantity];
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }

            $sale = new Sale(['payment_method' => $payment, 'total_cents' => 0, 'notes' => filled($notes) ? trim($notes) : null]);
            $sale->user()->associate($user);
            $sale->save();
            $sale->forceFill(['number' => 'V-'.str_pad((string) $sale->id, 3, '0', STR_PAD_LEFT)]);

            $total = 0;
            foreach ($lines as [$model, $label, $quantity]) {
                $sale->items()->create([
                    'product_id' => $model instanceof Product ? $model->id : null,
                    'oil_product_id' => $model instanceof OilProduct ? $model->id : null,
                    'label' => $label,
                    'unit_price_cents' => $model->price_cents,
                    'quantity' => $quantity,
                ]);
                $model->decrement('stock', $quantity);
                $total += $quantity * $model->price_cents;
            }

            $sale->total_cents = $total;
            $sale->save();

            return $sale->load('items');
        });
    }

    /** Annule une vente (erreur de saisie, remboursement) : ses articles reviennent dans le stock. */
    public static function cancel(Sale $sale, ?User $user = null): void
    {
        if ($sale->isCancelled()) {
            return;
        }

        DB::transaction(function () use ($sale, $user) {
            foreach ($sale->items as $item) {
                if ($item->product_id) {
                    Product::whereKey($item->product_id)->increment('stock', $item->quantity);
                } elseif ($item->oil_product_id) {
                    OilProduct::whereKey($item->oil_product_id)->increment('stock', $item->quantity);
                }
            }
            $sale->cancelled_at = now();
            $sale->cancelledBy()->associate($user);
            $sale->save();
        });
    }

    /**
     * Encaissements des ventes non annulées, depuis $from (toutes si null).
     *
     * @return array{count: int, total: int, cash: int, card: int}
     */
    public static function totals(?Carbon $from = null): array
    {
        $rows = Sale::valid()
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from))
            ->selectRaw('payment_method, COUNT(*) as n, SUM(total_cents) as amount')
            ->groupBy('payment_method')
            ->get();

        $amount = fn (PaymentMethod $m) => (int) $rows->firstWhere('payment_method', $m)?->amount;

        return [
            'count' => (int) $rows->sum('n'),
            'total' => (int) $rows->sum('amount'),
            'cash' => $amount(PaymentMethod::Cash),
            'card' => $amount(PaymentMethod::Card),
        ];
    }

    /** Début de la journée en cours (fuseau du site), pour les chiffres « aujourd'hui ». */
    public static function today(): Carbon
    {
        return now(config('app.timezone'))->startOfDay()->utc();
    }

    /** Quantités vendues (ventes non annulées) par goodie : [product_id => nombre]. */
    public static function soldByProduct(): Collection
    {
        return self::soldBy('product_id');
    }

    /** Bouteilles d'huile vendues à la caisse (ventes non annulées) : [oil_product_id => nombre]. */
    public static function soldByOilProduct(): Collection
    {
        return self::soldBy('oil_product_id');
    }

    private static function soldBy(string $column): Collection
    {
        return SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->whereNull('sales.cancelled_at')
            ->whereNotNull('sale_items.'.$column)
            ->groupBy('sale_items.'.$column)
            ->selectRaw("sale_items.$column as id, SUM(sale_items.quantity) as qty")
            ->pluck('qty', 'id')
            ->map(fn ($q) => (int) $q);
    }

    /**
     * Classeur Excel : ventes (une ligne par vente), détail (une ligne par article vendu), synthèse par jour
     * (espèces / carte) et stocks. Renvoie le chemin du fichier temporaire.
     */
    public static function export(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'ventes').'.xlsx';
        $bold = (new Style)->setFontBold();
        $tz = config('app.timezone');
        $status = fn (Sale $sale) => $sale->isCancelled() ? 'Annulée' : 'Encaissée';

        $writer = new Writer;
        $writer->openToFile($path);

        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Ventes');
        $sheet->setSheetView((new SheetView)->setFreezeRow(2));
        $sheet->setColumnWidth(18, 2, 3);
        $sheet->setColumnWidth(50, 4);
        $sheet->setColumnWidth(40, 9);
        $writer->addRow(Row::fromValues(['N°', 'Date', 'Encaissé par', 'Articles', 'Quantité', 'Total (€)', 'Paiement', 'Statut', 'Note'], $bold));

        $sales = Sale::with(['items', 'user'])->orderBy('id')->get();
        foreach ($sales as $sale) {
            $writer->addRow(Row::fromValues([
                $sale->number,
                $sale->created_at->timezone($tz)->format('d/m/Y H:i'),
                $sale->user?->name,
                $sale->summary(),
                (int) $sale->items->sum('quantity'),
                $sale->total_cents / 100,
                $sale->payment_method->getLabel(),
                $status($sale),
                $sale->notes,
            ]));
        }

        $sheet = $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName('Détail');
        $sheet->setSheetView((new SheetView)->setFreezeRow(2));
        $sheet->setColumnWidth(18, 2);
        $sheet->setColumnWidth(28, 3);
        $writer->addRow(Row::fromValues(['N°', 'Date', 'Article', 'Prix unitaire (€)', 'Quantité', 'Total (€)', 'Paiement', 'Statut'], $bold));
        foreach ($sales as $sale) {
            foreach ($sale->items as $item) {
                $writer->addRow(Row::fromValues([
                    $sale->number,
                    $sale->created_at->timezone($tz)->format('d/m/Y H:i'),
                    $item->label,
                    $item->unit_price_cents / 100,
                    $item->quantity,
                    $item->totalCents() / 100,
                    $sale->payment_method->getLabel(),
                    $status($sale),
                ]));
            }
        }

        // Pour rapprocher la caisse : par jour, nombre de ventes et montants espèces / carte (ventes annulées exclues).
        $sheet = $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName('Par jour');
        $sheet->setColumnWidth(14, 1);
        $writer->addRow(Row::fromValues(['Jour', 'Ventes', 'Espèces (€)', 'Carte (€)', 'Total (€)'], $bold));
        $sales->reject->isCancelled()
            ->groupBy(fn (Sale $sale) => $sale->created_at->timezone($tz)->format('Y-m-d'))
            ->each(function (Collection $day, string $date) use ($writer) {
                $sum = fn (PaymentMethod $m) => $day->where('payment_method', $m)->sum('total_cents') / 100;
                $writer->addRow(Row::fromValues([
                    Carbon::parse($date)->format('d/m/Y'), $day->count(), $sum(PaymentMethod::Cash), $sum(PaymentMethod::Card), $day->sum('total_cents') / 100,
                ]));
            });

        $sheet = $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName('Stocks');
        $sheet->setColumnWidth(28, 1);
        $writer->addRow(Row::fromValues(['Article', 'Prix (€)', 'En stock', 'Vendus à la caisse', 'Proposé à la caisse'], $bold));
        $sold = self::soldByProduct();
        foreach (Product::ordered()->get() as $product) {
            $writer->addRow(Row::fromValues([
                $product->name, $product->price_cents / 100, $product->stock, $sold->get($product->id, 0), $product->is_active ? 'oui' : 'non',
            ]));
        }
        $soldOil = self::soldByOilProduct();
        foreach (OilProduct::ordered()->get() as $product) {
            $writer->addRow(Row::fromValues([
                self::oilLabel($product).' (disponibles hors réservations)', $product->price_cents / 100, $product->stock, $soldOil->get($product->id, 0), 'oui',
            ]));
        }

        $writer->close();

        return $path;
    }
}
