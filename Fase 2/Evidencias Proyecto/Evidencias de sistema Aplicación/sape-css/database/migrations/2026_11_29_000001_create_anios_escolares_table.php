<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anios_escolares', function (Blueprint $table) {
            $table->unsignedSmallInteger('anio')->primary();
            $table->string('estado', 20)->default('activo');
            $table->boolean('es_actual')->default(false)->index();
            $table->timestamp('cerrado_en')->nullable();
            $table->foreignId('cerrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Inicializar temporadas a partir de los cursos ya presentes en el sistema
        $aniosExistentes = DB::table('cursos')
            ->select('anioEscolar')
            ->distinct()
            ->orderByDesc('anioEscolar')
            ->pluck('anioEscolar')
            ->map(static fn ($a) => (int) $a)
            ->filter(static fn (int $a) => $a >= 2000 && $a <= 2100)
            ->values();

        $now = now();
        $anioActual = $aniosExistentes->first() ?? (int) $now->year;

        if ($aniosExistentes->isEmpty()) {
            $aniosExistentes = collect([$anioActual]);
        }

        foreach ($aniosExistentes as $anio) {
            DB::table('anios_escolares')->insert([
                'anio' => $anio,
                'estado' => 'activo',
                'es_actual' => $anio === $anioActual,
                'cerrado_en' => null,
                'cerrado_por' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('anios_escolares');
    }
};
