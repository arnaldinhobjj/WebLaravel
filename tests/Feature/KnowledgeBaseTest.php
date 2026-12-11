<?php

namespace Tests\Feature;

use App\Models\KbArticle;
use App\Models\Tag;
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

    public function test_the_new_ticket_form_suggests_articles_that_share_the_most_words(): void
    {
        $printer = KbArticle::create(['title' => 'Printer jams on floor two', 'category' => 'IT', 'summary' => 'Clearing paper', 'body' => 'Open the tray.', 'is_published' => true]);
        $toner = KbArticle::create(['title' => 'Ordering toner', 'category' => 'IT', 'body' => 'Any printer on the network takes the same cartridge.', 'is_published' => true]);
        KbArticle::create(['title' => 'Printer drivers', 'category' => 'IT', 'body' => 'Not ready yet.', 'is_published' => false]);
        KbArticle::create(['title' => 'Booking a pool car', 'category' => 'Fleet', 'body' => 'Use the fleet page.', 'is_published' => true]);
        $popular = KbArticle::create(['title' => 'Printer on the second floor', 'category' => 'IT', 'body' => 'Where it is.', 'is_published' => true]);
        KbArticle::whereKey($popular->id)->update(['view_count' => 40]);
        $reader = User::factory()->withPermissions('knowledge_base.view', 'tickets.view', 'tickets.create')->create();

        $this->actingAs($reader)->get(route('tickets.create'))->assertOk()->assertSee('data-kb-suggest="'.route('kb.suggest').'"', false);
        $this->getJson(route('kb.suggest', ['q' => 'The PRINTER keeps jamming, please help']))->assertOk()->assertExactJson([
            ['title' => 'Printer jams on floor two', 'summary' => 'Clearing paper', 'url' => route('kb.show', $printer, false)],
            ['title' => 'Printer on the second floor', 'summary' => null, 'url' => route('kb.show', $popular, false)],
            ['title' => 'Ordering toner', 'summary' => null, 'url' => route('kb.show', $toner, false)],
        ]);
        $this->getJson(route('kb.suggest', ['q' => 'help with this']))->assertOk()->assertExactJson([]);
        $this->getJson(route('kb.suggest', ['q' => '100%_ printer']))->assertOk()->assertJsonCount(3);

        // The best match still wins when many popular articles share only a common word.
        foreach (range(1, 55) as $n) {
            KbArticle::create(['title' => "Mailbox tip {$n}", 'category' => 'IT', 'body' => 'Check your email first.', 'is_published' => true]);
        }
        KbArticle::where('title', 'like', 'Mailbox tip%')->update(['view_count' => 90]);
        $this->getJson(route('kb.suggest', ['q' => 'Printer jams when I print an email']))->assertOk()->assertJsonCount(5)
            ->assertJsonPath('0.title', 'Printer jams on floor two')->assertJsonPath('1.title', 'Printer on the second floor')->assertJsonPath('2.title', 'Ordering toner');

        // Two- and three-letter words count, but only as whole words.
        $vpn = KbArticle::create(['title' => 'Connecting to the VPN', 'category' => 'IT', 'body' => 'Open the client.', 'is_published' => true]);
        KbArticle::create(['title' => 'Laptop spec sheet', 'category' => 'IT', 'body' => 'Specs for each model.', 'is_published' => true]);
        $this->getJson(route('kb.suggest', ['q' => 'VPN not on']))->assertOk()->assertExactJson([
            ['title' => 'Connecting to the VPN', 'summary' => null, 'url' => route('kb.show', $vpn, false)],
        ]);
        $this->getJson(route('kb.suggest', ['q' => 'my pc']))->assertOk()->assertExactJson([]);
        // Punctuation and line breaks end a word as a space does.
        $punctuated = collect(['VPN: setup', 'Remote access (VPN)', 'Use VPN.'])->map(fn (string $title) => KbArticle::create(['title' => $title, 'category' => 'IT', 'body' => 'x', 'is_published' => true]));
        $inText = KbArticle::create(['title' => 'Working from home', 'category' => 'IT', 'body' => "Start the\nVPN\nfirst.", 'is_published' => true]);
        $found = collect($this->getJson(route('kb.suggest', ['q' => 'vpn']))->assertOk()->json())->pluck('title')->all();
        $this->assertEqualsCanonicalizing(['Connecting to the VPN', 'VPN: setup', 'Remote access (VPN)', 'Use VPN.', 'Working from home'], $found);
        $punctuated->each->delete();
        $inText->delete();

        // The description is matched too, though a word in the subject counts for more.
        $outlook = KbArticle::create(['title' => 'Outlook keeps asking for a password', 'category' => 'IT', 'body' => 'Sign out and back in.', 'is_published' => true]);
        $this->getJson(route('kb.suggest', ['q' => 'Can’t log in']))->assertOk()->assertExactJson([]);
        $this->getJson(route('kb.suggest', ['q' => 'Can’t log in', 'more' => 'Outlook asks for my password every hour.']))->assertOk()->assertExactJson([
            ['title' => 'Outlook keeps asking for a password', 'summary' => null, 'url' => route('kb.show', $outlook, false)],
        ]);
        $this->getJson(route('kb.suggest', ['q' => 'Printer', 'more' => 'The VPN dropped too.']))->assertOk()
            ->assertJsonPath('0.title', 'Printer on the second floor')->assertJsonPath('2.title', 'Connecting to the VPN')->assertJsonPath('3.title', 'Ordering toner');

        Tag::everyone()->update(['permissions' => ['tickets.view', 'tickets.create']]);
        $other = User::factory()->create();
        $this->actingAs($other)->get(route('tickets.create'))->assertOk()->assertDontSee('data-kb-suggest', false);
        $this->getJson(route('kb.suggest', ['q' => 'printer']))->assertForbidden();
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
