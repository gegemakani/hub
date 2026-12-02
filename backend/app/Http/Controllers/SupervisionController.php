<?php

namespace App\Http\Controllers;

use App\Models\DisponibiliteAgent as D;
use App\Models\Guichet;
use App\Models\HistoriqueDisponibilite;
use App\Models\Preenregistrement as P;
use App\Models\Utilisateur;
use App\Services\AffectationService;
use App\Services\DisponibiliteService;
use App\Services\JournalAuditService;
use App\Services\StatistiquePreenregistrementService;
use App\Support\XlsxWriter;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * V1.2 — Supervision des guichets et des agents (superviseur, administrateur).
 * Connexion et disponibilité sont TOUJOURS présentées séparément.
 */
class SupervisionController extends Controller
{
    public function __construct(
        private readonly DisponibiliteService $disponibilites,
        private readonly AffectationService $affectations,
    ) {}

    /** GET /api/supervision/guichets — état de chaque guichet et de ses agents */
    public function guichets(): JsonResponse
    {
        $jour = now()->startOfDay();
        $compteurs = P::select('guichet_id',
                DB::raw("count(*) FILTER (WHERE statut IN ('affectee','appelee')) AS affectees"),
                DB::raw("count(*) FILTER (WHERE statut = 'en_cours') AS en_cours"),
                DB::raw("count(*) FILTER (WHERE statut = 'traitee' AND traitee_at >= '{$jour->toDateTimeString()}') AS traitees_jour"),
                DB::raw("count(*) FILTER (WHERE a_reaffecter) AS a_reaffecter"))
            ->whereNotNull('guichet_id')->groupBy('guichet_id')->get()->keyBy('guichet_id');

        $eligibles = $this->affectations->guichetsEligibles()->pluck('guichet.id')->all();

        $guichets = Guichet::with(['agents' => fn ($q) => $q->where('actif', true)->orderBy('nom')])
            ->orderBy('numero')->get()
            ->map(function (Guichet $g) use ($compteurs, $eligibles) {
                $c = $compteurs[$g->id] ?? null;

                return [
                    'id' => $g->id, 'numero' => $g->numero, 'libelle' => $g->libelle, 'type' => $g->type, 'actif' => $g->actif,
                    'eligible' => in_array($g->id, $eligibles, true),
                    'demandes' => [
                        'affectees' => (int) ($c->affectees ?? 0), 'en_cours' => (int) ($c->en_cours ?? 0),
                        'traitees_jour' => (int) ($c->traitees_jour ?? 0), 'a_reaffecter' => (int) ($c->a_reaffecter ?? 0),
                    ],
                    'agents' => $g->agents->map(fn (Utilisateur $u) => $this->agent($u))->values(),
                ];
            });

        $agents = D::whereIn('statut', D::STATUTS)->get();

        return response()->json([
            'data' => $guichets,
            'synthese' => [
                'disponibles'     => $agents->where('statut', D::DISPONIBLE)->count(),
                'non_disponibles' => $agents->where('statut', D::CONNECTE_NON_DISPONIBLE)->count(),
                'occupes'         => $agents->where('statut', D::OCCUPE)->count(),
                'en_pause'        => $agents->where('statut', D::EN_PAUSE)->count(),
                'guichets_eligibles' => count($eligibles),
                'en_attente_affectation' => P::where('statut', P::EN_ATTENTE)->count(),
                'a_reaffecter'    => P::where('a_reaffecter', true)->whereIn('statut', P::ACTIFS)->count(),
            ],
        ]);
    }

    /** POST /api/supervision/agents/{utilisateur}/statut — intervention administrative tracée */
    public function forcerStatut(Request $request, Utilisateur $utilisateur): JsonResponse
    {
        $data = $request->validate([
            'statut' => ['required', Rule::in([D::EN_PAUSE, D::CONNECTE_NON_DISPONIBLE, D::DECONNECTE])],
            'motif'  => ['required', 'string', 'min:3', 'max:255'],
        ]);
        $d = $this->disponibilites->forcer($utilisateur, $data['statut'], $request->user(), $data['motif']);

        JournalAuditService::enregistrer(
            request: $request,
            action: 'supervision.statut_agent',
            donnees: ['statut' => $data['statut'], 'motif' => $data['motif']],
            utilisateur: $request->user(),
            cibleType: 'utilisateur',
            cibleId: $utilisateur->id,
            statutHttp: 200,
        );

        return response()->json(['message' => 'Statut de l\'agent modifié.', 'data' => $this->agent($utilisateur->fresh())]);
    }

    /** GET /api/supervision/agents/{utilisateur}/historique */
    public function historique(Utilisateur $utilisateur): JsonResponse
    {
        return response()->json(['data' => HistoriqueDisponibilite::with(['auteur:id,nom,prenom', 'guichet:id,numero'])
            ->where('utilisateur_id', $utilisateur->id)->orderByDesc('id')->limit(200)->get()
            ->map(fn ($h) => [
                'date' => $h->created_at?->toIso8601String(),
                'ancien_statut' => $h->ancien_statut, 'nouveau_statut' => $h->nouveau_statut,
                'origine' => $h->origine, 'motif' => $h->motif,
                'auteur' => $h->auteur?->nom_complet, 'guichet' => $h->guichet ? Guichet::libellePublic($h->guichet->numero) : null,
            ])]);
    }

