<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Compras dentro de la app (Apple / Google vía RevenueCat):
 * - plans.store_product_id: id de la suscripción en App Store / Google Play.
 * - orders.store_transaction_id: transacción de la tienda (cada una se usa una sola vez).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->string('store_product_id', 100)->nullable()->after('stripe_price_id');
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->string('store_transaction_id', 150)->nullable()->unique()->after('square_order_id');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['store_transaction_id']);
            $table->dropColumn('store_transaction_id');
        });
        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn('store_product_id');
        });
    }
};
