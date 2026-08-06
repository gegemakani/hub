<?php

namespace App\Http\Controllers;

use App\Http\Resources\GuichetResource;
use App\Models\Guichet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class GuichetController extends Controller
{
    /**
     * GET /api/guichets
     * Liste tous les guichets actifs.
     */
    public function index(): AnonymousResourceCollection
    {
        $guichets = Guichet::actif()->get();

        return GuichetResource::collection($guichets);
    }
}
