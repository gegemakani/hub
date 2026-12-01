<?php

namespace App\Services;

use App\Events\AlerteSupervision;
use App\Events\PreenregistrementMisAJour;
use App\Models\Affectation;
use App\Models\DisponibiliteAgent as D;
use App\Models\Guichet;
use App\Models\Preenregistrement as P;
use App\Models\PreenregistrementEvenement;
use App\Models\Utilisateur;
use App\Support\Diffusion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * V1.2 — Moteur d'affectation automatique (Round-Robin dynamique).
 *
 * Un guichet est éligible UNIQUEMENT si un agent :
 *   1. y est affecté (utilisateurs.guichet_id) et son compte est actif ;
 *   2. a une présence technique récente (heartbeat, session valide) ;
 *   3. a EXPLICITEMENT activé son statut DISPONIBLE ;
 *   4. n'a pas de demande en cours de traitement ;
 * et si le guichet est actif et de type « enrolement » (G07 et guichets
 * « autre » exclus).
 *
 * La rotation est centralisée en base (rotation_guichets) ; chaque
 * affectation se fait dans une transaction qui verrouille le pointeur de
 * rotation (FOR UPDATE) puis la demande : deux affectations ne peuvent pas
 * se croiser, une demande n'est jamais attribuée deux fois.
 */
class AffectationService
{
    private const FILE = 'enrolement';

    /**
     * Agents éligibles, regroupés par guichet, dans l'ordre des numéros de guichet.
     *
     * @return Collection<int, array{guichet: Guichet, agents: Collection<int, Utilisateur>}>
     */
    public function guichetsEligibles(bool $verrouiller = false): Collection
    {
        $q = D::query()
            ->join('utilisateurs as u', 'u.id', '=', 'disponibilites_agents.utilisateur_id')
            ->join('guichets as g', 'g.id', '=', 'u.guichet_id')
            ->where('disponibilites_agents.statut', D::DISPONIBLE)
            ->whereColumn('disponibilites_agents.guichet_id', 'u.guichet_id')
            ->where('disponibilites_agents.derniere_presence_at', '>=', now()->subSeconds((int) config('borne.presence_expiration', 90)))
            ->where('u.actif', true)
            ->whereNull('u.deleted_at')
            ->where('u.role', 'guichetier')
            ->where('g.actif', true)
            ->where('g.type', Guichet::TYPE_ENROLEMENT)
            ->whereNotExists(fn ($s) => $s->from('preenregistrements as p')
                ->whereColumn('p.agent_id', 'u.id')
                ->where('p.statut', P::EN_COURS))
            ->orderBy('g.numero')->orderBy('u.id')
            ->select('disponibilites_agents.utilisateur_id', 'g.id as guichet_id');

        if ($verrouiller) {
            $q->lock('FOR UPDATE OF disponibilites_agents');
        }

        $lignes = $q->get();
        $guichets = Guichet::whereIn('id', $lignes->pluck('guichet_id'))->get()->keyBy('id');
        $agents = Utilisateur::whereIn('id', $lignes->pluck('utilisateur_id'))->get()->keyBy('id');

        return $lignes->groupBy('guichet_id')->map(fn ($l, $gid) => [
            'guichet' => $guichets[$gid],
            'agents'  => $l->map(fn ($x) => $agents[$x->utilisateur_id])->values(),
        ])->values();
    }

