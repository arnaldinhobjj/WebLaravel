<?php

namespace App\Http\Controllers;

use App\Ai\Skills\Recipe;
use App\Ai\Skills\Skill;
use App\Ai\Skills\SkillRegistry;
use App\Models\AiConnection;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AiSetting;
use App\Models\AiTask;
use App\Models\AiToken;
use App\Services\Files\FileStore;
use App\Support\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The /ai page: chat with your own local AI (your browser talks to it
 * directly) and your saved chats; /ai/setup holds your connection settings and
 * tokens that let your AI use Fort Vale. Everything here belongs to one person only.
 */
class AiController extends Controller
{
    /** Five 200 KB text files would still fit after the chat's own fields. */
    private const MAX_META_BYTES = 1_100_000;

    /** A stored chat image: "<uuid>.<extension>", kept in the person's own folder. */
    private const IMAGE_ID = '[0-9a-f-]{36}\\.(png|jpg|gif|webp)';

    private const IMAGE_EXTENSIONS = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp'];

    public function index(Request $request, SkillRegistry $skills): View
    {
        $me = CurrentUser::get();
        $conversation = $request->integer('c') ? $this->own(AiConversation::findOrFail($request->integer('c'))) : null;
        $connections = AiConnection::where('user_id', $me->id)->orderBy('id')->get();

        return view('ai.index', [
            'settings' => AiSetting::for($me),
            'connections' => $connections,
            // Handed only to the owner's browser, which talks to the AI directly.
            'browserConnections' => $connections->map(fn (AiConnection $c): array => [
                'id' => $c->id, 'name' => $c->name, 'provider' => $c->provider, 'base_url' => $c->base_url, 'model' => $c->model, 'api_key' => $c->api_key,
            ])->values(),
            'connection' => $connections->firstWhere('id', $conversation?->connection_id ?? $request->integer('connection')) ?? $connections->first(),
            'conversations' => AiConversation::where('user_id', $me->id)->latest('updated_at')->latest('id')->limit(100)->get(),
            'conversation' => $conversation,
            // An action's AI task writing in this chat (see ai/report), if any.
            'task' => $conversation ? AiTask::where('conversation_id', $conversation->id)->latest('id')->first() : null,
            'lastMessageId' => $conversation?->messages->max('id') ?? 0,
            'history' => $conversation?->messages->map(fn (AiMessage $message) => ['id' => $message->id, 'role' => $message->role, 'content' => $message->content, 'meta' => $message->meta])->values() ?? collect(),
            'skills' => [
                'abilities' => array_values(array_map(fn (Skill $skill): array => [
                    'name' => $skill->toolName(),
                    'title' => $skill->title(),
                    'description' => $skill->description(),
                    'schema' => $skill->inputSchema(),
                    'changes' => $skill->changesThings(),
                ], $skills->availableAbilities($me))),
                'recipes' => array_values(array_map(fn (Recipe $recipe): array => [
                    'name' => $recipe->toolName(),
                    'title' => $recipe->title(),
                    'description' => $recipe->description(),
                    'arguments' => $recipe->arguments(),
                ], $skills->availableRecipes($me))),
            ],
        ]);
    }

    /**
     * /ai/setup: your AIs (local or cloud), their instructions, and MCP tokens.
     */
    public function setup(): View
    {
        $me = CurrentUser::get();

        return view('ai.setup', [
            'settings' => AiSetting::for($me),
            'connections' => AiConnection::where('user_id', $me->id)->orderBy('id')->get(),
            'tokens' => Gate::allows('ai.connect') ? AiToken::where('user_id', $me->id)->with(['calls' => fn ($q) => $q->limit(5)])->latest('id')->get() : collect(),
            'newToken' => session('new_ai_token'),
        ]);
    }

    /**
     * Instructions (system prompt) for all your AIs.
     */
    public function saveSettings(Request $request): RedirectResponse
    {
        $data = $request->validate(['system_prompt' => ['nullable', 'string', 'max:4000']]);
        AiSetting::for(CurrentUser::get())->fill(['system_prompt' => $data['system_prompt'] ?? null])->save();

        return back()->with('status', 'Instructions saved.');
    }

    public function storeConnection(Request $request): RedirectResponse
    {
        $connection = AiConnection::create(['user_id' => CurrentUser::get()->id] + $this->validatedConnection($request));

        return redirect()->route('ai.index', ['connection' => $connection->id])->with('status', "“{$connection->name}” added.");
    }

    public function updateConnection(Request $request, AiConnection $connection): RedirectResponse
    {
        $this->ownConnection($connection)->update($this->validatedConnection($request, $connection));

        return back()->with('status', "“{$connection->name}” saved.");
    }

