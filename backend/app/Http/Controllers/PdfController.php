<?php

namespace App\Http\Controllers;

use App\Events\TicketCalled;
use App\Models\Dossier;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Throwable;

class PdfController extends Controller
{
    /**
     * GET /api/dossiers/{dossier}/pdf
     * Génère et télécharge le PDF d'un dossier validé (superviseur uniquement).
     */
    public function dossier(Request $request, Dossier $dossier): Response
    {
        // Autorisation : superviseur uniquement
        if (!$request->user()->peutImprimerPdf()) {
            abort(403, 'Seul un superviseur peut imprimer un dossier.');
        }

        // Seuls les dossiers validés peuvent être imprimés
        if ($dossier->statut === 'en_attente') {
            abort(422, 'Ce dossier est encore en attente de validation.');
        }

        // Chargement de toutes les relations nécessaires au PDF
        $dossier->load([
            'usager',
            'guichet',
            'agent',
            'validation.superviseur',
            'remiseProvisoire.agent',
            'remiseDefinitive.agent',
            'carteGrise',
            'permis.categories',
        ]);

        // Sélection du template selon le type de service
        $view = match ($dossier->type_service) {
            'carte_grise_duplicata' => 'pdf.carte_grise',
            'permis_nouveau', 'permis_duplicata' => 'pdf.permis',
            default => 'pdf.dossier',
        };

        $pdf = Pdf::loadView($view, ['dossier' => $dossier])
            ->setPaper('a4', 'portrait')
            ->setOption('dpi', 150)
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isRemoteEnabled', false);

        $filename = "DGTT-{$dossier->numero_dossier}.pdf";

        Log::info('PDF généré', [
            'numero_dossier' => $dossier->numero_dossier,
            'superviseur' => $request->user()->id,
        ]);

        // Appel écran file d'attente (non bloquant — Reverb peut être hors ligne)
        try {
            $supervisor = $request->user()->load('guichet');
            $dossier->loadMissing(['agent.guichet']);

            // Guichet : celui du superviseur s'il en a un, sinon celui du dossier/agent
            $guichet = $supervisor->guichet?->libelle
                ?? $supervisor->guichet?->numero
                ?? $dossier->guichet?->libelle
                ?? $dossier->guichet?->numero
                ?? $dossier->agent?->guichet?->libelle
                ?? $dossier->agent?->guichet?->numero;

            if ($guichet) {
                broadcast(new TicketCalled(
                    numero:  $dossier->numero_dossier,
                    nom:     $dossier->usager
                        ? "{$dossier->usager->prenom} {$dossier->usager->nom}"
                        : $dossier->numero_dossier,
                    guichet: $guichet,
                ));
            }
        } catch (Throwable $broadcastError) {
            Log::warning('Broadcast TicketCalled ignoré (Reverb indisponible)', [
                'dossier' => $dossier->numero_dossier,
                'error'   => $broadcastError->getMessage(),
            ]);
        }

        return $pdf->download($filename);
    }
}
