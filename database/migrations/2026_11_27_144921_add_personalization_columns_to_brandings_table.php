<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('brandings', function (Blueprint $table) {
            $table->string('primary_color', 7)->nullable()->after('logo_path');
            $table->string('secondary_color', 7)->nullable()->after('primary_color');
            $table->string('accent_color', 7)->nullable()->after('secondary_color');
            $table->text('favicon_path')->nullable()->after('accent_color');
            $table->text('custom_css')->nullable()->after('favicon_path');
            $table->text('welcome_message')->nullable()->after('custom_css');
            $table->string('footer_text', 255)->nullable()->after('welcome_message');
            $table->jsonb('enabled_modules')->nullable()->after('footer_text');
        });

        Schema::table('branches', function (Blueprint $table) {
            $table->jsonb('theme')->nullable()->after('settings');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('brandings', function (Blueprint $table) {
            $table->dropColumn([
                'primary_color',
                'secondary_color',
                'accent_color',
                'favicon_path',
                'custom_css',
                'welcome_message',
                'footer_text',
                'enabled_modules',
            ]);
        });

        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn('theme');
        });
    }
};
