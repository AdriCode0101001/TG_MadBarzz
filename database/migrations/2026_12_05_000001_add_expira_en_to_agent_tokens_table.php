<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /*
     * Los tokens del agente biométrico no caducaban nunca. La columna es nullable
     * para poder agregarla sin romper filas existentes; a esas filas se les da
     * una vigencia de 90 días desde el momento en que se aplica la migración.
     */
    public function up(): void
    {
        Schema::table('agent_tokens', function (Blueprint $table) {
            // dateTime (no timestamp): MariaDB puede agregarle a un TIMESTAMP
            // un "ON UPDATE CURRENT_TIMESTAMP" implícito.
            $table->dateTime('expira_en')->nullable()->after('ultimo_uso');
        });

        DB::table('agent_tokens')->whereNull('expira_en')->update(['expira_en' => now()->addDays(90)]);
    }

    public function down(): void
    {
        Schema::table('agent_tokens', function (Blueprint $table) {
            $table->dropColumn('expira_en');
        });
    }
};
