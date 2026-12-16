<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('logo_path')->nullable();
            $table->unsignedInteger('logo_size_px')->default(56);
            $table->string('character_path')->nullable();
            $table->boolean('character_visible')->default(true);
            $table->json('character_generic')->nullable();
            $table->json('character_individual')->nullable();
            $table->boolean('schedule_visible')->default(true);
            $table->json('config')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
