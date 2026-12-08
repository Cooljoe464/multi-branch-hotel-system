<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ical_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ical_feed_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->string('uid');
            $table->string('summary')->nullable();
            $table->date('start_date');
            $table->date('end_date');
            $table->timestamps();

            $table->unique(['ical_feed_id', 'uid']);
            $table->index(['room_id', 'start_date']);
            $table->index(['room_id', 'end_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ical_blocks');
    }
};
