<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * V1.1 — Index fonctionnel pour la détection des doublons de permis.
 *
 * Migration ADDITIVE : ajoute un index (aucune donnée modifiée).
 * L'expression DOIT rester identique à DoublonPermisService::sqlNumero()
 * pour que PostgreSQL utilise l'index.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            "CREATE INDEX IF NOT EXISTS idx_permis_categories_doublon_numero
             ON permis_categories ((regexp_replace(upper(numero_permis), '[^A-Z0-9]', '', 'g')))"
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS idx_permis_categories_doublon_numero');
    }
};
