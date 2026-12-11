<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\SicknessAbsence;
use App\Support\CurrentUser;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Sickness absence over the last year with each person's Bradford score.
 * Everyone sees their own and their reports'; HR see everyone.
 */
class SicknessController extends Controller
{
    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $seesAll = $me->can('sickness.view_all');
        $people = User::query()->when(! $seesAll, fn ($query) => $query->where(fn ($mine) => $mine->whereKey($me->id)->orWhere('manager_id', $me->id)))
            ->orderBy('name')->get(['id', 'name', 'job_title', 'manager_id']);

        $rows = SicknessAbsence::forPeople($people)
            ->filter(fn (array $row): bool => $row['days'] > 0 || $row['user']->id === $me->id)
            ->sortByDesc(fn (array $row): string => str_pad((string) $row['score'], 8, '0', STR_PAD_LEFT).str_pad((string) $row['days'], 4, '0', STR_PAD_LEFT))
            ->values();

        return view('sickness.index', ['rows' => $rows, 'seesAll' => $seesAll]);
    }

    public function show(User $person): View
    {
        $me = CurrentUser::get();
        abort_unless($me->can('sickness.view_all') || $person->id === $me->id || $person->manager_id === $me->id, 404);

        return view('sickness.show', ['person' => $person, 'row' => SicknessAbsence::forPeople(collect([$person]))->first()]);
    }
}
