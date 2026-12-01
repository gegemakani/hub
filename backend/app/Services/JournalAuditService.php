<?php

namespace App\Services;

use App\Models\JournalAudit;
use App\Models\Utilisateur;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Écriture dans le journal d'audit.
 * Ne lève jamais d'exception : un échec de journalisation ne doit pas
 * bloquer l'opération métier (il est alors tracé dans les logs serveur).
 */
class JournalAuditService
{
    /** Champs jamais enregistrés dans le journal. */
    private const CHAMPS_SENSIBLES = ['password', 'password_confirmation', 'current_password', 'token'];

    public static function enregistrer(
        ?Request $request,
        string $action,
        array $donnees = [],
        ?Utilisateur $utilisateur = null,
        ?string $cibleType = null,
        ?int $cibleId = null,
        ?int $statutHttp = null,
    ): void {
        try {
            $utilisateur ??= $request?->user();
            $route = $request?->route();

            JournalAudit::create([
                'utilisateur_id' => $utilisateur?->id,
                'role'           => $utilisateur ? strtolower(trim((string) $utilisateur->role)) : null,
                'action'         => mb_substr($action, 0, 100),
                'methode'        => $request?->method(),
                'route'          => $route?->getName() ? mb_substr($route->getName(), 0, 150) : null,
                'url'            => $request ? mb_substr($request->getRequestUri(), 0, 500) : null,
                'cible_type'     => $cibleType,
                'cible_id'       => $cibleId,
                'statut_http'    => $statutHttp,
                'donnees'        => $donnees ?: null,
                'ip'             => $request?->ip(),
                'user_agent'     => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
            ]);
        } catch (Throwable $e) {
            Log::error('Échec écriture journal d\'audit', ['action' => $action, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Charge utile de la requête, expurgée des champs sensibles.
     * Les fichiers sont remplacés par leur nom, taille et type.
     */
    public static function chargeUtile(Request $request): array
    {
        $donnees = $request->except(self::CHAMPS_SENSIBLES);

        foreach ($request->allFiles() as $cle => $fichier) {
            $fichiers = is_array($fichier) ? $fichier : [$fichier];
            $donnees[$cle] = array_map(fn ($f) => [
                'fichier' => $f->getClientOriginalName(),
                'taille'  => $f->getSize(),
                'type'    => $f->getClientMimeType(),
            ], $fichiers);
        }

        if (array_intersect(array_keys($request->all()), self::CHAMPS_SENSIBLES)) {
            $donnees['_champs_masques'] = array_values(array_intersect(array_keys($request->all()), self::CHAMPS_SENSIBLES));
        }

        // Limite la taille stockée
        $json = json_encode($donnees, JSON_UNESCAPED_UNICODE);
        if ($json !== false && strlen($json) > 20000) {
            return ['_tronque' => true, 'cles' => array_keys($donnees)];
        }

        return $donnees;
    }

    /**
     * Déduit la cible (type + id) à partir des paramètres de route liés à un modèle.
     *
     * @return array{0: ?string, 1: ?int}
     */
    public static function cible(Request $request): array
    {
        foreach ((array) $request->route()?->parameters() as $nom => $valeur) {
            if ($valeur instanceof Model) {
                return [class_basename($valeur), (int) $valeur->getKey()];
            }
            if (is_numeric($valeur)) {
                return [$nom, (int) $valeur];
            }
        }

        return [null, null];
    }
}
