<?php

namespace App\Http\Controllers;

use App\Models\PolicyAcknowledgement;
use App\Models\PolicyDocument;
use App\Models\Tag;
use App\Models\User;
use App\Support\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Company policies: people read and confirm them; a new version asks again.
 */
class PolicyController extends Controller
{
    public function index(): View
    {
        $me = CurrentUser::get();
        $canManage = $me->can('policies.edit');
        $policies = PolicyDocument::query()->when(! $canManage, fn (Builder $query) => $query->for($me))
            ->with('tag')->orderBy('title')->get();
        $mine = PolicyAcknowledgement::where('user_id', $me->id)->get()->groupBy('policy_document_id');

        return view('policies.index', [
            'policies' => $policies,
            'confirmedByMe' => $policies->mapWithKeys(fn (PolicyDocument $policy): array => [
                $policy->id => $mine->get($policy->id)?->firstWhere('version', $policy->version),
            ]),
            'forMe' => $policies->mapWithKeys(fn (PolicyDocument $policy): array => [$policy->id => $policy->isFor($me)]),
            'progress' => $canManage ? $policies->mapWithKeys(fn (PolicyDocument $policy): array => [$policy->id => $this->progress($policy)]) : collect(),
            'canManage' => $canManage,
        ]);
    }

    public function show(Request $request, PolicyDocument $policy): View
    {
        $me = CurrentUser::get();
        $canManage = $me->can('policies.edit');
        abort_unless($policy->isFor($me) || $canManage, 404);

        $version = $request->integer('version');
        $shown = $version > 0 && $version !== $policy->version ? $policy->versions()->where('version', $version)->firstOrFail() : null;

        return view('policies.show', [
            'policy' => $policy->load(['tag', 'owner', 'versions.publishedBy']),
            'shown' => $shown,
            'isForMe' => $policy->isFor($me),
            'confirmation' => $policy->confirmationBy($me),
            'earlier' => $policy->latestConfirmationBy($me),
            'progress' => $canManage ? $this->progress($policy) : null,
            'canManage' => $canManage,
        ]);
    }

    /**
     * "I have read and understood this": confirms the current version.
     */
    public function confirm(Request $request, PolicyDocument $policy): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($policy->isFor($me), 404);
        abort_unless($request->integer('version') === $policy->version, 409, 'This policy changed while you were reading it. Read the new version and confirm again.');

        $policy->acknowledgements()->firstOrCreate(['user_id' => $me->id, 'version' => $policy->version], ['acknowledged_at' => now()]);

        return redirect()->route('policies.show', $policy)->with('status', "Thanks. You confirmed “{$policy->title}”, version {$policy->version}.");
    }

    public function create(): View
    {
        return view('policies.form', ['policy' => new PolicyDocument, 'tags' => $this->tags(), 'people' => User::orderBy('name')->get(['id', 'name'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $me = CurrentUser::get();
        $policy = DB::connection((new PolicyDocument)->getConnectionName())->transaction(function () use ($data, $me): PolicyDocument {
            $policy = new PolicyDocument(collect($data)->only(['title', 'summary', 'tag_id', 'owner_id'])->all());
            $policy->publish($data['body'], null, $me);

            return $policy;
        });

        return redirect()->route('policies.show', $policy)->with('status', "Published “{$policy->title}”. Everyone it is for will be asked to confirm it.");
    }

    public function edit(PolicyDocument $policy): View
    {
        return view('policies.form', ['policy' => $policy, 'tags' => $this->tags(), 'people' => User::orderBy('name')->get(['id', 'name'])]);
    }

    /**
     * Title, summary and audience change in place; new text is a new version.
     */
    public function update(Request $request, PolicyDocument $policy): RedirectResponse
    {
        $data = $this->validated($request, $policy);
        $policy->fill(collect($data)->only(['title', 'summary', 'tag_id', 'owner_id'])->all());
        $changedText = $this->normalise($data['body']) !== $this->normalise($policy->body);

        if (! $changedText) {
            $policy->save();

            return redirect()->route('policies.show', $policy)->with('status', 'Saved. The text didn’t change, so nobody needs to confirm again.');
        }

        DB::connection($policy->getConnectionName())->transaction(fn () => $policy->publish($data['body'], $data['changes'] ?? null, CurrentUser::get()));

        return redirect()->route('policies.show', $policy)->with('status', "Published version {$policy->version}. Everyone it is for will be asked to confirm it again.");
    }

    public function destroy(PolicyDocument $policy): RedirectResponse
    {
        $policy->delete();

        return redirect()->route('policies.index')->with('status', "Removed “{$policy->title}” and its confirmations.");
    }

    /**
     * Who it is for, split into those who confirmed the current version and those who haven't.
     *
     * @return array{confirmed: Collection<int, User>, waiting: Collection<int, User>, at: Collection<int, mixed>}
     */
    private function progress(PolicyDocument $policy): array
    {
        $at = $policy->acknowledgements()->where('version', $policy->version)->pluck('acknowledged_at', 'user_id');
        [$confirmed, $waiting] = $policy->audience()->partition(fn (User $person): bool => $at->has($person->id));

        return ['confirmed' => $confirmed->values(), 'waiting' => $waiting->values(), 'at' => $at];
    }

    /**
     * @return array{title: string, summary: string|null, tag_id: int|null, owner_id: int|null, body: string, changes?: string|null}
     */
    private function validated(Request $request, ?PolicyDocument $policy = null): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:160', Rule::unique(PolicyDocument::class)->ignore($policy)],
            'summary' => ['nullable', 'string', 'max:300'],
            'tag_id' => ['nullable', 'integer', Rule::exists(Tag::class, 'id')->where('is_everyone', false)],
            'owner_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
            'body' => ['required', 'string', 'max:50000'],
            'changes' => ['nullable', 'string', 'max:300'],
        ], ['title.unique' => 'There is already a policy with that title.']) + ['summary' => null, 'tag_id' => null, 'owner_id' => null];
    }

    /**
     * Text compared without differences in line endings or trailing spaces.
     */
    private function normalise(string $text): string
    {
        return trim(preg_replace('/[ \t]+$/m', '', str_replace("\r\n", "\n", $text)));
    }

    /**
     * @return Collection<int, Tag>
     */
    private function tags(): Collection
    {
        return Tag::where('is_everyone', false)->orderBy('name')->get(['id', 'name']);
    }
}
