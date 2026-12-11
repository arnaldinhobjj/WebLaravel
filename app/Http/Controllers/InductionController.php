<?php

namespace App\Http\Controllers;

use App\Models\SiteInduction;
use App\Models\User;
use App\Support\CurrentUser;
use App\Support\Like;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Site inductions: who has had the site safety induction, staff and
 * contractors, and when it runs out.
 */
class InductionController extends Controller
{
    public function index(Request $request): View
    {
        $filter = array_key_exists($chosen = (string) $request->string('filter'), SiteInduction::FILTERS) ? $chosen : 'all';
        $search = trim((string) $request->string('q'));

        $inductions = SiteInduction::with(['user', 'inductedBy'])
            ->when($filter === 'expiring', fn ($query) => $query->expiring())
            ->when($filter === 'expired', fn ($query) => $query->expired())
            ->when($search !== '', function ($query) use ($search): void {
                $like = Like::contains($search);
                $query->where(fn ($inner) => $inner->whereRaw('contractor_name like ? escape \'!\'', [$like])->orWhereRaw('company like ? escape \'!\'', [$like])
                    ->orWhereIn('user_id', User::whereRaw('name like ? escape \'!\'', [$like])->pluck('id')));
            })
            ->orderBy('expires_on')->paginate(30)->withQueryString();

        return view('inductions.index', [
            'inductions' => $inductions,
            'filter' => $filter,
            'search' => $search,
            'counts' => ['all' => SiteInduction::count(), 'expiring' => SiteInduction::expiring()->count(), 'expired' => SiteInduction::expired()->count()],
            'people' => User::whereNotIn('id', SiteInduction::whereNotNull('user_id')->pluck('user_id'))->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'who' => ['required', Rule::in(['staff', 'contractor'])],
            'user_id' => ['exclude_unless:who,staff', 'required', 'integer', Rule::exists(User::class, 'id'), Rule::unique(SiteInduction::class, 'user_id')],
            'contractor_name' => ['exclude_unless:who,contractor', 'required', 'string', 'max:80'],
            'company' => ['exclude_unless:who,contractor', 'required', 'string', 'max:80',
                Rule::unique(SiteInduction::class, 'company')->where('contractor_name', $request->string('contractor_name')->trim()->value())],
            'inducted_on' => ['required', 'date', 'before_or_equal:today', 'after:'.today()->subMonths(SiteInduction::VALID_MONTHS)->toDateString()],
            'note' => ['nullable', 'string', 'max:200'],
        ], [
            'user_id.required' => 'Choose who was inducted.',
            'user_id.unique' => 'They already have an induction on record; renew it instead.',
            'company.unique' => 'That contractor already has an induction on record; renew it instead.',
            'inducted_on.before_or_equal' => 'Record inductions once they have happened.',
            'inducted_on.after' => 'That induction would already have run out.',
        ]);

        $induction = SiteInduction::create([
            'user_id' => $data['user_id'] ?? null,
            'contractor_name' => $data['contractor_name'] ?? null,
            'company' => $data['company'] ?? null,
            'inducted_on' => $data['inducted_on'],
            'expires_on' => Carbon::parse($data['inducted_on'])->addMonths(SiteInduction::VALID_MONTHS),
            'inducted_by_id' => CurrentUser::get()->id,
            'note' => $data['note'] ?? null,
        ]);

        return redirect()->route('inductions.index')->with('status', "Inducted {$induction->name()} until {$induction->expires_on->format('j M Y')}.");
    }

    /**
     * Inducted again today, so it runs for another twelve months.
     */
    public function renew(SiteInduction $induction): RedirectResponse
    {
        $induction->update(['inducted_on' => today(), 'expires_on' => today()->addMonths(SiteInduction::VALID_MONTHS), 'inducted_by_id' => CurrentUser::get()->id]);

        return back()->with('status', "Renewed {$induction->name()} until {$induction->expires_on->format('j M Y')}.");
    }

    public function destroy(SiteInduction $induction): RedirectResponse
    {
        $induction->delete();

        return back()->with('status', "Removed the induction for {$induction->name()}.");
    }
}
