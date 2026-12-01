<?php

namespace App\Console\Commands;

use App\Models\Reouverture;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * V1.2 — Transfert des pièces justificatives antérieures du disque « public »
 * vers le stockage privé.
 *
 * Par défaut : SIMULATION (aucune écriture). Avec --executer : copie,
 * vérification de l'empreinte SHA-256, puis mise à jour de preuve_disque.
 * Les fichiers d'origine ne sont supprimés qu'avec --supprimer-originaux,
 * après vérification réussie (préservation des historiques).
 */
class SecuriserPreuves extends Command
{
    protected $signature = 'dgtt:preuves:securiser {--executer : Effectuer réellement le transfert} {--supprimer-originaux : Supprimer les fichiers publics après copie vérifiée}';

    protected $description = 'Transfère les pièces justificatives du disque public vers le stockage privé';

    public function handle(): int
    {
        $executer = (bool) $this->option('executer');
        $public = Storage::disk('public');
        $prive = Storage::disk('local');
        $stats = ['a_traiter' => 0, 'copiees' => 0, 'manquantes' => 0, 'erreurs' => 0];

        Reouverture::query()
            ->whereNotNull('preuve_image')
            ->whereNull('preuve_disque')
            ->orderBy('id')
            ->each(function (Reouverture $r) use ($executer, $public, $prive, &$stats) {
                $stats['a_traiter']++;

                if (! $public->exists($r->preuve_image)) {
                    $stats['manquantes']++;
                    $this->warn("Réouverture #{$r->id} : fichier introuvable ({$r->preuve_image})");
                    return;
                }

                if (! $executer) {
                    return;
                }

                $contenu = $public->get($r->preuve_image);
                $prive->put($r->preuve_image, $contenu);

                if (hash('sha256', (string) $prive->get($r->preuve_image)) !== hash('sha256', (string) $contenu)) {
                    $stats['erreurs']++;
                    $this->error("Réouverture #{$r->id} : empreinte différente après copie, originale conservée");
                    return;
                }

                $r->forceFill(['preuve_disque' => 'local'])->save();
                $stats['copiees']++;

                if ($this->option('supprimer-originaux')) {
                    $public->delete($r->preuve_image);
                }
            });

        $this->table(['À traiter', 'Copiées', 'Introuvables', 'Erreurs'], [array_values($stats)]);
        if (! $executer) {
            $this->info('Simulation uniquement. Relancer avec --executer pour effectuer le transfert.');
        }

        return $stats['erreurs'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
