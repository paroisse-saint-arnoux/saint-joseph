<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Filament\Pages\Caisse;
use App\Filament\Pages\ManageConsultation;
use App\Filament\Pages\ManageHome;
use App\Filament\Resources\Articles\ArticleResource;
use App\Filament\Resources\LibraryImages\LibraryImageResource;
use App\Filament\Resources\OilOrders\OilOrderResource;
use App\Filament\Resources\Products\Pages\ManageProducts;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Sales\Pages\ManageSales;
use App\Filament\Resources\Sales\SaleResource;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\UserResource;
use App\Models\OilProduct;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Support\OilOrders;
use App\Support\Sales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Laravel\Passport\Passport;
use Livewire\Livewire;
use Tests\TestCase;

class SalesTest extends TestCase
{
    use RefreshDatabase;

    private Product $tshirt;

    private Product $mug;

    private OilProduct $oil;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tshirt = Product::create(['name' => 'T-shirt', 'price_cents' => 1500, 'stock' => 10, 'position' => 1]);
        $this->mug = Product::create(['name' => 'Mug', 'price_cents' => 800, 'stock' => 2, 'position' => 2]);
        $this->oil = OilProduct::ordered()->first(); // 250 mL, 13 €, 50 bouteilles
    }

    public function test_a_seller_only_sees_the_sales_and_the_stats(): void
    {
        $this->actingAs(User::factory()->seller()->create());

        foreach ([Caisse::getUrl(), SaleResource::getUrl(), ProductResource::getUrl(), OilOrderResource::getUrl(), '/admin', '/admin/brevo'] as $url) {
            $this->get($url)->assertOk();
        }
        foreach ([ArticleResource::getUrl(), LibraryImageResource::getUrl(), ManageHome::getUrl(), UserResource::getUrl(), ManageConsultation::getUrl()] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->get('/bibliotheque/recherche')->assertForbidden();
        $this->get('/admin')->assertSee('Caisse')->assertDontSee('Bibliothèque d\'images');
    }

    public function test_an_editor_has_the_content_but_not_the_sales(): void
    {
        $this->actingAs(User::factory()->editor()->create());

        $this->get(ArticleResource::getUrl())->assertOk();
        $this->get(ManageHome::getUrl())->assertOk();
        foreach ([Caisse::getUrl(), SaleResource::getUrl(), ProductResource::getUrl(), OilOrderResource::getUrl(), UserResource::getUrl(), ManageConsultation::getUrl()] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_without_any_right_only_the_stats_are_visible(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/admin')->assertOk()->assertDontSee('Derniers articles');
        $this->get('/admin/brevo')->assertOk();
        $this->get(Caisse::getUrl())->assertForbidden();
        $this->get(ArticleResource::getUrl())->assertForbidden();
    }

    public function test_the_api_and_the_claude_connector_need_the_content_right(): void
    {
        Passport::actingAs(User::factory()->seller()->create(), ['mcp:use']);

        $this->getJson('/api/articles')->assertForbidden();
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertForbidden();
    }

    public function test_an_admin_creates_a_user_who_only_sells(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Paul', 'email' => 'paul@example.org', 'is_admin' => false, 'can_edit_content' => false, 'can_sell' => true, 'is_active' => true])
            ->call('create')
            ->assertHasNoFormErrors();

        $paul = User::firstWhere('email', 'paul@example.org');
        $this->assertTrue($paul->canSell());
        $this->assertFalse($paul->canEditContent());
        $this->assertFalse($paul->isAdmin());
        $this->assertSame(['Ventes'], $paul->permissionLabels());
    }

    public function test_the_till_records_a_cash_sale_and_decreases_the_stocks(): void
    {
        $seller = User::factory()->seller()->create();
        $this->actingAs($seller);

        Livewire::test(Caisse::class)
            ->assertSee(['T-shirt', 'Mug', 'Huile 250 mL'])
            ->call('add', 'p'.$this->tshirt->id)
            ->call('add', 'p'.$this->tshirt->id)
            ->call('add', 'p'.$this->mug->id)
            ->call('add', 'p'.$this->mug->id)
            ->call('add', 'p'.$this->mug->id) // 2 mugs en stock : le troisième est refusé
            ->call('add', 'o'.$this->oil->id)
            ->assertSet('cart', ['p'.$this->tshirt->id => 2, 'p'.$this->mug->id => 2, 'o'.$this->oil->id => 1])
            ->call('review')
            ->assertSet('step', 'recap')
            ->assertSee("59\u{00A0}€") // 2 × 15 + 2 × 8 + 13
            ->call('confirm') // pas encore de moyen de paiement
            ->assertSet('step', 'recap')
            ->call('choosePayment', 'cash')
            ->set('received', '100')
            ->assertSee('À rendre')->assertSee("41\u{00A0}€")
            ->call('confirm')
            ->assertSet('step', 'done')
            ->assertSee('Vente V-001 enregistrée');

        $sale = Sale::with('items')->sole();
        $this->assertSame(5900, $sale->total_cents);
        $this->assertSame(PaymentMethod::Cash, $sale->payment_method);
        $this->assertTrue($sale->user->is($seller));
        $this->assertSame('2 × T-shirt, 2 × Mug, 1 × Huile 250 mL', $sale->summary());
        $this->assertSame([8, 0, 49], [$this->tshirt->fresh()->stock, $this->mug->fresh()->stock, $this->oil->fresh()->stock]);

        // Les bouteilles vendues à la caisse apparaissent dans les stocks de l'huile.
        $this->assertSame(1, OilOrders::stockSummary()->firstWhere('product.id', $this->oil->id)['sold']);
        $this->assertSame(['count' => 1, 'total' => 5900, 'cash' => 5900, 'card' => 0], Sales::totals(Sales::today()));
    }

    public function test_the_stock_is_checked_again_when_the_sale_is_recorded(): void
    {
        $this->actingAs(User::factory()->seller()->create());
        $till = Livewire::test(Caisse::class)
            ->call('add', 'p'.$this->mug->id)->call('add', 'p'.$this->mug->id)
            ->call('review')->call('choosePayment', 'card');

        // Entre-temps, une autre caisse a vendu un mug.
        Sales::record(['p'.$this->mug->id => 1], PaymentMethod::Card);

        $till->call('confirm')->assertSet('step', 'cart')->assertNotified();
        $this->assertSame(1, Sale::count());
        $this->assertSame(1, $this->mug->fresh()->stock);

        $this->expectException(ValidationException::class);
        Sales::record([], PaymentMethod::Cash);
    }

    public function test_a_cancelled_sale_restocks_and_no_longer_counts(): void
    {
        $this->actingAs(User::factory()->seller()->create());
        $sale = Sales::record(['p'.$this->tshirt->id => 3, 'o'.$this->oil->id => 2], PaymentMethod::Card);
        $other = Sales::record(['p'.$this->mug->id => 1], PaymentMethod::Cash);

        Livewire::test(ManageSales::class)
            ->assertCanSeeTableRecords([$sale, $other])
            ->callTableAction('cancelSale', $sale);

        $this->assertTrue($sale->fresh()->isCancelled());
        $this->assertSame([10, 50], [$this->tshirt->fresh()->stock, $this->oil->fresh()->stock]);
        $this->assertSame(['count' => 1, 'total' => 800, 'cash' => 800, 'card' => 0], Sales::totals());

        $path = Sales::export();
        $this->assertGreaterThan(1000, filesize($path));
        unlink($path);
    }

    public function test_goodies_are_added_with_their_price_and_stock(): void
    {
        $this->actingAs(User::factory()->seller()->create());

        Livewire::test(ManageProducts::class)
            ->callAction('create', ['name' => 'Casquette', 'price_cents' => '12.5', 'stock' => 30, 'is_active' => true])
            ->assertHasNoActionErrors();

        $cap = Product::firstWhere('name', 'Casquette');
        $this->assertSame([1250, 30, 3], [$cap->price_cents, $cap->stock, $cap->position]);

        Livewire::test(ManageProducts::class)
            ->callTableAction('stock', $cap, ['add' => -5])
            ->assertHasNoTableActionErrors()
            ->callTableAction('stock', $cap, ['add' => -40])
            ->assertHasTableActionErrors(['add' => 'min']);
        $this->assertSame(25, $cap->fresh()->stock);

        // Un article déjà vendu ne se supprime pas ; retiré de la caisse, il n'y est plus proposé.
        Sales::record(['p'.$cap->id => 1], PaymentMethod::Cash);
        Livewire::test(ManageProducts::class)->assertTableActionHidden('delete', $cap);
        $cap->update(['is_active' => false]);
        $this->assertFalse(Sales::catalog()->has('p'.$cap->id));
    }
}
