<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guichets', function (Blueprint $table) {
            $table->id();
            $table->string('numero', 10)->unique();   // G01 … G12
            $table->string('libelle', 100);
            $table->boolean('actif')->default(true);
            $table->timestamps();

            $table->index('actif');
            $table->index('numero');
        });

        DB::statement("COMMENT ON TABLE guichets IS '12 guichets physiques de réception (G01-G12)'");
        DB::statement("COMMENT ON COLUMN guichets.numero IS 'Identifiant court du guichet : G01, G02 … G12'");
    }

    public function down(): void
    {
        Schema::dropIfExists('guichets');
    }
};
