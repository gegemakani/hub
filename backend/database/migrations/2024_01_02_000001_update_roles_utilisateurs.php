<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Supprimer l'ancienne contrainte CHECK sur role EN PREMIER
        //    (avant de modifier les valeurs, sinon la contrainte rejette les nouvelles valeurs)
        $constraints = DB::select("
            SELECT tc.constraint_name
            FROM information_schema.table_constraints tc
            WHERE tc.table_name = 'utilisateurs'
              AND tc.constraint_type = 'CHECK'
        ");

        foreach ($constraints as $c) {
            if (str_contains(strtolower($c->constraint_name), 'role')) {
                DB::statement("ALTER TABLE utilisateurs DROP CONSTRAINT \"{$c->constraint_name}\"");
            }
        }

        // 2. Mettre à jour les anciens rôles vers les nouveaux noms
        DB::statement("UPDATE utilisateurs SET role = 'guichetier' WHERE role = 'agent_guichet'");

        // 3. Ajouter la nouvelle contrainte avec les 4 rôles
        DB::statement("
            ALTER TABLE utilisateurs
            ADD CONSTRAINT utilisateurs_role_check
            CHECK (role IN ('administrateur', 'guichetier', 'validateur', 'superviseur'))
        ");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE utilisateurs DROP CONSTRAINT IF EXISTS utilisateurs_role_check");

        DB::statement("UPDATE utilisateurs SET role = 'agent_guichet' WHERE role = 'guichetier'");

        DB::statement("
            ALTER TABLE utilisateurs
            ADD CONSTRAINT utilisateurs_role_check
            CHECK (role IN ('agent_guichet', 'superviseur'))
        ");
    }
};
