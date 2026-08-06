<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usagers', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 100);
            $table->string('prenom', 100);
            $table->date('date_naissance');
            $table->string('lieu_naissance', 150);
            $table->char('sexe', 1);                          // M | F
            $table->string('nationalite', 80)->default('Congolaise');
            $table->string('adresse', 255);
            $table->string('telephone', 25)->nullable();
            $table->string('numero_cni', 50)->nullable()->unique();
            $table->timestamps();
            $table->softDeletes();

            // Index de recherche fréquente
            $table->index('nom');
            $table->index('prenom');
            $table->index(['nom', 'prenom'], 'idx_usagers_nom_prenom');
            $table->index('numero_cni');
            $table->index('telephone');
        });

        // Contrainte CHECK PostgreSQL native
        DB::statement("ALTER TABLE usagers ADD CONSTRAINT chk_usagers_sexe CHECK (sexe IN ('M','F'))");

        DB::statement("COMMENT ON TABLE usagers IS 'Personnes physiques ayant des dossiers DGTT'");
        DB::statement("COMMENT ON COLUMN usagers.sexe IS 'M = Masculin, F = Féminin'");
        DB::statement("COMMENT ON COLUMN usagers.numero_cni IS 'Numéro Carte Nationale d Identité — unique si renseigné'");
    }

    public function down(): void
    {
        Schema::dropIfExists('usagers');
    }
};
