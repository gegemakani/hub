<?php

namespace App\Http\Controllers;

use App\Models\Borne;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * V1.2 — Gestion des bornes d'accueil (administrateur).
 * La clé d'appareil n'est affichée qu'UNE fois, à la création ; seule son
 * empreinte SHA-256 est conservée. Une borne révoquée ne peut plus rien créer.
 */
class BorneAdminController extends Controller
{
    /** GET /api/admin/bornes */
    public function index(): JsonResponse
    {
        return response()->json(['data' => Borne::orderBy('nom')->get()->map(fn (Borne $b) => [
            'id' => $b->id, 'nom' => $b->nom, 'cle_apercu' => '…' . $b->cle_apercu,
            'active' => $b->active && ! $b->revoquee_at,
            'derniere_utilisation_at' => $b->derniere_utilisation_at?->toIso8601String(),
            'revoquee_at' => $b->revoquee_at?->toIso8601String(),
            'created_at' => $b->created_at?->toIso8601String(),
        ])]);
    }

    /** POST /api/admin/bornes — crée une borne et renvoie sa clé (une seule fois) */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['nom' => ['required', 'string', 'min:2', 'max:100', 'unique:bornes,nom']]);
        $cle = Str::random(48);
        $borne = Borne::create([
            'nom' => $data['nom'],
            'cle_hash' => Borne::empreinte($cle),
            'cle_apercu' => substr($cle, -4),
            'active' => true,
            'cree_par' => $request->user()->id,
        ]);

        return response()->json([
            'message' => 'Borne créée. Notez la clé : elle ne sera plus jamais affichée.',
            'data' => ['id' => $borne->id, 'nom' => $borne->nom, 'cle' => $cle],
        ], 201);
    }

    /** DELETE /api/admin/bornes/{borne} — révocation (la borne reste dans l'historique) */
    public function revoquer(Borne $borne): JsonResponse
    {
        $borne->forceFill(['active' => false, 'revoquee_at' => now()])->save();

        return response()->json(['message' => "Borne « {$borne->nom} » révoquée."]);
    }
}
