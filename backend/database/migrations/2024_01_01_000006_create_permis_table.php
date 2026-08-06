<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Table principale du permis
        Schema::create('permis', function (Blueprint $table) {
            $table->id();

            $table->foreignId('dossier_id')
                  ->unique()
                  ->constrained('dossiers')
                  ->cascadeOnDelete();

            // Spécifique duplicata
            $table->string('ancien_numero_permis', 50)->nullable();
            $table->string('motif_duplicata', 255)->nullable();

            $table->timestamps();
        });

        // Catégories portées par un permis (relation 1-N)
        Schema::create('permis_categories', function (Blueprint $table) {
            $table->id();

            $table->foreignId('permis_id')
                  ->constrained('permis')
                  ->cascadeOnDelete();

            $table->char('categorie', 2);   // A, A1, B, C, D, E, F, G
            $table->string('numero_permis', 50);
            $table->date('date_obtention');
            $table->string('departement', 100);

            $table->timestamps();

            // Index + contrainte unicité catégorie par permis
            $table->unique(['permis_id', 'categorie'], 'uq_permis_categorie');
            $table->index('categorie');
            $table->index('date_obtention');
        });

        // Contrainte CHECK sur les catégories autorisées
        DB::statement(
            "ALTER TABLE permis_categories ADD CONSTRAINT chk_permis_categorie
             CHECK (categorie IN ('A','A1','B','C','D','E','F','G'))"
        );

        DB::statement("COMMENT ON TABLE permis IS 'En-tête du dossier permis de conduire'");
        DB::statement("COMMENT ON TABLE permis_categories IS 'Détail par catégorie : A A1 B C D E F G'");
        DB::statement("COMMENT ON COLUMN permis_categories.categorie IS 'A | A1 | B | C | D | E | F | G'");
    }

    public function down(): void
    {
        Schema::dropIfExists('permis_categories');
        Schema::dropIfExists('permis');
    }
};
