<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Distingue las asistencias automáticas (huella o QR) de las registradas a mano
 * por el personal, y deja anotado quién y por qué. Las existentes quedan como
 * 'automatica'.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('asistencias', function (Blueprint $table) {
            $table->string('origen', 20)->default('automatica')->after('id_sede');
            $table->unsignedBigInteger('registrada_por')->nullable()->after('origen');
            $table->string('motivo', 255)->nullable()->after('registrada_por');
        });
    }

    public function down(): void
    {
        Schema::table('asistencias', function (Blueprint $table) {
            $table->dropColumn(['origen', 'registrada_por', 'motivo']);
        });
    }
};
