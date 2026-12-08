<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketing_settings', function (Blueprint $table) {
            $table->id();
            $table->string('tagline')->nullable();
            $table->string('wordmark_light_path')->nullable();
            $table->string('wordmark_dark_path')->nullable();
            $table->string('og_image_path')->nullable();
            $table->string('sales_email')->nullable();
            $table->string('sales_phone', 40)->nullable();
            $table->string('whatsapp_number', 40)->nullable();
            $table->string('demo_notification_email')->nullable();
            $table->string('support_hours')->nullable();
            $table->string('legal_entity_name')->nullable();
            $table->text('office_address')->nullable();
            $table->json('social_links')->nullable();
            $table->string('ga4_measurement_id', 40)->nullable();
            $table->unsignedTinyInteger('annual_discount_percent')->default(15);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing_settings');
    }
};
