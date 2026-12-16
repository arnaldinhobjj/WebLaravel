<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'name' => 'Alex Morgan',
            'username' => 'alex.morgan',
            'email' => 'alex@fortvale.test',
            'theme' => 'system',
        ]);
        $this->actingAs($this->user);
    }

    /**
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Alex Morgan',
            'username' => 'alex.morgan',
            'email' => 'alex@fortvale.test',
            'job_title' => 'Operations lead',
            'theme' => 'system',
        ], $overrides);
    }

    public function test_renders_the_settings_page_at_the_username_address(): void
    {
        $this->get('/alex.morgan/settings')
            ->assertOk()
            ->assertSee('value="alex.morgan"', false)
            ->assertSee('Keyboard shortcuts');
    }

    public function test_forbids_viewing_or_saving_another_persons_settings(): void
    {
        $other = User::factory()->create(['username' => 'derek.lamar', 'name' => 'Derek Lamar']);

        $this->get('/derek.lamar/settings')->assertForbidden();
        $this->put('/derek.lamar/settings', $this->validPayload(['name' => 'Hacked']))->assertForbidden();

        $this->assertSame('Derek Lamar', $other->fresh()->name);
    }

    public function test_returns_404_for_an_unknown_username(): void
    {
        $this->get('/nobody.here/settings')->assertNotFound();
    }

    public function test_saving_updates_the_profile_and_theme(): void
    {
        $this->put('/alex.morgan/settings', $this->validPayload(['job_title' => 'Site director', 'theme' => 'dark']))
            ->assertRedirect('/alex.morgan/settings')
            ->assertSessionHas('status', 'Settings saved.');

        $this->user->refresh();
        $this->assertSame('Site director', $this->user->job_title);
        $this->assertSame('dark', $this->user->theme);

        $this->get('/alex.morgan/settings')->assertSee('data-theme="dark"', false);
    }

    public function test_choosing_a_language_translates_the_menus_and_search(): void
    {
        $this->put('/alex.morgan/settings', $this->validPayload(['locale' => 'pl']))->assertRedirect('/alex.morgan/settings');
        $this->user->refresh();
        $this->assertSame('pl', $this->user->locale);

        $this->get('/alex.morgan/settings')->assertSee('<html lang="pl"', false)->assertSee('Wyloguj się')->assertSee('Ustawienia');
        $this->getJson(route('find', ['q' => 'pulp']))->assertJsonPath('groups.0.label', 'Strony')->assertJsonPath('groups.0.items.0.title', 'Pulpit');

        $this->put('/alex.morgan/settings', $this->validPayload(['locale' => 'xx']))->assertSessionHasErrors('locale');
    }

    public function test_every_menu_label_has_a_translation_in_each_language(): void
    {
        $labels = collect([...Workspace::NAVIGATION, Workspace::FOOTER_NAVIGATION])
            ->flatMap(fn (array $section): array => [$section['label'], ...array_map(fn (array|string $item): string => is_array($item) ? $item['label'] : $item, $section['items'])]);

        foreach (array_keys(User::LOCALES) as $locale) {
            if ($locale === 'en') {
                continue;
            }
            $translations = json_decode((string) file_get_contents(lang_path("{$locale}.json")), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame([], $labels->reject(fn (string $label): bool => isset($translations[$label]))->values()->all(), "Missing {$locale} translations");
        }
    }

    public function test_changing_the_username_moves_the_settings_address(): void
    {
        $this->put('/alex.morgan/settings', $this->validPayload(['username' => 'Alex.M']))
            ->assertRedirect('/alex.m/settings');

        $this->assertSame('alex.m', $this->user->fresh()->username);
        $this->get('/alex.morgan/settings')->assertNotFound();
    }

    public function test_rejects_missing_required_fields(): void
    {
        $this->put('/alex.morgan/settings', [])
            ->assertSessionHasErrors(['name', 'username', 'email', 'theme']);
    }

    public function test_rejects_a_username_that_is_taken_reserved_or_badly_formed(): void
    {
        User::factory()->create(['username' => 'derek.lamar']);

        $this->put('/alex.morgan/settings', $this->validPayload(['username' => 'derek.lamar']))
            ->assertSessionHasErrors(['username' => 'Someone already has that username.']);

        $this->put('/alex.morgan/settings', $this->validPayload(['username' => 'ticket']))
            ->assertSessionHasErrors(['username' => 'That username is reserved. Please pick another one.']);

        $this->put('/alex.morgan/settings', $this->validPayload(['username' => 'alex..morgan']))
            ->assertSessionHasErrors(['username' => 'Use lowercase letters and numbers, separated by single dots, dashes or underscores.']);

        $this->assertSame('alex.morgan', $this->user->fresh()->username);
    }

    public function test_rejects_an_unknown_theme(): void
    {
        $this->put('/alex.morgan/settings', $this->validPayload(['theme' => 'neon']))
            ->assertSessionHasErrors('theme');
    }

    public function test_changing_the_password_needs_the_current_one(): void
    {
        $this->put(route('settings.password', $this->user), ['current_password' => 'wrong', 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1'])
            ->assertSessionHasErrorsIn('password', 'current_password');

        $this->put(route('settings.password', $this->user), ['current_password' => 'password', 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1'])
            ->assertSessionHas('status', 'Password changed.');

        $this->assertTrue(Hash::check('new-password-1', $this->user->fresh()->password));
    }

    public function test_the_new_password_must_differ_from_the_current_one(): void
    {
        $this->put(route('settings.password', $this->user), ['current_password' => 'password', 'password' => 'password', 'password_confirmation' => 'password'])
            ->assertSessionHasErrorsIn('password', ['password' => 'Choose a new password that’s different from your current one.']);
    }

    public function test_an_email_change_is_saved_in_lowercase(): void
    {
        $this->put('/alex.morgan/settings', $this->validPayload(['email' => 'Alex.New@FortVale.test']))->assertSessionHasNoErrors();

        $this->assertSame('alex.new@fortvale.test', $this->user->fresh()->email);
    }
}
