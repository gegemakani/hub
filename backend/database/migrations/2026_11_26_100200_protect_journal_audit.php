<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * V1.2 — Journal d'audit en ajout seul, garanti par la base de données.
 *
 * Toute tentative de UPDATE, DELETE ou TRUNCATE sur journal_audit est refusée
 * par PostgreSQL, quel que soit le code applicatif. Une éventuelle purge
 * réglementaire doit passer par une procédure documentée (désactivation
 * temporaire du trigger par l'administrateur de la base, tracée).
 * Migration ADDITIVE (aucune donnée modifiée).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION journal_audit_ajout_seul() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'journal_audit est en ajout seul : % interdit', TG_OP
                    USING ERRCODE = 'insufficient_privilege';
            END;
            $$ LANGUAGE plpgsql;

            DROP TRIGGER IF EXISTS journal_audit_protection_lignes ON journal_audit;
            CREATE TRIGGER journal_audit_protection_lignes
                BEFORE UPDATE OR DELETE ON journal_audit
                FOR EACH ROW EXECUTE FUNCTION journal_audit_ajout_seul();

            DROP TRIGGER IF EXISTS journal_audit_protection_table ON journal_audit;
            CREATE TRIGGER journal_audit_protection_table
                BEFORE TRUNCATE ON journal_audit
                FOR EACH STATEMENT EXECUTE FUNCTION journal_audit_ajout_seul();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS journal_audit_protection_lignes ON journal_audit;
            DROP TRIGGER IF EXISTS journal_audit_protection_table ON journal_audit;
            DROP FUNCTION IF EXISTS journal_audit_ajout_seul();
        SQL);
    }
};
