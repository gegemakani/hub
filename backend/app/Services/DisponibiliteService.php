<?php

namespace App\Services;

use App\Events\AlerteSupervision;
use App\Events\DisponibiliteModifiee;
use App\Events\PreenregistrementMisAJour;
use App\Models\DisponibiliteAgent as D;
use App\Models\HistoriqueDisponibilite as H;
use App\Models\Preenregistrement;
use App\Models\Utilisateur;
use App\Support\Diffusion;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * V1.2 — Gestion EXPLICITE de la disponibilité des agents.
 *
 * Règle de référence : la connexion n'est JAMAIS la disponibilité.
 *  - connexion, reconnexion, reprise de présence → CONNECTÉ — NON DISPONIBLE ;
 *  - seul l'agent, par « PASSER EN DISPONIBLE », devient DISPONIBLE ;
 *  - fin de traitement → CONNECTÉ — NON DISPONIBLE (pas de retour automatique) ;
 *  - le heartbeat ne confirme que la présence technique.
 *
 * Chaque changement est enregistré (historique en ajout seul) et diffusé.
 */
class DisponibiliteService
{
    public function __construct(private readonly AffectationService $affectations) {}

    // ── Lecture ──────────────────────────────────────────────────────────────

    public function etat(Utilisateur $u): D
    {
        return D::firstOrCreate(
            ['utilisateur_id' => $u->id],
            ['statut' => D::DECONNECTE, 'guichet_id' => $u->guichet_id, 'statut_depuis' => now()],
        );
    }

    public static function presenceRecente(?D $d): bool
    {
        return $d?->derniere_presence_at !== null
            && $d->derniere_presence_at->gte(now()->subSeconds((int) config('borne.presence_expiration', 90)));
    }

    /** Agents dont la disponibilité est gérée (reçoivent des demandes de la borne) */
    public static function estConcerne(Utilisateur $u): bool
    {
        return $u->isGuichetier();
    }

    // ── Événements de session ────────────────────────────────────────────────

    public function connexion(Utilisateur $u): void
    {
        if (! self::estConcerne($u)) {
            return;
        }
        // Même si l'agent était DISPONIBLE avant : la reconnexion ne réactive rien.
        $this->changer($u, D::CONNECTE_NON_DISPONIBLE, H::CONNEXION, presence: true);
    }

    public function deconnexion(Utilisateur $u, string $origine = H::DECONNEXION, ?Utilisateur $auteur = null, ?string $motif = null): void
    {
        if (! self::estConcerne($u)) {
            return;
        }
        $this->changer($u, D::DECONNECTE, $origine, $auteur, $motif, presenceNulle: true);
    }

    /** Présence technique : ne modifie JAMAIS la disponibilité métier. */
    public function heartbeat(Utilisateur $u): D
    {
        $d = $this->etat($u);
        if (! self::estConcerne($u)) {
            return $d;
        }
        if ($d->statut === D::DECONNECTE) {
            // Présence expirée puis revenue : l'agent est connecté, pas disponible
            return $this->changer($u, D::CONNECTE_NON_DISPONIBLE, H::CONNEXION, motif: 'Reprise de présence', presence: true);
        }
        $d->forceFill(['derniere_presence_at' => now(), 'guichet_id' => $u->guichet_id])->save();

        return $d;
    }

    // ── Actions explicites de l'agent ────────────────────────────────────────

    public function passerDisponible(Utilisateur $u): D
    {
        $this->exigerAgent($u);
        $u->loadMissing('guichet');
        if (! $u->guichet || ! $u->guichet->actif) {
            throw new HttpException(422, 'Aucun guichet actif ne vous est affecté : vous ne pouvez pas recevoir d\'usagers.');
        }
        if (Preenregistrement::where('agent_id', $u->id)->where('statut', Preenregistrement::EN_COURS)->exists()) {
            throw new HttpException(422, 'Terminez ou libérez la demande en cours avant de vous déclarer disponible.');
        }
        $d = $this->etat($u);
        if (! in_array($d->statut, [D::CONNECTE_NON_DISPONIBLE, D::EN_PAUSE, D::OCCUPE, D::DISPONIBLE], true)) {
            throw new HttpException(422, 'Votre connexion n\'est pas active : rechargez la page.');
        }

        return $this->changer($u, D::DISPONIBLE, H::AGENT, presence: true);
    }

    public function passerEnPause(Utilisateur $u, ?string $motif = null): D
    {
        $this->exigerAgent($u);
        $this->exigerConnecte($u);

        return $this->changer($u, D::EN_PAUSE, H::AGENT, motif: $motif, presence: true);
    }

    public function terminerDisponibilite(Utilisateur $u): D
    {
        $this->exigerAgent($u);
        $this->exigerConnecte($u);

        return $this->changer($u, D::CONNECTE_NON_DISPONIBLE, H::AGENT, presence: true);
    }

    // ── Changements induits par le traitement ────────────────────────────────

    public function priseEnCharge(Utilisateur $u): void
    {
        if (self::estConcerne($u)) {
            $this->changer($u, D::OCCUPE, H::PRISE_EN_CHARGE, presence: true);
        }
    }

    /** Fin de traitement : l'agent ne redevient PAS disponible automatiquement. */
    public function finTraitement(Utilisateur $u): void
    {
        if (self::estConcerne($u) && $this->etat($u)->statut === D::OCCUPE) {
            $this->changer($u, D::CONNECTE_NON_DISPONIBLE, H::FIN_TRAITEMENT, presence: true);
        }
    }

