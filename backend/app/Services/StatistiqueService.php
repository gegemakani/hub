<?php

namespace App\Services;

use App\Models\Dossier;
use App\Models\Guichet;
use App\Models\PermisCategorie;
use App\Models\Utilisateur;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

/**
 * Indicateurs de pilotage (module BI de l'administrateur).
 *
 * Toutes les requêtes sont en LECTURE SEULE. Les dossiers archivés
 * logiquement (soft delete) sont exclus des statistiques d'activité,
 * mais restent pris en compte comme « dossier antérieur » pour le
 * comptage des doublons.
 */
class StatistiqueService
{
    public const FILTRES = [
        'date_debut', 'date_fin', 'type_service', 'statut',
        'guichet_id', 'agent_id', 'categorie', 'departement',
    ];

    public function __construct(private readonly DoublonPermisService $doublons) {}

    // ── Requête de base filtrée ──────────────────────────────────────────────

    public function base(array $f): Builder
    {
        $q = DB::table('dossiers as d')->whereNull('d.deleted_at');

        if (! empty($f['date_debut'])) {
            $q->where('d.date_soumission', '>=', Carbon::parse($f['date_debut'])->startOfDay());
        }
        if (! empty($f['date_fin'])) {
            $q->where('d.date_soumission', '<=', Carbon::parse($f['date_fin'])->endOfDay());
        }
        foreach (['type_service', 'statut', 'guichet_id', 'agent_id'] as $col) {
            if (isset($f[$col]) && $f[$col] !== '' && $f[$col] !== null) {
                $q->where("d.{$col}", $f[$col]);
            }
        }
        if (! empty($f['categorie']) || ! empty($f['departement'])) {
            $q->whereExists(function (Builder $s) use ($f) {
                $s->selectRaw('1')
                  ->from('permis_categories as fpc')
                  ->join('permis as fp', 'fp.id', '=', 'fpc.permis_id')
                  ->whereColumn('fp.dossier_id', 'd.id');
                if (! empty($f['categorie'])) {
                    $s->whereRaw('trim(fpc.categorie) = ?', [$f['categorie']]);
                }
                if (! empty($f['departement'])) {
                    $s->whereRaw(
                        DoublonPermisService::sqlDepartement('fpc.departement') . ' = ' . DoublonPermisService::sqlDepartement('?::text'),
                        [$f['departement']]
                    );
                }
            });
        }

        return $q;
    }

    // ── Calcul complet ───────────────────────────────────────────────────────

    public function calculer(array $f): array
    {
        $base = $this->base($f);

        return [
            'indicateurs'         => $this->indicateurs($base),
            'par_service'         => $this->parService($base),
            'par_categorie'       => $this->parCategorie($base),
            'par_departement'     => $this->parDepartement($base),
            'par_agent'           => $this->parAgent($base),
            'par_guichet'         => $this->parGuichet($base),
            'evolution_mensuelle' => $this->evolution($base, 'mois'),
            'evolution_annuelle'  => $this->evolution($base, 'annee'),
        ];
    }

