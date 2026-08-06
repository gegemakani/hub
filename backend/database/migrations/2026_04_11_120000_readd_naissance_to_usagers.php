<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usagers', function (Blueprint $table) {
            $table->date('date_naissance')->nullable()->after('prenom');
            $table->string('lieu_naissance', 150)->nullable()->after('date_naissance');
        });
    }

    public function down(): void
    {
        Schema::table('usagers', function (Blueprint $table) {
            $table->dropColumn(['date_naissance', 'lieu_naissance']);
        });
    }
};
