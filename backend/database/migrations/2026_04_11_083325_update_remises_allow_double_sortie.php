<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('remises', function (Blueprint $table) {
            // Supprimer l'unique sur dossier_id seul
            $table->dropUnique(['dossier_id']);

            // Ajouter l'unique sur (dossier_id, type_remise) : 1 provisoire + 1 definitif max
            $table->unique(['dossier_id', 'type_remise'], 'remises_dossier_type_unique');
        });
    }

    public function down(): void
    {
        Schema::table('remises', function (Blueprint $table) {
            $table->dropUnique('remises_dossier_type_unique');
            $table->unique('dossier_id');
        });
    }
};
