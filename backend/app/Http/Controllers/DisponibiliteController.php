<?php

namespace App\Http\Controllers;

use App\Models\DisponibiliteAgent as D;
use App\Models\Preenregistrement as P;
use App\Services\DisponibiliteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * V1.2 — Disponibilité de l'agent connecté (action EXPLICITE) et présence technique.
 */
class DisponibiliteController extends Controller
{
    public function __construct(private readonly DisponibiliteService $service) {}

    /** GET /api/disponibilite */
    public function show(Request $request): JsonResponse
    {
        return response()->json($this->etat($request, $this->service->etat($request->user())));
    }

    /** POST /api/presence — heartbeat : confirme la présence, n'active JAMAIS la disponibilité */
    public function presence(Request $request): JsonResponse
    {
        return response()->json($this->etat($request, $this->service->heartbeat($request->user())));
    }

    /** POST /api/disponibilite/disponible */
    public function disponible(Request $request): JsonResponse
    {
        return response()->json($this->etat($request, $this->service->passerDisponible($request->user())));
    }

    /** POST /api/disponibilite/pause */
    public function pause(Request $request): JsonResponse
    {
        $motif = $request->validate(['motif' => ['nullable', 'string', 'max:255']])['motif'] ?? null;

        return response()->json($this->etat($request, $this->service->passerEnPause($request->user(), $motif)));
    }

    /** POST /api/disponibilite/terminer */
    public function terminer(Request $request): JsonResponse
    {
        return response()->json($this->etat($request, $this->service->terminerDisponibilite($request->user())));
    }

    private function etat(Request $request, D $d): array
    {
        $u = $request->user()->loadMissing('guichet');

        return [
            'concerne'        => DisponibiliteService::estConcerne($u),
            'statut'          => $d->statut,
            'statut_libelle'  => D::LIBELLES[$d->statut] ?? $d->statut,
            'depuis'          => $d->statut_depuis?->toIso8601String(),
            'presence_recente' => DisponibiliteService::presenceRecente($d),
            'heartbeat'       => (int) config('borne.heartbeat'),
            'guichet'         => $u->guichet ? ['id' => $u->guichet->id, 'numero' => $u->guichet->numero, 'libelle' => $u->guichet->libelle, 'type' => $u->guichet->type] : null,
            'demandes'        => [
                'affectees' => P::where('guichet_id', $u->guichet_id)->whereIn('statut', [P::AFFECTEE, P::APPELEE])->count(),
                'en_cours'  => P::where('agent_id', $u->id)->where('statut', P::EN_COURS)->value('id'),
            ],
        ];
    }
}
