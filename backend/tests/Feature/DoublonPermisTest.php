<?php

namespace Tests\Feature;

use App\Models\JournalAudit;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DoublonPermisTest extends TestCase
{
    public function test_detecte_un_doublon_malgre_les_differences_d_ecriture(): void
    {
        $ancien  = $this->dossierPermis([['B', 'BZV-2019-0042', 'Pointe-Noire']], 'valide', null, '2025-01-10');
        $nouveau = $this->dossierPermis([['B', 'bzv 2019 0042', 'POINTE NOIRE ']]);

        Sanctum::actingAs($this->utilisateur('validateur'));

        $this->getJson("/api/dossiers/{$nouveau->id}/doublons")
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.numero_dossier', $ancien->numero_dossier)
            ->assertJsonPath('data.0.statut', 'valide')
            ->assertJsonPath('data.0.categorie', 'B')
            ->assertJsonPath('data.0.archive', false);
    }

    public function test_inclut_les_dossiers_archives_logiquement(): void
    {
        $archive = $this->dossierPermis([['C', 'LEK-2021-0007', 'Lékoumou']], 'valide');
        $archive->delete(); // soft delete

        $nouveau = $this->dossierPermis([['C', 'LEK20210007', 'Lekoumou']]);

        Sanctum::actingAs($this->utilisateur('superviseur'));

        $this->getJson("/api/dossiers/{$nouveau->id}/doublons")
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.numero_dossier', $archive->numero_dossier)
            ->assertJsonPath('data.0.archive', true);
    }

    public function test_les_trois_criteres_doivent_concorder(): void
    {
        $this->dossierPermis([['B', 'NUM-001', 'Brazzaville']]);
        $autreCategorie   = $this->dossierPermis([['C', 'NUM-001', 'Brazzaville']]);
        $autreDepartement = $this->dossierPermis([['B', 'NUM-001', 'Kouilou']]);
        $autreNumero      = $this->dossierPermis([['B', 'NUM-002', 'Brazzaville']]);

        Sanctum::actingAs($this->utilisateur('validateur'));

        foreach ([$autreCategorie, $autreDepartement, $autreNumero] as $d) {
            $this->getJson("/api/dossiers/{$d->id}/doublons")->assertOk()->assertJsonPath('total', 0);
        }
    }

    public function test_la_validation_exige_une_confirmation_puis_est_tracee(): void
    {
        $ancien  = $this->dossierPermis([['A', 'PNR-2020-0100', 'Pointe-Noire']], 'rejete');
        $nouveau = $this->dossierPermis([['A', 'PNR-2020-0100', 'Pointe-Noire']]);
        $validateur = $this->utilisateur('validateur');
        Sanctum::actingAs($validateur);

        // 1. Sans confirmation : refus côté serveur
        $this->postJson("/api/dossiers/{$nouveau->id}/valider", ['decision' => 'valide'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('doublons');
        $this->assertSame('en_attente', $nouveau->fresh()->statut);

        // 2. Avec confirmation explicite : accepté et journalisé
        $this->postJson("/api/dossiers/{$nouveau->id}/valider", ['decision' => 'valide', 'confirmer_doublons' => true])
            ->assertCreated()
            ->assertJsonPath('doublons_confirmes', 1);
        $this->assertSame('valide', $nouveau->fresh()->statut);

        $trace = JournalAudit::where('action', 'validation_malgre_doublons')->where('cible_id', $nouveau->id)->first();
        $this->assertNotNull($trace);
        $this->assertSame($validateur->id, $trace->utilisateur_id);
        $this->assertSame($ancien->numero_dossier, $trace->donnees['doublons'][0]['numero_dossier']);
    }

    public function test_le_rejet_reste_possible_sans_confirmation(): void
    {
        $this->dossierPermis([['A', 'X-1', 'Pool']], 'valide');
        $nouveau = $this->dossierPermis([['A', 'X-1', 'Pool']]);
        Sanctum::actingAs($this->utilisateur('validateur'));

        $this->postJson("/api/dossiers/{$nouveau->id}/valider", ['decision' => 'rejete', 'commentaire' => 'Doublon de permis constaté'])
            ->assertCreated();
    }

    public function test_dossier_sans_doublon_valide_normalement(): void
    {
        $d = $this->dossierPermis([['B', 'UNIQUE-777', 'Niari']]);
        Sanctum::actingAs($this->utilisateur('validateur'));

        $this->postJson("/api/dossiers/{$d->id}/valider", ['decision' => 'valide'])->assertCreated();
    }

    public function test_le_guichetier_n_accede_pas_aux_doublons(): void
    {
        $d = $this->dossierPermis([['B', 'N-1', 'Pool']]);
        Sanctum::actingAs($this->utilisateur('guichetier'));

        $this->getJson("/api/dossiers/{$d->id}/doublons")->assertForbidden();
    }
}
