<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'correo_gmail_remitente')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('correo_gmail_remitente');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('users', 'correo_gmail_remitente')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('correo_gmail_remitente', 255)->nullable()->after('email');
            });
        }
    }
};
