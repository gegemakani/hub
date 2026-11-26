<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexDossierRequest;
use App\Http\Requests\StoreDossierRequest;
use App\Http\Resources\DossierResource;
use App\Models\CarteGrise;
use App\Models\Dossier;
use App\Models\Permis;
use App\Models\PermisCategorie;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class DossierController extends Controller
{
    /**
     * GET /api/dossiers
     * Liste paginée avec filtres avancés.
     * – Agent guichet : uniquement ses propres dossiers.
     * – Superviseur   : tous les dossiers.
     */
    public function index(IndexDossierRequest $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $query = Dossier::with(['usager', 'guichet', 'agent', 'validation', 'remiseProvisoire', 'remiseDefinitive']);

        // Périmètre selon le rôle
        if ($user->isGuichetier()) {
            $query->parAgent($user->id);
        }

        // Filtres
        if ($request->filled('statut')) {
            $query->where('statut', $request->statut);
        }

        if ($request->filled('type_service')) {
            $query->where('type_service', $request->type_service);
        }

        if ($request->filled('guichet_id')) {
            $query->where('guichet_id', $request->guichet_id);
        }

        if ($request->filled('search')) {
            $query->search($request->search);
        }

        if ($request->filled('date_debut')) {
            $query->whereDate('date_soumission', '>=', $request->date_debut);
        }

        if ($request->filled('date_fin')) {
            $query->whereDate('date_soumission', '<=', $request->date_fin);
        }

        // Tri
        $sortBy = $request->get('sort_by', 'date_soumission');
        $sortDir = $request->get('sort_dir', 'desc');
        $query->orderBy($sortBy, $sortDir);

        $perPage = min((int) $request->get('per_page', 15), 100);

        return DossierResource::collection(
            $query->paginate($perPage)->withQueryString()
        );
    }

    /**
     * POST /api/dossiers
     * Crée un dossier avec son sous-document (carte grise ou permis).
     */
    public function store(StoreDossierRequest $request): JsonResponse
    {
        DB::beginTransaction();

        try {
            $data = $request->validated();

            // 1. Création du dossier principal
            $agent = $request->user();
            $guichetId = $data['guichet_id'] ?? $agent->guichet_id;
            if (!$guichetId) {
                DB::rollBack();
                return response()->json([
                    'message' => 'Veuillez sélectionner un guichet valide pour créer le dossier.',
                ], 422);
            }

            $dossier = Dossier::create([
                'usager_id' => $data['usager_id'],
                'guichet_id' => $guichetId,
                'agent_id' => $agent->id,
                'type_service' => $data['type_service'],
                'statut' => 'en_attente',
            ]);

            // 2. Sous-document selon le type
            match ($data['type_service']) {
                'carte_grise_nouvelle',
                'carte_grise_duplicata' => $this->creerCarteGrise($dossier->id, $data['carte_grise']),
                'permis_nouveau',
                'permis_duplicata' => $this->creerPermis($dossier->id, $data['permis']),
                default => null,
            };

            // 3. V1.2 — Demande préenregistrée : liaison UNIQUE et passage à TRAITÉE
            //    (verrou sur la demande : pas de double création de dossier)
            $preenregistrement = null;
            if (! empty($data['preenregistrement_id'])) {
                $preenregistrement = app(\App\Services\PreenregistrementService::class)
                    ->lierDossier((int) $data['preenregistrement_id'], $dossier, $agent);
            }

            DB::commit();

            if ($preenregistrement) {
                app(\App\Services\PreenregistrementService::class)->apresTraitement($preenregistrement, $agent);
            }

            $dossier->load([
                'usager',
                'guichet',
                'agent',
                'carteGrise',
                'permis.categories',
            ]);

            Log::info('Dossier créé', [
                'numero' => $dossier->numero_dossier,
                'type_service' => $dossier->type_service,
                'agent_id' => $request->user()->id,
            ]);

            // Notification temps réel non bloquante : le dossier est déjà enregistré
            try {
                broadcast(new \App\Events\NotificationCreated(
                    type: 'nouveau_dossier',
                    message: "Nouveau dossier en attente : {$dossier->numero_dossier}",
                    dossier_id: $dossier->id,
                    numero_dossier: $dossier->numero_dossier,
                    timestamp: now()->toIso8601String(),
                ));
            } catch (Throwable $broadcastError) {
                Log::warning('Broadcast NotificationCreated ignoré (Reverb indisponible)', [
                    'dossier' => $dossier->numero_dossier,
                    'error' => $broadcastError->getMessage(),
                ]);
            }

            return response()->json([
                'message' => "Dossier {$dossier->numero_dossier} créé avec succès.",
                'data' => new DossierResource($dossier),
            ], 201);

        } catch (Throwable $e) {
            DB::rollBack();

            // Refus métier (droits, double création…) : renvoyé tel quel
            if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                return response()->json(['message' => $e->getMessage()], $e->getStatusCode());
            }

            Log::error('Échec création dossier', [
                'error' => $e->getMessage(),
                'agent' => $request->user()->id,
                'payload' => $request->validated(),
            ]);

            return response()->json([
                'message' => 'Une erreur est survenue lors de la création du dossier.',
                'debug' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    /**
     * PUT /api/dossiers/{dossier}
     * Mise à jour des informations par un validateur ou superviseur.
     * – Validateur : uniquement les dossiers en_attente.
     * – Superviseur : tous les statuts.
     */
    public function update(\Illuminate\Http\Request $request, Dossier $dossier): JsonResponse
    {
        $user = $request->user();

        // Autorisation : validateur, superviseur ou administrateur
        if (!$user?->peutValider()) {
            return response()->json(['message' => 'Accès non autorisé.'], 403);
        }

        // Un validateur ne peut modifier que les dossiers en attente ;
        // le superviseur et l'administrateur peuvent modifier quel que soit le statut.
        if (!$user->peutModifierToutStatut() && $dossier->statut !== 'en_attente') {
            return response()->json(['message' => 'Seuls les dossiers en attente peuvent être modifiés.'], 422);
        }

        $input = $request->all();
        if (is_array($input['usager'] ?? null) && array_key_exists('prenom', $input['usager'])) {
            $prenom = $input['usager']['prenom'];
            if ($prenom === null) {
                $input['usager']['prenom'] = null;
            } else {
                $prenom = (string) $prenom;
                $input['usager']['prenom'] = trim($prenom) === ''
                    ? null
                    : ucwords(mb_strtolower(trim($prenom)));
            }
            $request->merge(['usager' => $input['usager']]);
        }

        $data = $request->validate([
            // Usager
            'usager.nom' => ['sometimes', 'string', 'max:100'],
            'usager.prenom' => ['sometimes', 'nullable', 'string', 'max:100', 'regex:/^[\p{L}\s\-\']*$/u'],
            'usager.date_naissance' => ['sometimes', 'nullable', 'date', 'before:today'],
            'usager.lieu_naissance' => ['sometimes', 'nullable', 'string', 'max:150'],
            'usager.nationalite' => ['sometimes', 'nullable', 'string', 'max:80'],
            'usager.adresse' => ['sometimes', 'nullable', 'string', 'max:255'],
            'usager.telephone' => ['sometimes', 'nullable', 'string', 'max:25'],
            'usager.numero_cni' => ['sometimes', 'nullable', 'string', 'max:50'],
            'usager.profession' => ['sometimes', 'nullable', 'string', 'max:100'],
            // Carte grise
            'carte_grise.genre' => ['sometimes', 'nullable', 'string', 'max:80'],
            'carte_grise.marque_vehicule' => ['sometimes', 'nullable', 'string', 'max:80'],
            'carte_grise.type_vehicule' => ['sometimes', 'nullable', 'string', 'max:80'],
            'carte_grise.numero_chassis' => ['sometimes', 'nullable', 'string', 'max:17'],
            'carte_grise.source_energie' => ['sometimes', 'nullable', 'string', 'max:80'],
            'carte_grise.puissance_admin' => ['sometimes', 'nullable', 'string', 'max:50'],
            'carte_grise.places_assises' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:200'],
            'carte_grise.annee_mise_circulation' => ['sometimes', 'nullable', 'integer', 'min:1900', 'max:' . (date('Y') + 1)],
            'carte_grise.ancienne_immatriculation' => ['sometimes', 'nullable', 'string', 'max:20'],
            'carte_grise.motif_duplicata' => ['sometimes', 'nullable', 'string', 'max:255'],
            // Permis
            'permis.codification' => ['sometimes', 'nullable', 'string', 'max:255'],
            'permis.ancien_numero_permis' => ['sometimes', 'nullable', 'string', 'max:50'],
            'permis.motif_duplicata' => ['sometimes', 'nullable', 'string', 'max:255'],
            'permis.categories' => ['sometimes', 'array', 'min:1'],
            'permis.categories.*.id' => ['sometimes', 'integer', 'exists:permis_categories,id'],
            'permis.categories.*.categorie' => ['required_with:permis.categories', 'string', 'in:A,A1,B,C,D,E,F,G'],
            'permis.categories.*.numero_permis' => ['required_with:permis.categories', 'string', 'max:50'],
            'permis.categories.*.date_obtention' => ['required_with:permis.categories', 'date', 'before_or_equal:today'],
            'permis.categories.*.departement' => ['required_with:permis.categories', 'string', 'max:100'],
        ]);

        DB::beginTransaction();
        try {
            // Mettre à jour l'usager
            if (isset($data['usager'])) {
                $dossier->usager->update($data['usager']);
            }

            // Mettre à jour la carte grise
            if (isset($data['carte_grise']) && $dossier->carteGrise) {
                $dossier->carteGrise->update($data['carte_grise']);
            }

            // Mettre à jour le permis et ses catégories
            if (isset($data['permis']) && $dossier->permis) {
                $permisData = $data['permis'];
                $dossier->permis->update([
                    'codification' => array_key_exists('codification', $permisData) ? $permisData['codification'] : $dossier->permis->codification,
                    'ancien_numero_permis' => array_key_exists('ancien_numero_permis', $permisData) ? $permisData['ancien_numero_permis'] : $dossier->permis->ancien_numero_permis,
                    'motif_duplicata' => array_key_exists('motif_duplicata', $permisData) ? $permisData['motif_duplicata'] : $dossier->permis->motif_duplicata,
                ]);

                if (isset($permisData['categories'])) {
                    // Supprimer les anciennes catégories et recréer
                    $dossier->permis->categories()->delete();
                    foreach ($permisData['categories'] as $cat) {
                        \App\Models\PermisCategorie::create([
                            'permis_id' => $dossier->permis->id,
                            'categorie' => $cat['categorie'],
                            'numero_permis' => $cat['numero_permis'],
                            'date_obtention' => $cat['date_obtention'],
                            'departement' => $cat['departement'],
                        ]);
                    }
                }
            }

            DB::commit();

            $dossier->load(['usager', 'guichet', 'agent', 'carteGrise', 'permis.categories', 'validation', 'remiseProvisoire', 'remiseDefinitive', 'derniereReouverture']);

            Log::info('Dossier modifié', [
                'numero' => $dossier->numero_dossier,
                'modifie_par' => $request->user()->id,
            ]);

            return response()->json([
                'message' => 'Dossier mis à jour avec succès.',
                'data' => new DossierResource($dossier),
            ]);

        } catch (Throwable $e) {
            DB::rollBack();
            Log::error('Échec modification dossier', ['error' => $e->getMessage()]);
            return response()->json([
                'message' => 'Une erreur est survenue.',
                'debug' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    /**
     * GET /api/dossiers/{dossier}
     * Détail complet d'un dossier.
     */
    public function show(Dossier $dossier): JsonResponse
    {
        // Un guichetier ne peut voir que ses propres dossiers
        if (
            request()->user()->isGuichetier()
            && $dossier->agent_id !== request()->user()->id
        ) {
            return response()->json(['message' => 'Accès non autorisé.'], 403);
        }

        $dossier->load([
            'usager',
            'guichet',
            'agent',
            'validation.superviseur',
            'remiseProvisoire.agent',
            'remiseDefinitive.agent',
            'carteGrise',
            'permis.categories',
            'derniereReouverture.superviseur',
        ]);

        return response()->json([
            'data' => new DossierResource($dossier),
        ]);
    }

    // ── Méthodes privées ──────────────────────────────────────────────────────

    private function creerCarteGrise(int $dossierId, array $data): void
    {
        CarteGrise::create([
            'dossier_id' => $dossierId,
            'genre' => $data['genre'] ?? null,
            'marque_vehicule' => $data['marque_vehicule'] ?? null,
            'type_vehicule' => $data['type_vehicule'] ?? null,
            'numero_chassis' => $data['numero_chassis'] ?? null,
            'source_energie' => $data['source_energie'] ?? null,
            'puissance_admin' => $data['puissance_admin'] ?? null,
            'places_assises' => $data['places_assises'] ?? null,
            'annee_mise_circulation' => $data['annee_mise_circulation'] ?? null,
            'ancienne_immatriculation' => $data['ancienne_immatriculation'] ?? null,
            'motif_duplicata' => $data['motif_duplicata'] ?? null,
        ]);
    }

    private function creerPermis(int $dossierId, array $data): void
    {
        $permis = Permis::create([
            'dossier_id' => $dossierId,
            'codification' => $data['codification'] ?? null,
            'ancien_numero_permis' => $data['ancien_numero_permis'] ?? null,
            'motif_duplicata' => $data['motif_duplicata'] ?? null,
        ]);

        foreach ($data['categories'] as $cat) {
            PermisCategorie::create(array_merge($cat, ['permis_id' => $permis->id]));
        }
    }
}
