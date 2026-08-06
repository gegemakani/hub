<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $existing = DB::table('guichets')->pluck('numero')->toArray();

        $toInsert = [];

        if (! in_array('CAISSE', $existing)) {
            $toInsert[] = [
                'numero'     => 'CAISSE',
                'libelle'    => 'Caisse',
                'actif'      => true,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        if (! in_array('BIO', $existing)) {
            $toInsert[] = [
                'numero'     => 'BIO',
                'libelle'    => 'Biométrie',
                'actif'      => true,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        if (! empty($toInsert)) {
            DB::table('guichets')->insert($toInsert);
        }
    }

    public function down(): void
    {
        DB::table('guichets')->whereIn('numero', ['CAISSE', 'BIO'])->delete();
    }
};
