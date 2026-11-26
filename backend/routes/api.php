<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AppelController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BorneAdminController;
use App\Http\Controllers\BorneController;
use App\Http\Controllers\DisponibiliteController;
use App\Http\Controllers\PreenregistrementController;
use App\Http\Controllers\SupervisionController;
use App\Http\Controllers\DossierController;
use App\Http\Controllers\DisplayQueueController;
use App\Http\Controllers\DoublonController;
use App\Http\Controllers\FileAppelController;
use App\Http\Controllers\GuichetController;
use App\Http\Controllers\JournalAuditController;
use App\Http\Controllers\PreuveController;
use App\Http\Controllers\TtsController;
use App\Http\Controllers\StatistiqueController;
use App\Http\Controllers\PdfController;
use App\Http\Controllers\RemiseController;
use App\Http\Controllers\ReouvertureController;
use App\Http\Controllers\UsagerController;
use App\Http\Controllers\ValidationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| DGTT Hub — Routes API v1
|--------------------------------------------------------------------------
|
| Préfixe global : /api  (défini dans bootstrap/app.php)
|
| Groupes :
|   - Public      → throttle:10,1  (10 req/min)
|   - Auth        → throttle:180,1 (180 req/min) + Sanctum
|   - Admin       → administrateur uniquement (middleware role:administrateur)
|   - Validateur  → validateur + superviseur + administrateur (peutValider)
|   - Superviseur → superviseur + administrateur (remises, impression)
|   - Toutes les opérations d'un administrateur sont journalisées (audit.admin)
|
*/

// ── Synthèse vocale (public, throttle serré) ──────────────────────────────
// V1.2 : moteur LOCAL espeak-ng par défaut — aucun nom d'usager envoyé hors du réseau.
// Fournisseur externe uniquement si TTS_FOURNISSEUR=google (choix explicite).
Route::get('tts', [TtsController::class, 'lire'])
    ->middleware('throttle:30,1')
    ->name('tts');

// ── Écran file d'attente (fallback polling) ───────────────────────────────
Route::get('display/queue/recent', [DisplayQueueController::class, 'index'])
    ->middleware('throttle:120,1')
    ->name('display.queue.recent');


// ── V1.2 — Borne d'accueil (clé d'appareil, sans compte agent) ─────────────
Route::prefix('borne')->name('borne.')
    ->middleware(['borne', 'throttle:borne'])
    ->group(function () {
        Route::get('configuration',      [BorneController::class, 'configuration'])->name('configuration');
        Route::post('preenregistrements', [BorneController::class, 'preenregistrer'])->name('preenregistrer');
        Route::post('information',        [BorneController::class, 'information'])->name('information');
    });

Route::prefix('auth')
    ->name('auth.')
    ->middleware('throttle:12,1')
    ->group(function () {
        Route::post('login', [AuthController::class, 'login'])
            ->name('login');
    });

