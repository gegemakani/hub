<?php

namespace Tests\Feature;

use App\Models\JournalAudit;
use App\Models\Reouverture;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * V1.2 — Tests de sécurité : authentification, sessions, droits par rôle,
 * pièces justificatives, journal d'audit, synthèse vocale, injection.
 *
 * Remarque : la vérification CSRF (419) est désactivée par Laravel pendant les
 * tests unitaires ; elle est vérifiée de bout en bout (voir rapport de recette).
 */
class SecuriteTest extends TestCase
{
    private function connexion(string $email, string $motDePasse, string $ip = '10.1.1.1')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/auth/login', ['email' => $email, 'password' => $motDePasse]);
    }

    // ── Authentification ────────────────────────────────────────────────────

    public function test_connexion_echec_et_succes_sont_journalises_sans_mot_de_passe(): void
    {
        $agent = $this->utilisateur('guichetier');

        $this->connexion($agent->email, 'mauvais-mdp-123')->assertUnauthorized();
        $this->connexion($agent->email, 'password1')->assertOk();

        $echec = JournalAudit::where('action', 'auth.echec_connexion')->latest('id')->first();
        $this->assertNotNull($echec);
        $this->assertSame('10.1.1.1', $echec->ip);
        $this->assertStringNotContainsString('mauvais-mdp-123', json_encode($echec->toArray()));

        $this->assertTrue(JournalAudit::where('action', 'auth.connexion')->where('utilisateur_id', $agent->id)->exists());
        $this->assertStringNotContainsString('password1', JournalAudit::where('utilisateur_id', $agent->id)->get()->toJson());
    }

    public function test_blocage_apres_cinq_echecs_depuis_le_meme_poste(): void
    {
        $agent = $this->utilisateur('guichetier');

        for ($i = 0; $i < 5; $i++) {
            $this->connexion($agent->email, 'faux-' . $i)->assertUnauthorized();
        }
        // Même le bon mot de passe est refusé pendant le blocage
        $this->connexion($agent->email, 'password1')->assertStatus(429);
        $this->assertTrue(JournalAudit::where('action', 'auth.blocage')->exists());
    }

    public function test_blocage_du_compte_meme_en_changeant_d_adresse_ip(): void
    {
        $agent = $this->utilisateur('guichetier');

        for ($i = 0; $i < 10; $i++) {
            $this->connexion($agent->email, 'faux-mdp-x', "10.2.0.{$i}")->assertUnauthorized();
        }
        $this->connexion($agent->email, 'password1', '10.2.9.9')->assertStatus(429);
    }

    public function test_session_unique_la_nouvelle_connexion_revoque_l_ancienne(): void
    {
        $agent = $this->utilisateur('validateur');

        $premier = $this->connexion($agent->email, 'password1')->assertOk()->json('token');
        $second = $this->connexion($agent->email, 'password1')->assertOk()->json('token');

        $this->assertNull(PersonalAccessToken::findToken($premier), 'Le premier jeton doit être révoqué');
        $this->assertNotNull(PersonalAccessToken::findToken($second));
        $this->assertSame(1, $agent->tokens()->count());
    }

    public function test_le_jeton_expire_selon_la_duree_de_session(): void
    {
        $agent = $this->utilisateur('validateur');
        $jeton = $this->connexion($agent->email, 'password1')->json('token');

        $expiration = PersonalAccessToken::findToken($jeton)->expires_at;
        $this->assertNotNull($expiration, 'Un jeton sans expiration ne doit plus être émis');
        $this->assertTrue($expiration->lte(now()->addMinutes((int) config('session.lifetime') + 1)));
    }

    public function test_mode_spa_cookie_ne_renvoie_aucun_jeton(): void
    {
        config(['sanctum.stateful' => ['localhost:3000']]);
        $agent = $this->utilisateur('superviseur');

        $reponse = $this->withHeaders(['Referer' => 'http://localhost:3000/login', 'Origin' => 'http://localhost:3000'])
            ->postJson('/api/auth/login', ['email' => $agent->email, 'password' => 'password1'])
            ->assertOk();

        $reponse->assertJsonMissingPath('token');
        $this->assertSame(0, $agent->tokens()->count(), 'Aucun jeton ne doit être créé en mode cookie');
        $this->assertTrue(JournalAudit::where('action', 'auth.connexion')->where('utilisateur_id', $agent->id)->exists());
    }

    public function test_compte_desactive_rejete_meme_avec_un_jeton_valide(): void
    {
        $agent = $this->utilisateur('guichetier');
        $jeton = $this->connexion($agent->email, 'password1')->json('token');

        $agent->forceFill(['actif' => false])->save();

        $this->withToken($jeton)->getJson('/api/auth/me')->assertUnauthorized();
        $this->assertSame(0, $agent->tokens()->count(), 'Les jetons du compte désactivé doivent être révoqués');
        $this->assertTrue(JournalAudit::where('action', 'auth.compte_inactif_rejete')->exists());
    }

    public function test_desactivation_par_l_administrateur_revoque_les_sessions(): void
    {
        $agent = $this->utilisateur('guichetier');
        $this->connexion($agent->email, 'password1')->assertOk();
        $this->assertSame(1, $agent->tokens()->count());

        Sanctum::actingAs($this->utilisateur('administrateur'));
        $this->putJson("/api/admin/utilisateurs/{$agent->id}", ['actif' => false])->assertOk();

        $this->assertSame(0, $agent->tokens()->count());
    }

    public function test_changement_de_role_par_l_administrateur_revoque_les_sessions(): void
    {
        $agent = $this->utilisateur('guichetier');
        $this->connexion($agent->email, 'password1')->assertOk();

        Sanctum::actingAs($this->utilisateur('administrateur'));
        $this->putJson("/api/admin/utilisateurs/{$agent->id}", ['role' => 'validateur'])->assertOk();

        $this->assertSame(0, $agent->tokens()->count());
    }

    public function test_deconnexion_revoque_le_jeton(): void
    {
        $agent = $this->utilisateur('guichetier');
        $jeton = $this->connexion($agent->email, 'password1')->json('token');

        $this->withToken($jeton)->postJson('/api/auth/logout')->assertOk();
        $this->assertNull(PersonalAccessToken::findToken($jeton));
        $this->assertTrue(JournalAudit::where('action', 'auth.deconnexion')->where('utilisateur_id', $agent->id)->exists());
    }

    // ── Droits par rôle (contrôle côté serveur) ─────────────────────────────

    public function test_l_appelant_n_accede_ni_aux_usagers_ni_aux_dossiers(): void
    {
        $dossier = $this->dossierPermis([['B', 'APP-1', 'Pool']], 'valide');
        $appelant = $this->utilisateur('appelant');
        Sanctum::actingAs($appelant);

        $this->getJson('/api/usagers')->assertForbidden();
        $this->getJson("/api/usagers/{$dossier->usager_id}")->assertForbidden();
        $this->getJson('/api/dossiers')->assertForbidden();
        $this->getJson("/api/dossiers/{$dossier->id}")->assertForbidden();
        $this->get("/api/dossiers/{$dossier->id}/pdf")->assertForbidden();

        // Sa fonction propre reste disponible
        $this->getJson('/api/file-appel')->assertOk();

        $this->assertTrue(
            JournalAudit::where('utilisateur_id', $appelant->id)->where('action', 'like', 'acces_refuse:%')->exists(),
            'Les accès refusés doivent être journalisés'
        );
    }

    public function test_les_cinq_roles_existent_toujours(): void
    {
        foreach (['administrateur', 'guichetier', 'validateur', 'superviseur', 'appelant'] as $role) {
            Sanctum::actingAs($this->utilisateur($role));
            $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('role', $role);
        }
    }

    public function test_consultation_d_une_fiche_usager_est_journalisee_pour_tous_les_roles(): void
    {
        $validateur = $this->utilisateur('validateur');
        $usager = $this->usager('NGOMA');
        Sanctum::actingAs($validateur);

        $this->getJson("/api/usagers/{$usager->id}")->assertOk();

        $entree = JournalAudit::where('utilisateur_id', $validateur->id)->where('action', 'usagers.show')->first();
        $this->assertNotNull($entree);
        $this->assertSame($usager->id, (int) $entree->cible_id);
        $this->assertSame(200, (int) $entree->statut_http);
    }

    // ── Pièces justificatives (stockage privé) ──────────────────────────────

    private function reouvertureAvecPreuve(): array
    {
        Storage::fake('local');
        Storage::fake('public');
        $guichetier = $this->utilisateur('guichetier');
        $dossier = $this->dossierPermis([['B', 'PRV-1', 'Pool']], 'valide', $guichetier);
        $chemin = UploadedFile::fake()->image('preuve.jpg')->store('preuves', 'local');

        $reouverture = Reouverture::create([
            'dossier_id'       => $dossier->id,
            'superviseur_id'   => $this->utilisateur('superviseur')->id,
            'raison'           => 'Test de sécurité',
            'preuve_image'     => $chemin,
            'preuve_disque'    => 'local',
            'date_reouverture' => now(),
        ]);

        return [$dossier, $reouverture, $guichetier, $chemin];
    }

    public function test_la_preuve_n_est_pas_publique_et_exige_une_authentification(): void
    {
        [$dossier, $reouverture, , $chemin] = $this->reouvertureAvecPreuve();

        Storage::disk('public')->assertMissing($chemin);
        $this->getJson("/api/dossiers/{$dossier->id}/reouvertures/{$reouverture->id}/preuve")->assertUnauthorized();
    }

    public function test_la_consultation_d_une_preuve_est_autorisee_et_journalisee(): void
    {
        [$dossier, $reouverture] = $this->reouvertureAvecPreuve();
        $superviseur = $this->utilisateur('superviseur');
        Sanctum::actingAs($superviseur);

        $reponse = $this->get("/api/dossiers/{$dossier->id}/reouvertures/{$reouverture->id}/preuve")->assertOk();
        $this->assertStringContainsString('no-store', (string) $reponse->headers->get('Cache-Control'));
        $this->assertSame('nosniff', $reponse->headers->get('X-Content-Type-Options'));

        $this->assertTrue(JournalAudit::where('utilisateur_id', $superviseur->id)
            ->where('action', 'dossiers.reouvertures.preuve')->exists());
    }

    public function test_la_preuve_est_refusee_aux_roles_non_autorises(): void
    {
        [$dossier, $reouverture] = $this->reouvertureAvecPreuve();

        Sanctum::actingAs($this->utilisateur('appelant'));
        $this->get("/api/dossiers/{$dossier->id}/reouvertures/{$reouverture->id}/preuve")->assertForbidden();

        // Un guichetier ne voit que les pièces de ses propres dossiers
        Sanctum::actingAs($this->utilisateur('guichetier'));
        $this->get("/api/dossiers/{$dossier->id}/reouvertures/{$reouverture->id}/preuve")->assertForbidden();
    }

    public function test_la_preuve_d_un_autre_dossier_est_introuvable(): void
    {
        [, $reouverture] = $this->reouvertureAvecPreuve();
        $autre = $this->dossierPermis([['B', 'PRV-2', 'Pool']], 'valide');
        Sanctum::actingAs($this->utilisateur('superviseur'));

        $this->get("/api/dossiers/{$autre->id}/reouvertures/{$reouverture->id}/preuve")->assertNotFound();
    }

    // ── Journal d'audit inaltérable ─────────────────────────────────────────

    public function test_le_journal_d_audit_refuse_modification_et_suppression(): void
    {
        $entree = JournalAudit::create(['action' => 'test.inalterable', 'ip' => '127.0.0.1']);

        foreach ([
            fn () => DB::table('journal_audit')->where('id', $entree->id)->update(['action' => 'falsifie']),
            fn () => DB::table('journal_audit')->where('id', $entree->id)->delete(),
            fn () => DB::statement('TRUNCATE journal_audit'),
        ] as $operation) {
            try {
                DB::transaction($operation); // point de sauvegarde : l'échec n'annule pas le test
                $this->fail('Opération interdite acceptée sur le journal d\'audit');
            } catch (QueryException $e) {
                $this->assertStringContainsString('journal', strtolower($e->getMessage()));
            }
        }

        $this->assertSame('test.inalterable', JournalAudit::find($entree->id)->action);
    }

    // ── Synthèse vocale locale ──────────────────────────────────────────────

    public function test_la_synthese_vocale_n_envoie_rien_a_un_service_externe_par_defaut(): void
    {
        config(['tts.fournisseur' => 'local']);
        Http::preventStrayRequests();
        Http::fake();

        $statut = $this->get('/api/tts?text=' . urlencode('Ticket A 12, guichet 3'))->status();

        $this->assertContains($statut, [200, 503], 'Le moteur local répond ou se déclare indisponible');
        Http::assertNothingSent();
    }

    public function test_la_synthese_vocale_valide_le_texte(): void
    {
        $this->get('/api/tts')->assertStatus(400);
        $this->get('/api/tts?text=' . str_repeat('a', 301))->assertStatus(400);
    }

    // ── Injection ───────────────────────────────────────────────────────────

    public function test_la_recherche_resiste_a_l_injection_sql(): void
    {
        $this->usager('KIMBEMBE');
        Sanctum::actingAs($this->utilisateur('superviseur'));

        foreach (["' OR 1=1 --", "%'; DROP TABLE usagers; --", "\\' UNION SELECT password FROM utilisateurs --"] as $charge) {
            $this->getJson('/api/usagers?search=' . urlencode($charge))->assertOk()->assertJsonCount(0, 'data');
            $this->getJson('/api/dossiers?search=' . urlencode($charge))->assertOk();
        }

        $this->assertTrue(DB::getSchemaBuilder()->hasTable('usagers'));
    }
}
