<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('usagers', function (Blueprint $table) {
            $table->date('date_naissance')->nullable()->change();
            $table->string('lieu_naissance', 150)->nullable()->change();
            $table->string('sexe', 1)->nullable()->change();
            $table->string('nationalite', 80)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('usagers', function (Blueprint $table) {
            $table->date('date_naissance')->nullable(false)->change();
            $table->string('lieu_naissance', 150)->nullable(false)->change();
            $table->string('sexe', 1)->nullable(false)->change();
            $table->string('nationalite', 80)->nullable(false)->change();
        });
    }
};
