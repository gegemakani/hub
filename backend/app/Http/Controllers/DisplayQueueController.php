<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class DisplayQueueController extends Controller
{
    private const RECENT_CALLS_CACHE_KEY = 'display_queue_recent_calls_v1';

    /**
     * GET /api/display/queue/recent
     * Fallback pour les écrans: retourne les derniers appels, même si le WS a décroché.
     */
    public function index(Request $request): JsonResponse
    {
        $limit = max(1, min((int) $request->query('limit', 15), 50));

        $rows = Cache::get(self::RECENT_CALLS_CACHE_KEY, []);
        if (!is_array($rows)) {
            $rows = [];
        }

        $rows = array_values(array_filter($rows, function (array $row): bool {
            return isset($row['numero'], $row['nom'], $row['guichet'], $row['called_at']);
        }));

        usort($rows, static function (array $a, array $b): int {
            return strcmp((string) ($b['called_at'] ?? ''), (string) ($a['called_at'] ?? ''));
        });

        return response()->json([
            'data' => array_slice($rows, 0, $limit),
        ]);
    }
}
