<?php

namespace App\Services;

use App\Models\Guichet;

use App\Models\DisponibiliteAgent as D;
use App\Models\Preenregistrement as P;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * V1.2 — Indicateurs de l'accueil (borne, préenregistrement, disponibilité).
 * Tous les chiffres sont calculés à partir des données réellement enregistrées.
 *
 * Temps (minutes) :
 *  - attente          : arrivée à la borne → affectation à un guichet
 *  - prise en charge  : arrivée à la borne → début de l'enrôlement
 *  - traitement       : début de l'enrôlement → création du dossier officiel
 */
class StatistiquePreenregistrementService
{
    public function filtres(array $entree): array
    {
        return [
            'date_debut'   => $entree['date_debut'] ?? now()->startOfMonth()->toDateString(),
            'date_fin'     => $entree['date_fin'] ?? now()->toDateString(),
            'service'      => $entree['service'] ?? null,
            'type_demande' => $entree['type_demande'] ?? null,
            'guichet_id'   => $entree['guichet_id'] ?? null,
            'agent_id'     => $entree['agent_id'] ?? null,
            'statut'       => $entree['statut'] ?? null,
        ];
    }

    private function base(array $f): Builder
    {
        $q = DB::table('preenregistrements as p')
            ->where('p.created_at', '>=', Carbon::parse($f['date_debut'])->startOfDay())
            ->where('p.created_at', '<=', Carbon::parse($f['date_fin'])->endOfDay());
        foreach (['service', 'type_demande', 'guichet_id', 'agent_id', 'statut'] as $c) {
            if (! empty($f[$c])) {
                $q->where("p.{$c}", $f[$c]);
            }
        }

        return $q;
    }

