<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demo_requests', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('phone', 40)->nullable();
            $table->string('company');
            $table->unsignedSmallInteger('properties_count')->nullable();
            $table->unsignedInteger('rooms_count')->nullable();
            $table->string('billing_interval', 20)->default('monthly');
            $table->text('message')->nullable();
            $table->string('source', 60)->default('website');
            $table->string('status', 30)->default('new');
            $table->boolean('consent')->default(false);
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_requests');
    }
};
