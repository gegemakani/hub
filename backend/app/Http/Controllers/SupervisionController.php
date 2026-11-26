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
                'auteur' => $h->auteur?->nom_complet, 'guichet' => $h->guichet?->numero,
            ])]);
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
