<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /*
     * Estado de la sincronización de huellas por token: desde qué marca se acepta
     * una incremental y cuántas descargas completas van en el día.
     */
    public function up(): void
    {
        Schema::table('agent_tokens', function (Blueprint $table) {
            $table->dateTime('sync_desde_minimo')->nullable()->after('expira_en');
            $table->date('descargas_completas_fecha')->nullable()->after('sync_desde_minimo');
            $table->unsignedSmallInteger('descargas_completas_hoy')->default(0)->after('descargas_completas_fecha');
        });
    }

    public function down(): void
    {
        Schema::table('agent_tokens', function (Blueprint $table) {
            $table->dropColumn(['sync_desde_minimo', 'descargas_completas_fecha', 'descargas_completas_hoy']);
        });
    }
};
