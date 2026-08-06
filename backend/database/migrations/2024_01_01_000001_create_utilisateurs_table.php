<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('utilisateurs', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 100);
            $table->string('prenom', 100);
            $table->string('email', 150)->unique();
            $table->string('password');
            $table->enum('role', ['agent_guichet', 'superviseur']);
            $table->boolean('actif')->default(true);
            $table->string('remember_token', 100)->nullable();
            $table->timestamps();
            $table->softDeletes();

            // Index
            $table->index('role');
            $table->index('actif');
            $table->index(['actif', 'role'], 'idx_utilisateurs_actif_role');
        });

        // Commentaire de table PostgreSQL
        DB::statement("COMMENT ON TABLE utilisateurs IS 'Comptes système : agents guichet et superviseurs'");
        DB::statement("COMMENT ON COLUMN utilisateurs.role IS 'agent_guichet | superviseur'");
    }

    public function down(): void
    {
        Schema::dropIfExists('utilisateurs');
    }
};
