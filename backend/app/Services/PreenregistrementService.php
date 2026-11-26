<?php

namespace App\Services;

use App\Events\PreenregistrementMisAJour;
use App\Events\TicketCalled;
use App\Models\Appel;
use App\Models\Borne;
use App\Models\Dossier;
use App\Models\Preenregistrement as P;
use App\Models\Utilisateur;
use App\Support\Diffusion;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * V1.2 — Cycle de vie des demandes préenregistrées.
 *
 *   EN_ATTENTE_AFFECTATION → AFFECTÉE → (EN_COURS ⇄ APPELÉE)* → TRAITÉE
 *                                     ↘ ANNULÉE / ABANDONNÉE
 *
 * - un appel ne crée jamais de dossier, une demande peut être appelée plusieurs fois ;
 * - TRAITÉE uniquement après création effective du dossier officiel (lien unique) ;
 * - rien n'est supprimé : chaque transition est historisée.
 */
class PreenregistrementService
{
    public function __construct(
        private readonly AffectationService $affectations,
        private readonly DisponibiliteService $disponibilites,
    ) {}

    // ── Droits ───────────────────────────────────────────────────────────────

    /** Un agent ne voit que les demandes de SON guichet ; superviseur et administrateur voient tout. */
    public static function peutAcceder(Utilisateur $u, P $p): bool
    {
        if ($u->isSuperviseur() || $u->isAdministrateur()) {
            return true;
        }

        return $u->isGuichetier() && $u->guichet_id !== null && (int) $p->guichet_id === (int) $u->guichet_id;
    }

    public static function exigerAcces(Utilisateur $u, P $p): void
    {
        if (! self::peutAcceder($u, $p)) {
            throw new HttpException(403, 'Cette demande n\'est pas affectée à votre guichet.');
        }
    }

    // ── Création (borne) ─────────────────────────────────────────────────────

    public function creer(array $donnees, ?Borne $borne): P
    {
        $p = DB::transaction(function () use ($donnees, $borne) {
            $p = P::create($donnees + ['statut' => P::EN_ATTENTE, 'borne_id' => $borne?->id]);
            $this->affectations->journaliser($p, null, 'creation', null, ['borne_id' => $borne?->id]);

            return $p;
        });

        $affectation = $this->affectations->affecter($p);
        if (! $affectation) {
            Diffusion::envoyer(new PreenregistrementMisAJour($p->id, P::EN_ATTENTE, null, null, 'creation'));
            $this->affectations->alerterSansGuichet($p);
        }

        return $p->fresh(['guichet']);
    }

    // ── Prise en charge (COMMENCER L'ENRÔLEMENT) ─────────────────────────────

    public function prendreEnCharge(P $demande, Utilisateur $agent): P
    {
        $p = DB::transaction(function () use ($demande, $agent) {
            $p = P::whereKey($demande->id)->lockForUpdate()->firstOrFail();
            self::exigerAcces($agent, $p);
            if ($p->statut === P::EN_COURS && (int) $p->agent_id === $agent->id) {
                return $p; // reprise par le même agent (rechargement de page)
            }
            if (! in_array($p->statut, [P::AFFECTEE, P::APPELEE], true)) {
                throw new HttpException(409, 'Cette demande n\'est plus disponible (' . $p->statut . ').');
            }
            if (P::where('agent_id', $agent->id)->where('statut', P::EN_COURS)->whereKeyNot($p->id)->exists()) {
                throw new HttpException(409, 'Vous avez déjà une demande en cours de traitement.');
            }
            $ancien = $p->statut;
            $p->forceFill([
                'statut'             => P::EN_COURS,
                'agent_id'           => $agent->id,
                'prise_en_charge_at' => $p->prise_en_charge_at ?? now(),
                'a_reaffecter'       => false,
            ])->save();
            $this->affectations->journaliser($p, $ancien, 'prise_en_charge', $agent);

            return $p;
        });

        $this->disponibilites->priseEnCharge($agent);
        Diffusion::envoyer(new PreenregistrementMisAJour($p->id, $p->statut, $p->guichet_id, null, 'prise_en_charge'));

        return $p->fresh();
    }

