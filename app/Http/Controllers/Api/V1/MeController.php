<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Contracts\MobileSessionContributor;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController extends Controller
{
    /**
     * @param  iterable<MobileSessionContributor>  $contributors
     */
    public function __construct(private readonly iterable $contributors) {}

    public function __invoke(Request $request): JsonResponse
    {
        $snapshot = [];

        foreach ($this->contributors as $contributor) {
            $snapshot[$contributor->key()] = $contributor->payload($request->user());
        }

        return response()->json($snapshot);
    }
}
