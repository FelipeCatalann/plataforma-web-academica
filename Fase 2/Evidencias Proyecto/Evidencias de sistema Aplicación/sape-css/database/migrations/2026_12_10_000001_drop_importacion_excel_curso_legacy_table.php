<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('importacion_excel_curso_legacy');
    }

    public function down(): void
    {
        // Tabla temporal de transición retirada una vez completado el paso de esquema.
    }
};