    public function destroyConnection(AiConnection $connection): RedirectResponse
    {
        $this->ownConnection($connection)->delete();

        return redirect()->route('ai.setup')->with('status', "“{$connection->name}” removed. Chats with it are kept.");
    }

    public function storeConversation(Request $request): JsonResponse
    {
        $me = CurrentUser::get();
        $connectionId = $request->integer('connection_id') ?: null;
        abort_if($connectionId !== null && ! AiConnection::where('user_id', $me->id)->whereKey($connectionId)->exists(), 404);

        $conversation = AiConversation::create(['user_id' => $me->id, 'connection_id' => $connectionId]);

        return response()->json(['id' => $conversation->id, 'url' => route('ai.index', ['c' => $conversation->id])], 201);
    }

    /**
     * Saves one turn of a chat: your message, the AI's answer, and any skills
     * used along the way (in order).
     */
    public function storeMessages(Request $request, AiConversation $conversation): JsonResponse
    {
        $this->own($conversation);
        $data = $request->validate([
            'messages' => ['required', 'array', 'min:1', 'max:40'],
            'messages.*.role' => ['required', Rule::in(['user', 'assistant', 'tool'])],
            'messages.*.content' => ['present', 'nullable', 'string', 'max:200000'],
            'messages.*.meta' => ['nullable', 'array'],
            'messages.*.meta.attachments' => ['sometimes', 'array', 'max:5'],
            'messages.*.meta.attachments.*.name' => ['required', 'string', 'max:255'],
            'messages.*.meta.attachments.*.type' => ['nullable', 'string', 'max:100'],
            'messages.*.meta.attachments.*.source' => ['required', Rule::in(['computer', 'fortvale'])],
            'messages.*.meta.attachments.*.file_id' => ['nullable', 'integer'],
            'messages.*.meta.attachments.*.image' => ['sometimes', 'boolean'],
            'messages.*.meta.attachments.*.image_id' => ['nullable', 'string', 'regex:/^'.self::IMAGE_ID.'$/'],
            'messages.*.meta.attachments.*.text' => ['nullable', 'string', 'max:200000'],
            'model' => ['nullable', 'string', 'max:200'],
            // Editing a message: delete it and everything after it, then add the new ones.
            'delete_from' => ['sometimes', 'integer'],
        ]);

        $metas = [];
        foreach (array_keys($data['messages']) as $index) {
            $metas[$index] = $this->savedMeta((array) $request->input("messages.{$index}.meta", []));
            if ($metas[$index] !== null && strlen((string) json_encode($metas[$index])) > self::MAX_META_BYTES) {
                throw ValidationException::withMessages(["messages.{$index}.meta" => 'This message carries too much data to save.']);
            }
        }
        if (isset($data['delete_from'])) {
            abort_unless($conversation->messages()->whereKey($data['delete_from'])->exists(), 404);
        }

        $ids = DB::connection($conversation->getConnectionName())->transaction(function () use ($conversation, $data, $metas): array {
            if (isset($data['delete_from'])) {
                $dropped = AiMessage::where('conversation_id', $conversation->id)->where('id', '>=', $data['delete_from']);
                $this->deleteImages($dropped->get(), $metas);
                $dropped->delete();
            }

            return array_map(fn (int $index): int => $conversation->messages()->create([
                'role' => $data['messages'][$index]['role'],
                'content' => (string) ($data['messages'][$index]['content'] ?? ''),
                'model' => $data['messages'][$index]['role'] === 'assistant' ? ($data['model'] ?? null) : null,
                'meta' => $metas[$index],
            ])->id, array_keys($data['messages']));
        });

        $firstQuestion = collect($data['messages'])->firstWhere('role', 'user')['content'] ?? null;
        $conversation->title ??= $firstQuestion ? Str::limit(trim((string) preg_replace('/\s+/', ' ', $firstQuestion)), 60) : 'New chat';
        $conversation->touch();
        $conversation->save();

        return response()->json(['title' => $conversation->title, 'ids' => $ids]);
    }

    /**
     * An image attached in the chat, kept so the chat still shows it (and the
     * AI still sees it) after a reload. Only its owner can read it back.
     */
    public function storeImage(Request $request): JsonResponse
    {
        $request->validate(['image' => ['required', 'file', 'max:5120', 'mimetypes:'.implode(',', array_keys(self::IMAGE_EXTENSIONS))]]);
        $file = $request->file('image');
        $id = Str::uuid().'.'.self::IMAGE_EXTENSIONS[$file->getMimeType()];
        Storage::disk(FileStore::DISK)->putFileAs($this->imageFolder(), $file, $id);

        return response()->json(['id' => $id, 'url' => route('ai.images.show', $id)], 201);
    }

