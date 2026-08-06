<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('remises', function (Blueprint $table) {
            $table->string('nom_recepteur', 150)->nullable()->after('observations');
            $table->string('telephone_recepteur', 25)->nullable()->after('nom_recepteur');
        });
    }

    public function down(): void
    {
        Schema::table('remises', function (Blueprint $table) {
            $table->dropColumn(['nom_recepteur', 'telephone_recepteur']);
        });
    }
};
