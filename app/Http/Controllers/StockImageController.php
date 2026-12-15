<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\SiteDesign\StockImages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class StockImageController extends Controller
{
    public function index(Request $request, Site $site): JsonResponse
    {
        Gate::authorize('update', $site);
        abort_unless(StockImages::enabled(), 404);
        $input = $request->validate([
            'q' => ['required', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:20'],
        ]);

        return response()->json(StockImages::search(trim($input['q']), (int) ($input['page'] ?? 1)));
    }

    public function store(Request $request, Site $site): JsonResponse
    {
        Gate::authorize('update', $site);
        abort_unless(StockImages::enabled(), 404);
        $input = $request->validate(['photo' => ['required', 'integer', 'min:1']]);

        $image = StockImages::import($site, (int) $input['photo']);

        return response()->json([
            'id' => $image->id,
            'name' => $image->name,
            'archived' => false,
            'url' => route('site-media.show', [$site, $image], absolute: false),
        ], 201);
    }
}
