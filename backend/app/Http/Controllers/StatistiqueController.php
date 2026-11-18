<?php

namespace App\Http\Controllers;

use App\Models\Dossier;
use App\Models\PermisCategorie;
use App\Services\StatistiqueService;
use App\Support\XlsxWriter;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Module Statistiques & BI (administrateur).
 */
class StatistiqueController extends Controller
{
    public function __construct(private readonly StatistiqueService $service) {}

    /** GET /api/admin/statistiques */
    public function index(Request $request): JsonResponse
    {
        $filtres = $this->filtres($request);

        return response()->json([
            'filtres'  => $filtres,
            'genere_le' => now()->toIso8601String(),
            'data'     => $this->service->calculer($filtres),
            'options'  => $this->service->options(),
        ]);
    }

    /** GET /api/admin/statistiques/export?format=xlsx|pdf */
    public function export(Request $request): Response|BinaryFileResponse
    {
        $request->validate(['format' => ['required', Rule::in(['xlsx', 'pdf'])]]);

        $filtres = $this->filtres($request);
        $stats   = $this->service->calculer($filtres);
        $horodatage = now()->format('Ymd_His');

        if ($request->format === 'pdf') {
            $pdf = Pdf::loadView('pdf.statistiques', [
                'stats'    => $stats,
                'filtres'  => $this->libellesFiltres($filtres),
                'genereLe' => now(),
                'auteur'   => $request->user()->nom_complet,
            ])
                ->setPaper('a4', 'landscape')
                ->setOption('isHtml5ParserEnabled', true)
                ->setOption('isRemoteEnabled', false);

            return $pdf->download("DGTT-statistiques-{$horodatage}.pdf");
        }

        return $this->exportExcel($stats, $filtres, $horodatage);
    }

    // ── Internes ─────────────────────────────────────────────────────────────

    private function filtres(Request $request): array
    {
        $data = $request->validate([
            'date_debut'   => ['nullable', 'date'],
            'date_fin'     => ['nullable', 'date', 'after_or_equal:date_debut'],
            'type_service' => ['nullable', Rule::in(array_keys(Dossier::PREFIXES))],
            'statut'       => ['nullable', Rule::in(['en_attente', 'valide', 'rejete'])],
            'guichet_id'   => ['nullable', 'integer', 'exists:guichets,id'],
            'agent_id'     => ['nullable', 'integer', 'exists:utilisateurs,id'],
            'categorie'    => ['nullable', Rule::in(PermisCategorie::CATEGORIES)],
            'departement'  => ['nullable', 'string', 'max:100'],
        ], [
            'date_fin.after_or_equal' => 'La date de fin doit être postérieure ou égale à la date de début.',
        ]);

        return array_filter($data, fn ($v) => $v !== null && $v !== '');
    }

    private function libellesFiltres(array $f): array
    {
        $l = [];
        if (! empty($f['date_debut']))   $l['Du'] = \Illuminate\Support\Carbon::parse($f['date_debut'])->format('d/m/Y');
        if (! empty($f['date_fin']))     $l['Au'] = \Illuminate\Support\Carbon::parse($f['date_fin'])->format('d/m/Y');
        if (! empty($f['type_service'])) $l['Service'] = Dossier::TYPES_LABELS[$f['type_service']] ?? $f['type_service'];
        if (! empty($f['statut']))       $l['Statut'] = ['en_attente' => 'En attente', 'valide' => 'Validé', 'rejete' => 'Rejeté'][$f['statut']];
        if (! empty($f['guichet_id']))   $l['Guichet'] = \App\Models\Guichet::find($f['guichet_id'])?->libelle;
        if (! empty($f['agent_id']))     $l['Agent'] = \App\Models\Utilisateur::withTrashed()->find($f['agent_id'])?->nom_complet;
        if (! empty($f['categorie']))    $l['Catégorie'] = $f['categorie'];
        if (! empty($f['departement']))  $l['Département'] = $f['departement'];

        return $l;
    }