    /** Affecte une demande EN ATTENTE ; null si aucun guichet n'est éligible. */
    public function affecter(P $demande): ?Affectation
    {
        $resultat = DB::transaction(function () use ($demande) {
            // 1. Sérialisation des affectations : verrou sur le pointeur de rotation
            $rotation = DB::table('rotation_guichets')->where('file', self::FILE)->lockForUpdate()->first();

            // 2. La demande est-elle toujours à affecter ?
            $p = P::whereKey($demande->id)->lockForUpdate()->first();
            if (! $p || $p->statut !== P::EN_ATTENTE) {
                return null;
            }

            // 3. Guichets éligibles (lignes de disponibilité verrouillées)
            $eligibles = $this->guichetsEligibles(verrouiller: true);
            if ($eligibles->isEmpty()) {
                return null;
            }

            // 4. Round-Robin : premier guichet APRÈS le dernier servi (ordre des numéros)
            $dernierNumero = $rotation?->dernier_guichet_id
                ? Guichet::whereKey($rotation->dernier_guichet_id)->value('numero')
                : null;
            $choix = $dernierNumero === null
                ? $eligibles->first()
                : ($eligibles->first(fn ($e) => strcmp($e['guichet']->numero, $dernierNumero) > 0) ?? $eligibles->first());

            // Plusieurs agents sur le même guichet : le moins chargé
            $agent = $choix['agents']->sortBy(fn (Utilisateur $a) => [
                P::where('agent_id', $a->id)->whereIn('statut', [P::AFFECTEE, P::APPELEE])->count(), $a->id,
            ])->first();

            $affectation = $this->attribuer($p, $choix['guichet'], $agent, Affectation::MODE_AUTOMATIQUE, null, null, 'affectation');

            DB::table('rotation_guichets')->where('file', self::FILE)
                ->update(['dernier_guichet_id' => $choix['guichet']->id, 'updated_at' => now()]);

            return [$affectation, $p];
        });

        if (! $resultat) {
            return null;
        }
        [$affectation, $p] = $resultat;
        Diffusion::envoyer(new PreenregistrementMisAJour($p->id, P::AFFECTEE, $affectation->guichet_id, null, 'affectation'));

        return $affectation;
    }

    /** Affecte les demandes en attente, par ordre d'arrivée, tant qu'un guichet est éligible. */
    public function traiterFileAttente(int $max = 100): int
    {
        $n = 0;
        foreach (P::where('statut', P::EN_ATTENTE)->orderBy('created_at')->orderBy('id')->limit($max)->get() as $p) {
            if (! $this->affecter($p)) {
                break;
            }
            $n++;
        }

        return $n;
    }

    /**
     * Réaffectation contrôlée (superviseur / administrateur), justifiée.
     * L'affectation précédente est CLÔTURÉE (fin_at), jamais supprimée.
     * Sans guichet cible : la demande retourne dans la file d'affectation automatique.
     */
    public function reaffecter(P $demande, ?Guichet $guichet, ?Utilisateur $agent, Utilisateur $auteur, string $motif): P
    {
        [$p, $ancienGuichet] = DB::transaction(function () use ($demande, $guichet, $agent, $auteur, $motif) {
            DB::table('rotation_guichets')->where('file', self::FILE)->lockForUpdate()->first();
            $p = P::whereKey($demande->id)->lockForUpdate()->firstOrFail();
            if (! in_array($p->statut, [P::EN_ATTENTE, P::AFFECTEE, P::APPELEE], true)) {
                throw new HttpException(422, 'Seule une demande en attente, affectée ou appelée peut être réaffectée.');
            }
            $ancienGuichet = $p->guichet_id;

            if ($guichet) {
                if (! $guichet->actif || $guichet->type !== Guichet::TYPE_ENROLEMENT) {
                    throw new HttpException(422, 'Le guichet cible doit être actif et ouvert à l\'enrôlement.');
                }
                if ($agent && (int) $agent->guichet_id !== $guichet->id) {
                    throw new HttpException(422, 'L\'agent choisi n\'est pas affecté à ce guichet.');
                }
                $agent ??= Utilisateur::where('utilisateurs.guichet_id', $guichet->id)->where('utilisateurs.role', 'guichetier')->where('utilisateurs.actif', true)
                    ->leftJoin('disponibilites_agents as d', 'd.utilisateur_id', '=', 'utilisateurs.id')
                    ->orderByRaw("CASE d.statut WHEN 'disponible' THEN 0 WHEN 'connecte_non_disponible' THEN 1 ELSE 2 END")
                    ->select('utilisateurs.*')->first();
                $this->attribuer($p, $guichet, $agent, Affectation::MODE_REAFFECTATION, $motif, $auteur, 'reaffectation');
            } else {
                Affectation::where('preenregistrement_id', $p->id)->whereNull('fin_at')->update(['fin_at' => now()]);
                $ancien = $p->statut;
                $p->forceFill(['statut' => P::EN_ATTENTE, 'guichet_id' => null, 'agent_id' => null, 'affectee_at' => null, 'a_reaffecter' => false])->save();
                $this->journaliser($p, $ancien, 'retour_file', $auteur, ['motif' => $motif]);
            }

            return [$p->fresh(), $ancienGuichet];
        });

        Diffusion::envoyer(new PreenregistrementMisAJour($p->id, $p->statut, $p->guichet_id, $ancienGuichet, 'reaffectation'));
        if (! $guichet) {
            $this->traiterFileAttente();
        }

        return $p->fresh();
    }

