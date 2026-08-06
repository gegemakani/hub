<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reouvertures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dossier_id')->constrained('dossiers')->cascadeOnDelete();
            $table->foreignId('superviseur_id')->constrained('utilisateurs');
            $table->text('raison');                          // Raison de la réouverture (obligatoire)
            $table->string('preuve_image')->nullable();      // Chemin vers le fichier image proof
            $table->timestamp('date_reouverture')->useCurrent();
            $table->timestamps();
            $table->index('dossier_id', 'idx_reouvertures_dossier');
        });

        DB::statement("COMMENT ON TABLE reouvertures IS 'Réouvertures de dossiers rejetés par les superviseurs'");
        DB::statement("COMMENT ON COLUMN reouvertures.raison IS 'Motif justifiant la réouverture du dossier rejeté'");
        DB::statement("COMMENT ON COLUMN reouvertures.preuve_image IS 'Chemin vers la preuve justificative (image)'");

        // Mettre à jour la contrainte CHECK sur validations.decision pour accepter les réouvertures
        // (la table validations garde ses décisions, la réouverture est tracée séparément)
    }

    public function down(): void
    {
        Schema::dropIfExists('reouvertures');
    }
};
