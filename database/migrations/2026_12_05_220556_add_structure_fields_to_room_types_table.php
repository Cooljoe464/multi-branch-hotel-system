<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('room_types', function (Blueprint $table) {
            $table->unsignedSmallInteger('max_adults')->nullable()->after('max_occupancy');
            $table->unsignedSmallInteger('max_children')->nullable()->after('max_adults');
            $table->unsignedSmallInteger('max_infants')->nullable()->after('max_children');
            $table->unsignedSmallInteger('size_sqm')->nullable()->after('bed_type');
            $table->string('view_type', 50)->nullable()->after('size_sqm');
            $table->unsignedSmallInteger('sort_order')->default(0)->after('is_active');
            $table->boolean('is_public')->default(true)->after('sort_order');
        });

        // Existing capacity becomes the adult count; children and infants start at
        // zero so booking search continues to behave exactly as before.
        DB::table('room_types')
            ->whereNull('max_adults')
            ->update([
                'max_adults' => DB::raw('max_occupancy'),
                'max_children' => 0,
                'max_infants' => 0,
            ]);
    }

    public function down(): void
    {
        Schema::table('room_types', function (Blueprint $table) {
            $table->dropColumn([
                'max_adults',
                'max_children',
                'max_infants',
                'size_sqm',
                'view_type',
                'sort_order',
                'is_public',
            ]);
        });
    }
};
