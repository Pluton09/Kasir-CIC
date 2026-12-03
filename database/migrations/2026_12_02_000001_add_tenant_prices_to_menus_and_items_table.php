<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Harga tenant (modal) dipisahkan dari harga jual kasir. Harga jual
     * dihitung dari harga tenant + margin tenant, lalu dibulatkan ke atas
     * ke kelipatan Rp 500. Harga tenant juga disimpan sebagai snapshot pada
     * item transaksi supaya riwayat lama tidak berubah saat harga diubah.
     */
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->unsignedTinyInteger('margin_percent')->default(25)->after('is_own_business');
        });

        Schema::table('menus', function (Blueprint $table) {
            $table->unsignedInteger('tenant_price')->nullable()->after('price');
        });

        Schema::table('transaction_items', function (Blueprint $table) {
            $table->unsignedInteger('tenant_price')->nullable()->after('price');
        });
    }

    public function down(): void
    {
        Schema::table('transaction_items', function (Blueprint $table) {
            $table->dropColumn('tenant_price');
        });

        Schema::table('menus', function (Blueprint $table) {
            $table->dropColumn('tenant_price');
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn('margin_percent');
        });
    }
};
