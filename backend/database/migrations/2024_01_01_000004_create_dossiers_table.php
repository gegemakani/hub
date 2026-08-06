<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dossiers', function (Blueprint $table) {
            $table->id();

            // Numéro métier auto-généré : CGN-2024-00001
            $table->string('numero_dossier', 30)->unique();

            $table->foreignId('usager_id')
                  ->constrained('usagers')
                  ->restrictOnDelete();

            $table->foreignId('guichet_id')
                  ->constrained('guichets')
                  ->restrictOnDelete();

            $table->foreignId('agent_id')
                  ->constrained('utilisateurs')
                  ->restrictOnDelete();

            $table->enum('type_service', [
                'carte_grise_nouvelle',
                'carte_grise_duplicata',
                'permis_nouveau',
                'permis_duplicata',
            ]);

            $table->enum('statut', ['en_attente', 'valide', 'rejete'])
                  ->default('en_attente');

            $table->text('motif_rejet')->nullable();

            $table->timestamp('date_soumission')->useCurrent();

            $table->timestamps();
            $table->softDeletes();

            // Index pour les filtres courants
            $table->index('statut');
            $table->index('type_service');
            $table->index('agent_id');
            $table->index('guichet_id');
            $table->index('usager_id');
            $table->index('date_soumission');
            $table->index(['statut', 'type_service'], 'idx_dossiers_statut_service');
            $table->index(['agent_id', 'statut'],     'idx_dossiers_agent_statut');
        });

        // Séquence dédiée pour les numéros de dossier (évite les gaps liés aux rollbacks)
        DB::statement('CREATE SEQUENCE IF NOT EXISTS seq_dossier_numero START 1 INCREMENT 1');

        DB::statement("COMMENT ON TABLE dossiers IS 'Dossier principal — point d entrée unique du workflow DGTT'");
        DB::statement("COMMENT ON COLUMN dossiers.numero_dossier IS 'Format : {PREFIX}-{YYYY}-{NNNNN} — généré par le modèle'");
        DB::statement("COMMENT ON COLUMN dossiers.statut IS 'en_attente → valide | rejete'");
    }

    public function down(): void
    {
        DB::statement('DROP SEQUENCE IF EXISTS seq_dossier_numero');
        Schema::dropIfExists('dossiers');
    }
};
