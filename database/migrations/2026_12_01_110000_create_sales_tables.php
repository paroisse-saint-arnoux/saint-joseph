<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Caisse (01/12/2026) : goodies (t-shirts, mugs…) avec prix et stock, ventes encaissées en espèces ou par carte.
// Une vente peut aussi contenir des bouteilles d'huile : elles sont prises sur le stock des réservations (oil_products).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->unsignedInteger('price_cents');
            $table->unsignedInteger('stock')->default(0);
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('is_active')->default(true); // proposé dans la caisse
            $table->timestamps();
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->nullable()->unique(); // V-001, posé après l'insertion
            $table->string('payment_method', 10)->index();     // cash, card
            $table->unsignedInteger('total_cents');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // qui a encaissé
            $table->text('notes')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('oil_product_id')->nullable()->constrained('oil_products')->nullOnDelete();
            $table->string('label', 80);                    // copie au moment de la vente
            $table->unsignedInteger('unit_price_cents');
            $table->unsignedSmallInteger('quantity');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
        Schema::dropIfExists('products');
    }
};