    public function showImage(string $image): StreamedResponse
    {
        $path = $this->imageFolder().'/'.$image;
        abort_unless(Storage::disk(FileStore::DISK)->exists($path), 404);

        return Storage::disk(FileStore::DISK)->response($path, $image, [
            'Content-Type' => array_search(pathinfo($image, PATHINFO_EXTENSION), self::IMAGE_EXTENSIONS, true) ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    private function imageFolder(): string
    {
        return 'ai-images/'.CurrentUser::get()->id;
    }

    /**
     * Deletes the stored images of messages that are going away, unless a
     * replacement message (an edit) still uses them.
     *
     * @param  iterable<AiMessage>  $messages
     * @param  array<int, array<string, mixed>|null>  $stillUsed
     */
    private function deleteImages(iterable $messages, array $stillUsed = []): void
    {
        $keep = collect($stillUsed)->flatMap(fn (?array $meta): array => array_column($meta['attachments'] ?? [], 'image_id'))->all();
        $paths = collect($messages)
            ->flatMap(fn (AiMessage $message): array => array_column($message->meta['attachments'] ?? [], 'image_id'))
            ->filter(fn ($id): bool => is_string($id) && preg_match('/^'.self::IMAGE_ID.'$/', $id) === 1 && ! in_array($id, $keep, true))
            ->map(fn (string $id): string => $this->imageFolder().'/'.$id)
            ->all();
        if ($paths !== []) {
            Storage::disk(FileStore::DISK)->delete($paths);
        }
    }

    /**
     * Only what the chat itself writes is kept: skill calls and results, and
     * attachments reduced to their known fields (never image bytes).
     *
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>|null
     */
    private function savedMeta(array $meta): ?array
    {
        $kept = array_intersect_key($meta, array_flip(['attachments', 'calls', 'call_id', 'name', 'ok', 'by']));
        if (isset($kept['attachments'])) {
            $kept['attachments'] = array_map(fn (array $file): array => array_intersect_key($file, array_flip(['name', 'type', 'source', 'file_id', 'image', 'image_id', 'text'])), $kept['attachments']);
        }

        return $kept === [] ? null : $kept;
    }

    public function renameConversation(Request $request, AiConversation $conversation): RedirectResponse
    {
        $this->own($conversation)->update($request->validate(['title' => ['required', 'string', 'max:120']]));

        return back()->with('status', 'Chat renamed.');
    }

    public function destroyConversation(AiConversation $conversation): RedirectResponse
    {
        $this->deleteImages($this->own($conversation)->messages()->get());
        $conversation->delete();

        return redirect()->route('ai.index')->with('status', 'Chat deleted.');
    }

    public function storeToken(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);
        ['plain' => $plain] = AiToken::issue(CurrentUser::get(), $data['name']);

        return redirect()->to(route('ai.setup').'#connect')->with('new_ai_token', $plain);
    }

    public function destroyToken(AiToken $token): RedirectResponse
    {
        abort_unless($token->user_id === CurrentUser::get()->id, 404);
        $token->delete();

        return redirect()->to(route('ai.setup').'#connect')->with('status', "Token “{$token->name}” revoked. Your AI can no longer use it.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedConnection(Request $request, ?AiConnection $connection = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'provider' => ['required', Rule::in(array_keys(AiConnection::PROVIDERS))],
            'base_url' => ['required', 'url:http,https', 'max:300'],
            'model' => ['nullable', 'string', 'max:200'],
            'api_key' => ['nullable', 'string', 'max:500'],
            'clear_api_key' => ['boolean'],
        ]);

        $attributes = ['name' => $data['name'], 'provider' => $data['provider'], 'base_url' => rtrim($data['base_url'], '/'), 'model' => $data['model'] ?? null];
        // An empty key field keeps the saved key; "remove" clears it.
        if ($request->boolean('clear_api_key')) {
            $attributes['api_key'] = null;
        } elseif (! empty($data['api_key'])) {
            $attributes['api_key'] = $data['api_key'];
        }

        return $attributes;
    }

    private function ownConnection(AiConnection $connection): AiConnection
    {
        abort_unless($connection->user_id === CurrentUser::get()->id, 404);

        return $connection;
    }

    /**
     * Someone else's chat answers 404, administrators included.
     */
    private function own(AiConversation $conversation): AiConversation
    {
        abort_unless($conversation->user_id === CurrentUser::get()->id, 404);

        return $conversation;
    }
}
