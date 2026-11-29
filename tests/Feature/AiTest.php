<?php

namespace Tests\Feature;

use App\Models\AiConnection;
use App\Models\AiConversation;
use App\Models\AiSetting;
use App\Models\AiToken;
use App\Models\Tag;
use App\Models\User;
use App\Services\Files\FileStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AiTest extends TestCase
{
    use RefreshDatabase;

    private User $alex;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alex = User::factory()->withPermissions('ai.connect')->create(['name' => 'Alex Morgan']);
        $this->actingAs($this->alex);
    }

    public function test_the_page_is_in_the_sidebar_and_needs_the_chat_permission(): void
    {
        $this->get('/')->assertSee('href="'.route('ai.index').'"', false);
        $this->get(route('ai.index'))->assertOk()->assertDontSee('Your AIs')->assertSee(route('ai.setup'))
            ->assertSee("document.documentElement.classList.add('sidebar-collapsed')", false);
        $this->get(route('ai.setup'))->assertOk()->assertSee('Your AIs')->assertSee('http://localhost:11434/v1')->assertSee('https://api.anthropic.com/v1');

        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs(User::factory()->create())->get(route('ai.index'))->assertForbidden();
        $this->get(route('ai.setup'))->assertForbidden();
    }

    public function test_each_person_has_their_own_ais_with_keys_encrypted(): void
    {
        $this->post(route('ai.connections.store'), ['name' => 'Claude', 'provider' => 'anthropic', 'base_url' => 'https://api.anthropic.com/v1/', 'model' => 'claude-sonnet-5-5', 'api_key' => 'sk-ant-123'])
            ->assertRedirect();
        $this->post(route('ai.connections.store'), ['name' => 'Ollama', 'provider' => 'openai', 'base_url' => 'http://localhost:11434/v1', 'model' => 'qwen2.5:7b']);

        $claude = AiConnection::where('name', 'Claude')->sole();
        $this->assertSame(['anthropic', 'https://api.anthropic.com/v1', 'sk-ant-123'], [$claude->provider, $claude->base_url, $claude->api_key]);
        $this->assertStringNotContainsString('sk-ant-123', (string) DB::table('ai_connections')->where('id', $claude->id)->value('api_key'));

        // An empty key keeps the saved one; the key is only handed to its owner's browser.
        $this->put(route('ai.connections.update', $claude), ['name' => 'Claude', 'provider' => 'anthropic', 'base_url' => 'https://api.anthropic.com/v1', 'model' => 'claude-opus-5-5', 'api_key' => '']);
        $this->assertSame(['sk-ant-123', 'claude-opus-5-5'], [$claude->fresh()->api_key, $claude->fresh()->model]);
        $this->get(route('ai.index'))->assertSee('"api_key":"sk-ant-123"', false)->assertSee('Ollama · qwen2.5:7b');

        $sam = User::factory()->create();
        $this->actingAs($sam)->get(route('ai.index'))->assertDontSee('sk-ant-123')->assertDontSee('Ollama · qwen2.5:7b');
        $this->put(route('ai.connections.update', $claude), ['name' => 'x', 'provider' => 'openai', 'base_url' => 'http://x.test'])->assertNotFound();
        $this->delete(route('ai.connections.destroy', $claude))->assertNotFound();

        $this->actingAs($this->alex)->post(route('ai.connections.store'), ['name' => 'Bad', 'provider' => 'skynet', 'base_url' => 'not a url'])->assertSessionHasErrors(['provider', 'base_url']);
        $this->delete(route('ai.connections.destroy', $claude))->assertRedirect();
        $this->assertModelMissing($claude);

        $this->put(route('ai.settings'), ['system_prompt' => 'Be brief.'])->assertSessionHasNoErrors();
        $this->assertSame('Be brief.', AiSetting::find($this->alex->id)->system_prompt);
    }

    public function test_chats_are_saved_and_titled_from_the_first_message(): void
    {
        $connection = AiConnection::create(['user_id' => $this->alex->id, 'name' => 'Ollama', 'provider' => 'openai', 'base_url' => 'http://localhost:11434/v1', 'model' => 'llama3.2:1b']);
        $created = $this->postJson(route('ai.conversations.store'), ['connection_id' => $connection->id])->assertCreated()->json();

        $this->postJson(url("/ai/conversations/{$created['id']}/messages"), ['model' => 'llama3.2:1b', 'messages' => [
            ['role' => 'user', 'content' => "How do I reset\nthe badge reader?"],
            ['role' => 'assistant', 'content' => '', 'meta' => ['calls' => [['id' => 'call_1', 'name' => 'files_search', 'input' => ['search' => 'badge']]]]],
            ['role' => 'tool', 'content' => '{"ok":true,"summary":"1 file found."}', 'meta' => ['call_id' => 'call_1', 'name' => 'files_search', 'ok' => true, 'by' => 'ai']],
            ['role' => 'assistant', 'content' => 'Hold the button for 10 seconds.'],
        ]])->assertOk()->assertJson(['title' => 'How do I reset the badge reader?']);
        $this->postJson(url("/ai/conversations/{$created['id']}/messages"), ['messages' => [['role' => 'user', 'content' => 'Thanks'], ['role' => 'assistant', 'content' => 'You’re welcome.']]])
            ->assertJson(['title' => 'How do I reset the badge reader?']);

        $chat = AiConversation::sole();
        $this->assertSame($connection->id, $chat->connection_id);
        $this->assertSame(['user', 'assistant', 'tool', 'assistant', 'user', 'assistant'], $chat->messages->pluck('role')->all());
        $this->assertSame('files_search', $chat->messages[2]->meta['name']);
        $this->assertSame('llama3.2:1b', $chat->messages[3]->model);
        $this->postJson(url("/ai/conversations/{$created['id']}/messages"), ['messages' => [['role' => 'system', 'content' => 'x']]])->assertUnprocessable();

        $this->get(route('ai.index', ['c' => $chat->id]))
            ->assertSee('Ollama · llama3.2:1b')
            ->assertSee('"role":"assistant","content":"Hold the button for 10 seconds."', false)
            ->assertSee('"name":"files_search"', false);

        $this->patch(route('ai.conversations.rename', $chat), ['title' => 'Badge reader'])->assertSessionHasNoErrors();
        $this->assertSame('Badge reader', $chat->fresh()->title);
        $this->delete(route('ai.conversations.destroy', $chat))->assertRedirect(route('ai.index'));
        $this->assertModelMissing($chat);
    }

    public function test_nobody_else_can_see_or_change_your_chats(): void
    {
        $chat = AiConversation::create(['user_id' => $this->alex->id, 'title' => 'Private thoughts']);
        $admin = User::factory()->withPermissions('people.edit', 'tags.edit', 'ai.connect')->create();

        $this->actingAs($admin);
        $this->get(route('ai.index'))->assertDontSee('Private thoughts');
        $this->get(route('ai.index', ['c' => $chat->id]))->assertNotFound();
        $this->postJson(url("/ai/conversations/{$chat->id}/messages"), ['messages' => [['role' => 'user', 'content' => 'x']]])->assertNotFound();
        $this->postJson(route('ai.conversations.store'), ['connection_id' => AiConnection::create(['user_id' => $this->alex->id, 'name' => 'x', 'provider' => 'openai', 'base_url' => 'http://x.test'])->id])->assertNotFound();
        $this->patch(route('ai.conversations.rename', $chat), ['title' => 'Mine now'])->assertNotFound();
        $this->delete(route('ai.conversations.destroy', $chat))->assertNotFound();
        $this->assertSame('Private thoughts', $chat->fresh()->title);
    }

    public function test_tokens_are_shown_once_stored_as_a_hash_and_can_be_revoked(): void
    {
        $this->post(route('ai.tokens.store'), ['name' => 'LM Studio on my laptop'])->assertRedirect();
        $plain = session('new_ai_token');
        $this->assertStringStartsWith('fv_', $plain);

        $token = AiToken::sole();
        $this->assertSame(hash('sha256', $plain), $token->token_hash);
        $this->assertStringNotContainsString($plain, json_encode(DB::table('ai_tokens')->first()));

        $this->get(route('ai.setup'))->assertSee($plain)->assertSee('won’t be shown again');
        $this->get(route('ai.setup'))->assertSee('LM Studio on my laptop')->assertDontSee($plain);

        $this->actingAs(User::factory()->withPermissions('ai.connect')->create())->delete(route('ai.tokens.destroy', $token))->assertNotFound();
        $this->actingAs($this->alex)->delete(route('ai.tokens.destroy', $token))->assertRedirect();
        $this->assertModelMissing($token);
    }

    public function test_connecting_an_ai_needs_its_own_permission(): void
    {
        $sam = User::factory()->create();
        $this->actingAs($sam);

        $this->get(route('ai.setup'))->assertOk()->assertDontSee('Let your AI use Fort Vale');
        $this->post(route('ai.tokens.store'), ['name' => 'x'])->assertForbidden();
    }

    public function test_editing_a_message_drops_it_and_what_came_after_and_only_known_data_is_kept(): void
    {
        $chat = AiConversation::create(['user_id' => $this->alex->id, 'title' => 'Badges']);
        $save = fn (array $body) => $this->postJson(url("/ai/conversations/{$chat->id}/messages"), $body);
        $ids = $save(['messages' => [['role' => 'user', 'content' => 'First'], ['role' => 'assistant', 'content' => 'One'], ['role' => 'user', 'content' => 'Second'], ['role' => 'assistant', 'content' => 'Two']]])
            ->assertOk()->json('ids');
        $this->assertCount(4, $ids);
        $this->get(route('ai.index', ['c' => $chat->id]))->assertSee('"id":'.$ids[2].',"role":"user","content":"Second"', false);

        $save(['delete_from' => $ids[2], 'messages' => [
            ['role' => 'user', 'content' => 'Second, edited', 'meta' => ['role' => 'assistant', 'images' => ['x'], 'attachments' => [
                ['name' => 'notes.txt', 'type' => 'text/plain', 'source' => 'computer', 'text' => 'hello'],
                ['name' => 'photo.png', 'type' => 'image/png', 'source' => 'computer', 'image' => true, 'data' => 'data:image/png;base64,AAAA'],
            ]]],
            ['role' => 'assistant', 'content' => 'Two, again'],
        ]])->assertOk();

        $messages = $chat->messages()->get();
        $this->assertSame(['First', 'One', 'Second, edited', 'Two, again'], $messages->pluck('content')->all());
        $this->assertSame(['attachments'], array_keys($messages[2]->meta));
        $this->assertSame('hello', $messages[2]->meta['attachments'][0]['text']);
        $this->assertArrayNotHasKey('data', $messages[2]->meta['attachments'][1]);

        $tooMany = array_fill(0, 6, ['name' => 'a.txt', 'source' => 'computer']);
        $save(['messages' => [['role' => 'user', 'content' => 'x', 'meta' => ['attachments' => $tooMany]]]])->assertUnprocessable();
        $save(['messages' => [['role' => 'tool', 'content' => 'x', 'meta' => ['name' => str_repeat('x', 1_200_000)]]]])->assertUnprocessable();
        $this->assertSame(4, $chat->messages()->count());

        // An id from another chat, or someone else's chat, deletes nothing.
        $other = AiConversation::create(['user_id' => $this->alex->id, 'title' => 'Other']);
        $otherId = $this->postJson(url("/ai/conversations/{$other->id}/messages"), ['messages' => [['role' => 'user', 'content' => 'Elsewhere']]])->json('ids.0');
        $save(['delete_from' => $otherId, 'messages' => [['role' => 'user', 'content' => 'x']]])->assertNotFound();
        $this->actingAs(User::factory()->withPermissions('ai.chat')->create());
        $save(['delete_from' => $messages[0]->id, 'messages' => [['role' => 'user', 'content' => 'Mine now']]])->assertNotFound();
        $this->assertSame(4, $chat->messages()->count());
        $this->assertSame(1, $other->messages()->count());
    }

    public function test_attached_images_are_kept_for_their_owner_and_deleted_with_their_messages(): void
    {
        Storage::fake(FileStore::DISK);
        $id = $this->post(route('ai.images.store'), ['image' => UploadedFile::fake()->image('photo.png')], ['Accept' => 'application/json'])
            ->assertCreated()->json('id');
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}\.png$/', $id);
        $this->get(route('ai.images.show', $id))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->post(route('ai.images.store'), ['image' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])->assertUnprocessable();

        $chat = AiConversation::create(['user_id' => $this->alex->id, 'title' => 'Photos']);
        $ids = $this->postJson(url("/ai/conversations/{$chat->id}/messages"), ['messages' => [
            ['role' => 'user', 'content' => 'Look', 'meta' => ['attachments' => [['name' => 'photo.png', 'type' => 'image/png', 'source' => 'computer', 'image' => true, 'image_id' => $id]]]],
            ['role' => 'assistant', 'content' => 'A photo.'],
        ]])->assertOk()->json('ids');
        $this->assertSame($id, $chat->messages()->first()->meta['attachments'][0]['image_id']);

        // Someone else can't read it.
        $sam = User::factory()->withPermissions('ai.chat')->create();
        $this->actingAs($sam)->get(route('ai.images.show', $id))->assertNotFound();
        $this->actingAs($this->alex);

        // An edit that keeps the image keeps the file; deleting the chat deletes it.
        $this->postJson(url("/ai/conversations/{$chat->id}/messages"), ['delete_from' => $ids[0], 'messages' => [
            ['role' => 'user', 'content' => 'Look again', 'meta' => ['attachments' => [['name' => 'photo.png', 'type' => 'image/png', 'source' => 'computer', 'image' => true, 'image_id' => $id]]]],
        ]])->assertOk();
        Storage::disk(FileStore::DISK)->assertExists("ai-images/{$this->alex->id}/{$id}");
        $this->delete(route('ai.conversations.destroy', $chat))->assertRedirect();
        Storage::disk(FileStore::DISK)->assertMissing("ai-images/{$this->alex->id}/{$id}");
    }
}
