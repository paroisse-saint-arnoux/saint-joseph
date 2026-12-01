@use('App\Support\OilOrders')
@use('App\Enums\PaymentMethod')
@php($money = fn (int $cents) => OilOrders::money($cents))
<x-filament-panels::page>
    <style>
        .cs { --navy: #00204E; --gold: #C5A24B; --parch: #F6F1E6; }
        .cs-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 10px; }
        .cs-item { position: relative; display: flex; flex-direction: column; justify-content: space-between; gap: 6px; min-height: 108px;
            text-align: left; background: #fff; border: 2px solid #e5e7eb; border-radius: 14px; padding: 12px 14px; cursor: pointer;
            -webkit-tap-highlight-color: transparent; user-select: none; transition: border-color .15s, background .15s; }
        .cs-item:active { transform: scale(.98); }
        .cs-item.is-in { border-color: var(--gold); background: var(--parch); }
        .cs-item.is-out { opacity: .45; cursor: not-allowed; }
        .cs-name { font-weight: 700; color: var(--navy); font-size: 1.05rem; line-height: 1.2; }
        .cs-price { font-weight: 700; font-size: 1.15rem; color: #111827; font-variant-numeric: tabular-nums; }
        .cs-stock { font-size: .8rem; color: #6b7280; }
        .cs-qty { position: absolute; top: -8px; right: -8px; min-width: 34px; height: 34px; border-radius: 17px; background: var(--navy); color: #fff;
            font-weight: 700; font-size: 1.05rem; display: grid; place-items: center; padding: 0 6px; box-shadow: 0 2px 6px rgb(0 0 0 / .2); }
        .cs-minus { position: absolute; bottom: 8px; right: 8px; width: 40px; height: 40px; border-radius: 20px; border: 1px solid #d1d5db; background: #fff;
            font-size: 1.4rem; line-height: 1; color: #374151; display: grid; place-items: center; }
        .cs-section { font-weight: 600; color: #6b7280; font-size: .85rem; text-transform: uppercase; letter-spacing: .04em; margin: 18px 0 8px; }
        /* Barre du total, collée au bas de l'écran tant que la caisse est affichée. */
        .cs-bar { position: sticky; bottom: 0; z-index: 30; margin-top: 18px; max-width: 640px; background: var(--navy); color: #fff; border-radius: 14px 14px 0 0;
            padding: 10px 16px calc(10px + env(safe-area-inset-bottom)); display: flex; align-items: center; gap: 12px; box-shadow: 0 -4px 16px rgb(0 0 0 / .15); }
        .cs-cart .cs-bar { max-width: none; }
        .cs-bar .cs-total { font-size: 1.5rem; font-weight: 700; font-variant-numeric: tabular-nums; }
        .cs-bar .cs-count { opacity: .8; font-size: .9rem; }
        .cs-bar .cs-spacer { flex: 1; }
        .cs-btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; border-radius: 12px; padding: 12px 18px; font-weight: 700; font-size: 1.05rem;
            border: 2px solid transparent; cursor: pointer; min-height: 52px; }
        .cs-btn-gold { background: var(--gold); color: var(--navy); }
        .cs-btn-gold:disabled { opacity: .5; cursor: not-allowed; }
        .cs-btn-ghost { background: transparent; color: inherit; border-color: currentColor; opacity: .85; font-weight: 600; }
        .cs-btn-light { background: #fff; color: #374151; border-color: #d1d5db; font-weight: 600; }
        .cs-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 16px; max-width: 640px; }
        .cs-lines { width: 100%; border-collapse: collapse; }
        .cs-lines td { padding: 10px 4px; border-bottom: 1px solid #f1f1f1; vertical-align: middle; }
        .cs-lines .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .cs-step { display: inline-flex; align-items: center; gap: 6px; }
        .cs-step button { width: 36px; height: 36px; border-radius: 18px; border: 1px solid #d1d5db; background: #fff; font-size: 1.2rem; line-height: 1; }
        .cs-step b { min-width: 22px; text-align: center; font-variant-numeric: tabular-nums; }
        .cs-grand { display: flex; justify-content: space-between; align-items: baseline; margin-top: 12px; font-size: 1.6rem; font-weight: 800; color: var(--navy); }
        .cs-pay { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 16px; }
        .cs-pay button { border: 2px solid #d1d5db; background: #fff; border-radius: 14px; padding: 16px 10px; font-weight: 700; font-size: 1.1rem; color: #374151;
            display: flex; flex-direction: column; align-items: center; gap: 6px; min-height: 88px; }
        .cs-pay button.is-on { border-color: var(--navy); background: var(--navy); color: #fff; }
        .cs-pay svg { width: 28px; height: 28px; }
        .cs-cash { margin-top: 14px; padding: 12px; border-radius: 12px; background: var(--parch); }
        .cs-cash label { font-weight: 600; font-size: .9rem; color: #374151; }
        .cs-cash input { width: 140px; font-size: 1.3rem; font-weight: 700; border: 1px solid #d1d5db; border-radius: 10px; padding: 8px 10px; text-align: right; }
        .cs-cash .cs-quick { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
        .cs-cash .cs-quick button { border: 1px solid #d1d5db; background: #fff; border-radius: 10px; padding: 8px 12px; font-weight: 600; }
        .cs-change { margin-top: 10px; font-size: 1.3rem; font-weight: 800; color: #065f46; }
        .cs-short { margin-top: 10px; color: #b91c1c; font-weight: 600; }
        .cs-note { margin-top: 14px; width: 100%; border: 1px solid #d1d5db; border-radius: 10px; padding: 8px 10px; font-size: .95rem; }
        .cs-done { text-align: center; padding: 28px 16px; margin-inline: auto; }
        .cs-done .cs-ok { width: 72px; height: 72px; border-radius: 36px; background: #059669; color: #fff; display: grid; place-items: center; margin: 0 auto 12px; }
        .cs-done .cs-ok svg { width: 40px; height: 40px; }
        .cs-done h2 { font-size: 1.5rem; font-weight: 800; color: var(--navy); }
        .cs-done .cs-big { font-size: 2.2rem; font-weight: 800; color: #111827; margin: 6px 0; font-variant-numeric: tabular-nums; }
        .cs-today { margin-top: 22px; color: #6b7280; font-size: .9rem; }
        .cs-today a { color: #9a7b2c; text-decoration: underline; }
        .cs-empty { border: 2px dashed #d1d5db; border-radius: 14px; padding: 24px; color: #6b7280; text-align: center; }
    </style>

    <div @class(['cs', 'cs-cart' => $step === 'cart'])>
        @if ($step === 'cart')
            {{-- 1. Choix des articles : un toucher = +1, le bouton « − » enlève. --}}
            @php($groups = $catalog->groupBy(fn ($item) => $item['oil'] ? 'Huile d\'olive' : 'Goodies'))
            @forelse ($groups as $title => $items)
                @if ($groups->count() > 1)
                    <div class="cs-section">{{ $title }}</div>
                @endif
                <div class="cs-grid">
                    @foreach ($items as $item)
                        @php($qty = $cart[$item['key']] ?? 0)
                        @php($out = $item['stock'] <= $qty)
                        <div wire:key="item-{{ $item['key'] }}" role="button" tabindex="0"
                            @class(['cs-item', 'is-in' => $qty > 0, 'is-out' => $item['stock'] === 0, 'is-oil' => $item['oil']])
                            @unless ($item['stock'] === 0) wire:click="add('{{ $item['key'] }}')" @endunless>
                            <span class="cs-name">{{ $item['label'] }}</span>
                            <span>
                                <span class="cs-price">{{ $money($item['price_cents']) }}</span><br>
                                <span class="cs-stock">{{ $item['stock'] === 0 ? 'Épuisé' : 'Stock : '.($item['stock'] - $qty) }}</span>
                            </span>
                            @if ($qty > 0)
                                <span class="cs-qty">{{ $qty }}</span>
                                <button type="button" class="cs-minus" wire:click.stop="remove('{{ $item['key'] }}')" aria-label="Enlever un {{ $item['label'] }}">−</button>
                            @endif
                        </div>
                    @endforeach
                </div>
            @empty
                <div class="cs-empty">Aucun article à vendre. Ajoutez des goodies dans <a href="{{ \App\Filament\Resources\Products\ProductResource::getUrl() }}" class="underline">Goodies › Articles et prix</a>.</div>
            @endforelse

            <div class="cs-today">
                Aujourd'hui : {{ $today['count'] }} vente{{ $today['count'] > 1 ? 's' : '' }} · {{ $money($today['total']) }}
                (espèces {{ $money($today['cash']) }}, carte {{ $money($today['card']) }}) · <a href="{{ $salesUrl }}">journal des ventes</a>
            </div>

            <div class="cs-bar">
                <div>
                    <div class="cs-total">{{ $money($total) }}</div>
                    <div class="cs-count">{{ $count }} article{{ $count > 1 ? 's' : '' }}</div>
                </div>
                <div class="cs-spacer"></div>
                @if ($count)
                    <button type="button" class="cs-btn cs-btn-ghost" wire:click="clearCart">Vider</button>
                @endif
                <button type="button" class="cs-btn cs-btn-gold" wire:click="review" @disabled(! $count)>Suivant ›</button>
            </div>
        @elseif ($step === 'recap')
            {{-- 2. Récapitulatif, moyen de paiement, monnaie à rendre. --}}
            <div class="cs-card">
                <table class="cs-lines">
                    @foreach ($lines as $line)
                        <tr wire:key="line-{{ $line['key'] }}">
                            <td>{{ $line['label'] }}<br><span class="cs-stock">{{ $money($line['price_cents']) }} l'unité</span></td>
                            <td class="num">
                                <span class="cs-step">
                                    <button type="button" wire:click="remove('{{ $line['key'] }}')" aria-label="Enlever un">−</button>
                                    <b>{{ $line['quantity'] }}</b>
                                    <button type="button" wire:click="add('{{ $line['key'] }}')" aria-label="Ajouter un">+</button>
                                </span>
                            </td>
                            <td class="num"><strong>{{ $money($line['total']) }}</strong></td>
                        </tr>
                    @endforeach
                </table>
                <div class="cs-grand"><span>Total</span><span>{{ $money($total) }}</span></div>

                <div class="cs-pay">
                    @foreach (PaymentMethod::cases() as $method)
                        <button type="button" wire:click="choosePayment('{{ $method->value }}')" @class(['is-on' => $payment === $method->value])>
                            <x-filament::icon :icon="$method->getIcon()" />
                            {{ $method->getLabel() }}
                        </button>
                    @endforeach
                </div>

                @if ($payment === PaymentMethod::Cash->value)
                    <div class="cs-cash">
                        <label for="cs-received">Montant reçu (facultatif)</label><br>
                        <input id="cs-received" type="text" inputmode="decimal" wire:model.live.debounce.300ms="received" placeholder="0" autocomplete="off"> €
                        <div class="cs-quick">
                            @foreach ([5, 10, 20, 50, 100] as $bill)
                                @if ($bill * 100 >= $total)
                                    <button type="button" wire:click="setReceived({{ $bill }})">{{ $bill }} €</button>
                                @endif
                            @endforeach
                        </div>
                        @if ($change !== null)
                            <div class="cs-change">À rendre : {{ $money($change) }}</div>
                        @elseif ($received !== null && $received > 0)
                            <div class="cs-short">Il manque {{ $money($total - $received) }}.</div>
                        @endif
                    </div>
                @endif

                <input type="text" class="cs-note" wire:model.blur="notes" maxlength="500" placeholder="Note (facultatif) : remise, don en plus…">
            </div>

            <div class="cs-bar">
                <button type="button" class="cs-btn cs-btn-ghost" wire:click="back">‹ Panier</button>
                <div class="cs-spacer"></div>
                <button type="button" class="cs-btn cs-btn-gold" wire:click="confirm" wire:loading.attr="disabled" wire:target="confirm" @disabled(! $payment)>
                    {{ $payment ? 'Encaisser '.$money($total) : 'Choisissez le paiement' }}
                </button>
            </div>
        @else
            {{-- 3. Vente enregistrée, stocks décomptés. --}}
            <div class="cs-card cs-done">
                <div class="cs-ok"><x-filament::icon icon="heroicon-o-check" /></div>
                <h2>Vente {{ $sale?->number }} enregistrée</h2>
                <div class="cs-big">{{ $sale ? $money($sale->total_cents) : '' }}</div>
                <div>{{ $sale?->payment_method->getLabel() }} · {{ $sale?->summary() }}</div>
                @if ($saleChange)
                    <div class="cs-change">À rendre : {{ $money($saleChange) }}</div>
                @endif
                <div style="margin-top: 22px">
                    <button type="button" class="cs-btn cs-btn-gold" wire:click="newSale" autofocus>Nouvelle vente</button>
                </div>
            </div>
            <div class="cs-today">
                Aujourd'hui : {{ $today['count'] }} vente{{ $today['count'] > 1 ? 's' : '' }} · {{ $money($today['total']) }}
                (espèces {{ $money($today['cash']) }}, carte {{ $money($today['card']) }}) · <a href="{{ $salesUrl }}">journal des ventes</a>
            </div>
        @endif
    </div>
</x-filament-panels::page>
