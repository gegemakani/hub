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
        Schema::table('utilisateurs', function (Blueprint $table) {
            $table->foreignId('guichet_id')
                  ->nullable()
                  ->after('role')
                  ->constrained('guichets')
                  ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('utilisateurs', function (Blueprint $table) {
            $table->dropForeignIdFor(\App\Models\Guichet::class);
            $table->dropColumn('guichet_id');
        });
    }
};
