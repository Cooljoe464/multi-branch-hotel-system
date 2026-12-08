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
        Schema::table('payment_connections', function (Blueprint $table) {
            $table->string('checkout_mode', 24)->default('hosted_redirect')->after('mode');
            $table->string('auth_mode', 16)->default('api_keys')->after('checkout_mode');
            $table->text('secret_key')->nullable()->change();
            $table->text('public_key')->nullable()->after('secret_key');
            $table->string('connected_account_id', 128)->nullable()->after('merchant_reference')->index();
            $table->text('oauth_access_token')->nullable()->after('connected_account_id');
            $table->text('oauth_refresh_token')->nullable()->after('oauth_access_token');
            $table->timestamp('oauth_expires_at')->nullable()->after('oauth_refresh_token');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payment_connections', function (Blueprint $table) {
            $table->dropColumn([
                'checkout_mode',
                'auth_mode',
                'public_key',
                'connected_account_id',
                'oauth_access_token',
                'oauth_refresh_token',
                'oauth_expires_at',
            ]);
        });
    }
};
