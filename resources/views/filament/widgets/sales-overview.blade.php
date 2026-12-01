@use('App\Support\OilOrders')
@use('App\Filament\Resources\Products\ProductResource')
<x-filament-widgets::widget>
    @include('filament.widgets.sales-styles')
    <div class="sale-tiles">
        @foreach (['Aujourd\'hui' => $today, 'Depuis le début' => $all] as $title => $t)
            <div class="sale-tile sale-tile-money">
                <h3>{{ $title }}</h3>
                <b>{{ OilOrders::money($t['total']) }}</b>
                <span>{{ $t['count'] }} vente{{ $t['count'] > 1 ? 's' : '' }}</span>
                <small>Espèces&nbsp;: <strong>{{ OilOrders::money($t['cash']) }}</strong></small>
                <small>Carte&nbsp;: <strong>{{ OilOrders::money($t['card']) }}</strong></small>
            </div>
        @endforeach
        @foreach ($products as $row)
            <div @class(['sale-tile', 'is-off' => ! $row['product']->is_active])>
                <h3>{{ $row['product']->name }} · {{ OilOrders::money($row['product']->price_cents) }}</h3>
                <b @class(['out' => $row['product']->stock === 0])>{{ $row['product']->stock }}</b>
                <span>en stock</span>
                <small>{{ $row['sold'] }} vendu{{ $row['sold'] > 1 ? 's' : '' }}{{ $row['product']->is_active ? '' : ' · retiré de la caisse' }}</small>
            </div>
        @endforeach
        @if ($products->isEmpty())
            <a class="sale-tile sale-tile-empty" href="{{ ProductResource::getUrl() }}">
                <h3>Aucun goodie</h3>
                <span>Ajoutez les articles vendus (t-shirts, mugs…), leur prix et leur stock dans « Articles et prix ».</span>
            </a>
        @endif
    </div>
</x-filament-widgets::widget>
