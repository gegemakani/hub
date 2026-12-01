<?php

namespace App\Services;

use App\Models\Dossier;
use Illuminate\Support\Facades\DB;

/**
 * Détection des doublons de permis de conduire.
 *
 * Deux catégories de permis sont considérées comme doublons lorsque
 * les TROIS critères concordent simultanément :
 *   - numéro de permis  (comparé sans casse, espaces, tirets ni ponctuation) ;
 *   - catégorie         (A, A1, B, …) ;
 *   - département/lieu  (comparé sans casse, accents, espaces ni tirets).
 *
 * La recherche couvre TOUT l'historique, y compris les dossiers archivés
 * logiquement (soft delete) : aucune condition sur dossiers.deleted_at.
 */
class DoublonPermisService
{
    /**
     * Expression SQL de normalisation du numéro de permis.
     * ⚠ Doit rester identique à l'index idx_permis_categories_doublon_numero.
     */
    public static function sqlNumero(string $colonne): string
    {
        return "regexp_replace(upper({$colonne}), '[^A-Z0-9]', '', 'g')";
    }

    /** Expression SQL de normalisation du département. */
    public static function sqlDepartement(string $colonne): string
    {
        $avec = 'àâäáãéèêëíìîïóòôöõúùûüçñÀÂÄÁÃÉÈÊËÍÌÎÏÓÒÔÖÕÚÙÛÜÇÑ';
        $sans = 'aaaaaeeeeiiiiooooouuuucnAAAAAEEEEIIIIOOOOOUUUUCN';

        return "regexp_replace(upper(translate({$colonne}, '{$avec}', '{$sans}')), '[^A-Z0-9]', '', 'g')";
    }

    /** Condition de jointure « même permis » entre deux alias de permis_categories. */
    public static function sqlConcordance(string $a, string $b): string
    {
        return self::sqlNumero("{$a}.numero_permis") . ' = ' . self::sqlNumero("{$b}.numero_permis")
            . " AND trim({$a}.categorie) = trim({$b}.categorie)"
            . ' AND ' . self::sqlDepartement("{$a}.departement") . ' = ' . self::sqlDepartement("{$b}.departement")
            . ' AND ' . self::sqlNumero("{$a}.numero_permis") . " <> ''";
    }

    /**
     * Doublons d'un dossier de permis : catégories d'AUTRES dossiers
     * (y compris archivés) concordant sur numéro + catégorie + département.
     *
     * @return array<int, array<string, mixed>>
     */
    public function pourDossier(Dossier $dossier): array
    {
        if (! $dossier->est_permis) {
            return [];
        }

        $concordance = self::sqlConcordance('src', 'pc');

        $lignes = DB::select("
            SELECT
                trim(src.categorie)      AS categorie,
                src.numero_permis        AS numero_permis_saisi,
                src.departement          AS departement_saisi,
                d.id                     AS dossier_id,
                d.numero_dossier,
                d.type_service,
                d.statut,
                d.date_soumission,
                d.deleted_at,
                pc.numero_permis         AS numero_permis_existant,
                pc.departement           AS departement_existant,
                u.nom                    AS usager_nom,
                u.prenom                 AS usager_prenom
            FROM permis_categories src
            JOIN permis p_src ON p_src.id = src.permis_id
            JOIN permis_categories pc ON {$concordance}
            JOIN permis p ON p.id = pc.permis_id
            JOIN dossiers d ON d.id = p.dossier_id
            LEFT JOIN usagers u ON u.id = d.usager_id
            WHERE p_src.dossier_id = ?
              AND p.dossier_id <> ?
            ORDER BY d.date_soumission ASC, d.id ASC
        ", [$dossier->id, $dossier->id]);

        return array_map(fn ($l) => $this->formater($l), $lignes);
    }

    /**
     * Nombre de dossiers de permis comportant au moins une catégorie
     * déjà présente dans un dossier ANTÉRIEUR (id plus petit, archivé ou non).
     * Le premier dossier n'est donc pas compté : seuls les doublons le sont.
     *
     * @param  string  $sousRequeteIds  Sous-requête SQL renvoyant les ids de dossiers à considérer
     * @param  array<int, mixed>  $bindings
     */
    public function compterDossiersEnDoublon(string $sousRequeteIds, array $bindings): int
    {
        $concordance = self::sqlConcordance('pc', 'pc2');

        $res = DB::selectOne("
            SELECT count(DISTINCT p.dossier_id) AS total
            FROM permis_categories pc
            JOIN permis p ON p.id = pc.permis_id
            WHERE p.dossier_id IN ({$sousRequeteIds})
              AND EXISTS (
                  SELECT 1
                  FROM permis_categories pc2
                  JOIN permis p2 ON p2.id = pc2.permis_id
                  WHERE p2.dossier_id < p.dossier_id
                    AND {$concordance}
              )
        ", $bindings);

        return (int) ($res->total ?? 0);
    }

    private function formater(object $l): array
    {
        $statutLabels = ['en_attente' => 'En attente', 'valide' => 'Validé', 'rejete' => 'Rejeté'];
        $nomUsager    = trim(($l->usager_prenom ? $l->usager_prenom . ' ' : '') . ($l->usager_nom ?? ''));

        return [
            'categorie'              => $l->categorie,
            'numero_permis_saisi'    => $l->numero_permis_saisi,
            'departement_saisi'      => $l->departement_saisi,
            'dossier_id'             => (int) $l->dossier_id,
            'numero_dossier'         => $l->numero_dossier,
            'type_service'           => $l->type_service,
            'type_service_label'     => Dossier::TYPES_LABELS[$l->type_service] ?? $l->type_service,
            'statut'                 => $l->statut,
            'statut_label'           => $statutLabels[$l->statut] ?? $l->statut,
            'date_soumission'        => $l->date_soumission ? \Illuminate\Support\Carbon::parse($l->date_soumission)->toIso8601String() : null,
            'archive'                => $l->deleted_at !== null,
            'numero_permis_existant' => $l->numero_permis_existant,
            'departement_existant'   => $l->departement_existant,
            'usager'                 => $nomUsager !== '' ? $nomUsager : null,
        ];
    }
}
