<?php

namespace Pterodactyl\Tests\Integration\Api\Application\Invite;

use Illuminate\Support\Carbon;
use Pterodactyl\Models\Invite;
use Pterodactyl\Tests\Integration\Api\Application\ApplicationApiIntegrationTestCase;

class InviteControllerTest extends ApplicationApiIntegrationTestCase
{
    protected function tearDown(): void
    {
        Invite::query()->delete();
        parent::tearDown();
    }

    public function testCreateListViewAndRevoke(): void
    {
        $server = $this->createServerModel();

        $response = $this->postJson('/api/application/invites', [
            'type' => 'server',
            'server_id' => $server->id,
            'preset' => 'operator',
            'max_uses' => 3,
            'expires_at' => Carbon::now()->addDay()->toAtomString(),
        ]);
        $response->assertCreated()
            ->assertJsonPath('object', 'invite')
            ->assertJsonPath('attributes.type', 'server')
            ->assertJsonPath('attributes.server_id', $server->id)
            ->assertJsonPath('attributes.status', 'active')
            ->assertJsonPath('attributes.permissions', Invite::presets()['operator']);
        $this->assertMatchesRegularExpression('#/invite/[A-Za-z0-9]{40}$#', $response->json('meta.url'));
        $id = $response->json('attributes.id');

        $panel = $this->postJson('/api/application/invites', ['type' => 'panel', 'role' => 'admin'])->assertCreated();
        $this->assertNotSame($response->json('meta.url'), $panel->json('meta.url'));

        $this->getJson('/api/application/invites?filter[type]=server')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.attributes.id', $id);
        $this->getJson('/api/application/invites/' . $id)->assertOk()->assertJsonPath('attributes.uses', 0);

        $this->deleteJson('/api/application/invites/' . $id)->assertNoContent();
        $this->getJson('/api/application/invites/' . $id)->assertOk()->assertJsonPath('attributes.status', 'revoked');
    }

    public function testValidation(): void
    {
        $this->postJson('/api/application/invites', ['type' => 'server', 'preset' => 'viewer'])
            ->assertStatus(422);
        $this->postJson('/api/application/invites', ['type' => 'panel', 'expires_at' => '2001-01-01T00:00:00Z'])
            ->assertStatus(422);
        $this->getJson('/api/application/invites/999999')->assertNotFound();
    }

    public function testTheKeyNeedsUserWritePermission(): void
    {
        $this->createNewDefaultApiKey($this->getApiUser(), ['r_users' => 1]);
        $this->getJson('/api/application/invites')->assertOk();
        $this->postJson('/api/application/invites', ['type' => 'panel'])->assertForbidden();
    }

    public function testTheKeyNeedsUserReadPermissionToList(): void
    {
        $this->createNewDefaultApiKey($this->getApiUser(), ['r_users' => 0]);
        $this->getJson('/api/application/invites')->assertForbidden();
    }
}
