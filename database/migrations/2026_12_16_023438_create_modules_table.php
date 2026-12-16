<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('modules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('career_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('mes');
            $table->string('nivel');
            $table->string('modulo')->nullable();
            $table->string('asignatura');
            $table->string('docente');
            $table->date('inicio_lunes_iso');
            $table->date('fin_iso')->nullable();
            $table->string('fin_texto')->nullable();
            $table->json('clases')->nullable();
            $table->json('cronograma_eventos')->nullable();
            $table->string('horario')->default('20:00 a 22:00 horas');
            $table->boolean('habilitado')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['career_id', 'mes']);
            $table->index('sort_order');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('modules');
    }
};