    /** Le superviseur décide de MAINTENIR l'affectation malgré la pause / déconnexion. */
    public function maintenir(P $demande, Utilisateur $auteur, string $motif): P
    {
        DB::transaction(function () use ($demande, $auteur, $motif) {
            $p = P::whereKey($demande->id)->lockForUpdate()->firstOrFail();
            $p->forceFill(['a_reaffecter' => false])->save();
            $this->journaliser($p, $p->statut, 'maintien_affectation', $auteur, ['motif' => $motif]);
        });
        Diffusion::envoyer(new PreenregistrementMisAJour($demande->id, $demande->statut, $demande->guichet_id, null, 'maintien'));

        return $demande->fresh();
    }

    // ── Interne ──────────────────────────────────────────────────────────────

    private function attribuer(P $p, Guichet $g, ?Utilisateur $agent, string $mode, ?string $motif, ?Utilisateur $auteur, string $evenement): Affectation
    {
        // Clôture de l'affectation en cours (l'index unique partiel garantit qu'il n'y en a qu'une)
        Affectation::where('preenregistrement_id', $p->id)->whereNull('fin_at')->update(['fin_at' => now()]);

        $affectation = Affectation::create([
            'preenregistrement_id' => $p->id,
            'guichet_id'           => $g->id,
            'agent_id'             => $agent?->id,
            'mode'                 => $mode,
            'motif'                => $motif,
            'auteur_id'            => $auteur?->id,
        ]);

        $ancien = $p->statut;
        $p->forceFill([
            'statut'       => P::AFFECTEE,
            'guichet_id'   => $g->id,
            'agent_id'     => $agent?->id,
            'affectee_at'  => now(),
            'a_reaffecter' => false,
        ])->save();

        $this->journaliser($p, $ancien, $evenement, $auteur, array_filter([
            'guichet' => $g->numero, 'agent_id' => $agent?->id, 'mode' => $mode, 'motif' => $motif,
        ]));

        return $affectation;
    }

    public function journaliser(P $p, ?string $ancien, string $evenement, ?Utilisateur $auteur, array $details = []): void
    {
        PreenregistrementEvenement::create([
            'preenregistrement_id' => $p->id,
            'ancien_statut'        => $ancien,
            'nouveau_statut'       => $p->statut,
            'evenement'            => $evenement,
            'auteur_id'            => $auteur?->id,
            'details'              => $details ?: null,
        ]);
    }

    /** Alerte si une demande reste sans guichet */
    public function alerterSansGuichet(P $p): void
    {
        $enAttente = P::where('statut', P::EN_ATTENTE)->count();
        Diffusion::envoyer(new AlerteSupervision(
            AlerteSupervision::AUCUN_GUICHET,
            "Aucun guichet disponible : {$enAttente} demande(s) en attente d'affectation.",
            ['preenregistrement_id' => $p->id, 'en_attente' => $enAttente],
        ));
    }
}
