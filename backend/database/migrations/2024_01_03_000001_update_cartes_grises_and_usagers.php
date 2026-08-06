<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ajouter profession à usagers
        Schema::table('usagers', function (Blueprint $table) {
            $table->string('profession', 100)->nullable()->after('adresse');
        });

        // Ajouter nouveaux champs à cartes_grises
        Schema::table('cartes_grises', function (Blueprint $table) {
            $table->string('genre', 80)->nullable()->after('dossier_id');
            $table->string('type_vehicule', 80)->nullable()->after('marque_vehicule');
            $table->string('source_energie', 80)->nullable()->after('numero_chassis');
            $table->string('puissance_admin', 50)->nullable()->after('source_energie');
            $table->smallInteger('places_assises')->nullable()->after('puissance_admin');
            $table->smallInteger('annee_mise_circulation')->nullable()->after('places_assises');
        });

        // Ajouter codification à permis
        Schema::table('permis', function (Blueprint $table) {
            $table->text('codification')->nullable()->after('motif_duplicata');
        });
    }

    public function down(): void
    {
        Schema::table('usagers', function (Blueprint $table) {
            $table->dropColumn('profession');
        });
        Schema::table('cartes_grises', function (Blueprint $table) {
            $table->dropColumn(['genre', 'type_vehicule', 'source_energie', 'puissance_admin', 'places_assises', 'annee_mise_circulation']);
        });
        Schema::table('permis', function (Blueprint $table) {
            $table->dropColumn('codification');
        });
    }
};