    // ── Appel (bouton APPELER) — réutilise la table appels et TicketCalled ──

    public function appeler(P $demande, Utilisateur $agent): array
    {
        [$p, $appel] = DB::transaction(function () use ($demande, $agent) {
            $p = P::whereKey($demande->id)->lockForUpdate()->firstOrFail();
            self::exigerAcces($agent, $p);
            if (! in_array($p->statut, [P::AFFECTEE, P::EN_COURS, P::APPELEE], true)) {
                throw new HttpException(409, 'Cette demande ne peut pas être appelée (' . $p->statut . ').');
            }
            if ($agent->isGuichetier() && (int) $agent->guichet_id !== (int) $p->guichet_id) {
                throw new HttpException(403, 'Cette demande n\'est pas affectée à votre guichet.');
            }
            $p->loadMissing('guichet');
            $guichet = $p->guichet?->libelle ?? $p->guichet?->numero;
            if (! $guichet) {
                throw new HttpException(422, 'La demande n\'est affectée à aucun guichet.');
            }

            $appel = Appel::create([
                'preenregistrement_id' => $p->id,
                'utilisateur_id'       => $agent->id,
                'guichet'              => (string) $guichet,
                'origine'              => Appel::ORIGINE_APPEL,
                'called_at'            => now(),
            ]);
            $ancien = $p->statut;
            $p->forceFill([
                // Appel pendant l'enrôlement : la demande reste EN COURS (l'agent reste occupé)
                'statut'           => $p->statut === P::EN_COURS ? P::EN_COURS : P::APPELEE,
                'nb_appels'        => $p->nb_appels + 1,
                'dernier_appel_at' => $appel->called_at,
            ])->save();
            $this->affectations->journaliser($p, $ancien, 'appel', $agent, ['appel_id' => $appel->id, 'guichet' => $guichet]);

            return [$p, $appel];
        });

        // Même canal et même événement que les appels de dossiers : écran web, TV, annonce vocale.
        // Aucun numéro : « numero » est vide, l'annonce se fait par la civilité et le nom.
        $tempsReel = Diffusion::envoyer(new TicketCalled(
            numero:   '',
            nom:      $p->nomAffiche(),
            guichet:  $appel->guichet,
            calledAt: $appel->called_at->toIso8601String(),
            annonce:  $p->nomAnnonce(),
            cle:      'pre-' . $p->id,
        ));
        Diffusion::envoyer(new PreenregistrementMisAJour($p->id, $p->statut, $p->guichet_id, null, 'appel'));

        return [$p->fresh(), $appel, $tempsReel];
    }

    // ── Lien avec le dossier officiel (TRAITÉE) ──────────────────────────────

    /** À appeler DANS la transaction de création du dossier. */
    public function lierDossier(int $demandeId, Dossier $dossier, Utilisateur $agent): P
    {
        $p = P::whereKey($demandeId)->lockForUpdate()->firstOrFail();
        self::exigerAcces($agent, $p);
        if ($p->dossier_id !== null || $p->statut === P::TRAITEE) {
            throw new HttpException(409, 'Un dossier officiel a déjà été créé pour cette demande.');
        }
        if (! $p->estActive() || $p->statut === P::EN_ATTENTE) {
            throw new HttpException(409, 'Cette demande ne peut plus donner lieu à un dossier (' . $p->statut . ').');
        }
        if ($dossier->type_service !== $p->typeServiceDossier()) {
            throw new HttpException(422, 'Le type de dossier ne correspond pas à la demande préenregistrée.');
        }
        $ancien = $p->statut;
        $p->forceFill([
            'statut'      => P::TRAITEE,
            'dossier_id'  => $dossier->id,
            'usager_id'   => $dossier->usager_id,
            'agent_id'    => $p->agent_id ?? $agent->id,
            'traitee_at'  => now(),
            'traitee_par' => $agent->id,
            'a_reaffecter' => false,
        ])->save();
        $this->affectations->journaliser($p, $ancien, 'traitement', $agent, [
            'dossier_id' => $dossier->id, 'numero_dossier' => $dossier->numero_dossier, 'guichet_id' => $dossier->guichet_id,
        ]);

        return $p;
    }