// ── Routes protégées (Sanctum) ─────────────────────────────────────────────
// compte.actif : un compte désactivé perd l'accès immédiatement (sessions révoquées)
// audit.admin  : journalise toutes les opérations de l'administrateur et, pour
//                tous les rôles, les consultations de données sensibles (V1.2)
Route::middleware(['auth:sanctum', 'compte.actif', 'throttle:600,1', 'audit.admin'])
    ->group(function () {

        // ── Auth ──────────────────────────────────────────────────────────
        Route::prefix('auth')->name('auth.')->group(function () {
            Route::post('logout', [AuthController::class, 'logout'])->name('logout');
            Route::get('me',      [AuthController::class, 'me'])->name('me');
        });

        // ── Espace administrateur (contrôle serveur : role:administrateur) ─
        Route::prefix('admin')
            ->name('admin.')
            ->middleware('role:administrateur')
            ->group(function () {
                // Comptes utilisateurs
                Route::prefix('utilisateurs')->name('utilisateurs.')->group(function () {
                    Route::get('/',                [AdminController::class, 'index'])->name('index');
                    Route::post('/',               [AdminController::class, 'store'])->name('store');
                    Route::put('/{utilisateur}',    [AdminController::class, 'update'])->name('update');
                    Route::patch('/{utilisateur}',  [AdminController::class, 'update']);
                    Route::delete('/{utilisateur}', [AdminController::class, 'destroy'])->name('destroy');
                });

                // Guichets (pas de suppression : désactivation uniquement)
                Route::prefix('guichets')->name('guichets.')->group(function () {
                    Route::get('/',            [GuichetController::class, 'adminIndex'])->name('index');
                    Route::post('/',           [GuichetController::class, 'store'])->name('store');
                    Route::put('/{guichet}',   [GuichetController::class, 'update'])->name('update');
                    Route::patch('/{guichet}', [GuichetController::class, 'update']);
                });

                // Statistiques & BI
                Route::get('statistiques',        [StatistiqueController::class, 'index'])->name('statistiques.index');
                Route::get('statistiques/export', [StatistiqueController::class, 'export'])->name('statistiques.export');

                // Journal d'audit (lecture seule)
                Route::get('journal', [JournalAuditController::class, 'index'])->name('journal.index');
            });

        // ── File d'appel persistante ──────────────────────────────────────
        Route::get('file-appel', [FileAppelController::class, 'index'])
            ->middleware('role:guichetier,validateur,superviseur,administrateur,appelant')
            ->name('file-appel.index');

        // ── Guichets ──────────────────────────────────────────────────────
        Route::get('guichets', [GuichetController::class, 'index'])
            ->name('guichets.index');

        // ── Usagers (V1.2 : moindre privilège, rôle appelant exclu) ──────
        Route::prefix('usagers')->name('usagers.')
            ->middleware('role:guichetier,validateur,superviseur,administrateur')
            ->group(function () {
            Route::get('/',          [UsagerController::class, 'index'])->name('index');
            Route::post('/',         [UsagerController::class, 'store'])->name('store');
            Route::get('/{usager}',  [UsagerController::class, 'show'])->name('show');
            Route::put('/{usager}',  [UsagerController::class, 'update'])->name('update');
            Route::patch('/{usager}',[UsagerController::class, 'update']);
        });

        // ── Dossiers ──────────────────────────────────────────────────────
        Route::prefix('dossiers')->name('dossiers.')->group(function () {

            // Appel écran file d'attente (rôles explicitement autorisés, appelant compris)
            Route::post('/{dossier}/appeler', [AppelController::class, 'store'])
                ->middleware('role:guichetier,validateur,superviseur,administrateur,appelant')
                ->name('appeler');

            // V1.2 : moindre privilège — l'appelant n'accède qu'à la file d'appel
            Route::middleware('role:guichetier,validateur,superviseur,administrateur')->group(function () {
            Route::get('/',           [DossierController::class, 'index'])->name('index');
            Route::post('/',          [DossierController::class, 'store'])->name('store');
            Route::get('/{dossier}',   [DossierController::class, 'show'])->name('show');
            Route::put('/{dossier}',   [DossierController::class, 'update'])->name('update');
            Route::patch('/{dossier}', [DossierController::class, 'update']);

            // Remise (guichetier ou superviseur)
            Route::post('/{dossier}/remise', [RemiseController::class, 'store'])
                ->name('remise.store');

            // Validation (validateur + superviseur)
            Route::post('/{dossier}/valider', [ValidationController::class, 'store'])
                ->name('valider');

            // Réouverture d'un dossier rejeté (superviseur uniquement, via Request::authorize)
            Route::post('/{dossier}/reouverture', [ReouvertureController::class, 'store'])
                ->name('reouverture.store');

            // V1.2 : pièce justificative d'une réouverture (authentifiée, journalisée)
            Route::get('/{dossier}/reouvertures/{reouverture}/preuve', [PreuveController::class, 'show'])
                ->scopeBindings()
                ->name('reouvertures.preuve');

            // Doublons de permis (validateur, superviseur, administrateur)
            Route::get('/{dossier}/doublons', [DoublonController::class, 'show'])
                ->name('doublons');

            // PDF (superviseur / administrateur, via PdfController check)
            Route::get('/{dossier}/pdf', [PdfController::class, 'dossier'])
                ->name('pdf');
            });
        });

        // ── V1.2 — Présence technique et disponibilité EXPLICITE de l'agent ──
        Route::post('presence', [DisponibiliteController::class, 'presence'])->name('presence');
        Route::prefix('disponibilite')->name('disponibilite.')->group(function () {
            Route::get('/',            [DisponibiliteController::class, 'show'])->name('show');
            Route::post('disponible',  [DisponibiliteController::class, 'disponible'])->name('disponible');
            Route::post('pause',       [DisponibiliteController::class, 'pause'])->name('pause');
            Route::post('terminer',    [DisponibiliteController::class, 'terminer'])->name('terminer');
        });

        // ── V1.2 — Demandes préenregistrées (droits par guichet dans le service) ──
        Route::prefix('preenregistrements')->name('preenregistrements.')
            ->middleware('role:guichetier,superviseur,administrateur')
            ->group(function () {
                Route::get('/',                             [PreenregistrementController::class, 'index'])->name('index');
                Route::get('/{preenregistrement}',          [PreenregistrementController::class, 'show'])->name('show');
                Route::post('/{preenregistrement}/prendre-en-charge', [PreenregistrementController::class, 'prendreEnCharge'])->name('prendre_en_charge');
                Route::post('/{preenregistrement}/appeler', [PreenregistrementController::class, 'appeler'])->name('appeler');
                Route::get('/{preenregistrement}/appels',   [PreenregistrementController::class, 'appels'])->name('appels');
                Route::post('/{preenregistrement}/liberer', [PreenregistrementController::class, 'liberer'])->name('liberer');
                Route::post('/{preenregistrement}/cloturer', [PreenregistrementController::class, 'cloturer'])->name('cloturer');
                Route::middleware('role:superviseur,administrateur')->group(function () {
                    Route::post('/{preenregistrement}/reaffecter', [PreenregistrementController::class, 'reaffecter'])->name('reaffecter');
                    Route::post('/{preenregistrement}/maintenir',  [PreenregistrementController::class, 'maintenir'])->name('maintenir');
                });
            });

        // ── V1.2 — Supervision des guichets et des agents ──────────────────
        Route::prefix('supervision')->name('supervision.')
            ->middleware('role:superviseur,administrateur')
            ->group(function () {
                Route::get('guichets', [SupervisionController::class, 'guichets'])->name('guichets');
                Route::get('statistiques', [SupervisionController::class, 'statistiques'])->name('statistiques');
                Route::get('statistiques/export', [SupervisionController::class, 'exporter'])->name('statistiques.export');
                Route::post('agents/{utilisateur}/statut',    [SupervisionController::class, 'forcerStatut'])->name('agents.statut');
                Route::get('agents/{utilisateur}/historique', [SupervisionController::class, 'historique'])->name('agents.historique');
            });

        // ── V1.2 — Bornes d'accueil (administrateur) ───────────────────────
        Route::prefix('admin/bornes')->name('admin.bornes.')
            ->middleware('role:administrateur')
            ->group(function () {
                Route::get('/',          [BorneAdminController::class, 'index'])->name('index');
                Route::post('/',         [BorneAdminController::class, 'store'])->name('store');
                Route::delete('/{borne}', [BorneAdminController::class, 'revoquer'])->name('revoquer');
            });
    });
