<?php

namespace Tests\Feature;

use App\Models\Remise;
use App\Models\Validation;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use ZipArchive;

class StatistiqueTest extends TestCase
{
    private function jeuDeDonnees(): array
    {
        $g = $this->guichet('STAT');
        $agent = $this->utilisateur('guichetier', $g);
        $valid = $this->utilisateur('validateur', $g);

        $d1 = $this->dossierPermis([['B', 'S-1', 'Brazzaville']], 'valide', $agent, '2026-01-10 08:00');
        $d2 = $this->dossierPermis([['B', 'S-1', 'brazzaville']], 'valide', $agent, '2026-02-10 08:00'); // doublon de d1
        $d3 = $this->dossierPermis([['C', 'S-3', 'Pool']], 'rejete', $agent, '2026-02-15 08:00');
        $d4 = $this->dossierPermis([['A', 'S-4', 'Pool']], 'en_attente', $agent, '2025-12-01 08:00');

        Validation::create(['dossier_id' => $d1->id, 'superviseur_id' => $valid->id, 'decision' => 'valide', 'date_validation' => '2026-01-11 08:00']);
        Validation::create(['dossier_id' => $d2->id, 'superviseur_id' => $valid->id, 'decision' => 'valide', 'date_validation' => '2026-02-10 20:00']);
        Validation::create(['dossier_id' => $d3->id, 'superviseur_id' => $valid->id, 'decision' => 'rejete', 'commentaire' => 'Incomplet......', 'date_validation' => '2026-02-15 10:00']);

        // d1 : remise provisoire + définitive ; d2 : aucune remise
        Remise::create(['dossier_id' => $d1->id, 'type_remise' => 'provisoire', 'agent_id' => $valid->id, 'date_remise' => '2026-01-12 08:00']);
        Remise::create(['dossier_id' => $d1->id, 'type_remise' => 'definitif', 'agent_id' => $valid->id, 'date_remise' => '2026-01-21 08:00', 'nom_recepteur' => 'X', 'telephone_recepteur' => '1']);

        return compact('g', 'agent', 'valid', 'd1', 'd2', 'd3', 'd4');
    }

    public function test_indicateurs_calcules_correctement(): void
    {
        $j = $this->jeuDeDonnees();
        Sanctum::actingAs($this->utilisateur('administrateur'));

        $r = $this->getJson("/api/admin/statistiques?guichet_id={$j['g']->id}")->assertOk();

        $r->assertJsonPath('data.indicateurs.total_dossiers', 4)
          ->assertJsonPath('data.indicateurs.valides', 2)
          ->assertJsonPath('data.indicateurs.rejetes', 1)
          ->assertJsonPath('data.indicateurs.en_attente', 1)
          ->assertJsonPath('data.indicateurs.provisoires_non_retires', 1)   // d2
          ->assertJsonPath('data.indicateurs.definitifs_non_retires', 1)    // d2
          ->assertJsonPath('data.indicateurs.doublons_detectes', 1)         // d2 (doublon de d1)
          ->assertJsonPath('data.indicateurs.delai_moyen_validation_h', 12.7) // (24 + 12 + 2) / 3
          ->assertJsonPath('data.indicateurs.delai_moyen_remise_h', fn ($v) => (float) $v === 240.0)  // 10 jours
          ->assertJsonPath('data.indicateurs.delai_moyen_global_h', fn ($v) => (float) $v === 264.0);

        $this->assertSame(['2025', '2026'], array_column($r->json('data.evolution_annuelle'), 'periode'));
        $this->assertSame(['2025-12', '2026-01', '2026-02'], array_column($r->json('data.evolution_mensuelle'), 'periode'));

        $dep = collect($r->json('data.par_departement'))->keyBy('departement');
        $this->assertSame(2, $dep['Brazzaville']['total']); // casse unifiée
        $this->assertSame(2, $dep['Pool']['total']);

        $agent = collect($r->json('data.par_agent'))->firstWhere('utilisateur_id', $j['agent']->id);
        $this->assertSame(4, $agent['dossiers_crees']);
        $valid = collect($r->json('data.par_agent'))->firstWhere('utilisateur_id', $j['valid']->id);
        $this->assertSame(3, $valid['decisions']);
        $this->assertSame(1, $valid['remises_definitives']);
    }

    public function test_filtres_multicriteres(): void
    {
        $j = $this->jeuDeDonnees();
        Sanctum::actingAs($this->utilisateur('administrateur'));
        $g = $j['g']->id;

        $this->getJson("/api/admin/statistiques?guichet_id={$g}&date_debut=2026-02-01&date_fin=2026-02-28")
            ->assertJsonPath('data.indicateurs.total_dossiers', 2);
        $this->getJson("/api/admin/statistiques?guichet_id={$g}&categorie=B")
            ->assertJsonPath('data.indicateurs.total_dossiers', 2);
        $this->getJson("/api/admin/statistiques?guichet_id={$g}&departement=POOL")
            ->assertJsonPath('data.indicateurs.total_dossiers', 2);
        $this->getJson("/api/admin/statistiques?guichet_id={$g}&statut=rejete")
            ->assertJsonPath('data.indicateurs.total_dossiers', 1);
        $this->getJson("/api/admin/statistiques?date_debut=2026-03-01&date_fin=2026-01-01")
            ->assertStatus(422);
    }

    public function test_export_excel_valide(): void
    {
        $j = $this->jeuDeDonnees();
        Sanctum::actingAs($this->utilisateur('administrateur'));

        $res = $this->get("/api/admin/statistiques/export?format=xlsx&guichet_id={$j['g']->id}")->assertOk();
        $this->assertStringContainsString('spreadsheetml', $res->headers->get('Content-Type'));

        $fichier = $res->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($fichier) === true);
        $this->assertNotFalse($zip->locateName('xl/workbook.xml'));
        $this->assertStringContainsString('Par département', $zip->getFromName('xl/workbook.xml'));
        $feuilleDossiers = $zip->getFromName('xl/worksheets/sheet9.xml');
        $this->assertStringContainsString($j['d2']->numero_dossier, $feuilleDossiers);
        // XML bien formé
        $this->assertNotFalse(simplexml_load_string($feuilleDossiers));
        $zip->close();
    }

    public function test_export_pdf(): void
    {
        $this->jeuDeDonnees();
        Sanctum::actingAs($this->utilisateur('administrateur'));

        $res = $this->get('/api/admin/statistiques/export?format=pdf')->assertOk();
        $this->assertSame('application/pdf', $res->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $res->getContent());
    }
}
