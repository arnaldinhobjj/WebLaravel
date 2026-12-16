<?php

namespace App\Http\Controllers;

use App\Services\GlobalSearch;
use App\Services\Workspace;
use App\Support\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The search box's results across registers: a page after Enter, or JSON
 * for the list that opens while typing.
 */
class FindController extends Controller
{
    public function __invoke(Request $request): View|JsonResponse
    {
        $term = mb_substr(trim((string) $request->string('q')), 0, 100);

        $me = CurrentUser::get();
        $pages = Workspace::pagesFor($me, $term, $request->wantsJson() ? 6 : 20);
        $pagesGroup = $pages === [] ? [] : [['label' => __('Pages'), 'more' => null, 'items' => $pages]];

        if ($request->wantsJson()) {
            return response()->json(['groups' => [...$pagesGroup, ...GlobalSearch::for($me, $term, 4)]]);
        }

        return view('find', ['term' => $term, 'groups' => [...$pagesGroup, ...GlobalSearch::for($me, $term, 20)]]);
    }
}
