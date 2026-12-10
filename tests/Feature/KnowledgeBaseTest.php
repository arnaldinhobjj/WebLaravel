<?php

namespace Tests\Feature;

use App\Models\KbArticle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KnowledgeBaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_articles_are_written_found_by_their_words_and_voted_on(): void
    {
        $writer = User::factory()->withPermissions('knowledge_base.view', 'knowledge_base.create')->create(['name' => 'Derek Lamar']);
        $reader = User::factory()->create();

        $this->actingAs($writer)->post(route('kb.store'), ['title' => 'Reset your password', 'category' => 'IT', 'body' => 'Go to the sign-in page.', 'is_published' => '1'])
            ->assertSessionHas('status', 'Article published.');
        $this->post(route('kb.store'), ['title' => 'Set up email on your phone', 'category' => 'IT', 'body' => 'Steps to follow.', 'is_published' => '0'])
            ->assertSessionHas('status', 'Draft saved. Only people who write articles can see it.');
        [$published, $draft] = KbArticle::orderBy('id')->get()->all();
        $this->get(route('kb.show', $published))->assertOk();
        $this->assertSame(0, $published->fresh()->view_count);
        $this->get(route('kb.index'))->assertOk()->assertSeeInOrder(['Reset your password', 'Drafts', 'Set up email on your phone']);

        $this->actingAs($reader)->get(route('kb.index', ['q' => 'password reset']))->assertOk()->assertSee('Reset your password')->assertDontSee('Set up email');
        $this->get(route('kb.index', ['q' => 'printer']))->assertOk()->assertSee('No articles match.');
        $this->get(route('kb.show', $draft))->assertNotFound();
        $this->get(route('kb.show', $published))->assertOk()->assertSee('Go to the sign-in page.')->assertSee('Did this help?');
        $this->assertSame(1, $published->fresh()->view_count);

        $this->post(route('kb.vote', $published), ['helpful' => '0'])
            ->assertSessionHas('status', 'Thanks. If it didn’t answer your question, raise a ticket and we’ll improve the article.');
        $this->post(route('kb.vote', $published), ['helpful' => '1'])->assertSessionHas('status', 'Thanks, glad it helped.');
        $this->assertSame([true], $published->votes()->pluck('helpful')->all());
        $this->get(route('kb.index'))->assertOk()->assertSee('1 of 1 found it helpful');
        $this->post(route('kb.vote', $draft), ['helpful' => '1'])->assertNotFound();
    }

    public function test_writers_change_their_own_articles_and_editors_change_any(): void
    {
        $writer = User::factory()->withPermissions('knowledge_base.view', 'knowledge_base.create')->create();
        $otherWriter = User::factory()->withPermissions('knowledge_base.view', 'knowledge_base.create')->create();
        $editor = User::factory()->withPermissions('knowledge_base.view', 'knowledge_base.edit', 'knowledge_base.delete')->create();
        $article = KbArticle::create(['title' => 'Book a meeting room', 'category' => 'Facilities', 'body' => 'Use Rooms.', 'is_published' => true, 'author_id' => $writer->id]);
        $changes = ['title' => 'Book a room', 'category' => 'Facilities', 'body' => 'Use Rooms in the sidebar.', 'is_published' => '1'];

        $this->actingAs(User::factory()->create())->get(route('kb.create'))->assertForbidden();
        $this->actingAs($otherWriter)->put(route('kb.update', $article), $changes)->assertForbidden();
        $this->get(route('kb.show', $article))->assertOk()->assertDontSee('>Edit</a>', false);
        $this->delete(route('kb.destroy', $article))->assertForbidden();
        $this->actingAs($writer)->put(route('kb.update', $article), $changes)->assertSessionHas('status', 'Saved.');
        $this->actingAs($editor)->put(route('kb.update', $article), [...$changes, 'title' => 'Booking a room'])->assertSessionHas('status', 'Saved.');
        $this->assertSame(['Booking a room', $editor->id], [$article->fresh()->title, $article->fresh()->updated_by_id]);

        $this->delete(route('kb.destroy', $article))->assertRedirect(route('kb.index'));
        $this->assertSame(0, KbArticle::count());
    }
}
