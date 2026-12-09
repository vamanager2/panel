<?php

namespace Pterodactyl\Tests\Integration\Http\Admin;

use Pterodactyl\Models\User;
use Pterodactyl\Models\Setting;
use Pterodactyl\Tests\Integration\IntegrationTestCase;

class RelaySettingsTest extends IntegrationTestCase
{
    private array $users = [];

    private function admin(): User
    {
        $user = User::factory()->create(['root_admin' => true]);
        $this->users[] = $user->id;

        return $user;
    }

    protected function tearDown(): void
    {
        Setting::query()->where('key', 'like', 'settings::vamanager:relay:%')->delete();
        User::query()->whereIn('id', $this->users)->forceDelete();
        parent::tearDown();
    }

    private function save(User $admin, array $values)
    {
        return $this->actingAs($admin)->patch('/admin/settings/relay', array_merge([
            'vamanager:relay:default_provider' => 'playit',
        ], $values));
    }

    private function stored(string $key): ?string
    {
        return Setting::query()->where('key', 'settings::' . $key)->value('value');
    }

    public function testSecretsAreEncryptedKeptAndCleared(): void
    {
        $admin = $this->admin();

        $this->save($admin, [
            'vamanager:relay:pangolin:url' => 'https://pangolin.example.com',
            'vamanager:relay:pangolin:api_key' => 'secret-key',
        ])->assertRedirect(route('admin.settings.relay'));

        $raw = $this->stored('vamanager:relay:pangolin:api_key');
        $this->assertNotSame('secret-key', $raw);
        $this->assertSame('secret-key', decrypt($raw));
        $this->assertSame('https://pangolin.example.com', $this->stored('vamanager:relay:pangolin:url'));

        // Blank keeps the stored secret.
        $this->save($admin, ['vamanager:relay:pangolin:api_key' => '']);
        $this->assertSame($raw, $this->stored('vamanager:relay:pangolin:api_key'));

        // The checkbox removes it.
        $this->save($admin, ['vamanager:relay:pangolin:api_key' => '', 'clear:vamanager:relay:pangolin:api_key' => '1']);
        $this->assertSame('', $this->stored('vamanager:relay:pangolin:api_key'));
    }

    public function testPageRendersWithoutLeakingSecrets(): void
    {
        $admin = $this->admin();
        config()->set('vamanager.relay.dns.cloudflare_token', 'cf-token-value');
        // The admin layout shows the render time; public/index.php defines this.
        defined('LARAVEL_START') || define('LARAVEL_START', microtime(true));

        $this->actingAs($admin)->get('/admin/settings/relay')
            ->assertOk()
            ->assertSee('Remove the stored token')
            ->assertDontSee('cf-token-value');
    }

    public function testInvalidValuesAreRejected(): void
    {
        $admin = $this->admin();

        $this->save($admin, ['vamanager:relay:default_provider' => 'ngrok'])
            ->assertStatus(422)->assertJsonPath('errors.0.meta.source_field', 'vamanager:relay:default_provider');
        $this->save($admin, ['vamanager:relay:pangolin:port_range' => 'lots'])
            ->assertStatus(422)->assertJsonPath('errors.0.meta.source_field', 'vamanager:relay:pangolin:port_range');
        $this->assertNull($this->stored('vamanager:relay:default_provider'));
    }
}
