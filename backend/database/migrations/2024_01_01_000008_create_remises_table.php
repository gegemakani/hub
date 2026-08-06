<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('remises', function (Blueprint $table) {
            $table->id();

            $table->foreignId('dossier_id')
                  ->unique()                         // 1 seule remise par dossier
                  ->constrained('dossiers')
                  ->cascadeOnDelete();

            $table->enum('type_remise', ['provisoire', 'definitif']);

            $table->foreignId('agent_id')
                  ->constrained('utilisateurs')
                  ->restrictOnDelete();

            $table->string('reference_document', 100)->nullable();
            $table->text('observations')->nullable();
            $table->timestamp('date_remise')->useCurrent();

            $table->timestamps();

            $table->index('type_remise');
            $table->index('agent_id');
            $table->index('date_remise');
        });

        DB::statement("COMMENT ON TABLE remises IS 'Remise physique du document à l usager (provisoire ou définitif)'");
        DB::statement("COMMENT ON COLUMN remises.type_remise IS 'provisoire = récépissé / definitif = document officiel'");
        DB::statement("COMMENT ON COLUMN remises.reference_document IS 'Numéro ou référence du document remis'");
    }

    public function down(): void
    {
        Schema::dropIfExists('remises');
    }
};