    /** GET /api/supervision/statistiques — tableau de bord des demandes préenregistrées */
    public function statistiques(Request $request, StatistiquePreenregistrementService $stats): JsonResponse
    {
        $f = $stats->filtres($this->validerFiltres($request));

        return response()->json(['filtres' => $f, 'genere_le' => now()->toIso8601String(), 'data' => $stats->calculer($f)]);
    }

    /** GET /api/supervision/statistiques/export?format=xlsx|pdf */
    public function exporter(Request $request, StatistiquePreenregistrementService $stats): Response
    {
        $request->validate(['format' => ['required', Rule::in(['xlsx', 'pdf'])]]);
        $f = $stats->filtres($this->validerFiltres($request));
        $s = $stats->calculer($f);
        $horodatage = now()->format('Ymd_His');

        if ($request->format === 'pdf') {
            return Pdf::loadView('pdf.accueil', ['s' => $s, 'f' => $f, 'genereLe' => now(), 'auteur' => $request->user()->nom_complet])
                ->setPaper('a4', 'portrait')->setOption('isRemoteEnabled', false)
                ->download("DGTT-accueil-{$horodatage}.pdf");
        }

        $i = $s['indicateurs'];
        $libelles = ['total' => 'Total des demandes', 'permis_nouveau' => 'Nouveaux permis', 'permis_duplicata' => 'Duplicatas de permis',
            'carte_grise_nouvelle' => 'Nouvelles cartes grises', 'carte_grise_duplicata' => 'Duplicatas de cartes grises',
            'demandes_information' => "Demandes d'information", 'en_attente_affectation' => "En attente d'affectation",
            'affectees' => 'Affectées', 'en_cours' => 'En cours', 'traitees' => 'Traitées', 'annulees' => 'Annulées', 'abandonnees' => 'Abandonnées',
            'temps_moyen_attente_min' => "Temps moyen d'attente (min)", 'temps_moyen_prise_en_charge_min' => 'Temps moyen de prise en charge (min)',
            'temps_moyen_traitement_min' => 'Temps moyen de traitement (min)'];
        $chemin = tempnam(sys_get_temp_dir(), 'dgtt_accueil_');
        (new XlsxWriter())
            ->ajouterFeuille('Indicateurs', ['Indicateur', 'Valeur'], collect($libelles)->map(fn ($l, $k) => [$l, $i[$k] ?? ''])->values()->all())
            ->ajouterFeuille('Par jour', ['Jour', 'Demandes', 'Traitées'], array_map(fn ($r) => array_values($r), $s['par_jour']))
            ->ajouterFeuille('Par guichet', ['Guichet', 'Demandes', 'Traitées', 'Prise en charge (min)'], array_map(fn ($r) => array_values($r), $s['par_guichet']))
            ->ajouterFeuille('Par agent', ['Agent', 'Traitées', 'Traitement (min)'], array_map(fn ($r) => array_values($r), $s['par_agent']))
            ->ajouterFeuille('Demandes', ['Arrivée', 'Service', 'Type', 'Motif', 'Statut', 'Guichet', 'Affectée', 'Prise en charge', 'Traitée', 'Appels', 'Dossier', 'Agent'],
                $stats->lignes($f)->map(fn ($r) => [
                    (string) $r->created_at, $r->service, $r->type_demande, $r->motif_duplicata, $r->statut, $r->guichet ? Guichet::libellePublic($r->guichet) : '',
                    (string) $r->affectee_at, (string) $r->prise_en_charge_at, (string) $r->traitee_at, $r->nb_appels, $r->numero_dossier, $r->agent,
                ])->all())
            ->enregistrer($chemin);

        return response()->download($chemin, "DGTT-accueil-{$horodatage}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    private function validerFiltres(Request $request): array
    {
        return $request->validate([
            'date_debut'   => ['nullable', 'date'],
            'date_fin'     => ['nullable', 'date', 'after_or_equal:date_debut'],
            'service'      => ['nullable', Rule::in(['permis', 'carte_grise'])],
            'type_demande' => ['nullable', Rule::in(['nouveau', 'duplicata'])],
            'guichet_id'   => ['nullable', 'integer'],
            'agent_id'     => ['nullable', 'integer'],
            'statut'       => ['nullable', Rule::in(P::STATUTS)],
        ]);
    }

    private function agent(Utilisateur $u): array
    {
        $d = $u->disponibilite;
        $connecte = $d && $d->statut !== D::DECONNECTE && DisponibiliteService::presenceRecente($d);

        return [
            'id' => $u->id, 'nom_complet' => $u->nom_complet, 'role' => $u->role,
            'connexion' => $connecte ? 'connecte' : 'deconnecte',
            'statut' => $d?->statut ?? D::DECONNECTE,
            'statut_libelle' => D::LIBELLES[$d?->statut ?? D::DECONNECTE],
            'depuis' => $d?->statut_depuis?->toIso8601String(),
            'derniere_activite' => $d?->derniere_presence_at?->toIso8601String(),
        ];
    }
}
