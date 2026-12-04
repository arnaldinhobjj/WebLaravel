<?php

namespace App\Http\Controllers;

use App\Support\CurrentUser;
use App\Support\Exports;
use Illuminate\View\View;

/**
 * Every CSV export the person may download, in one place.
 */
class ExportController extends Controller
{
    public function index(): View
    {
        return view('reports.exports', ['exports' => Exports::for(CurrentUser::get())]);
    }
}
