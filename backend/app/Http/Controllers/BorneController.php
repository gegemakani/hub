<?php

namespace App\Http\Controllers;

use App\Models\Borne;
use App\Models\BorneEvenement;
use App\Models\Guichet;
use App\Models\Preenregistrement;
use App\Services\PreenregistrementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * V1.2 — API de la borne d'accueil (authentifiée par clé d'appareil).
 *
 * La borne ne crée JAMAIS de dossier officiel : uniquement une demande
 * préenregistrée, affectée automatiquement à un guichet disponible.
 * Aucune référence technique n'est renvoyée à la borne (pas de ticket).
 */
class BorneController extends Controller
{
    public function __construct(private readonly PreenregistrementService $service) {}

    /** GET /api/borne/configuration */
    public function configuration(Request $request): JsonResponse
    {
        $info = $this->guichetInformation();

        return response()->json([
            'borne'              => $request->attributes->get('borne')->nom,
            'delai_inactivite'   => (int) config('borne.delai_inactivite'),
            'delai_confirmation' => (int) config('borne.delai_confirmation'),
            'guichet_information' => $info ? ['numero' => $info->numero, 'libelle' => $info->libelle] : null,
        ]);
    }

    /** POST /api/borne/preenregistrements */
    public function preenregistrer(Request $request): JsonResponse
    {
        $data = $request->validate([
            'civilite'        => ['required', Rule::in(array_keys(Preenregistrement::CIVILITES))],
            'nom'             => ['required', 'string', 'min:2', 'max:100', 'regex:/^[\pL\s\'\-\.]+$/u'],
            'prenom'          => ['required', 'string', 'min:2', 'max:100', 'regex:/^[\pL\s\'\-\.]+$/u'],
            'telephone'       => ['required', 'string', 'regex:/^\+?[0-9 ]{9,20}$/'],
            'adresse'         => ['required', 'string', 'min:3', 'max:255'],
            'service'         => ['required', Rule::in(array_keys(Preenregistrement::SERVICES))],
            'type_demande'    => ['required', Rule::in(array_keys(Preenregistrement::TYPES))],
            'motif_duplicata' => ['nullable', 'required_if:type_demande,duplicata', 'prohibited_if:type_demande,nouveau', Rule::in(array_keys(Preenregistrement::MOTIFS))],
            'motif_precision' => ['nullable', 'required_if:motif_duplicata,autre', 'string', 'max:255'],
        ], [
            'nom.regex'                    => 'Le nom ne doit contenir que des lettres.',
            'prenom.regex'                 => 'Le prénom ne doit contenir que des lettres.',
            'telephone.regex'              => 'Numéro de téléphone invalide.',
            'motif_duplicata.required_if'  => 'Veuillez choisir le motif du duplicata.',
            'motif_precision.required_if'  => 'Veuillez préciser le motif.',
        ]);

        $data['nom']       = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $data['nom'])));
        $data['prenom']    = mb_convert_case(trim(preg_replace('/\s+/u', ' ', $data['prenom'])), MB_CASE_TITLE);
        $data['telephone'] = preg_replace('/\s+/', ' ', trim($data['telephone']));
        $data['adresse']   = trim($data['adresse']);
        if (($data['motif_duplicata'] ?? null) !== 'autre') {
            $data['motif_precision'] = null;
        }

        $p = $this->service->creer($data, $request->attributes->get('borne'));

        // Ne jamais afficher un guichet qui n'a pas été effectivement attribué
        return response()->json([
            'statut'  => $p->statut === Preenregistrement::AFFECTEE ? 'affectee' : 'en_attente',
            'guichet' => $p->statut === Preenregistrement::AFFECTEE && $p->guichet
                ? ['numero' => $p->guichet->numero, 'libelle' => $p->guichet->libelle]
                : null,
        ], 201);
    }

    /** POST /api/borne/information — orientation obligatoire vers le guichet d'information */
    public function information(Request $request): JsonResponse
    {
        $g = $this->guichetInformation();
        BorneEvenement::create([
            'borne_id'   => $request->attributes->get('borne')->id,
            'type'       => 'information',
            'guichet_id' => $g?->id,
        ]);

        return response()->json([
            'guichet' => $g ? ['numero' => $g->numero, 'libelle' => $g->libelle] : null,
        ]);
    }

    private function guichetInformation(): ?Guichet
    {
        return Guichet::where('type', Guichet::TYPE_INFORMATION)->where('actif', true)->orderBy('numero')->first()
            ?? Guichet::where('numero', config('borne.guichet_information'))->first();
    }
}
