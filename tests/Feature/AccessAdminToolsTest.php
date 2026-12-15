<?php

namespace Tests\Feature;

use App\Models\AccessChange;
use App\Models\Department;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessAdminToolsTest extends TestCase
{
    use RefreshDatabase;

    /** Everything on the Tags page. */
    private const ADMIN = [
        'tags.view', 'tags.create', 'tags.edit', 'tags.delete',
        'departments.view', 'departments.create', 'departments.edit', 'departments.delete',
        'people.view', 'people.create', 'people.edit',
    ];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->withPermissions(...self::ADMIN)->create(['name' => 'Alex Morgan']);
        $this->actingAs($this->admin);
    }

    public function test_changes_to_tags_departments_and_people_are_recorded_with_who_made_them(): void
    {
        $this->post(route('tags.store'), ['name' => 'Finance', 'permissions' => ['expenses.view']])->assertSessionHasNoErrors();
        $finance = Tag::where('name', 'Finance')->sole();
        $this->put(route('tags.update', $finance), ['name' => 'Finance team', 'permissions' => ['expenses.view', 'invoices.view']])->assertSessionHasNoErrors();
        $this->post(route('departments.store'), ['name' => 'Accounts', 'tags' => [$finance->id]])->assertSessionHasNoErrors();
        $this->post(route('people.store'), ['name' => 'Priya Shah', 'email' => 'priya@fortvale.test', 'password' => 'a-long-password'])->assertSessionHasNoErrors();
        $priya = User::where('email', 'priya@fortvale.test')->sole();
        $this->put(route('people.update', $priya), ['name' => 'Priya Shah', 'email' => 'priya@fortvale.test', 'job_title' => 'Accountant', 'password' => 'another-password', 'tags' => [$finance->id]])->assertSessionHasNoErrors();
        $this->delete(route('departments.destroy', Department::where('name', 'Accounts')->sole()))->assertSessionHasNoErrors();

        $changes = AccessChange::orderBy('id')->get();
        $this->assertSame(
            [['created', 'tag', 'Finance'], ['updated', 'tag', 'Finance team'], ['created', 'department', 'Accounts'], ['created', 'person', 'Priya Shah'], ['updated', 'person', 'Priya Shah'], ['deleted', 'department', 'Accounts']],
            $changes->map(fn (AccessChange $change): array => [$change->action, $change->subject_type, $change->subject_name])->all(),
        );
        $this->assertTrue($changes->every(fn (AccessChange $change): bool => $change->user_id === $this->admin->id));
        $this->assertSame(['Renamed from “Finance”', 'Added Invoices: View'], $changes[1]->details);
        $this->assertSame(['Job title changed', 'Password changed', 'Tags added: Finance team'], $changes[4]->details);
        $this->assertStringNotContainsString('another-password', json_encode($changes->pluck('details')));

        $this->get(route('tags.index'))->assertSeeInOrder(['Recent changes', 'Deleted department', 'Accounts', 'Alex Morgan'], false);
    }

    public function test_people_only_see_the_history_of_what_they_may_view(): void
    {
        $this->post(route('tags.store'), ['name' => 'Finance', 'permissions' => []]);
        $this->post(route('people.store'), ['name' => 'Priya Shah', 'email' => 'priya@fortvale.test', 'password' => 'a-long-password']);

        $this->actingAs(User::factory()->withPermissions('tags.view')->create())->get(route('tags.index'))
            ->assertSee('Created tag')
            ->assertDontSee('Created person');
    }

    public function test_the_last_sign_in_is_recorded_and_shown(): void
    {
        $this->travelTo('2026-12-16 09:00:00');
        $tom = User::factory()->create(['name' => 'Tom Achebe', 'email' => 'tom@fortvale.test']);
        $this->get(route('tags.index'))->assertSeeInOrder(['Tom Achebe', 'Never']);

        auth()->logout();
        $this->post('/login', ['email' => 'tom@fortvale.test', 'password' => 'password']);
        $this->assertSame('2026-12-16 09:00:00', $tom->fresh()->last_login_at->toDateTimeString());

        $this->travelTo('2026-12-18 09:00:00');
        $this->actingAs($this->admin)->get(route('tags.index'))->assertSeeInOrder(['Tom Achebe', '2 days ago']);
    }

    public function test_people_and_their_access_download_as_a_csv(): void
    {
        $department = Department::factory()->create(['name' => 'IT']);
        $department->tags()->attach(Tag::factory()->granting('tickets.edit')->create(['name' => 'IT staff']));
        User::factory()->create(['name' => '=Evil Name', 'email' => 'evil@fortvale.test', 'department_id' => $department->id]);
        User::factory()->create(['name' => 'Gone Person'])->deactivate();

        $csv = $this->get(route('people.export'))->assertOk()->assertDownload('people-and-access-'.today()->toDateString().'.csv')->streamedContent();

        $this->assertStringContainsString('Name,Email,Username,"Job title",Department,"Department tags","Extra tags",Account,"Last signed in"', $csv);
        $this->assertStringContainsString('"\'=Evil Name",evil@fortvale.test', $csv);
        $this->assertStringContainsString('IT,"IT staff"', $csv);
        $this->assertMatchesRegularExpression('/"Gone Person",.*"?Deactivated \d{4}-\d{2}-\d{2}/', $csv);

        $this->actingAs(User::factory()->withPermissions('tags.view')->create())->get(route('people.export'))->assertForbidden();
    }

    public function test_who_can_lists_everyone_with_a_permission_and_where_it_comes_from(): void
    {
        $department = Department::factory()->create(['name' => 'IT']);
        $department->tags()->attach(Tag::factory()->granting('cctv.manage')->create(['name' => 'Security']));
        User::factory()->create(['name' => 'Dana Rees', 'department_id' => $department->id]);
        User::factory()->create(['name' => 'Gone Person', 'department_id' => $department->id])->deactivate();
        User::factory()->create(['name' => 'Not Allowed']);

        $this->get(route('tags.index', ['can' => 'cctv.manage']))
            ->assertSee('Person (1)')
            ->assertSeeInOrder(['Who can…?', 'Dana Rees', 'Security']);

        $this->get(route('tags.index', ['can' => 'not.a.permission']))->assertOk()->assertDontSee('Person (');
    }

    public function test_a_tags_page_lists_who_has_it_and_delete_warns_how_many_lose_it(): void
    {
        $tag = Tag::factory()->granting('cctv.manage')->create(['name' => 'Security']);
        $department = Department::factory()->create(['name' => 'Site team']);
        $department->tags()->attach($tag);
        User::factory()->create(['name' => 'Dana Rees', 'department_id' => $department->id]);
        User::factory()->create(['name' => 'Eli Park'])->tags()->attach($tag);
        User::factory()->create(['name' => 'Gone Person', 'department_id' => $department->id])->deactivate();

        $this->get(route('tags.edit', $tag))
            ->assertSee('Who has it (2 people)')
            ->assertSee('Eli Park')
            ->assertSee('Site team (1)')
            ->assertSee('2 people will lose what it allows, unless another tag gives it to them.');

        $this->get(route('departments.edit', $department))->assertSee('1 person will keep their accounts but lose its tags.');
    }

    public function test_copying_a_tag_starts_a_new_one_with_the_same_permissions(): void
    {
        $tag = Tag::factory()->granting('cctv.manage', 'cctv.view')->create(['name' => 'Security']);

        $this->post(route('tags.copy', $tag))->assertRedirect();
        $copy = Tag::where('name', 'Security (copy)')->sole();
        $this->assertEqualsCanonicalizing($tag->permissions, $copy->permissions);

        $this->post(route('tags.copy', $tag));
        $this->assertTrue(Tag::where('name', 'Security (copy 2)')->exists());
        $this->assertSame(['Copied from “Security”'], AccessChange::latest('id')->first()->details);

        $this->actingAs(User::factory()->withPermissions('tags.view', 'tags.edit')->create())->post(route('tags.copy', $tag))->assertForbidden();
    }

    public function test_emails_are_kept_in_lowercase_so_capitals_dont_matter(): void
    {
        $this->post(route('people.store'), ['name' => 'Priya Shah', 'email' => ' Priya.Shah@FortVale.test ', 'password' => 'a-long-password'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'priya.shah@fortvale.test']);

        $this->post(route('people.store'), ['name' => 'Copy Cat', 'email' => 'PRIYA.SHAH@fortvale.test', 'password' => 'a-long-password'])->assertSessionHasErrors('email');

        auth()->logout();
        $this->post('/login', ['email' => 'Priya.Shah@FORTVALE.test', 'password' => 'a-long-password'])->assertRedirect();
        $this->assertAuthenticated();
    }

    public function test_a_password_change_signs_the_account_out_everywhere_else(): void
    {
        $tom = User::factory()->create(['username' => 'tom.achebe']);
        $this->actingAs($tom)->get('/')->assertOk();

        // Changed by an admin elsewhere: Tom's open session ends.
        $tom->update(['password' => 'a-brand-new-password']);
        $this->get('/')->assertRedirect(route('login'));
        $this->assertGuest();

        // Changed by Tom himself: the session he changed it in carries on.
        $this->actingAs($tom->fresh())->get('/')->assertOk();
        $this->put(route('settings.password', $tom), ['current_password' => 'a-brand-new-password', 'password' => 'yet-another-password', 'password_confirmation' => 'yet-another-password'])->assertSessionHasNoErrors();
        $this->get('/')->assertOk();
        $this->assertAuthenticatedAs($tom);
    }
}
