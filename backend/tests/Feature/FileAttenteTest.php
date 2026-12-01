<?php

namespace Tests\Feature;

use App\Models\Appel;
use App\Models\Remise;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FileAttenteTest extends TestCase
{
    private function numerosFile(): array
    {
        return collect($this->getJson('/api/file-appel?per_page=100')->assertOk()->json('data'))
            ->pluck('numero_dossier')->all();
    }

    private function numerosEcran(): array
    {
        return collect($this->getJson('/api/display/queue/recent?limit=50')->assertOk()->json('data'))
            ->pluck('numero')->all();
    }

    public function test_un_dossier_valide_ancien_reste_dans_la_file_apres_changement_de_date(): void
    {
        $ancien  = $this->dossierPermis([['B', 'F-1', 'Pool']], 'valide', null, '2025-06-01 09:00');
        $attente = $this->dossierPermis([['B', 'F-2', 'Pool']], 'en_attente');

        Sanctum::actingAs($this->utilisateur('appelant'));

        $file = $this->numerosFile();
        $this->assertContains($ancien->numero_dossier, $file);
        $this->assertNotContains($attente->numero_dossier, $file);

        // « Le lendemain » : la file est recalculée depuis la base, rien n'est perdu
        Carbon::setTestNow(now()->addDays(3));
        $this->assertContains($ancien->numero_dossier, $this->numerosFile());
        Carbon::setTestNow();
    }

    public function test_appel_persiste_et_visible_a_l_ecran_apres_rechargement(): void
    {
        $d = $this->dossierPermis([['B', 'F-3', 'Pool']], 'valide');
        Sanctum::actingAs($this->utilisateur('appelant'));

        $this->postJson("/api/dossiers/{$d->id}/appeler")->assertOk();
        $this->assertSame(1, Appel::where('dossier_id', $d->id)->count());

        // Écran : endpoint public, calculé depuis la base
        $this->assertContains($d->numero_dossier, $this->numerosEcran());

        // Après minuit, l'appel reste affiché tant qu'aucune remise n'est faite
        Carbon::setTestNow(now()->addDay()->setTime(8, 0));
        $this->assertContains($d->numero_dossier, $this->numerosEcran());
        Carbon::setTestNow();

        // La file conserve l'information d'appel (persistante entre sessions)
        $ligne = collect($this->getJson('/api/file-appel')->json('data'))->firstWhere('id', $d->id);
        $this->assertSame(1, $ligne['appels_count']);
        $this->assertNotNull($ligne['dernier_appel']['called_at']);
    }

    /** Règle V1.1 : toute remise (provisoire OU définitive) retire le dossier de la file. */
    public function test_remise_provisoire_retire_le_dossier_de_la_file_et_de_l_ecran(): void
    {
        $d = $this->dossierPermis([['B', 'F-4', 'Pool']], 'valide');
        $superviseur = $this->utilisateur('superviseur');
        Sanctum::actingAs($superviseur);

        $this->postJson("/api/dossiers/{$d->id}/appeler")->assertOk();
        $this->assertContains($d->numero_dossier, $this->numerosEcran());

        $this->postJson("/api/dossiers/{$d->id}/remise", ['type_remise' => 'provisoire'])->assertCreated();

        $this->assertNotContains($d->numero_dossier, $this->numerosFile());
        $this->assertNotContains($d->numero_dossier, $this->numerosEcran());

        // Plus d'appel possible une fois une remise enregistrée
        $this->postJson("/api/dossiers/{$d->id}/appeler")->assertStatus(422);
    }

    public function test_remise_definitive_retire_le_dossier_de_la_file(): void
    {
        $d = $this->dossierPermis([['B', 'F-5', 'Pool']], 'valide');
        Sanctum::actingAs($this->utilisateur('superviseur'));

        $this->postJson("/api/dossiers/{$d->id}/remise", [
            'type_remise' => 'definitif', 'nom_recepteur' => 'MOUKALA Jean', 'telephone_recepteur' => '+242 061111111',
        ])->assertCreated();

        $this->assertNotContains($d->numero_dossier, $this->numerosFile());
    }

    public function test_dossier_historique_avec_remise_existante_n_apparait_pas(): void
    {
        $d = $this->dossierPermis([['B', 'F-6', 'Pool']], 'valide', null, '2025-01-01');
        Remise::create(['dossier_id' => $d->id, 'type_remise' => 'provisoire', 'agent_id' => $d->agent_id]);

        Sanctum::actingAs($this->utilisateur('appelant'));
        $this->assertNotContains($d->numero_dossier, $this->numerosFile());
    }

    public function test_le_guichetier_ne_voit_que_ses_dossiers_dans_la_file(): void
    {
        $g1 = $this->utilisateur('guichetier');
        $g2 = $this->utilisateur('guichetier');
        $a = $this->dossierPermis([['B', 'F-7', 'Pool']], 'valide', $g1);
        $b = $this->dossierPermis([['B', 'F-8', 'Pool']], 'valide', $g2);

        Sanctum::actingAs($g1);
        $file = $this->numerosFile();
        $this->assertContains($a->numero_dossier, $file);
        $this->assertNotContains($b->numero_dossier, $file);
        $this->postJson("/api/dossiers/{$b->id}/appeler")->assertForbidden();
    }
}
