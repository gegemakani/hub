<?php

namespace App\Http\Controllers;

use App\Models\Guichet;
use App\Models\Preenregistrement as P;
use App\Models\Usager;
use App\Models\Utilisateur;
use App\Services\AffectationService;
use App\Services\PreenregistrementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * V1.2 — « DEMANDES PRÉENREGISTRÉES » : consultation, prise en charge,
 * appel, préremplissage, clôture et réaffectation.
 *
 * Droits (contrôlés côté serveur) :
 *  - guichetier : uniquement les demandes affectées à SON guichet ;
 *  - superviseur, administrateur : toutes les demandes, réaffectation.
 */
class PreenregistrementController extends Controller
{
    public function __construct(
        private readonly PreenregistrementService $service,
        private readonly AffectationService $affectations,
    ) {}

    /** GET /api/preenregistrements */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'statut'     => ['nullable', Rule::in(P::STATUTS)],
            'search'     => ['nullable', 'string', 'max:100'],
            'guichet_id' => ['nullable', 'integer'],
            'a_reaffecter' => ['nullable', 'boolean'],
        ]);
        $u = $request->user();
        $q = P::with(['guichet:id,numero,libelle', 'agent:id,nom,prenom'])->orderByDesc('created_at');

        if ($u->isGuichetier()) {
            // Jamais les demandes d'un autre guichet
            $q->where('guichet_id', $u->guichet_id ?? 0);
        } elseif ($request->filled('guichet_id')) {
            $q->where('guichet_id', $request->integer('guichet_id'));
        }
        if ($request->filled('statut')) {
            $q->where('statut', $request->statut);
        } elseif (! $request->filled('search')) {
            $q->whereIn('statut', P::ACTIFS);
        }
        if ($request->boolean('a_reaffecter')) {
            $q->where('a_reaffecter', true);
        }
        if ($request->filled('search')) {
            $s = '%' . str_replace(['%', '_'], ['\%', '\_'], $request->search) . '%';
            $chiffres = preg_replace('/\D/', '', $request->search);
            $q->where(function ($w) use ($s, $chiffres) {
                $w->where('nom', 'ilike', $s)->orWhere('prenom', 'ilike', $s);
                if (strlen($chiffres) >= 4) {
                    $w->orWhereRaw("regexp_replace(telephone, '\\D', '', 'g') LIKE ?", ["%{$chiffres}%"]);
                }
            });
        }

        $page = $q->paginate(min($request->integer('per_page', 20) ?: 20, 100));

        return response()->json([
            'data' => collect($page->items())->map(fn (P $p) => $this->resume($p)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'per_page' => $page->perPage()],
        ]);
    }

    /** GET /api/preenregistrements/{p} — détail + fiches usagers correspondantes */
    public function show(Request $request, P $preenregistrement): JsonResponse
    {
        PreenregistrementService::exigerAcces($request->user(), $preenregistrement);
        $p = $preenregistrement->load(['guichet', 'agent', 'dossier:id,numero_dossier,statut', 'usager',
            'evenements.auteur:id,nom,prenom', 'affectations.guichet:id,numero', 'affectations.agent:id,nom,prenom', 'affectations.auteur:id,nom,prenom']);

        return response()->json(['data' => $this->resume($p) + [
            'evenements' => $p->evenements->map(fn ($e) => [
                'evenement' => $e->evenement, 'ancien_statut' => $e->ancien_statut, 'nouveau_statut' => $e->nouveau_statut,
                'auteur' => $e->auteur?->nom_complet, 'details' => $e->details, 'date' => $e->created_at?->toIso8601String(),
            ]),
            'affectations' => $p->affectations->map(fn ($a) => [
                'guichet' => $a->guichet?->numero, 'agent' => $a->agent?->nom_complet, 'mode' => $a->mode,
                'motif' => $a->motif, 'auteur' => $a->auteur?->nom_complet ?? 'Système',
                'debut' => $a->created_at?->toIso8601String(), 'fin' => $a->fin_at?->toIso8601String(),
            ]),
            'usagers_correspondants' => $this->usagersCorrespondants($p),
        ]]);
    }

    /** POST /api/preenregistrements/{p}/prendre-en-charge — « COMMENCER L'ENRÔLEMENT » */
    public function prendreEnCharge(Request $request, P $preenregistrement): JsonResponse
    {
        $p = $this->service->prendreEnCharge($preenregistrement, $request->user());

        return response()->json(['message' => 'Prise en charge enregistrée.', 'data' => $this->resume($p->load('guichet', 'agent'))]);
    }

    /** POST /api/preenregistrements/{p}/appeler — bouton APPELER */
    public function appeler(Request $request, P $preenregistrement): JsonResponse
    {
        [$p, $appel, $tempsReel] = $this->service->appeler($preenregistrement, $request->user());

        return response()->json([
            'message'    => $tempsReel
                ? "{$p->nomAnnonce()} est appelé(e) au guichet {$appel->guichet}."
                : "Appel enregistré. Service temps réel indisponible : l'écran l'affichera sous quelques secondes.",
            'temps_reel' => $tempsReel,
            'appel'      => ['id' => $appel->id, 'guichet' => $appel->guichet, 'called_at' => $appel->called_at->toIso8601String()],
            'data'       => $this->resume($p->load('guichet', 'agent')),
        ]);
    }

    /** GET /api/preenregistrements/{p}/appels — historique des appels */
    public function appels(Request $request, P $preenregistrement): JsonResponse
    {
        PreenregistrementService::exigerAcces($request->user(), $preenregistrement);

        return response()->json(['data' => $preenregistrement->appels()->with('utilisateur:id,nom,prenom')->get()->map(fn ($a) => [
            'guichet' => $a->guichet, 'agent' => $a->utilisateur?->nom_complet, 'called_at' => $a->called_at->toIso8601String(),
        ])]);
    }

    /** POST /api/preenregistrements/{p}/liberer — l'agent rend la demande (usager absent…) */
    public function liberer(Request $request, P $preenregistrement): JsonResponse
    {
        $motif = $request->validate(['motif' => ['nullable', 'string', 'max:255']])['motif'] ?? null;
        $p = $this->service->liberer($preenregistrement, $request->user(), $motif);

        return response()->json(['message' => 'Demande libérée.', 'data' => $this->resume($p->load('guichet', 'agent'))]);
    }

    /** POST /api/preenregistrements/{p}/cloturer — annulation ou abandon, motivé */
    public function cloturer(Request $request, P $preenregistrement): JsonResponse
    {
        $data = $request->validate([
            'statut' => ['required', Rule::in([P::ANNULEE, P::ABANDONNEE])],
            'motif'  => ['required', 'string', 'min:3', 'max:255'],
        ]);
        $p = $this->service->cloturer($preenregistrement, $data['statut'], $request->user(), $data['motif']);

        return response()->json(['message' => 'Demande clôturée.', 'data' => $this->resume($p->load('guichet', 'agent'))]);
    }

    /** POST /api/preenregistrements/{p}/reaffecter — superviseur / administrateur, justifié */
    public function reaffecter(Request $request, P $preenregistrement): JsonResponse
    {
        $data = $request->validate([
            'guichet_id' => ['nullable', 'integer', 'exists:guichets,id'],
            'agent_id'   => ['nullable', 'integer', 'exists:utilisateurs,id'],
            'motif'      => ['required', 'string', 'min:3', 'max:255'],
        ]);
        $p = $this->affectations->reaffecter(
            $preenregistrement,
            isset($data['guichet_id']) ? Guichet::find($data['guichet_id']) : null,
            isset($data['agent_id']) ? Utilisateur::find($data['agent_id']) : null,
            $request->user(),
            $data['motif'],
        );

        return response()->json(['message' => 'Demande réaffectée.', 'data' => $this->resume($p->load('guichet', 'agent'))]);
    }

    /** POST /api/preenregistrements/{p}/maintenir — superviseur / administrateur, justifié */
    public function maintenir(Request $request, P $preenregistrement): JsonResponse
    {
        $motif = $request->validate(['motif' => ['required', 'string', 'min:3', 'max:255']])['motif'];
        $p = $this->affectations->maintenir($preenregistrement, $request->user(), $motif);

        return response()->json(['message' => 'Affectation maintenue.', 'data' => $this->resume($p->load('guichet', 'agent'))]);
    }

    // ── Interne ──────────────────────────────────────────────────────────────

    private function resume(P $p): array
    {
        return [
            'id'                 => $p->id,   // identifiant technique interne (jamais présenté comme un ticket)
            'civilite'           => $p->civilite,
            'civilite_libelle'   => $p->civiliteLibelle(),
            'nom'                => $p->nom,
            'prenom'             => $p->prenom,
            'telephone'          => $p->telephone,
            'adresse'            => $p->adresse,
            'service'            => $p->service,
            'service_libelle'    => P::SERVICES[$p->service] ?? $p->service,
            'type_demande'       => $p->type_demande,
            'type_service'       => $p->typeServiceDossier(),
            'motif_duplicata'    => $p->motif_duplicata,
            'motif_libelle'      => $p->motif_duplicata ? (P::MOTIFS[$p->motif_duplicata] ?? $p->motif_duplicata) : null,
            'motif_precision'    => $p->motif_precision,
            'motif_texte'        => $p->motifTexte(),   // préremplissage du formulaire officiel
            'statut'             => $p->statut,
            'a_reaffecter'       => $p->a_reaffecter,
            'guichet'            => $p->guichet ? ['id' => $p->guichet->id, 'numero' => $p->guichet->numero, 'libelle' => $p->guichet->libelle] : null,
            'agent'              => $p->agent ? ['id' => $p->agent->id, 'nom_complet' => $p->agent->nom_complet] : null,
            'usager_id'          => $p->usager_id,
            'dossier'            => $p->relationLoaded('dossier') && $p->dossier ? ['id' => $p->dossier->id, 'numero_dossier' => $p->dossier->numero_dossier] : ($p->dossier_id ? ['id' => $p->dossier_id] : null),
            'nb_appels'          => $p->nb_appels,
            'dernier_appel_at'   => $p->dernier_appel_at?->toIso8601String(),
            'arrivee_at'         => $p->created_at?->toIso8601String(),
            'affectee_at'        => $p->affectee_at?->toIso8601String(),
            'prise_en_charge_at' => $p->prise_en_charge_at?->toIso8601String(),
            'traitee_at'         => $p->traitee_at?->toIso8601String(),
        ];
    }

    /** Fiches usagers existantes probables (nom + prénom, ou téléphone) pour éviter les doublons */
    private function usagersCorrespondants(P $p): array
    {
        $chiffres = substr(preg_replace('/\D/', '', $p->telephone), -8);

        return Usager::query()
            ->where(function ($w) use ($p, $chiffres) {
                // Comparaison sans accents ni casse (translate natif PostgreSQL)
                $sansAccent = fn (string $expr) => "translate(lower(trim({$expr})), 'àâäáãéèêëíìîïóòôöõúùûüçñ', 'aaaaaeeeeiiiiooooouuuucn')";
                $w->where(fn ($x) => $x->whereRaw($sansAccent('nom') . ' = ' . $sansAccent('?'), [$p->nom])
                    ->whereRaw($sansAccent("coalesce(prenom, '')") . ' = ' . $sansAccent('?'), [$p->prenom]));
                if (strlen($chiffres) >= 8) {
                    $w->orWhereRaw("right(regexp_replace(coalesce(telephone, ''), '\\D', '', 'g'), 8) = ?", [$chiffres]);
                }
            })
            ->orderByDesc('updated_at')
            ->limit(5)
            ->get(['id', 'nom', 'prenom', 'telephone', 'adresse', 'numero_cni', 'date_naissance'])
            ->map(fn ($u) => $u->toArray() + [
                'meme_telephone' => strlen($chiffres) >= 8 && str_ends_with(preg_replace('/\D/', '', (string) $u->telephone), $chiffres),
            ])
            ->all();
    }
}