    // ── Intervention administrative (tracée, jamais vers DISPONIBLE) ────────

    public function forcer(Utilisateur $agent, string $statut, Utilisateur $auteur, string $motif): D
    {
        if (! in_array($statut, [D::EN_PAUSE, D::CONNECTE_NON_DISPONIBLE, D::DECONNECTE], true)) {
            throw new HttpException(422, 'Seul l\'agent peut se déclarer disponible.');
        }

        return $this->changer($agent, $statut, H::ADMINISTRATEUR, $auteur, $motif, presenceNulle: $statut === D::DECONNECTE);
    }

    // ── Expiration de la présence technique (tâche planifiée) ───────────────

    public function expirerPresences(): int
    {
        $limite = now()->subSeconds((int) config('borne.presence_expiration', 90));
        $n = 0;
        D::where('statut', '!=', D::DECONNECTE)
            ->where(fn ($q) => $q->whereNull('derniere_presence_at')->orWhere('derniere_presence_at', '<', $limite))
            ->with('utilisateur')
            ->get()
            ->each(function (D $d) use (&$n) {
                if ($d->utilisateur) {
                    $this->changer($d->utilisateur, D::DECONNECTE, H::PRESENCE_EXPIREE,
                        motif: 'Aucun signal de présence depuis plus de ' . config('borne.presence_expiration') . ' s', presenceNulle: true);
                    $n++;
                }
            });

        return $n;
    }

    // ── Cœur : changement d'état transactionnel + historique + diffusion ───

    private function changer(
        Utilisateur $u,
        string $nouveau,
        string $origine,
        ?Utilisateur $auteur = null,
        ?string $motif = null,
        bool $presence = false,
        bool $presenceNulle = false,
    ): D {
        [$d, $ancien] = DB::transaction(function () use ($u, $nouveau, $origine, $auteur, $motif, $presence, $presenceNulle) {
            $this->etat($u);
            $d = D::whereKey($u->id)->lockForUpdate()->first();
            $ancien = $d->statut;

            $maj = ['guichet_id' => $u->guichet_id];
            if ($presence) {
                $maj['derniere_presence_at'] = now();
            }
            if ($presenceNulle) {
                $maj['derniere_presence_at'] = null;
            }
            if ($ancien !== $nouveau) {
                $maj['statut'] = $nouveau;
                $maj['statut_depuis'] = now();
                H::create([
                    'utilisateur_id' => $u->id,
                    'ancien_statut'  => $ancien,
                    'nouveau_statut' => $nouveau,
                    'guichet_id'     => $u->guichet_id,
                    'origine'        => $origine,
                    'motif'          => $motif,
                    'auteur_id'      => $auteur?->id ?? ($origine === H::AGENT ? $u->id : null),
                ]);
            }
            $d->forceFill($maj)->save();

            return [$d->fresh(), $ancien];
        });

        if ($ancien !== $nouveau) {
            Diffusion::envoyer(new DisponibiliteModifiee(
                $u->id, $u->guichet_id, $ancien, $nouveau, $origine, $d->statut_depuis->toIso8601String(),
            ));

            if ($nouveau === D::DISPONIBLE) {
                // Un guichet devient éligible : les demandes en attente sont affectées
                $this->affectations->traiterFileAttente();
            }
            if (in_array($nouveau, [D::EN_PAUSE, D::DECONNECTE], true)) {
                $this->signalerDemandesAffectees($u, $nouveau);
            }
        }

        return $d;
    }

    /**
     * Agent en pause ou déconnecté avec des demandes déjà affectées : elles sont
     * CONSERVÉES et signalées au superviseur, qui décide (maintien ou réaffectation).
     */
    private function signalerDemandesAffectees(Utilisateur $u, string $statut): void
    {
        $demandes = Preenregistrement::where('agent_id', $u->id)
            ->whereIn('statut', [Preenregistrement::AFFECTEE, Preenregistrement::APPELEE])
            ->get();
        if ($demandes->isEmpty()) {
            return;
        }
        foreach ($demandes as $p) {
            $p->forceFill(['a_reaffecter' => true])->save();
            Diffusion::envoyer(new PreenregistrementMisAJour($p->id, $p->statut, $p->guichet_id, null, 'a_reaffecter'));
        }
        $u->loadMissing('guichet');
        $libelle = $statut === D::DECONNECTE ? 'est déconnecté' : 'est en pause';
        Diffusion::envoyer(new AlerteSupervision(
            $statut === D::DECONNECTE ? AlerteSupervision::AGENT_DECONNECTE : AlerteSupervision::AGENT_EN_PAUSE,
            "{$u->nom_complet} (guichet {$u->guichet?->numero}) {$libelle} avec {$demandes->count()} demande(s) affectée(s) : maintien ou réaffectation à décider.",
            ['utilisateur_id' => $u->id, 'guichet_id' => $u->guichet_id, 'demandes' => $demandes->pluck('id')->all()],
        ));
    }

    private function exigerAgent(Utilisateur $u): void
    {
        if (! self::estConcerne($u)) {
            throw new HttpException(403, 'La disponibilité ne concerne que les agents de guichet.');
        }
    }

    private function exigerConnecte(Utilisateur $u): void
    {
        if ($this->etat($u)->statut === D::DECONNECTE) {
            throw new HttpException(422, 'Votre connexion n\'est pas active : rechargez la page.');
        }
    }
}
