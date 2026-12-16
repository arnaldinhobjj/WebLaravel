<?php

namespace App\Http\Controllers;

use App\Models\KbArticle;
use App\Models\KbArticleVote;
use App\Services\Workspace;
use App\Support\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * How-to articles people can search before raising a ticket.
 */
class KnowledgeBaseController extends Controller
{
    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $search = trim((string) $request->query('q', ''));
        $category = trim((string) $request->query('category', ''));
        $mayWrite = $me->can('knowledge_base.create');

        return view('knowledge-base.index', [
            'articles' => KbArticle::published()->withVotes()
                ->when($search !== '', fn (Builder $query) => $query->matching($search))
                ->when($category !== '', fn (Builder $query) => $query->where('category', $category))
                ->orderBy('category')->orderBy('title')->paginate(50)->withQueryString(),
            'popular' => $search === '' && $category === '' ? KbArticle::published()->where('view_count', '>', 0)->orderByDesc('view_count')->limit(5)->get(['id', 'title', 'view_count']) : collect(),
            'drafts' => $mayWrite ? KbArticle::where('is_published', false)
                ->when(! $me->can('knowledge_base.edit'), fn (Builder $query) => $query->where('author_id', $me->id))
                ->orderByDesc('updated_at')->get(['id', 'title', 'category', 'updated_at']) : collect(),
            'categories' => KbArticle::published()->distinct()->orderBy('category')->pluck('category'),
            'search' => $search,
            'category' => $category,
            'mayWrite' => $mayWrite,
        ]);
    }

    /**
     * Articles that may answer a ticket being written, for the new ticket
     * form to show under the subject.
     */
    public function suggest(Request $request): JsonResponse
    {
        $subject = mb_substr(trim((string) $request->query('q', '')), 0, 300);
        $description = mb_substr(trim((string) $request->query('more', '')), 0, 2000);

        return response()->json(KbArticle::suggestionsFor($subject, description: $description)->map(fn (KbArticle $article): array => [
            'title' => $article->title,
            'summary' => $article->summary,
            'url' => route('kb.show', $article, false),
        ])->all());
    }

    public function create(): View
    {
        return view('knowledge-base.form', ['article' => new KbArticle, 'categories' => KbArticle::categories()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $me = CurrentUser::get();
        $data = $this->validated($request);
        $article = KbArticle::create([
            ...$data, 'author_id' => $me->id, 'updated_by_id' => $me->id, 'published_at' => $data['is_published'] ? now() : null,
        ]);

        return redirect()->route('kb.show', $article)->with('status', $article->is_published ? 'Article published.' : 'Draft saved. Only people who write articles can see it.');
    }

    /**
     * Reads an article. Each read by someone other than its author counts
     * towards the most-read list.
     */
    public function show(KbArticle $article): View
    {
        $me = CurrentUser::get();
        $mayEdit = $article->isEditableBy($me);
        abort_unless($article->is_published || $mayEdit, 404);

        if ($article->is_published && $article->author_id !== $me->id) {
            $article->newQuery()->whereKey($article->id)->increment('view_count');
        }

        return view('knowledge-base.show', [
            'article' => $article->load(['author', 'updatedBy'])->loadCount([
                'votes as helpful_count' => fn (Builder $votes) => $votes->where('helpful', true),
                'votes as unhelpful_count' => fn (Builder $votes) => $votes->where('helpful', false),
            ]),
            'myVote' => $article->votes()->where('user_id', $me->id)->first()?->helpful,
            'related' => KbArticle::published()->where('category', $article->category)->whereKeyNot($article->id)->orderBy('title')->limit(5)->get(['id', 'title']),
            'mayEdit' => $mayEdit,
            'mayDelete' => $me->can('knowledge_base.delete'),
        ]);
    }

    public function edit(KbArticle $article): View
    {
        abort_unless($article->isEditableBy(CurrentUser::get()), 403);

        return view('knowledge-base.form', ['article' => $article, 'categories' => KbArticle::categories()]);
    }

    public function update(Request $request, KbArticle $article): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($article->isEditableBy($me), 403);
        $data = $this->validated($request);

        $article->update([
            ...$data, 'updated_by_id' => $me->id,
            'published_at' => $data['is_published'] ? ($article->published_at ?? now()) : null,
        ]);

        return redirect()->route('kb.show', $article)->with('status', $article->is_published ? 'Saved.' : 'Saved as a draft.');
    }

    public function destroy(KbArticle $article): RedirectResponse
    {
        $article->delete();

        return redirect()->route('kb.index')->with('status', "Deleted “{$article->title}”.");
    }

    /**
     * Records whether this helped; pressing the other button changes it.
     */
    public function vote(Request $request, KbArticle $article): RedirectResponse
    {
        abort_unless($article->is_published, 404);
        $data = $request->validate(['helpful' => ['required', 'boolean']]);

        KbArticleVote::updateOrCreate(['kb_article_id' => $article->id, 'user_id' => CurrentUser::get()->id], ['helpful' => (bool) $data['helpful']]);

        return redirect()->to(route('kb.show', $article).'#feedback')->with('status', $data['helpful'] ? 'Thanks, glad it helped.' : 'Thanks. If it didn’t answer your question, raise a ticket and we’ll improve the article.');
    }

    /**
     * @return array{title: string, category: string, summary: ?string, body: string, is_published: bool}
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'category' => ['required', 'string', 'max:60'],
            'summary' => ['nullable', 'string', 'max:300'],
            'body' => ['required', 'string', 'max:50000'],
            'is_published' => ['boolean'],
            'help_for' => ['nullable', Rule::in(array_keys(Workspace::helpAreas()))],
        ]);

        return [
            'title' => $data['title'], 'category' => trim($data['category']), 'summary' => $data['summary'] ?? null,
            'body' => $data['body'], 'is_published' => $request->boolean('is_published'),
            'help_for' => $data['help_for'] ?? null,
        ];
    }
}
