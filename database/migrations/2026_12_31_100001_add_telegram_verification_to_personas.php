<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personas', function (Blueprint $table) {
            $table->timestamp('telegram_verified_at')->nullable()->after('telegram_chat_id');
        });

        Schema::create('telegram_vinculos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_persona');
            $table->string('codigo', 32)->unique();
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->foreign('id_persona')->references('id_persona')->on('personas')->cascadeOnDelete();
            $table->index(['id_persona', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_vinculos');

        Schema::table('personas', function (Blueprint $table) {
            $table->dropColumn('telegram_verified_at');
        });
    }
};