    /** Après validation de la transaction : fin du traitement, diffusion. */
    public function apresTraitement(P $p, Utilisateur $agent): void
    {
        $this->disponibilites->finTraitement($agent);
        $this->retirerDeLEcran($p);
        Diffusion::envoyer(new PreenregistrementMisAJour($p->id, P::TRAITEE, $p->guichet_id, null, 'traitement'));
    }

    // ── Clôture sans dossier ─────────────────────────────────────────────────

    public function cloturer(P $demande, string $statut, Utilisateur $auteur, string $motif): P
    {
        if (! in_array($statut, [P::ANNULEE, P::ABANDONNEE], true)) {
            throw new HttpException(422, 'Statut de clôture invalide.');
        }
        $etaitEnCours = false;
        $p = DB::transaction(function () use ($demande, $statut, $auteur, $motif, &$etaitEnCours) {
            $p = P::whereKey($demande->id)->lockForUpdate()->firstOrFail();
            self::exigerAcces($auteur, $p);
            if (! $p->peutPasserA($statut)) {
                throw new HttpException(409, 'Transition impossible depuis le statut ' . $p->statut . '.');
            }
            $etaitEnCours = $p->statut === P::EN_COURS;
            $ancien = $p->statut;
            $p->forceFill(['statut' => $statut, 'a_reaffecter' => false])->save();
            \App\Models\Affectation::where('preenregistrement_id', $p->id)->whereNull('fin_at')->update(['fin_at' => now()]);
            $this->affectations->journaliser($p, $ancien, $statut === P::ANNULEE ? 'annulation' : 'abandon', $auteur, ['motif' => $motif]);

            return $p;
        });

        if ($etaitEnCours && $p->agent_id) {
            $agent = Utilisateur::find($p->agent_id);
            $agent && $this->disponibilites->finTraitement($agent);
        }
        $this->retirerDeLEcran($p);
        Diffusion::envoyer(new PreenregistrementMisAJour($p->id, $p->statut, $p->guichet_id, null, $statut));

        return $p->fresh();
    }

    /** L'usager pris en charge (ou la demande close) quitte l'écran d'appel. */
    private function retirerDeLEcran(P $p): void
    {
        if ($p->nb_appels > 0) {
            Diffusion::envoyer(new \App\Events\TicketRemoved(numero: '', removedAt: now()->toIso8601String(), cle: 'pre-' . $p->id));
        }
    }

    /** L'agent rend une demande en cours (ex. : usager absent) : elle redevient AFFECTÉE. */
    public function liberer(P $demande, Utilisateur $agent, ?string $motif = null): P
    {
        $p = DB::transaction(function () use ($demande, $agent, $motif) {
            $p = P::whereKey($demande->id)->lockForUpdate()->firstOrFail();
            self::exigerAcces($agent, $p);
            if ($p->statut !== P::EN_COURS) {
                throw new HttpException(409, 'Seule une demande en cours peut être libérée.');
            }
            $p->forceFill(['statut' => P::AFFECTEE])->save();
            $this->affectations->journaliser($p, P::EN_COURS, 'liberation', $agent, array_filter(['motif' => $motif]));

            return $p;
        });
        $this->disponibilites->finTraitement($agent);
        Diffusion::envoyer(new PreenregistrementMisAJour($p->id, $p->statut, $p->guichet_id, null, 'liberation'));

        return $p->fresh();
    }
}
