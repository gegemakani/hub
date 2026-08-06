<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cartes_grises', function (Blueprint $table) {
            $table->id();

            $table->foreignId('dossier_id')
                  ->unique()
                  ->constrained('dossiers')
                  ->cascadeOnDelete();

            // Informations véhicule
            $table->string('immatriculation', 20)->nullable();
            $table->string('marque_vehicule', 80)->nullable();
            $table->string('modele_vehicule', 80)->nullable();
            $table->smallInteger('annee_vehicule')->nullable();
            $table->string('numero_chassis', 17)->nullable();   // VIN : 17 chars
            $table->string('couleur', 50)->nullable();
            $table->string('usage', 50)->nullable();            // Particulier, Commercial…

            // Spécifique duplicata
            $table->string('ancienne_immatriculation', 20)->nullable();
            $table->string('motif_duplicata', 255)->nullable();

            $table->timestamps();

            $table->index('immatriculation');
            $table->index('numero_chassis');
        });

        DB::statement("COMMENT ON TABLE cartes_grises IS 'Données véhicule pour les dossiers carte grise duplicata'");
        DB::statement("COMMENT ON COLUMN cartes_grises.numero_chassis IS 'VIN Vehicle Identification Number — 17 caractères standard'");
    }

    public function down(): void
    {
        Schema::dropIfExists('cartes_grises');
    }
};
