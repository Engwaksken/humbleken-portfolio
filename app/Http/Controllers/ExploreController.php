<?php

namespace App\Http\Controllers;

use App\Support\Feed;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class ExploreController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filters = $request->validate(Feed::RULES);

        return view('explore', [
            'feed' => Feed::paginate($filters),
            'search' => trim($filters['q'] ?? ''),
            'activeType' => $filters['type'] ?? null,
            'showingSaved' => filled($filters['items'] ?? null),
        ]);
    }
}
