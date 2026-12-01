<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * V1.2 — Borne d'accueil, préenregistrement, disponibilité des agents,
 * affectation automatique (Round-Robin).
 *
 * Migration ADDITIVE : uniquement des créations de tables et de colonnes
 * facultatives. Aucune donnée existante n'est modifiée, sauf la nouvelle
 * colonne guichets.type (G07 → information, CAISSE / BIO → autre).
 */
return new class extends Migration
{
    public function up(): void
    {
        // ── Type de guichet : enrôlement (rotation), information (G07), autre ──
        Schema::table('guichets', function (Blueprint $table) {
            $table->string('type', 20)->default('enrolement')->after('libelle');
        });
        DB::table('guichets')->where('numero', 'G07')->update(['type' => 'information']);
        DB::table('guichets')->whereIn('numero', ['CAISSE', 'BIO'])->update(['type' => 'autre']);

        // ── Bornes enregistrées (clé d'appareil hachée) ─────────────────────────
        Schema::create('bornes', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 100);
            $table->string('cle_hash', 64)->unique();          // SHA-256 de la clé, jamais la clé
            $table->string('cle_apercu', 8);                   // 4 derniers caractères (identification)
            $table->boolean('active')->default(true);
            $table->timestamp('derniere_utilisation_at')->nullable();
            $table->foreignId('cree_par')->nullable()->constrained('utilisateurs')->nullOnDelete();
            $table->timestamp('revoquee_at')->nullable();
            $table->timestamps();
        });

        // ── Demandes préenregistrées (distinctes des dossiers officiels) ────────
        Schema::create('preenregistrements', function (Blueprint $table) {
            $table->id();                                      // identifiant technique interne
            $table->uuid('reference')->unique();               // référence technique, jamais présentée comme un ticket
            $table->string('civilite', 10);                    // monsieur | madame
            $table->string('nom', 100);
            $table->string('prenom', 100);
            $table->string('telephone', 30);
            $table->string('adresse', 255);
            $table->string('service', 20);                     // permis | carte_grise
            $table->string('type_demande', 20);                // nouveau | duplicata
            $table->string('motif_duplicata', 20)->nullable(); // deterioration | perte | vol | autre
            $table->string('motif_precision', 255)->nullable();
            $table->string('statut', 30)->default('en_attente_affectation');
            $table->foreignId('guichet_id')->nullable()->constrained('guichets');
            $table->foreignId('agent_id')->nullable()->constrained('utilisateurs');
            $table->foreignId('borne_id')->nullable()->constrained('bornes');
            $table->foreignId('usager_id')->nullable()->constrained('usagers');
            // Un dossier officiel ne peut être lié qu'à UNE demande (pas de double création)
            $table->foreignId('dossier_id')->nullable()->unique()->constrained('dossiers');
            $table->timestamp('affectee_at')->nullable();
            $table->timestamp('prise_en_charge_at')->nullable();
            $table->timestamp('traitee_at')->nullable();
            $table->foreignId('traitee_par')->nullable()->constrained('utilisateurs');
            $table->boolean('a_reaffecter')->default(false);   // agent déconnecté / en pause après affectation
            $table->unsignedInteger('nb_appels')->default(0);
            $table->timestamp('dernier_appel_at')->nullable();
            $table->timestamps();

            $table->index(['statut', 'created_at']);
            $table->index(['guichet_id', 'statut']);
            $table->index(['agent_id', 'statut']);
            $table->index('telephone');
        });
        DB::statement("ALTER TABLE preenregistrements ADD CONSTRAINT preenregistrements_statut_check CHECK (statut IN ('en_attente_affectation','affectee','en_cours','appelee','traitee','annulee','abandonnee'))");
        DB::statement("ALTER TABLE preenregistrements ADD CONSTRAINT preenregistrements_service_check CHECK (service IN ('permis','carte_grise') AND type_demande IN ('nouveau','duplicata'))");
        DB::statement("ALTER TABLE preenregistrements ADD CONSTRAINT preenregistrements_motif_check CHECK ((type_demande = 'duplicata') = (motif_duplicata IS NOT NULL) AND (motif_duplicata IS DISTINCT FROM 'autre' OR coalesce(trim(motif_precision), '') <> ''))");
        DB::statement("ALTER TABLE preenregistrements ADD CONSTRAINT preenregistrements_traitee_check CHECK (statut <> 'traitee' OR dossier_id IS NOT NULL)");

        // ── Historique des statuts d'une demande (jamais supprimé) ──────────────
        Schema::create('preenregistrement_evenements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('preenregistrement_id')->constrained('preenregistrements');
            $table->string('ancien_statut', 30)->nullable();
            $table->string('nouveau_statut', 30);
            $table->string('evenement', 40);                   // creation, affectation, prise_en_charge, appel, traitement…
            $table->foreignId('auteur_id')->nullable()->constrained('utilisateurs');
            $table->json('details')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['preenregistrement_id', 'id']);
        });

        // ── Historique des affectations (initiale et réaffectations) ────────────
        Schema::create('affectations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('preenregistrement_id')->constrained('preenregistrements');
            $table->foreignId('guichet_id')->constrained('guichets');
            $table->foreignId('agent_id')->nullable()->constrained('utilisateurs');
            $table->string('mode', 20);                        // automatique | reaffectation | maintien
            $table->string('motif', 255)->nullable();
            $table->foreignId('auteur_id')->nullable()->constrained('utilisateurs'); // null = système
            $table->timestamp('fin_at')->nullable();           // remplacée par une réaffectation
            $table->timestamp('created_at')->useCurrent();
            $table->index(['preenregistrement_id', 'id']);
        });
        // Une seule affectation en cours par demande
        DB::statement('CREATE UNIQUE INDEX affectations_une_active ON affectations (preenregistrement_id) WHERE fin_at IS NULL');

        // ── Disponibilité courante des agents (état métier, en base) ────────────
        Schema::create('disponibilites_agents', function (Blueprint $table) {
            $table->foreignId('utilisateur_id')->primary()->constrained('utilisateurs');
            $table->string('statut', 30)->default('deconnecte');
            $table->foreignId('guichet_id')->nullable()->constrained('guichets');
            $table->timestamp('statut_depuis')->useCurrent();
            $table->timestamp('derniere_presence_at')->nullable(); // heartbeat (présence technique)
            $table->timestamps();
            $table->index(['statut', 'guichet_id']);
        });
        DB::statement("ALTER TABLE disponibilites_agents ADD CONSTRAINT disponibilites_statut_check CHECK (statut IN ('connecte_non_disponible','disponible','occupe','en_pause','deconnecte'))");

        // ── Historique des changements de disponibilité (ajout seul) ────────────
        Schema::create('historique_disponibilites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('utilisateur_id')->constrained('utilisateurs');
            $table->string('ancien_statut', 30)->nullable();
            $table->string('nouveau_statut', 30);
            $table->foreignId('guichet_id')->nullable()->constrained('guichets');
            $table->string('origine', 30);                     // agent | connexion | deconnexion | presence_expiree | administrateur | prise_en_charge | fin_traitement
            $table->string('motif', 255)->nullable();
            $table->foreignId('auteur_id')->nullable()->constrained('utilisateurs');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['utilisateur_id', 'id']);
            $table->index('created_at');
        });

        // Historiques en AJOUT SEUL (même principe que journal_audit)
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION historique_ajout_seul() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Historique % en ajout seul : % interdit', TG_TABLE_NAME, TG_OP
                    USING ERRCODE = 'insufficient_privilege';
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER historique_disponibilites_ajout_seul BEFORE UPDATE OR DELETE ON historique_disponibilites
                FOR EACH ROW EXECUTE FUNCTION historique_ajout_seul();
            CREATE TRIGGER preenregistrement_evenements_ajout_seul BEFORE UPDATE OR DELETE ON preenregistrement_evenements
                FOR EACH ROW EXECUTE FUNCTION historique_ajout_seul();
            SQL);

        // ── Pointeur de rotation (une ligne par file, verrouillée FOR UPDATE) ───
        Schema::create('rotation_guichets', function (Blueprint $table) {
            $table->string('file', 30)->primary();
            $table->foreignId('dernier_guichet_id')->nullable()->constrained('guichets');
            $table->timestamp('updated_at')->nullable();
        });
        DB::table('rotation_guichets')->insert(['file' => 'enrolement', 'dernier_guichet_id' => null, 'updated_at' => now()]);

        // ── Événements de la borne pour les statistiques (demandes d'information) ─
        Schema::create('borne_evenements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('borne_id')->nullable()->constrained('bornes');
            $table->string('type', 30);                        // information
            $table->foreignId('guichet_id')->nullable()->constrained('guichets');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['type', 'created_at']);
        });

        // ── Appels : un appel peut viser une demande préenregistrée (avant dossier) ─
        Schema::table('appels', function (Blueprint $table) {
            $table->foreignId('preenregistrement_id')->nullable()->after('dossier_id')->constrained('preenregistrements');
        });
        DB::statement('ALTER TABLE appels ALTER COLUMN dossier_id DROP NOT NULL');
        DB::statement('ALTER TABLE appels ADD CONSTRAINT appels_cible_check CHECK (dossier_id IS NOT NULL OR preenregistrement_id IS NOT NULL)');

        // Le motif du duplicata est repris dans le champ EXISTANT du formulaire
        // officiel (permis.motif_duplicata / carte_grise.motif_duplicata) : aucune
        // colonne dupliquée sur dossiers.
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE appels DROP CONSTRAINT IF EXISTS appels_cible_check');
        // dossier_id redevient obligatoire seulement si aucun appel de préenregistrement n'existe
        if (DB::table('appels')->whereNull('dossier_id')->doesntExist()) {
            DB::statement('ALTER TABLE appels ALTER COLUMN dossier_id SET NOT NULL');
        }
        Schema::table('appels', function (Blueprint $table) {
            $table->dropConstrainedForeignId('preenregistrement_id');
        });
        Schema::dropIfExists('borne_evenements');
        DB::unprepared('DROP TRIGGER IF EXISTS historique_disponibilites_ajout_seul ON historique_disponibilites;
            DROP TRIGGER IF EXISTS preenregistrement_evenements_ajout_seul ON preenregistrement_evenements;');
        Schema::dropIfExists('rotation_guichets');
        Schema::dropIfExists('historique_disponibilites');
        Schema::dropIfExists('disponibilites_agents');
        Schema::dropIfExists('affectations');
        Schema::dropIfExists('preenregistrement_evenements');
        Schema::dropIfExists('preenregistrements');
        Schema::dropIfExists('bornes');
        DB::unprepared('DROP FUNCTION IF EXISTS historique_ajout_seul()');
        Schema::table('guichets', function (Blueprint $table) {
            $table->dropColumn('type');
        });
    }
};