    public function indicateurs(Builder $base): array
    {
        $k = (clone $base)
            ->leftJoin('validations as v', 'v.dossier_id', '=', 'd.id')
            ->selectRaw("
                count(*) AS total,
                count(*) FILTER (WHERE d.statut = 'valide')     AS valides,
                count(*) FILTER (WHERE d.statut = 'en_attente') AS en_attente,
                count(*) FILTER (WHERE d.statut = 'rejete')     AS rejetes,
                count(*) FILTER (WHERE d.statut = 'valide'
                    AND NOT EXISTS (SELECT 1 FROM remises r WHERE r.dossier_id = d.id)) AS provisoires_non_retires,
                count(*) FILTER (WHERE d.statut = 'valide'
                    AND NOT EXISTS (SELECT 1 FROM remises r WHERE r.dossier_id = d.id AND r.type_remise = 'definitif')) AS definitifs_non_retires,
                avg(extract(epoch FROM (v.date_validation - d.date_soumission))) / 3600.0 AS delai_validation_h
            ")
            ->first();

        $r = (clone $base)
            ->join('remises as rd', function ($j) {
                $j->on('rd.dossier_id', '=', 'd.id')->where('rd.type_remise', '=', 'definitif');
            })
            ->leftJoin('validations as v', 'v.dossier_id', '=', 'd.id')
            ->selectRaw('
                avg(extract(epoch FROM (rd.date_remise - v.date_validation))) / 3600.0 AS delai_remise_h,
                avg(extract(epoch FROM (rd.date_remise - d.date_soumission))) / 3600.0 AS delai_global_h
            ')
            ->first();

        $ids = (clone $base)->select('d.id');

        return [
            'total_dossiers'           => (int) $k->total,
            'valides'                  => (int) $k->valides,
            'en_attente'               => (int) $k->en_attente,
            'rejetes'                  => (int) $k->rejetes,
            'provisoires_non_retires'  => (int) $k->provisoires_non_retires,
            'definitifs_non_retires'   => (int) $k->definitifs_non_retires,
            'doublons_detectes'        => $this->doublons->compterDossiersEnDoublon($ids->toSql(), $ids->getBindings()),
            'delai_moyen_validation_h' => $this->arrondi($k->delai_validation_h),
            'delai_moyen_remise_h'     => $this->arrondi($r->delai_remise_h ?? null),
            'delai_moyen_global_h'     => $this->arrondi($r->delai_global_h ?? null),
        ];
    }

    public function parService(Builder $base): array
    {
        $rows = (clone $base)
            ->leftJoin('validations as v', 'v.dossier_id', '=', 'd.id')
            ->groupBy('d.type_service')
            ->orderBy('d.type_service')
            ->selectRaw("
                d.type_service,
                count(*) AS total,
                count(*) FILTER (WHERE d.statut = 'valide')     AS valides,
                count(*) FILTER (WHERE d.statut = 'en_attente') AS en_attente,
                count(*) FILTER (WHERE d.statut = 'rejete')     AS rejetes,
                avg(extract(epoch FROM (v.date_validation - d.date_soumission))) / 3600.0 AS delai_validation_h
            ")
            ->get();

        return $rows->map(fn ($r) => [
            'type_service'       => $r->type_service,
            'libelle'            => Dossier::TYPES_LABELS[$r->type_service] ?? $r->type_service,
            'total'              => (int) $r->total,
            'valides'            => (int) $r->valides,
            'en_attente'         => (int) $r->en_attente,
            'rejetes'            => (int) $r->rejetes,
            'delai_validation_h' => $this->arrondi($r->delai_validation_h),
        ])->all();
    }

    public function parCategorie(Builder $base): array
    {
        $ids = (clone $base)->select('d.id');

        $rows = DB::table('permis_categories as pc')
            ->join('permis as p', 'p.id', '=', 'pc.permis_id')
            ->whereIn('p.dossier_id', $ids)
            ->groupByRaw('trim(pc.categorie)')
            ->orderByRaw('trim(pc.categorie)')
            ->selectRaw('trim(pc.categorie) AS categorie, count(DISTINCT p.dossier_id) AS total')
            ->get();

        return $rows->map(fn ($r) => [
            'categorie'   => $r->categorie,
            'description' => PermisCategorie::DESCRIPTIONS[$r->categorie] ?? $r->categorie,
            'total'       => (int) $r->total,
        ])->all();
    }

    public function parDepartement(Builder $base): array
    {
        $ids = (clone $base)->select('d.id');
        $cle = DoublonPermisService::sqlDepartement('pc.departement');

        $rows = DB::table('permis_categories as pc')
            ->join('permis as p', 'p.id', '=', 'pc.permis_id')
            ->whereIn('p.dossier_id', $ids)
            ->groupByRaw($cle)
            ->orderByDesc('total')
            ->selectRaw("max(initcap(trim(pc.departement))) AS departement, count(DISTINCT p.dossier_id) AS total")
            ->get();

        return $rows->map(fn ($r) => [
            'departement' => $r->departement,
            'total'       => (int) $r->total,
        ])->all();
    }

    /**
     * Performances par agent : dossiers créés, décisions rendues, remises effectuées.
     */
    public function parAgent(Builder $base): array
    {
        $creations = (clone $base)
            ->groupBy('d.agent_id')
            ->selectRaw("
                d.agent_id AS uid,
                count(*) AS crees,
                count(*) FILTER (WHERE d.statut = 'valide') AS crees_valides,
                count(*) FILTER (WHERE d.statut = 'rejete') AS crees_rejetes
            ")
            ->get()->keyBy('uid');

        $decisions = (clone $base)
            ->join('validations as v', 'v.dossier_id', '=', 'd.id')
            ->groupBy('v.superviseur_id')
            ->selectRaw("
                v.superviseur_id AS uid,
                count(*) AS decisions,
                count(*) FILTER (WHERE v.decision = 'valide') AS validations,
                count(*) FILTER (WHERE v.decision = 'rejete') AS rejets,
                avg(extract(epoch FROM (v.date_validation - d.date_soumission))) / 3600.0 AS delai_h
            ")
            ->get()->keyBy('uid');

        $remises = (clone $base)
            ->join('remises as r', 'r.dossier_id', '=', 'd.id')
            ->groupBy('r.agent_id')
            ->selectRaw("
                r.agent_id AS uid,
                count(*) FILTER (WHERE r.type_remise = 'provisoire') AS remises_provisoires,
                count(*) FILTER (WHERE r.type_remise = 'definitif')  AS remises_definitives
            ")
            ->get()->keyBy('uid');

        $uids = $creations->keys()->merge($decisions->keys())->merge($remises->keys())->unique()->values();

        $users = Utilisateur::withTrashed()->with('guichet')->whereIn('id', $uids)->get()->keyBy('id');

        return $uids->map(function ($uid) use ($creations, $decisions, $remises, $users) {
            $u = $users->get($uid);
            $c = $creations->get($uid);
            $d = $decisions->get($uid);
            $r = $remises->get($uid);

            return [
                'utilisateur_id'      => (int) $uid,
                'nom'                 => $u?->nom_complet ?? "Utilisateur #{$uid}",
                'role'                => $u?->role_libelle,
                'guichet'             => $u?->guichet?->libelle ?? $u?->guichet?->numero,
                'dossiers_crees'      => (int) ($c->crees ?? 0),
                'crees_valides'       => (int) ($c->crees_valides ?? 0),
                'crees_rejetes'       => (int) ($c->crees_rejetes ?? 0),
                'decisions'           => (int) ($d->decisions ?? 0),
                'validations'         => (int) ($d->validations ?? 0),
                'rejets'              => (int) ($d->rejets ?? 0),
                'delai_moyen_h'       => $this->arrondi($d->delai_h ?? null),
                'remises_provisoires' => (int) ($r->remises_provisoires ?? 0),
                'remises_definitives' => (int) ($r->remises_definitives ?? 0),
            ];
        })
            ->sortByDesc(fn ($a) => $a['dossiers_crees'] + $a['decisions'] + $a['remises_definitives'])
            ->values()
            ->all();
    }

    public function parGuichet(Builder $base): array
    {
        $rows = (clone $base)
            ->join('guichets as g', 'g.id', '=', 'd.guichet_id')
            ->leftJoin('validations as v', 'v.dossier_id', '=', 'd.id')
            ->groupBy('g.id', 'g.numero', 'g.libelle')
            ->orderBy('g.numero')
            ->selectRaw("
                g.id, g.numero, g.libelle,
                count(*) AS total,
                count(*) FILTER (WHERE d.statut = 'valide')     AS valides,
                count(*) FILTER (WHERE d.statut = 'en_attente') AS en_attente,
                count(*) FILTER (WHERE d.statut = 'rejete')     AS rejetes,
                count(*) FILTER (WHERE EXISTS (SELECT 1 FROM remises r WHERE r.dossier_id = d.id AND r.type_remise = 'definitif')) AS remis_definitif,
                avg(extract(epoch FROM (v.date_validation - d.date_soumission))) / 3600.0 AS delai_validation_h
            ")
            ->get();

        return $rows->map(fn ($r) => [
            'guichet_id'         => (int) $r->id,
            'numero'             => $r->numero,
            'libelle'            => $r->libelle,
            'total'              => (int) $r->total,
            'valides'            => (int) $r->valides,
            'en_attente'         => (int) $r->en_attente,
            'rejetes'            => (int) $r->rejetes,
            'remis_definitif'    => (int) $r->remis_definitif,
            'delai_validation_h' => $this->arrondi($r->delai_validation_h),
        ])->all();
    }

    public function evolution(Builder $base, string $pas): array
    {
        $periode = $pas === 'annee'
            ? "to_char(d.date_soumission, 'YYYY')"
            : "to_char(d.date_soumission, 'YYYY-MM')";

        $rows = (clone $base)
            ->groupByRaw($periode)
            ->orderByRaw($periode)
            ->selectRaw("
                {$periode} AS periode,
                count(*) AS total,
                count(*) FILTER (WHERE d.statut = 'valide')     AS valides,
                count(*) FILTER (WHERE d.statut = 'en_attente') AS en_attente,
                count(*) FILTER (WHERE d.statut = 'rejete')     AS rejetes
            ")
            ->get();

        return $rows->map(fn ($r) => [
            'periode'    => $r->periode,
            'total'      => (int) $r->total,
            'valides'    => (int) $r->valides,
            'en_attente' => (int) $r->en_attente,
            'rejetes'    => (int) $r->rejetes,
        ])->all();
    }

    /**
     * Liste détaillée des dossiers filtrés (export Excel).
     */
    public function lignesDetaillees(array $f, int $limite = 50000): LazyCollection
    {
        return $this->base($f)
            ->leftJoin('usagers as u', 'u.id', '=', 'd.usager_id')
            ->leftJoin('guichets as g', 'g.id', '=', 'd.guichet_id')
            ->leftJoin('utilisateurs as a', 'a.id', '=', 'd.agent_id')
            ->leftJoin('validations as v', 'v.dossier_id', '=', 'd.id')
            ->leftJoin('utilisateurs as s', 's.id', '=', 'v.superviseur_id')
            ->orderBy('d.date_soumission')
            ->orderBy('d.id')
            ->limit($limite)
            ->selectRaw("
                d.numero_dossier, d.date_soumission, d.type_service, d.statut,
                u.nom AS usager_nom, u.prenom AS usager_prenom, u.numero_cni, u.telephone,
                g.numero AS guichet,
                trim(concat(a.prenom, ' ', a.nom)) AS agent,
                v.decision, v.date_validation,
                trim(concat(s.prenom, ' ', s.nom)) AS validateur,
                (SELECT min(r.date_remise) FROM remises r WHERE r.dossier_id = d.id AND r.type_remise = 'provisoire') AS remise_provisoire,
                (SELECT min(r.date_remise) FROM remises r WHERE r.dossier_id = d.id AND r.type_remise = 'definitif')  AS remise_definitive,
                (SELECT string_agg(trim(pc.categorie) || ' : ' || pc.numero_permis || ' (' || pc.departement || ')', ', ' ORDER BY pc.categorie)
                   FROM permis_categories pc JOIN permis p ON p.id = pc.permis_id WHERE p.dossier_id = d.id) AS categories
            ")
            ->cursor();
    }

    /** Valeurs disponibles pour les filtres de l'interface. */
    public function options(): array
    {
        $cle = DoublonPermisService::sqlDepartement('departement');

        return [
            'services'     => collect(Dossier::TYPES_LABELS)->map(fn ($l, $v) => ['value' => $v, 'label' => $l])->values(),
            'statuts'      => [
                ['value' => 'en_attente', 'label' => 'En attente'],
                ['value' => 'valide',     'label' => 'Validé'],
                ['value' => 'rejete',     'label' => 'Rejeté'],
            ],
            'categories'   => PermisCategorie::CATEGORIES,
            'guichets'     => Guichet::orderBy('numero')->get(['id', 'numero', 'libelle', 'actif']),
            'agents'       => Utilisateur::whereNot('role', 'administrateur')->orderBy('nom')->get()
                ->map(fn ($u) => ['id' => $u->id, 'nom' => $u->nom_complet, 'role' => $u->role_libelle])->values(),
            'departements' => DB::table('permis_categories')
                ->groupByRaw($cle)
                ->orderByRaw('max(initcap(trim(departement)))')
                ->limit(300)
                ->selectRaw('max(initcap(trim(departement))) AS departement')
                ->pluck('departement'),
        ];
    }

    private function arrondi(mixed $v): ?float
    {
        return $v === null ? null : round((float) $v, 1);
    }
}
