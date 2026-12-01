<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * V1.1 — Persistance de la file d'appel.
 *
 * Migration ADDITIVE : crée une nouvelle table, ne modifie aucune table existante.
 * Rollback : supprime uniquement la table `appels` (aucune donnée historique V1 concernée).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('appels')) {
            return;
        }

        Schema::create('appels', function (Blueprint $table) {
            $table->id();

            $table->foreignId('dossier_id')
                  ->constrained('dossiers')
                  ->cascadeOnDelete();

            $table->foreignId('utilisateur_id')
                  ->nullable()
                  ->constrained('utilisateurs')
                  ->nullOnDelete();

            $table->string('guichet', 100);
            $table->string('origine', 20)->default('appel'); // appel | impression | rejet
            $table->timestamp('called_at')->useCurrent();

            $table->timestamps();

            $table->index(['dossier_id', 'called_at'], 'idx_appels_dossier_date');
            $table->index('called_at', 'idx_appels_called_at');
        });

        DB::statement("COMMENT ON TABLE appels IS 'Historique des appels d''usagers vers un guichet (écran file d''attente)'");
        DB::statement("COMMENT ON COLUMN appels.origine IS 'appel = appel manuel, impression = impression du titre, rejet = convocation après rejet'");
    }

    public function down(): void
    {
        Schema::dropIfExists('appels');
    }
};
