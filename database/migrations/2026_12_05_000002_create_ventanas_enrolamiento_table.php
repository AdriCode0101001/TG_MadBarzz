<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /*
     * Autorizaciones temporales para grabar o reemplazar la huella de un cliente.
     * Sin una vigente, el agente biométrico no puede escribir huellas.
     */
    public function up(): void
    {
        Schema::create('ventanas_enrolamiento', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_cliente');
            $table->unsignedBigInteger('abierta_por')->nullable();
            $table->dateTime('expira_en');
            $table->dateTime('cerrada_en')->nullable();
            $table->timestamps();

            $table->foreign('id_cliente')->references('id_cliente')->on('clientes')->onDelete('cascade');
            $table->foreign('abierta_por')->references('id')->on('users')->nullOnDelete();
            $table->index(['id_cliente', 'expira_en']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ventanas_enrolamiento');
    }
};
