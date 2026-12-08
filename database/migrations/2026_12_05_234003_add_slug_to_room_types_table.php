<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('room_types', function (Blueprint $table) {
            $table->string('slug', 120)->nullable()->after('code');
        });

        // Backfill existing rows: slug from the name, unique per branch.
        $types = DB::table('room_types')->whereNull('slug')->orderBy('id')->get();

        foreach ($types as $type) {
            $candidate = Str::slug((string) $type->name);

            if ($candidate === '') {
                $candidate = 'room';
            }

            $base = $candidate;
            $suffix = 2;

            while (DB::table('room_types')
                ->where('branch_id', $type->branch_id)
                ->where('slug', $candidate)
                ->whereNull('deleted_at')
                ->exists()) {
                $suffixText = '-'.$suffix;
                $candidate = Str::limit($base, 120 - strlen($suffixText), '').$suffixText;
                $suffix++;
            }

            DB::table('room_types')->where('id', $type->id)->update(['slug' => $candidate]);
        }
    }

    public function down(): void
    {
        Schema::table('room_types', function (Blueprint $table) {
            $table->dropColumn('slug');
        });
    }
};
