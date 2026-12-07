<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\Tag;
use App\Models\User;
use App\Support\CurrentUser;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Announcements: notices to everyone or one tag. People mark them read; the
 * person who posted one, and anyone who edits announcements, sees who hasn't.
 */
class AnnouncementController extends Controller
{
    public const PER_PAGE = 20;

    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $showExpired = $request->boolean('expired') && $me->can('announcements.edit');

        return view('announcements.index', [
            'announcements' => Announcement::for($me)->when(! $showExpired, fn ($query) => $query->current())
                ->with(['tag', 'author'])->withCount('reads')
                ->withExists(['reads as read_by_me' => fn ($query) => $query->where('user_id', $me->id)])
                ->latest('id')->paginate(self::PER_PAGE)->withQueryString(),
            'showExpired' => $showExpired,
        ]);
    }

    public function show(Announcement $announcement): View
    {
        $me = CurrentUser::get();
        abort_unless(Announcement::for($me)->whereKey($announcement->id)->exists() || $this->canManage($announcement, $me), 404);

        $readers = null;
        if ($this->canManage($announcement, $me)) {
            $reads = $announcement->reads()->pluck('read_at', 'user_id');
            $readers = $announcement->audience()->partition(fn (User $person): bool => $reads->has($person->id));
        }

        return view('announcements.show', [
            'announcement' => $announcement->load(['tag', 'author']),
            'readByMe' => $announcement->isReadBy($me),
            'readers' => $readers,
            'canManage' => $this->canManage($announcement, $me),
        ]);
    }

    /**
     * "Got it": marks it read by me.
     */
    public function read(Announcement $announcement): RedirectResponse
    {
        abort_unless(Announcement::for(CurrentUser::get())->whereKey($announcement->id)->exists(), 404);
        $announcement->markReadBy(CurrentUser::get());

        return back()->with('status', "Marked “{$announcement->title}” as read.");
    }

    public function create(): View
    {
        return view('announcements.form', ['announcement' => new Announcement, 'tags' => $this->tags()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $me = CurrentUser::get();
        $announcement = Announcement::create($this->validated($request) + ['author_id' => $me->id]);
        $announcement->markReadBy($me);

        return redirect()->route('announcements.show', $announcement)->with('status', "Posted to {$announcement->audienceLabel()}.");
    }

    public function edit(Announcement $announcement): View
    {
        abort_unless($this->canManage($announcement, CurrentUser::get()), 403);

        return view('announcements.form', ['announcement' => $announcement, 'tags' => $this->tags()]);
    }

    public function update(Request $request, Announcement $announcement): RedirectResponse
    {
        abort_unless($this->canManage($announcement, CurrentUser::get()), 403);
        $announcement->update($this->validated($request));

        return redirect()->route('announcements.show', $announcement)->with('status', 'Saved.');
    }

    public function destroy(Announcement $announcement): RedirectResponse
    {
        $announcement->delete();

        return redirect()->route('announcements.index')->with('status', "Removed “{$announcement->title}”.");
    }

    /**
     * Whoever posted it, or anyone who edits announcements.
     */
    private function canManage(Announcement $announcement, User $person): bool
    {
        return ($announcement->author_id === $person->id && $person->can('announcements.create')) || $person->can('announcements.edit');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:10000'],
            'tag_id' => ['nullable', 'integer', Rule::exists(Tag::class, 'id')->where('is_everyone', false)],
            'expires_on' => ['nullable', 'date', 'after_or_equal:today'],
        ], ['expires_on.after_or_equal' => 'It can’t stop showing before today.']) + ['tag_id' => null, 'expires_on' => null];
    }

    /**
     * @return Collection<int, Tag>
     */
    private function tags(): Collection
    {
        return Tag::where('is_everyone', false)->orderBy('name')->get(['id', 'name']);
    }
}
