<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstallableAppTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_link_the_app_manifest_and_load_the_offline_script(): void
    {
        $this->get('/login')->assertSee('<link rel="manifest" href="/manifest.webmanifest">', false);

        $user = User::factory()->create();
        $this->actingAs($user)->get('/')->assertSee('/manifest.webmanifest')->assertSee('js/offline-forms.js');
    }

    public function test_the_manifest_and_every_file_the_service_worker_stores_exist(): void
    {
        $manifest = json_decode((string) file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('standalone', $manifest['display']);
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
        }

        preg_match('/const ASSETS = \[(.*?)\];/', (string) file_get_contents(public_path('sw.js')), $match);
        preg_match_all("/'([^']+)'/", $match[1], $assets);
        $this->assertNotEmpty($assets[1]);
        foreach ($assets[1] as $asset) {
            $this->assertFileExists(public_path(ltrim($asset, '/')), "sw.js stores {$asset}, so it has to exist or the app won't install.");
        }
    }
}
