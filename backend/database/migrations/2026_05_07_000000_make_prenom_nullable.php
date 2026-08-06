<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('utilisateurs', function (Blueprint $table) {
            $table->string('prenom', 100)->nullable()->change();
        });

        Schema::table('usagers', function (Blueprint $table) {
            $table->string('prenom', 100)->nullable()->change();
        });
    }

    public function down(): void
    {
        // Remettre les prenom null à chaîne vide avant de rendre NOT NULL
        \DB::statement("UPDATE utilisateurs SET prenom = '' WHERE prenom IS NULL");
        \DB::statement("UPDATE usagers SET prenom = '' WHERE prenom IS NULL");

        Schema::table('utilisateurs', function (Blueprint $table) {
            $table->string('prenom', 100)->nullable(false)->change();
        });

        Schema::table('usagers', function (Blueprint $table) {
            $table->string('prenom', 100)->nullable(false)->change();
        });
    }
};
