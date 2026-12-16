<?php

namespace App\Http\Controllers;

use App\Support\CurrentUser;
use Illuminate\Http\Response;

class TourController extends Controller
{
    /**
     * The first-run tour was finished or skipped, so it doesn't start again.
     */
    public function __invoke(): Response
    {
        $me = CurrentUser::get();
        if ($me->tour_completed_at === null) {
            $me->forceFill(['tour_completed_at' => now()])->save();
        }

        return response()->noContent();
    }
}
