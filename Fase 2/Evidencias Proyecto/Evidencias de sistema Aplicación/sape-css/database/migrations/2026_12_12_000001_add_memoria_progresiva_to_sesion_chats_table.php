<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sesion_chats', function (Blueprint $table) {
            $table->text('resumen_memoria')->nullable();
            $table->uuid('resumen_hasta_mensaje_id')->nullable();
            $table->unsignedInteger('resumen_mensajes_cubiertos')->default(0);
            $table->timestamp('resumen_actualizado_en')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sesion_chats', function (Blueprint $table) {
            $table->dropColumn([
                'resumen_memoria',
                'resumen_hasta_mensaje_id',
                'resumen_mensajes_cubiertos',
                'resumen_actualizado_en',
            ]);
        });
    }
};
