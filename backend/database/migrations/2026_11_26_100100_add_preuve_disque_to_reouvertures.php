<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * V1.2 — Emplacement des pièces justificatives.
 * NULL = ancien stockage (disque « public », lignes antérieures à la V1.2)
 * 'local' = stockage privé, servi uniquement par l'API authentifiée.
 * Migration ADDITIVE : aucune donnée existante modifiée.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('reouvertures', 'preuve_disque')) {
            return;
        }

        Schema::table('reouvertures', function (Blueprint $table) {
            $table->string('preuve_disque', 20)->nullable()->after('preuve_image');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('reouvertures', 'preuve_disque')) {
            Schema::table('reouvertures', function (Blueprint $table) {
                $table->dropColumn('preuve_disque');
            });
        }
    }
};
