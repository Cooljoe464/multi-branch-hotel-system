<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->integer('quantity')->default(0)->after('is_available');
            $table->integer('low_stock_threshold')->default(5)->after('quantity');
        });

        // Pre-existing items had no stock count; backfill a starting
        // quantity so the menu is fully sellable before kitchen counts.
        DB::table('menu_items')->where('quantity', 0)->update(['quantity' => 50]);
    }

    public function down(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->dropColumn(['quantity', 'low_stock_threshold']);
        });
    }
};
