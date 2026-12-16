<?php

namespace Tests\Feature;

use App\Http\Controllers\SignedInDeviceController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SignedInDevicesTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_lists_where_you_are_signed_in_and_signs_out_the_others(): void
    {
        $this->travelTo('2026-12-16 09:00:00');
        config(['session.driver' => 'database']);
        $alex = User::factory()->create(['username' => 'alex.morgan']);
        $sam = User::factory()->create();
        $sessions = DB::connection(config('session.connection'))->table('sessions');
        $sessions->insert([
            ['id' => 'phone', 'user_id' => $alex->id, 'ip_address' => '10.0.0.7', 'user_agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Version/18.0 Mobile/15E148 Safari/604.1', 'payload' => '', 'last_activity' => now()->subHour()->getTimestamp()],
            ['id' => 'sams', 'user_id' => $sam->id, 'ip_address' => '10.0.0.8', 'user_agent' => 'Firefox/130.0', 'payload' => '', 'last_activity' => now()->getTimestamp()],
        ]);

        $this->actingAs($alex)->get(route('settings.edit', $alex))
            ->assertOk()->assertSee('Safari on iPhone')->assertSee('10.0.0.7')->assertDontSee('10.0.0.8');

        $this->delete(route('devices.destroy-others', $alex), ['current_password' => 'wrong'])->assertSessionHasErrors('current_password', null, 'devices');
        $this->assertSame(1, (clone $sessions)->where('id', 'phone')->count());

        $this->delete(route('devices.destroy-others', $alex), ['current_password' => 'password'])
            ->assertSessionHas('status', 'Signed out on every other browser and device.');
        $this->assertSame(0, (clone $sessions)->where('id', 'phone')->count());
        $this->assertSame(1, (clone $sessions)->where('id', 'sams')->count());
    }

    public function test_devices_are_described_in_plain_words(): void
    {
        $this->assertSame('Chrome on Windows', SignedInDeviceController::describe('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36'));
        $this->assertSame('Edge on Mac', SignedInDeviceController::describe('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 Chrome/131.0 Safari/537.36 Edg/131.0'));
        $this->assertSame('Unknown device', SignedInDeviceController::describe(''));
    }
}
