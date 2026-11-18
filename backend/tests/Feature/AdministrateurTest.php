<?php

namespace Tests\Feature;

use App\Models\Guichet;
use App\Models\JournalAudit;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdministrateurTest extends TestCase
{
    public function test_l_administrateur_realise_tout_le_cycle_d_un_dossier(): void
    {
        $admin = $this->utilisateur('administrateur');
        Sanctum::actingAs($admin);

        // Enrôlement de l'usager
        $usagerId = $this->postJson('/api/usagers', ['nom' => 'batchi', 'prenom' => 'paul', 'adresse' => 'Moungali'])
            ->assertCreated()->json('data.id');

        // Création du dossier
        $dossierId = $this->postJson('/api/dossiers', [
            'usager_id' => $usagerId,
            'type_service' => 'permis_nouveau',
            'guichet_id' => $admin->guichet_id,
            'permis' => ['categories' => [[
                'categorie' => 'B', 'numero_permis' => 'ADM-1', 'date_obtention' => '2020-02-02', 'departement' => 'Pool',
            ]]],
        ])->assertCreated()->json('data.id');

        // Modification, validation, impression, remises
        $this->putJson("/api/dossiers/{$dossierId}", ['permis' => ['codification' => 'X']])->assertOk();
        $this->postJson("/api/dossiers/{$dossierId}/valider", ['decision' => 'valide'])->assertCreated();
        $this->get("/api/dossiers/{$dossierId}/pdf")->assertOk();
        $this->postJson("/api/dossiers/{$dossierId}/remise", ['type_remise' => 'provisoire'])->assertCreated();
        $this->postJson("/api/dossiers/{$dossierId}/remise", [
            'type_remise' => 'definitif', 'nom_recepteur' => 'BATCHI Paul', 'telephone_recepteur' => '+242 06',
        ])->assertCreated();

        // Traçabilité : chaque opération d'écriture de l'admin est journalisée
        $actions = JournalAudit::where('utilisateur_id', $admin->id)->pluck('action')->all();
        foreach (['usagers.store', 'dossiers.store', 'dossiers.update', 'dossiers.valider', 'dossiers.pdf', 'dossiers.remise.store'] as $a) {
            $this->assertContains($a, $actions, "Action non journalisée : {$a}");
        }
    }

    public function test_les_operations_des_autres_roles_ne_sont_pas_journalisees_par_le_middleware(): void
    {
        Sanctum::actingAs($this->utilisateur('guichetier'));
        $this->postJson('/api/usagers', ['nom' => 'ITOUA', 'adresse' => 'Talangaï'])->assertCreated();

        $this->assertSame(0, JournalAudit::where('action', 'usagers.store')->where('role', 'guichetier')->count());
    }

    public function test_le_journal_ne_contient_jamais_de_mot_de_passe(): void
    {
        Sanctum::actingAs($this->utilisateur('administrateur'));
        $this->postJson('/api/admin/utilisateurs', [
            'nom' => 'NOUVEL', 'email' => 'nouvel_' . uniqid() . '@test.dgtt', 'password' => 'SecretTres1',
            'role' => 'guichetier', 'guichet_id' => $this->guichet()->id,
        ])->assertCreated();

        $entree = JournalAudit::where('action', 'admin.utilisateurs.store')->latest('id')->first();
        $this->assertNotNull($entree);
        $this->assertStringNotContainsString('SecretTres1', json_encode($entree->donnees));
    }

    /** Correctif de sécurité : les routes admin/* étaient accessibles à tout agent connecté. */
    public function test_les_routes_admin_sont_refusees_aux_autres_roles(): void
    {
        $guichetier = $this->utilisateur('guichetier');
        Sanctum::actingAs($guichetier);

        $this->getJson('/api/admin/utilisateurs')->assertForbidden();
        $this->putJson("/api/admin/utilisateurs/{$guichetier->id}", ['role' => 'superviseur'])->assertForbidden();
        $this->deleteJson("/api/admin/utilisateurs/{$guichetier->id}")->assertForbidden();
        $this->getJson('/api/admin/statistiques')->assertForbidden();
        $this->getJson('/api/admin/guichets')->assertForbidden();
        $this->getJson('/api/admin/journal')->assertForbidden();

        $this->assertSame('guichetier', $guichetier->fresh()->role);
    }

    public function test_les_droits_v1_des_autres_roles_sont_inchanges(): void
    {
        $d = $this->dossierPermis([['B', 'R-1', 'Pool']], 'valide');

        Sanctum::actingAs($this->utilisateur('validateur'));
        $this->postJson("/api/dossiers/{$d->id}/remise", ['type_remise' => 'provisoire'])->assertForbidden();
        $this->get("/api/dossiers/{$d->id}/pdf")->assertForbidden();

        Sanctum::actingAs($this->utilisateur('guichetier'));
        $this->postJson("/api/dossiers/{$d->id}/valider", ['decision' => 'valide'])->assertForbidden();
    }

    public function test_gestion_des_guichets(): void
    {
        Sanctum::actingAs($this->utilisateur('administrateur'));

        $id = $this->postJson('/api/admin/guichets', ['numero' => 'g13', 'libelle' => 'Guichet 13'])
            ->assertCreated()->assertJsonPath('data.numero', 'G13')->json('data.id');

        $this->postJson('/api/admin/guichets', ['numero' => 'G13', 'libelle' => 'Doublon'])->assertStatus(422);

        $this->putJson("/api/admin/guichets/{$id}", ['actif' => false])->assertOk();
        $this->assertFalse(Guichet::find($id)->actif);

        $this->getJson('/api/admin/guichets')->assertOk()->assertJsonFragment(['numero' => 'G13']);
    }
}
