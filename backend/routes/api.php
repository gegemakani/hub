<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AppelController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DossierController;
use App\Http\Controllers\DisplayQueueController;
use App\Http\Controllers\GuichetController;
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
|   - Admin       → administrateur uniquement
|   - Validateur  → validateur + superviseur (peutValider)
|   - Superviseur → superviseur uniquement
|
*/

// ── TTS Proxy (public, throttle serré) ────────────────────────────────────
Route::get('tts', function (\Illuminate\Http\Request $request) {
    $text = trim($request->query('text', ''));
    if ($text === '' || mb_strlen($text) > 300) {
        return response('', 400);
    }

    $url = 'https://translate.google.com/translate_tts?' . http_build_query([
        'ie'       => 'UTF-8',
        'q'        => $text,
        'tl'       => 'fr',
        'client'   => 'tw-ob',
        'ttsspeed' => '0.9',
    ]);
    $ctx = stream_context_create(['http' => [
        'header'  => "User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36\r\n",
        'timeout' => 8,
    ]]);

    // 3 tentatives
    for ($i = 0; $i < 3; $i++) {
        $audio = @file_get_contents($url, false, $ctx);
        if ($audio !== false && strlen($audio) > 100) {
            return response($audio, 200, [
                'Content-Type'  => 'audio/mpeg',
                'Cache-Control' => 'public, max-age=3600',
            ]);
        }
    }

    return response('', 502);
})->middleware('throttle:30,1')->name('tts');

// ── Écran file d'attente (fallback polling) ───────────────────────────────
Route::get('display/queue/recent', [DisplayQueueController::class, 'index'])
    ->middleware('throttle:120,1')
    ->name('display.queue.recent');


Route::prefix('auth')
    ->name('auth.')
    ->middleware('throttle:12,1')
    ->group(function () {
        Route::post('login', [AuthController::class, 'login'])
            ->name('login');
    });

// ── Routes protégées (Sanctum) ─────────────────────────────────────────────
Route::middleware(['auth:sanctum', 'throttle:600,1'])
    ->group(function () {

        // ── Auth ──────────────────────────────────────────────────────────
        Route::prefix('auth')->name('auth.')->group(function () {
            Route::post('logout', [AuthController::class, 'logout'])->name('logout');
            Route::get('me',      [AuthController::class, 'me'])->name('me');
        });

        // ── Admin : gestion des utilisateurs ──────────────────────────────
        Route::prefix('admin/utilisateurs')
            ->name('admin.utilisateurs.')
            ->group(function () {
                Route::get('/',                    [AdminController::class, 'index'])->name('index');
                Route::post('/',                   [AdminController::class, 'store'])->name('store');
                Route::put('/{utilisateur}',        [AdminController::class, 'update'])->name('update');
                Route::patch('/{utilisateur}',      [AdminController::class, 'update']);
                Route::delete('/{utilisateur}',     [AdminController::class, 'destroy'])->name('destroy');
            });

        // ── Guichets ──────────────────────────────────────────────────────
        Route::get('guichets', [GuichetController::class, 'index'])
            ->name('guichets.index');

        // ── Usagers ───────────────────────────────────────────────────────
        Route::prefix('usagers')->name('usagers.')->group(function () {
            Route::get('/',          [UsagerController::class, 'index'])->name('index');
            Route::post('/',         [UsagerController::class, 'store'])->name('store');
            Route::get('/{usager}',  [UsagerController::class, 'show'])->name('show');
            Route::put('/{usager}',  [UsagerController::class, 'update'])->name('update');
            Route::patch('/{usager}',[UsagerController::class, 'update']);
        });

        // ── Dossiers ──────────────────────────────────────────────────────
        Route::prefix('dossiers')->name('dossiers.')->group(function () {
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

            // Appel écran file d'attente (appelant uniquement)
            Route::post('/{dossier}/appeler', [AppelController::class, 'store'])
                ->name('appeler');

            // PDF (superviseur uniquement, via PdfController check)
            Route::get('/{dossier}/pdf', [PdfController::class, 'dossier'])
                ->name('pdf');
        });
    });
