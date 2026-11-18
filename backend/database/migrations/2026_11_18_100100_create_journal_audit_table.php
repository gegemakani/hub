<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * V1.1 — Journal d'audit (traçabilité des opérations de l'administrateur
 * et des validations effectuées malgré un doublon détecté).
 *
 * Migration ADDITIVE : nouvelle table uniquement.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('journal_audit')) {
            return;
        }

        Schema::create('journal_audit', function (Blueprint $table) {
            $table->id();

            $table->foreignId('utilisateur_id')
                  ->nullable()
                  ->constrained('utilisateurs')
                  ->nullOnDelete();

            $table->string('role', 30)->nullable();
            $table->string('action', 100);
            $table->string('methode', 10)->nullable();
            $table->string('route', 150)->nullable();
            $table->string('url', 500)->nullable();
            $table->string('cible_type', 50)->nullable();
            $table->unsignedBigInteger('cible_id')->nullable();
            $table->unsignedSmallInteger('statut_http')->nullable();
            $table->jsonb('donnees')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('utilisateur_id', 'idx_journal_audit_utilisateur');
            $table->index('created_at', 'idx_journal_audit_date');
            $table->index('action', 'idx_journal_audit_action');
            $table->index(['cible_type', 'cible_id'], 'idx_journal_audit_cible');
        });

        DB::statement("COMMENT ON TABLE journal_audit IS 'Journal d''audit : opérations administrateur et validations sensibles'");
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_audit');
    }
};
