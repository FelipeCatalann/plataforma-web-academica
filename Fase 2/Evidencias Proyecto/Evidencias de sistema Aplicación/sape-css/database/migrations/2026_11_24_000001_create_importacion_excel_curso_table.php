<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('importacion_excel_curso', 'importacion_excel_id')) {
            return;
        }

        $tieneFormatoAnterior = Schema::hasTable('importacion_excel_curso');
        if ($tieneFormatoAnterior) {
            Schema::rename('importacion_excel_curso', 'importacion_excel_curso_legacy');
        }

        Schema::create('importacion_excel_curso', function (Blueprint $table) {
            $table->foreignUuid('importacion_excel_id')
                ->constrained('importacion_excels')
                ->cascadeOnDelete();
            $table->foreignUuid('curso_id')
                ->constrained('cursos')
                ->cascadeOnDelete();

            $table->primary(['importacion_excel_id', 'curso_id']);
        });

        if ($tieneFormatoAnterior) {
            DB::table('importacion_excel_curso')->insertUsing(
                ['importacion_excel_id', 'curso_id'],
                DB::table('importacion_excel_curso_legacy')
                    ->select('importacion_id', 'curso_id')
                    ->whereNotNull('curso_id')
                    ->distinct()
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('importacion_excel_curso');
        if (Schema::hasTable('importacion_excel_curso_legacy')) {
            Schema::rename('importacion_excel_curso_legacy', 'importacion_excel_curso');
        }
    }
};
