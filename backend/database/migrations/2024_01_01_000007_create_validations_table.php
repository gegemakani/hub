<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('validations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('dossier_id')
                  ->unique()                         // 1 seule validation par dossier
                  ->constrained('dossiers')
                  ->cascadeOnDelete();

            $table->foreignId('superviseur_id')
                  ->constrained('utilisateurs')
                  ->restrictOnDelete();

            $table->enum('decision', ['valide', 'rejete']);
            $table->text('commentaire')->nullable();
            $table->timestamp('date_validation')->useCurrent();

            $table->timestamps();

            $table->index('decision');
            $table->index('superviseur_id');
            $table->index('date_validation');
            $table->index(['superviseur_id', 'decision'], 'idx_validations_sup_decision');
        });

        DB::statement("COMMENT ON TABLE validations IS 'Décision superviseur sur un dossier (1 par dossier)'");
        DB::statement("COMMENT ON COLUMN validations.decision IS 'valide | rejete'");
        DB::statement("COMMENT ON COLUMN validations.commentaire IS 'Obligatoire si decision = rejete'");
    }

    public function down(): void
    {
        Schema::dropIfExists('validations');
    }
};