    private function exportExcel(array $s, array $filtres, string $horodatage): BinaryFileResponse
    {
        $i = $s['indicateurs'];
        $labels = ['en_attente' => 'En attente', 'valide' => 'Validé', 'rejete' => 'Rejeté'];
        $fmt = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d/m/Y H:i') : '';

        $filtresTxt = collect($this->libellesFiltres($filtres))->map(fn ($v, $k) => "{$k} : {$v}")->implode(' | ') ?: 'Aucun filtre';

        $x = (new XlsxWriter())
            ->ajouterFeuille('Indicateurs', ['Indicateur', 'Valeur'], [
                ['Filtres appliqués', $filtresTxt],
                ['Généré le', now()->format('d/m/Y H:i')],
                ['Nombre total de dossiers', $i['total_dossiers']],
                ['Dossiers validés', $i['valides']],
                ['Dossiers en attente', $i['en_attente']],
                ['Dossiers rejetés', $i['rejetes']],
                ['Titres provisoires non retirés', $i['provisoires_non_retires']],
                ['Titres définitifs non retirés', $i['definitifs_non_retires']],
                ['Doublons de permis détectés', $i['doublons_detectes']],
                ['Délai moyen soumission → validation (h)', $i['delai_moyen_validation_h']],
                ['Délai moyen validation → remise définitive (h)', $i['delai_moyen_remise_h']],
                ['Délai moyen soumission → remise définitive (h)', $i['delai_moyen_global_h']],
            ])
            ->ajouterFeuille('Par service', ['Service', 'Total', 'Validés', 'En attente', 'Rejetés', 'Délai validation (h)'],
                array_map(fn ($r) => [$r['libelle'], $r['total'], $r['valides'], $r['en_attente'], $r['rejetes'], $r['delai_validation_h']], $s['par_service']))
            ->ajouterFeuille('Par catégorie', ['Catégorie', 'Description', 'Dossiers'],
                array_map(fn ($r) => [$r['categorie'], $r['description'], $r['total']], $s['par_categorie']))
            ->ajouterFeuille('Par département', ['Département', 'Dossiers'],
                array_map(fn ($r) => [$r['departement'], $r['total']], $s['par_departement']))
            ->ajouterFeuille('Par agent', ['Agent', 'Rôle', 'Guichet', 'Dossiers créés', 'Créés validés', 'Créés rejetés', 'Décisions', 'Validations', 'Rejets', 'Délai moyen décision (h)', 'Remises provisoires', 'Remises définitives'],
                array_map(fn ($r) => [$r['nom'], $r['role'], $r['guichet'], $r['dossiers_crees'], $r['crees_valides'], $r['crees_rejetes'], $r['decisions'], $r['validations'], $r['rejets'], $r['delai_moyen_h'], $r['remises_provisoires'], $r['remises_definitives']], $s['par_agent']))
            ->ajouterFeuille('Par guichet', ['Guichet', 'Libellé', 'Total', 'Validés', 'En attente', 'Rejetés', 'Remis (définitif)', 'Délai validation (h)'],
                array_map(fn ($r) => [$r['numero'], $r['libelle'], $r['total'], $r['valides'], $r['en_attente'], $r['rejetes'], $r['remis_definitif'], $r['delai_validation_h']], $s['par_guichet']))
            ->ajouterFeuille('Évolution mensuelle', ['Mois', 'Total', 'Validés', 'En attente', 'Rejetés'],
                array_map(fn ($r) => [$r['periode'], $r['total'], $r['valides'], $r['en_attente'], $r['rejetes']], $s['evolution_mensuelle']))
            ->ajouterFeuille('Évolution annuelle', ['Année', 'Total', 'Validés', 'En attente', 'Rejetés'],
                array_map(fn ($r) => [$r['periode'], $r['total'], $r['valides'], $r['en_attente'], $r['rejetes']], $s['evolution_annuelle']))
            ->ajouterFeuille('Dossiers', ['N° dossier', 'Soumis le', 'Service', 'Statut', 'Nom', 'Prénom', 'CNI', 'Téléphone', 'Guichet', 'Agent', 'Décision', 'Décidé le', 'Validateur', 'Remise provisoire', 'Remise définitive', 'Catégories permis'],
                $this->service->lignesDetaillees($filtres)->map(fn ($r) => [
                    $r->numero_dossier, $fmt($r->date_soumission), Dossier::TYPES_LABELS[$r->type_service] ?? $r->type_service,
                    $labels[$r->statut] ?? $r->statut, $r->usager_nom, $r->usager_prenom, $r->numero_cni, $r->telephone,
                    $r->guichet, $r->agent, $r->decision ? ($labels[$r->decision] ?? $r->decision) : '', $fmt($r->date_validation),
                    $r->validateur, $fmt($r->remise_provisoire), $fmt($r->remise_definitive), $r->categories,
                ]));

        $chemin = tempnam(sys_get_temp_dir(), 'dgtt_xlsx_');
        $x->enregistrer($chemin);

        return response()->download($chemin, "DGTT-statistiques-{$horodatage}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }
}
