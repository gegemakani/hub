<?php

namespace App\Http\Controllers;

use App\Models\Dossier;
use App\Models\Reouverture;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pièces justificatives des réouvertures — V1.2.
 *
 * Les images ne sont plus exposées par une URL publique : elles sont servies
 * uniquement par cette route, après authentification et contrôle d'accès,
 * et chaque consultation est inscrite au journal d'audit (middleware).
 */
class PreuveController extends Controller
{
    /** GET /api/dossiers/{dossier}/reouvertures/{reouverture}/preuve */
    public function show(Request $request, Dossier $dossier, Reouverture $reouverture): Response
    {
        $user = $request->user();

        // Même règle que la consultation du dossier : un guichetier ne voit que ses dossiers
        if ($user->isGuichetier() && $dossier->agent_id !== $user->id) {
            abort(403, 'Accès non autorisé.');
        }

        if (! $reouverture->preuve_image) {
            abort(404, 'Aucune pièce justificative pour cette réouverture.');
        }

        // Ancien stockage (NULL) = disque public ; V1.2 = disque privé « local »
        $disque = $reouverture->preuve_disque ?: 'public';
        $stockage = Storage::disk($disque);

        if (! $stockage->exists($reouverture->preuve_image)) {
            abort(404, 'Pièce justificative introuvable.');
        }

        $mime = $stockage->mimeType($reouverture->preuve_image) ?: 'application/octet-stream';
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            abort(415, 'Type de fichier non autorisé.');
        }

        return $stockage->response($reouverture->preuve_image, 'preuve-' . $reouverture->id . '.' . pathinfo($reouverture->preuve_image, PATHINFO_EXTENSION), [
            'Content-Type'           => $mime,
            'Cache-Control'          => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ], 'inline');
    }
}
