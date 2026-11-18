<?php

namespace App\Http\Controllers;

use App\Models\JournalAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class JournalAuditController extends Controller
{
    /**
     * GET /api/admin/journal
     * Consultation du journal d'audit (lecture seule, administrateur).
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'action'         => ['nullable', 'string', 'max:100'],
            'utilisateur_id' => ['nullable', 'integer'],
            'date_debut'     => ['nullable', 'date'],
            'date_fin'       => ['nullable', 'date', 'after_or_equal:date_debut'],
            'per_page'       => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $q = JournalAudit::with('utilisateur')->latest('created_at')->latest('id');

        if ($request->filled('action')) {
            $q->where('action', 'ilike', '%' . $request->action . '%');
        }
        if ($request->filled('utilisateur_id')) {
            $q->where('utilisateur_id', $request->utilisateur_id);
        }
        if ($request->filled('date_debut')) {
            $q->whereDate('created_at', '>=', $request->date_debut);
        }
        if ($request->filled('date_fin')) {
            $q->whereDate('created_at', '<=', $request->date_fin);
        }

        $page = $q->paginate(min((int) $request->get('per_page', 30), 100))->withQueryString();

        $page->getCollection()->transform(fn (JournalAudit $j) => [
            'id'          => $j->id,
            'date'        => $j->created_at?->toIso8601String(),
            'utilisateur' => $j->utilisateur?->nom_complet,
            'role'        => $j->role,
            'action'      => $j->action,
            'methode'     => $j->methode,
            'url'         => $j->url,
            'cible_type'  => $j->cible_type,
            'cible_id'    => $j->cible_id,
            'statut_http' => $j->statut_http,
            'donnees'     => $j->donnees,
            'ip'          => $j->ip,
        ]);

        return response()->json($page);
    }
}
