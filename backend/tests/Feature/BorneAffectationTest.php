<?php

namespace Tests\Feature;

use App\Models\Affectation;
use App\Models\Appel;
use App\Models\Borne;
use App\Models\BorneEvenement;
use App\Models\DisponibiliteAgent as D;
use App\Models\Guichet;
use App\Models\HistoriqueDisponibilite;
use App\Models\Preenregistrement as P;
use App\Models\Utilisateur;
use App\Services\AffectationService;
use App\Services\DisponibiliteService;
use App\Services\PreenregistrementService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * V1.2 — Borne d'accueil, disponibilité explicite, affectation Round-Robin,
 * préremplissage, création du dossier officiel et appel par le nom.
 */
class BorneAffectationTest extends TestCase
{
    private string $cle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cle = Str::random(48);
        Borne::create(['nom' => 'Borne test ' . uniqid(), 'cle_hash' => Borne::empreinte($this->cle), 'cle_apercu' => substr($this->cle, -4), 'active' => true]);
        DB::table('rotation_guichets')->where('file', 'enrolement')->update(['dernier_guichet_id' => null]);
        // Isolation : aucun agent hérité de la base de test ne doit être éligible
        D::query()->update(['statut' => D::DECONNECTE, 'derniere_presence_at' => null]);
    }

    // ── Outils ───────────────────────────────────────────────────────────────

    private function guichetNumero(string $numero, string $type = Guichet::TYPE_ENROLEMENT): Guichet
    {
        return Guichet::updateOrCreate(['numero' => $numero], ['libelle' => "Guichet {$numero}", 'type' => $type, 'actif' => true]);
    }

    private function agent(string $numero, ?string $etat = D::DISPONIBLE, string $type = Guichet::TYPE_ENROLEMENT): Utilisateur
    {
        $u = $this->utilisateur('guichetier', $this->guichetNumero($numero, $type));
        $dispo = app(DisponibiliteService::class);
        if ($etat === null) {
            return $u;                      // jamais connecté
        }
        $dispo->connexion($u);              // → CONNECTÉ — NON DISPONIBLE
        match ($etat) {
            D::DISPONIBLE => $dispo->passerDisponible($u),
            D::EN_PAUSE   => $dispo->passerEnPause($u),
            D::OCCUPE     => $dispo->priseEnCharge($u),
            D::DECONNECTE => $dispo->deconnexion($u),
            default       => null,
        };

        return $u;
    }

    private function borne(array $donnees = [])
    {
        return $this->withHeader('X-Borne-Cle', $this->cle)->postJson('/api/borne/preenregistrements', $donnees + [
            'civilite' => 'monsieur', 'nom' => 'Dupont', 'prenom' => 'jean', 'telephone' => '+242 06 123 45 67',
            'adresse' => 'Poto-Poto, Brazzaville', 'service' => 'permis', 'type_demande' => 'nouveau',
        ]);
    }

    private function derniere(): P
    {
        return P::latest('id')->first();
    }

    private function statut(Utilisateur $u): string
    {
        return D::find($u->id)->statut;
    }

    // ── 18. Parcours de la borne ─────────────────────────────────────────────

    public function test_tous_les_parcours_de_la_borne(): void
    {
        $this->agent('G01');
        $parcours = [];
        foreach (['permis', 'carte_grise'] as $service) {
            $parcours[] = ['service' => $service, 'type_demande' => 'nouveau'];
            foreach (['deterioration', 'perte', 'vol'] as $motif) {
                $parcours[] = ['service' => $service, 'type_demande' => 'duplicata', 'motif_duplicata' => $motif];
            }
            $parcours[] = ['service' => $service, 'type_demande' => 'duplicata', 'motif_duplicata' => 'autre', 'motif_precision' => 'Permis abîmé par l\'eau'];
        }
        foreach ($parcours as $p) {
            $r = $this->borne($p)->assertCreated()->assertJsonPath('statut', 'affectee')->assertJsonPath('guichet.numero', 'G01');
            // Aucun ticket, aucune référence technique renvoyée à la borne
            $this->assertSame(['statut', 'guichet'], array_keys($r->json()));
            $d = $this->derniere();
            $this->assertSame($p['service'], $d->service);
            $this->assertSame($p['motif_duplicata'] ?? null, $d->motif_duplicata);
        }
        $this->assertSame('DUPONT', $this->derniere()->nom);
        $this->assertSame('Autre : Permis abîmé par l\'eau', $this->derniere()->motifTexte());
    }

    public function test_motif_autre_exige_une_precision_et_nouveau_refuse_un_motif(): void
    {
        $this->borne(['type_demande' => 'duplicata', 'motif_duplicata' => 'autre'])->assertStatus(422)->assertJsonValidationErrors('motif_precision');
        $this->borne(['type_demande' => 'duplicata'])->assertStatus(422)->assertJsonValidationErrors('motif_duplicata');
        $this->borne(['type_demande' => 'nouveau', 'motif_duplicata' => 'perte'])->assertStatus(422);
        $this->borne(['civilite' => 'docteur'])->assertStatus(422);
        $this->assertSame(0, P::count());
    }

    public function test_borne_sans_cle_valide_refusee(): void
    {
        $this->postJson('/api/borne/preenregistrements', [])->assertUnauthorized();
        $this->withHeader('X-Borne-Cle', Str::random(48))->getJson('/api/borne/configuration')->assertUnauthorized();
        Borne::query()->update(['revoquee_at' => now()]);
        $this->borne()->assertUnauthorized();
    }

    public function test_demande_information_orientee_vers_g07_sans_rotation(): void
    {
        $this->guichetNumero('G07', Guichet::TYPE_INFORMATION);
        $this->withHeader('X-Borne-Cle', $this->cle)->postJson('/api/borne/information')
            ->assertOk()->assertJsonPath('guichet.numero', 'G07');
        $this->assertSame(1, BorneEvenement::where('type', 'information')->count());
        $this->assertSame(0, P::count());
    }

    public function test_g07_exclu_de_la_rotation_meme_disponible(): void
    {
        $this->agent('G07', D::DISPONIBLE, Guichet::TYPE_INFORMATION);
        $this->borne()->assertCreated()->assertJsonPath('statut', 'en_attente')->assertJsonPath('guichet', null);
        $this->assertSame(P::EN_ATTENTE, $this->derniere()->statut);
    }

    // ── 19. Connexion ≠ disponibilité ────────────────────────────────────────

    public function test_la_connexion_ne_rend_jamais_disponible(): void
    {
        $u = $this->agent('G01', null);
        $this->postJson('/api/auth/login', ['email' => $u->email, 'password' => 'password1'])->assertOk();
        $this->assertSame(D::CONNECTE_NON_DISPONIBLE, $this->statut($u));

        $this->borne()->assertJsonPath('statut', 'en_attente');
        $this->assertNull($this->derniere()->guichet_id, 'Un agent connecté non disponible ne reçoit rien');
    }

    public function test_passer_disponible_rend_eligible_et_affecte_la_file(): void
    {
        $u = $this->agent('G01', D::CONNECTE_NON_DISPONIBLE);
        $this->borne()->assertJsonPath('statut', 'en_attente');

        Sanctum::actingAs($u);
        $this->postJson('/api/disponibilite/disponible')->assertOk()->assertJsonPath('statut', D::DISPONIBLE);

        $p = $this->derniere();
        $this->assertSame(P::AFFECTEE, $p->statut, 'La demande en attente est affectée dès l\'activation');
        $this->assertSame($u->id, $p->agent_id);
        $this->assertTrue(HistoriqueDisponibilite::where('utilisateur_id', $u->id)->where('nouveau_statut', D::DISPONIBLE)->where('origine', 'agent')->exists());
    }

    public function test_pause_et_fin_de_disponibilite_excluent_l_agent(): void
    {
        $a = $this->agent('G01');
        $b = $this->agent('G03');
        Sanctum::actingAs($a);
        $this->postJson('/api/disponibilite/pause', ['motif' => 'Réunion'])->assertOk()->assertJsonPath('statut', D::EN_PAUSE);
        Sanctum::actingAs($b);
        $this->postJson('/api/disponibilite/terminer')->assertOk()->assertJsonPath('statut', D::CONNECTE_NON_DISPONIBLE);

        $this->borne()->assertJsonPath('statut', 'en_attente');
    }

    public function test_deconnexion_reconnexion_exige_une_nouvelle_activation(): void
    {
        $u = $this->agent('G01');
        $jeton = $this->postJson('/api/auth/login', ['email' => $u->email, 'password' => 'password1'])->json('token');
        $this->assertSame(D::CONNECTE_NON_DISPONIBLE, $this->statut($u), 'Une reconnexion ne réactive pas la disponibilité');

        app(DisponibiliteService::class)->passerDisponible($u);
        $this->withToken($jeton)->postJson('/api/auth/logout')->assertOk();
        $this->assertSame(D::DECONNECTE, $this->statut($u));

        $this->postJson('/api/auth/login', ['email' => $u->email, 'password' => 'password1'])->assertOk();
        $this->assertSame(D::CONNECTE_NON_DISPONIBLE, $this->statut($u));
    }

    public function test_presence_expiree_exclut_puis_deconnecte(): void
    {
        $u = $this->agent('G01');
        $this->travel(5)->minutes();

        // Exclu dès que la présence est périmée, même avant la tâche planifiée
        $this->assertTrue(app(AffectationService::class)->guichetsEligibles()->isEmpty());

        $this->artisan('dgtt:presence:expirer')->assertSuccessful();
        $this->assertSame(D::DECONNECTE, $this->statut($u));
        $this->assertTrue(HistoriqueDisponibilite::where('utilisateur_id', $u->id)->where('origine', 'presence_expiree')->exists());

        // Le heartbeat revient : connecté, mais PAS disponible
        Sanctum::actingAs($u);
        $this->postJson('/api/presence')->assertOk()->assertJsonPath('statut', D::CONNECTE_NON_DISPONIBLE);
    }

    public function test_heartbeat_n_active_jamais_la_disponibilite(): void
    {
        $u = $this->agent('G01', D::CONNECTE_NON_DISPONIBLE);
        Sanctum::actingAs($u);
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/presence')->assertOk()->assertJsonPath('statut', D::CONNECTE_NON_DISPONIBLE);
        }
    }

    public function test_occupe_exclu_et_fin_de_traitement_sans_retour_automatique(): void
    {
        $u = $this->agent('G01');
        $this->borne();
        $p = $this->derniere();
        Sanctum::actingAs($u);
        $this->postJson("/api/preenregistrements/{$p->id}/prendre-en-charge")->assertOk()->assertJsonPath('data.statut', P::EN_COURS);
        $this->assertSame(D::OCCUPE, $this->statut($u));

        $this->borne()->assertJsonPath('statut', 'en_attente');   // agent occupé : exclu

        $this->creerDossier($p)->assertCreated();
        $this->assertSame(D::CONNECTE_NON_DISPONIBLE, $this->statut($u), 'Pas de retour automatique en DISPONIBLE');
        $this->assertSame(P::EN_ATTENTE, $this->derniere()->statut);
    }

    public function test_sans_guichet_actif_ou_compte_suspendu_aucune_affectation(): void
    {
        $sans = $this->utilisateur('guichetier');
        $sans->forceFill(['guichet_id' => null])->save();
        app(DisponibiliteService::class)->connexion($sans);
        Sanctum::actingAs($sans);
        $this->postJson('/api/disponibilite/disponible')->assertStatus(422);

        $inactif = $this->agent('G03');
        Guichet::where('numero', 'G03')->update(['actif' => false]);
        $suspendu = $this->agent('G04');
        $suspendu->forceFill(['actif' => false])->save();

        $this->borne()->assertJsonPath('statut', 'en_attente');
        Guichet::where('numero', 'G03')->update(['actif' => true]);
    }

    // ── 20. Affectation ──────────────────────────────────────────────────────

    public function test_round_robin_uniquement_entre_les_guichets_eligibles(): void
    {
        $this->agent('G01');
        $this->agent('G02', D::OCCUPE);
        $this->agent('G03');
        $this->agent('G04', D::DECONNECTE);
        $this->agent('G05', D::EN_PAUSE);
        $this->agent('G06', D::CONNECTE_NON_DISPONIBLE);
        $this->agent('G07', D::DISPONIBLE, Guichet::TYPE_INFORMATION);
        $this->agent('G08');

        $ordre = [];
        for ($i = 0; $i < 6; $i++) {
            $ordre[] = $this->borne()->json('guichet.numero');
        }
        $this->assertSame(['G01', 'G03', 'G08', 'G01', 'G03', 'G08'], $ordre);
    }

    public function test_aucun_agent_disponible_puis_affectation_automatique(): void
    {
        $this->borne()->assertJsonPath('statut', 'en_attente');
        $this->borne()->assertJsonPath('statut', 'en_attente');
        $this->assertSame(2, P::where('statut', P::EN_ATTENTE)->count());

        $this->agent('G01');   // passe DISPONIBLE → la file est traitée
        $this->assertSame(0, P::where('statut', P::EN_ATTENTE)->count());
        $this->assertSame(2, P::where('statut', P::AFFECTEE)->count());
    }

    public function test_une_demande_n_est_jamais_affectee_deux_fois(): void
    {
        $this->agent('G01');
        $this->agent('G03');
        $this->borne();
        $p = $this->derniere();
        $this->assertNull(app(AffectationService::class)->affecter($p), 'Une demande déjà affectée n\'est pas réaffectée');
        $this->assertSame(1, Affectation::where('preenregistrement_id', $p->id)->whereNull('fin_at')->count());
    }

    public function test_deconnexion_apres_affectation_puis_reaffectation_controlee(): void
    {
        $a = $this->agent('G01');
        $this->borne();
        $p = $this->derniere();
        app(DisponibiliteService::class)->deconnexion($a);
        $p->refresh();
        $this->assertSame(P::AFFECTEE, $p->statut, 'La demande est conservée');
        $this->assertTrue($p->a_reaffecter, 'Le superviseur est invité à décider');

        $b = $this->agent('G03');
        Sanctum::actingAs($this->utilisateur('superviseur'));
        $this->postJson("/api/preenregistrements/{$p->id}/reaffecter", ['guichet_id' => $b->guichet_id])->assertStatus(422); // motif obligatoire
        $this->postJson("/api/preenregistrements/{$p->id}/reaffecter", ['guichet_id' => $b->guichet_id, 'motif' => 'Agent G01 absent'])->assertOk()
            ->assertJsonPath('data.guichet.numero', 'G03');

        $hist = Affectation::where('preenregistrement_id', $p->id)->orderBy('id')->get();
        $this->assertCount(2, $hist, 'Historique de l\'affectation initiale conservé');
        $this->assertNotNull($hist[0]->fin_at);
        $this->assertNull($hist[1]->fin_at);
        $this->assertSame('reaffectation', $hist[1]->mode);
    }

    public function test_pause_apres_affectation_maintien_decide_par_le_superviseur(): void
    {
        $a = $this->agent('G01');
        $this->borne();
        $p = $this->derniere();
        app(DisponibiliteService::class)->passerEnPause($a);
        $this->assertTrue($p->fresh()->a_reaffecter);

        $sup = $this->utilisateur('superviseur');
        Sanctum::actingAs($sup);
        $this->postJson("/api/preenregistrements/{$p->id}/maintenir", ['motif' => 'Retour dans 5 minutes'])->assertOk();
        $p->refresh();
        $this->assertFalse($p->a_reaffecter);
        $this->assertSame($a->id, $p->agent_id);
        $this->assertTrue($p->evenements()->where('evenement', 'maintien_affectation')->where('auteur_id', $sup->id)->exists());
    }

    // ── 21. Récupération et préremplissage ───────────────────────────────────

    public function test_un_agent_ne_voit_que_les_demandes_de_son_guichet(): void
    {
        $a = $this->agent('G01');
        $this->borne();
        $p = $this->derniere();
        $autre = $this->agent('G03', D::CONNECTE_NON_DISPONIBLE);

        Sanctum::actingAs($autre);
        $this->getJson("/api/preenregistrements/{$p->id}")->assertForbidden();
        $this->postJson("/api/preenregistrements/{$p->id}/prendre-en-charge")->assertForbidden();
        $this->postJson("/api/preenregistrements/{$p->id}/appeler")->assertForbidden();
        $this->assertSame(0, collect($this->getJson('/api/preenregistrements')->json('data'))->count());

        Sanctum::actingAs($a);
        $this->getJson('/api/preenregistrements')->assertOk()->assertJsonPath('data.0.id', $p->id);

        Sanctum::actingAs($this->utilisateur('appelant'));
        $this->getJson('/api/preenregistrements')->assertForbidden();
    }

    public function test_preremplissage_et_fiche_usager_existante_proposee(): void
    {
        $existant = \App\Models\Usager::create(['nom' => 'DUPONT', 'prenom' => 'Jean', 'telephone' => '06 123 45 67', 'numero_cni' => 'CNI-1']);
        $u = $this->agent('G01');
        $this->borne(['type_demande' => 'duplicata', 'motif_duplicata' => 'perte']);
        $p = $this->derniere();

        Sanctum::actingAs($u);
        $r = $this->getJson("/api/preenregistrements/{$p->id}")->assertOk();
        $r->assertJsonPath('data.nom', 'DUPONT')->assertJsonPath('data.prenom', 'Jean')
            ->assertJsonPath('data.telephone', '+242 06 123 45 67')->assertJsonPath('data.adresse', 'Poto-Poto, Brazzaville')
            ->assertJsonPath('data.type_service', 'permis_duplicata')->assertJsonPath('data.motif_texte', 'Perte');
        $this->assertContains($existant->id, collect($r->json('data.usagers_correspondants'))->pluck('id')->all());
    }

    public function test_creation_du_dossier_officiel_liee_et_sans_double(): void
    {
        $u = $this->agent('G01');
        $this->borne();
        $p = $this->derniere();
        Sanctum::actingAs($u);
        $this->postJson("/api/preenregistrements/{$p->id}/prendre-en-charge")->assertOk();

        $dossierId = $this->creerDossier($p)->assertCreated()->json('data.id');
        $p->refresh();
        $this->assertSame(P::TRAITEE, $p->statut);
        $this->assertSame($dossierId, $p->dossier_id);
        $this->assertSame($u->id, $p->traitee_par);
        $this->assertNotNull($p->traitee_at);

        $avant = \App\Models\Dossier::count();
        $this->creerDossier($p)->assertStatus(409);
        $this->assertSame($avant, \App\Models\Dossier::count(), 'Aucun second dossier (transaction annulée)');

        $this->assertSame(P::TRAITEE, $p->fresh()->statut);
    }

    public function test_type_de_dossier_incoherent_refuse(): void
    {
        $u = $this->agent('G01');
        $this->borne(['service' => 'carte_grise']);
        $p = $this->derniere();
        Sanctum::actingAs($u);
        $avant = \App\Models\Dossier::count();
        $this->creerDossier($p)->assertStatus(422);   // dossier permis pour une demande carte grise
        $this->assertSame($avant, \App\Models\Dossier::count());
    }

    // ── 22. Appel par le nom ─────────────────────────────────────────────────

    public function test_appel_par_le_nom_repete_et_diffuse_sans_numero(): void
    {
        $u = $this->agent('G01');
        $this->borne(['civilite' => 'madame', 'nom' => 'Mouanda', 'prenom' => 'grâce']);
        $p = $this->derniere();
        Sanctum::actingAs($u);

        $this->postJson("/api/preenregistrements/{$p->id}/appeler")->assertOk()->assertJsonPath('appel.guichet', 'Guichet G01');
        $this->postJson("/api/preenregistrements/{$p->id}/appeler")->assertOk();
        $p->refresh();
        $this->assertSame(2, $p->nb_appels);
        $this->assertSame(P::APPELEE, $p->statut);
        $this->assertSame(2, Appel::where('preenregistrement_id', $p->id)->whereNull('dossier_id')->count());

        $ecran = collect($this->getJson('/api/display/queue/recent')->json('data'))->firstWhere('cle', "pre-{$p->id}");
        $this->assertNotNull($ecran);
        $this->assertSame('', $ecran['numero'], 'Aucun numéro affiché');
        $this->assertSame('Madame Grâce MOUANDA', $ecran['annonce']);
        $this->assertSame('Guichet G01', $ecran['guichet']);

        $this->getJson("/api/preenregistrements/{$p->id}/appels")->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_appel_pendant_l_enrolement_garde_la_demande_en_cours(): void
    {
        $u = $this->agent('G01');
        $this->borne();
        $p = $this->derniere();
        Sanctum::actingAs($u);
        $this->postJson("/api/preenregistrements/{$p->id}/prendre-en-charge")->assertOk();
        $this->postJson("/api/preenregistrements/{$p->id}/appeler")->assertOk();
        $this->assertSame(P::EN_COURS, $p->fresh()->statut);
        $this->assertSame(D::OCCUPE, $this->statut($u));
    }

    public function test_demande_traitee_ou_annulee_non_appelable_et_historique_conserve(): void
    {
        $u = $this->agent('G01');
        $this->borne();
        $p = $this->derniere();
        Sanctum::actingAs($u);
        $this->postJson("/api/preenregistrements/{$p->id}/cloturer", ['statut' => 'annulee', 'motif' => 'Usager reparti'])->assertOk();
        $this->postJson("/api/preenregistrements/{$p->id}/appeler")->assertStatus(409);
        $this->postJson("/api/preenregistrements/{$p->id}/prendre-en-charge")->assertStatus(409);

        $evts = $p->evenements()->pluck('evenement')->all();
        $this->assertSame(['creation', 'affectation', 'annulation'], $evts);
        $this->assertSame(1, P::whereKey($p->id)->count(), 'Jamais de suppression physique');
    }

    public function test_les_historiques_sont_en_ajout_seul(): void
    {
        $u = $this->agent('G01');
        foreach (['historique_disponibilites', 'preenregistrement_evenements'] as $table) {
            if ($table === 'preenregistrement_evenements') {
                $this->borne();
            }
            try {
                DB::transaction(fn () => DB::table($table)->delete());
                $this->fail("Suppression acceptée sur {$table}");
            } catch (\Illuminate\Database\QueryException $e) {
                $this->assertStringContainsString('ajout seul', $e->getMessage());
            }
        }
    }

    public function test_supervision_distingue_connexion_et_disponibilite(): void
    {
        $this->agent('G01');
        $this->agent('G03', D::CONNECTE_NON_DISPONIBLE);
        Sanctum::actingAs($this->utilisateur('superviseur'));
        $r = $this->getJson('/api/supervision/guichets')->assertOk();
        $g01 = collect($r->json('data'))->firstWhere('numero', 'G01');
        $g03 = collect($r->json('data'))->firstWhere('numero', 'G03');
        $this->assertTrue($g01['eligible']);
        $this->assertFalse($g03['eligible']);
        $agentG03 = collect($g03['agents'])->firstWhere('statut', D::CONNECTE_NON_DISPONIBLE);
        $this->assertSame('connecte', $agentG03['connexion']);

        Sanctum::actingAs($this->utilisateur('guichetier'));
        $this->getJson('/api/supervision/guichets')->assertForbidden();
    }

    public function test_intervention_du_superviseur_tracee_et_jamais_vers_disponible(): void
    {
        $a = $this->agent('G01');
        $sup = $this->utilisateur('superviseur');
        Sanctum::actingAs($sup);
        $this->postJson("/api/supervision/agents/{$a->id}/statut", ['statut' => 'disponible', 'motif' => 'Test'])->assertStatus(422);
        $this->postJson("/api/supervision/agents/{$a->id}/statut", ['statut' => 'en_pause', 'motif' => 'Agent appelé en réunion'])->assertOk();
        $this->assertSame(D::EN_PAUSE, $this->statut($a));
        $h = HistoriqueDisponibilite::where('utilisateur_id', $a->id)->latest('id')->first();
        $this->assertSame('administrateur', $h->origine);
        $this->assertSame($sup->id, $h->auteur_id);
        $this->assertTrue(\App\Models\JournalAudit::where('action', 'supervision.statut_agent')->exists());
    }

    // ── 15. Tableau de bord et administration des bornes ────────────────────

    public function test_tableau_de_bord_calcule_sur_les_donnees_reelles_et_exporte(): void
    {
        $u = $this->agent('G01');
        $this->borne();
        $this->borne(['service' => 'carte_grise', 'type_demande' => 'duplicata', 'motif_duplicata' => 'vol']);
        $p = P::where('service', 'permis')->latest('id')->first();
        Sanctum::actingAs($u);
        $this->postJson("/api/preenregistrements/{$p->id}/prendre-en-charge")->assertOk();
        $this->creerDossier($p)->assertCreated();
        $this->guichetNumero('G07', Guichet::TYPE_INFORMATION);
        $this->withHeader('X-Borne-Cle', $this->cle)->postJson('/api/borne/information')->assertOk();

        Sanctum::actingAs($this->utilisateur('superviseur'));
        $r = $this->getJson('/api/supervision/statistiques')->assertOk();
        $r->assertJsonPath('data.indicateurs.total', 2)
            ->assertJsonPath('data.indicateurs.permis_nouveau', 1)
            ->assertJsonPath('data.indicateurs.carte_grise_duplicata', 1)
            ->assertJsonPath('data.indicateurs.traitees', 1)
            ->assertJsonPath('data.indicateurs.affectees', 1)
            ->assertJsonPath('data.indicateurs.demandes_information', 1);
        $this->assertNotNull($r->json('data.indicateurs.temps_moyen_traitement_min'));
        $this->getJson('/api/supervision/statistiques?service=carte_grise')->assertJsonPath('data.indicateurs.total', 1);

        $x = $this->get('/api/supervision/statistiques/export?format=xlsx')->assertOk();
        $this->assertStringStartsWith('PK', $x->streamedContent() ?: file_get_contents($x->baseResponse->getFile()->getPathname()));
        $this->get('/api/supervision/statistiques/export?format=pdf')->assertOk()->assertHeader('content-type', 'application/pdf');

        Sanctum::actingAs($this->utilisateur('guichetier'));
        $this->getJson('/api/supervision/statistiques')->assertForbidden();
    }

    public function test_administration_des_bornes_cle_affichee_une_fois_et_revocation(): void
    {
        Sanctum::actingAs($this->utilisateur('administrateur'));
        $cle = $this->postJson('/api/admin/bornes', ['nom' => 'Hall principal'])->assertCreated()->json('data.cle');
        $this->assertSame(48, strlen($cle));
        $liste = $this->getJson('/api/admin/bornes')->assertOk()->json('data');
        $this->assertStringNotContainsString($cle, json_encode($liste), "La clé n'est jamais réaffichée");
        $this->assertSame(Borne::empreinte($cle), Borne::where('nom', 'Hall principal')->value('cle_hash'));

        $this->withHeader('X-Borne-Cle', $cle)->getJson('/api/borne/configuration')->assertOk()->assertJsonPath('borne', 'Hall principal');
        $id = Borne::where('nom', 'Hall principal')->value('id');
        $this->deleteJson("/api/admin/bornes/{$id}")->assertOk();
        $this->withHeader('X-Borne-Cle', $cle)->getJson('/api/borne/configuration')->assertUnauthorized();

        Sanctum::actingAs($this->utilisateur('superviseur'));
        $this->getJson('/api/admin/bornes')->assertForbidden();
    }

    // ── Outil : création du dossier officiel depuis la demande ──────────────

    private function creerDossier(P $p)
    {
        $usager = \App\Models\Usager::create(['nom' => $p->nom, 'prenom' => $p->prenom, 'telephone' => $p->telephone, 'adresse' => $p->adresse]);

        return $this->postJson('/api/dossiers', [
            'usager_id' => $usager->id,
            'type_service' => 'permis_nouveau',
            'preenregistrement_id' => $p->id,
            'permis' => ['categories' => [['categorie' => 'B', 'numero_permis' => 'BRN-' . uniqid(), 'date_obtention' => '2020-02-02', 'departement' => 'Pool']]],
        ]);
    }
}