    public function calculer(array $f): array
    {
        $minutes = fn (string $de, string $a) => "round(avg(extract(epoch FROM ({$a} - {$de})) / 60)::numeric, 1)";

        $g = (clone $this->base($f))->selectRaw("
            count(*) AS total,
            count(*) FILTER (WHERE service = 'permis' AND type_demande = 'nouveau')         AS permis_nouveau,
            count(*) FILTER (WHERE service = 'permis' AND type_demande = 'duplicata')       AS permis_duplicata,
            count(*) FILTER (WHERE service = 'carte_grise' AND type_demande = 'nouveau')    AS carte_grise_nouvelle,
            count(*) FILTER (WHERE service = 'carte_grise' AND type_demande = 'duplicata')  AS carte_grise_duplicata,
            count(*) FILTER (WHERE statut = 'en_attente_affectation') AS en_attente_affectation,
            count(*) FILTER (WHERE statut IN ('affectee','appelee'))  AS affectees,
            count(*) FILTER (WHERE statut = 'en_cours')               AS en_cours,
            count(*) FILTER (WHERE statut = 'traitee')                AS traitees,
            count(*) FILTER (WHERE statut = 'annulee')                AS annulees,
            count(*) FILTER (WHERE statut = 'abandonnee')             AS abandonnees,
            {$minutes('p.created_at', 'p.affectee_at')}               AS temps_attente,
            {$minutes('p.created_at', 'p.prise_en_charge_at')}        AS temps_prise_en_charge,
            {$minutes('p.prise_en_charge_at', 'p.traitee_at')}        AS temps_traitement
        ")->first();

        // Demandes d'information (événements de la borne, hors préenregistrement)
        $information = empty($f['service']) && empty($f['type_demande']) && empty($f['agent_id']) && empty($f['statut'])
            ? DB::table('borne_evenements')->where('type', 'information')
                ->whereBetween('created_at', [Carbon::parse($f['date_debut'])->startOfDay(), Carbon::parse($f['date_fin'])->endOfDay()])
                ->when($f['guichet_id'], fn ($q) => $q->where('guichet_id', $f['guichet_id']))
                ->count()
            : 0;

        $agents = D::query()->get(['statut', 'derniere_presence_at']);
        $presents = $agents->filter(fn ($d) => $d->statut !== D::DECONNECTE && DisponibiliteService::presenceRecente($d));

        return [
            'indicateurs' => [
                'total'                  => (int) $g->total,
                'permis_nouveau'         => (int) $g->permis_nouveau,
                'permis_duplicata'       => (int) $g->permis_duplicata,
                'carte_grise_nouvelle'   => (int) $g->carte_grise_nouvelle,
                'carte_grise_duplicata'  => (int) $g->carte_grise_duplicata,
                'demandes_information'   => $information,
                'en_attente_affectation' => (int) $g->en_attente_affectation,
                'affectees'              => (int) $g->affectees,
                'en_cours'               => (int) $g->en_cours,
                'traitees'               => (int) $g->traitees,
                'annulees'               => (int) $g->annulees,
                'abandonnees'            => (int) $g->abandonnees,
                'temps_moyen_attente_min'         => $g->temps_attente !== null ? (float) $g->temps_attente : null,
                'temps_moyen_prise_en_charge_min' => $g->temps_prise_en_charge !== null ? (float) $g->temps_prise_en_charge : null,
                'temps_moyen_traitement_min'      => $g->temps_traitement !== null ? (float) $g->temps_traitement : null,
            ],
            // État instantané des agents (connexion ≠ disponibilité)
            'agents' => [
                'disponibles'     => $presents->where('statut', D::DISPONIBLE)->count(),
                'non_disponibles' => $presents->where('statut', D::CONNECTE_NON_DISPONIBLE)->count(),
                'occupes'         => $presents->where('statut', D::OCCUPE)->count(),
                'en_pause'        => $presents->where('statut', D::EN_PAUSE)->count(),
                'guichets_disponibles' => app(AffectationService::class)->guichetsEligibles()->count(),
            ],
            'par_jour' => (clone $this->base($f))
                ->selectRaw("to_char(date_trunc('day', p.created_at), 'YYYY-MM-DD') AS jour, count(*) AS total, count(*) FILTER (WHERE statut = 'traitee') AS traitees")
                ->groupByRaw("date_trunc('day', p.created_at)")->orderByRaw("date_trunc('day', p.created_at)")
                ->get()->map(fn ($r) => ['jour' => $r->jour, 'total' => (int) $r->total, 'traitees' => (int) $r->traitees])->all(),
            'par_guichet' => (clone $this->base($f))
                ->leftJoin('guichets as g', 'g.id', '=', 'p.guichet_id')
                ->selectRaw("coalesce(g.numero, 'Non affectée') AS guichet, count(*) AS total, count(*) FILTER (WHERE p.statut = 'traitee') AS traitees, {$minutes('p.created_at', 'p.prise_en_charge_at')} AS temps_prise_en_charge")
                ->groupBy('g.numero')->orderBy('g.numero')
                ->get()->map(fn ($r) => ['guichet' => $r->guichet === 'Non affectée' ? $r->guichet : Guichet::libellePublic($r->guichet), 'total' => (int) $r->total, 'traitees' => (int) $r->traitees, 'temps_prise_en_charge_min' => $r->temps_prise_en_charge !== null ? (float) $r->temps_prise_en_charge : null])->all(),
            'par_agent' => (clone $this->base($f))
                ->join('utilisateurs as u', 'u.id', '=', 'p.traitee_par')
                ->selectRaw("trim(concat(u.prenom, ' ', u.nom)) AS agent, count(*) AS traitees, {$minutes('p.prise_en_charge_at', 'p.traitee_at')} AS temps_traitement")
                ->groupBy('u.id', 'u.prenom', 'u.nom')->orderByDesc('traitees')
                ->get()->map(fn ($r) => ['agent' => $r->agent, 'traitees' => (int) $r->traitees, 'temps_traitement_min' => $r->temps_traitement !== null ? (float) $r->temps_traitement : null])->all(),
        ];
    }

    /** Lignes détaillées pour l'export (données nécessaires au pilotage uniquement) */
    public function lignes(array $f)
    {
        return (clone $this->base($f))
            ->leftJoin('guichets as g', 'g.id', '=', 'p.guichet_id')
            ->leftJoin('utilisateurs as u', 'u.id', '=', 'p.traitee_par')
            ->leftJoin('dossiers as d', 'd.id', '=', 'p.dossier_id')
            ->orderBy('p.created_at')
            ->get(['p.created_at', 'p.service', 'p.type_demande', 'p.motif_duplicata', 'p.statut', 'g.numero as guichet',
                'p.affectee_at', 'p.prise_en_charge_at', 'p.traitee_at', 'p.nb_appels', 'd.numero_dossier',
                DB::raw("trim(concat(u.prenom, ' ', u.nom)) AS agent")]);
    }
}
