<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Synthèse vocale des annonces (écran web et secours de l'application TV) — V1.2.
 *
 * Par défaut (TTS_FOURNISSEUR=local), l'audio est produit sur le serveur par
 * espeak-ng (installé dans l'image Docker) : aucun nom d'usager ne quitte le
 * réseau de l'administration. Le fournisseur externe Google n'est utilisé que
 * s'il est explicitement choisi (TTS_FOURNISSEUR=google).
 */
class TtsController extends Controller
{
    public function lire(Request $request): Response
    {
        $texte = trim((string) $request->query('text', ''));
        if ($texte === '' || mb_strlen($texte) > 300) {
            return response('', 400);
        }

        $fournisseur = (string) config('tts.fournisseur', 'local');

        if ($fournisseur === 'google') {
            return $this->google($texte);
        }

        return $this->local($texte);
    }

    private function local(string $texte): Response
    {
        $binaire = (new ExecutableFinder())->find('espeak-ng');
        if ($binaire === null) {
            Log::warning('TTS local indisponible : espeak-ng introuvable');
            return response('', 503);
        }

        $audio = Cache::remember('tts:local:' . sha1($texte), now()->addHours(12), function () use ($binaire, $texte) {
            // Arguments passés sans shell : aucune injection possible via le texte
            $process = new Process([$binaire, '-v', 'fr-fr', '-s', '145', '-p', '45', '--stdout', $texte]);
            $process->setTimeout(10);
            $process->run();

            return $process->isSuccessful() && strlen($process->getOutput()) > 100
                ? base64_encode($process->getOutput())
                : null;
        });

        if ($audio === null) {
            Cache::forget('tts:local:' . sha1($texte));
            return response('', 503);
        }

        return response(base64_decode($audio), 200, [
            'Content-Type'  => 'audio/wav',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /** Fournisseur externe — uniquement sur choix explicite (données transmises hors réseau). */
    private function google(string $texte): Response
    {
        $url = 'https://translate.google.com/translate_tts?' . http_build_query([
            'ie' => 'UTF-8', 'q' => $texte, 'tl' => 'fr', 'client' => 'tw-ob', 'ttsspeed' => '0.9',
        ]);
        $ctx = stream_context_create(['http' => [
            'header'  => "User-Agent: Mozilla/5.0\r\n",
            'timeout' => 8,
        ]]);

        for ($i = 0; $i < 3; $i++) {
            $audio = @file_get_contents($url, false, $ctx);
            if ($audio !== false && strlen($audio) > 100) {
                return response($audio, 200, ['Content-Type' => 'audio/mpeg', 'Cache-Control' => 'public, max-age=3600']);
            }
        }

        return response('', 502);
    }
}
