<?php

namespace Pterodactyl\Tests\Integration\Api\Client;

use Pterodactyl\Models\User;
use Illuminate\Support\Carbon;
use Pterodactyl\Models\Invite;
use Pterodactyl\Models\Subuser;
use Illuminate\Support\Facades\Notification;
use Pterodactyl\Notifications\InviteReceived;
use Illuminate\Notifications\AnonymousNotifiable;

class InviteApiTest extends ClientApiIntegrationTestCase
{
    protected function tearDown(): void
    {
        Invite::query()->delete();
        parent::tearDown();
    }

    /**
     * Back to a guest, as the browser of someone who received the link.
     */
    private function signOut(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        $this->flushSession();
    }

    private function createInvite(User $user, array $data): array
    {
        $response = $this->actingAs($user)->postJson('/api/client/invites', $data);
        $response->assertOk();
        $url = $response->json('meta.url');
        $this->assertMatchesRegularExpression('#/invite/[A-Za-z0-9]{40}$#', $url);

        return [Invite::query()->where('uuid', $response->json('attributes.uuid'))->firstOrFail(), substr($url, strrpos($url, '/') + 1)];
    }

    public function testOwnerCreatesAServerInviteAndOnlyItsHashIsStored(): void
    {
        [$owner, $server] = $this->generateTestAccount();

        [$invite, $token] = $this->createInvite($owner, [
            'type' => 'server', 'server' => $server->uuidShort, 'preset' => 'viewer', 'max_uses' => 5, 'expires_in_hours' => 24,
        ]);

        $this->assertSame(Invite::hashToken($token), $invite->token_hash);
        $this->assertSame(0, Invite::query()->where('token_hash', $token)->count());
        $this->assertSame($server->id, $invite->server_id);
        $this->assertSame(Invite::presets()['viewer'], $invite->permissions);
        $this->assertSame(5, $invite->max_uses);
        $this->assertTrue($invite->expires_at->between(Carbon::now()->addHours(23), Carbon::now()->addHours(25)));

        $this->actingAs($owner)->getJson('/api/client/invites')
            ->assertOk()
            ->assertJsonPath('data.0.attributes.status', 'active')
            ->assertJsonPath('data.0.attributes.server.name', $server->name)
            ->assertJsonPath('meta.can_invite_to_panel', false)
            ->assertJsonPath('meta.servers.0.identifier', $server->uuidShort);
    }

    public function testOnlyTheOwnerOrAnAdminCanInviteToAServer(): void
    {
        [$subuser, $server] = $this->generateTestAccount(['user.create']);
        $this->actingAs($subuser)->postJson('/api/client/invites', [
            'type' => 'server', 'server' => $server->uuidShort, 'preset' => 'coowner',
        ])->assertNotFound();

        $admin = User::factory()->create(['root_admin' => true]);
        $this->createInvite($admin, ['type' => 'server', 'server' => $server->uuid, 'preset' => 'operator']);
    }

    public function testOnlyAdminsCanInviteToThePanel(): void
    {
        [$user] = $this->generateTestAccount();
        $this->actingAs($user)->postJson('/api/client/invites', ['type' => 'panel'])->assertForbidden();

        $admin = User::factory()->create(['root_admin' => true]);
        [$invite] = $this->createInvite($admin, ['type' => 'panel', 'role' => 'admin']);
        $this->assertSame('admin', $invite->role);

        $this->actingAs($admin)->postJson('/api/client/invites', ['type' => 'server', 'preset' => 'nope'])
            ->assertStatus(422);
    }

    public function testRedeemingMakesTheUserASubuserWithThePresetPermissions(): void
    {
        [$owner, $server] = $this->generateTestAccount();
        [$invite, $token] = $this->createInvite($owner, ['type' => 'server', 'server' => $server->uuidShort, 'preset' => 'operator']);
        $friend = User::factory()->create();

        $this->actingAs($friend)->postJson('/api/client/invites/redeem', ['token' => $token])
            ->assertOk()
            ->assertJsonPath('attributes.server', $server->uuidShort);

        $subuser = Subuser::query()->where('user_id', $friend->id)->where('server_id', $server->id)->firstOrFail();
        $this->assertEqualsCanonicalizing(Invite::presets()['operator'], $subuser->permissions);
        $this->assertSame(1, $invite->refresh()->uses);
        $this->assertSame(1, $invite->redemptions()->count());

        $this->actingAs($friend)->postJson('/api/client/invites/redeem', ['token' => $token])
            ->assertStatus(400)->assertJsonPath('errors.0.detail', 'You have already used this invite.');
        $this->actingAs($owner)->postJson('/api/client/invites/redeem', ['token' => $token])
            ->assertStatus(400);
        $this->actingAs($friend)->postJson('/api/client/invites/redeem', ['token' => 'not-a-token'])
            ->assertStatus(400)->assertJsonPath('errors.0.detail', 'This invite link is not valid.');
    }

    public function testMaxUsesExpiryAndRevocationAreEnforced(): void
    {
        [$owner, $server] = $this->generateTestAccount();
        [$once, $onceToken] = $this->createInvite($owner, ['type' => 'server', 'server' => $server->uuidShort, 'preset' => 'viewer', 'max_uses' => 1]);
        [$late, $lateToken] = $this->createInvite($owner, ['type' => 'server', 'server' => $server->uuidShort, 'preset' => 'viewer']);
        [$revoked, $revokedToken] = $this->createInvite($owner, ['type' => 'server', 'server' => $server->uuidShort, 'preset' => 'viewer']);
        $late->forceFill(['expires_at' => Carbon::now()->subMinute()])->save();
        $this->actingAs($owner)->deleteJson('/api/client/invites/' . $revoked->uuid)->assertNoContent();

        [$a, $b] = User::factory()->count(2)->create();
        $this->actingAs($a)->postJson('/api/client/invites/redeem', ['token' => $onceToken])->assertOk();
        $this->actingAs($b)->postJson('/api/client/invites/redeem', ['token' => $onceToken])
            ->assertStatus(400)->assertJsonPath('errors.0.detail', 'This invite has already been used.');
        $this->actingAs($b)->postJson('/api/client/invites/redeem', ['token' => $lateToken])
            ->assertStatus(400)->assertJsonPath('errors.0.detail', 'This invite has expired.');
        $this->actingAs($b)->postJson('/api/client/invites/redeem', ['token' => $revokedToken])
            ->assertStatus(400)->assertJsonPath('errors.0.detail', 'This invite was revoked.');
        $this->assertFalse(Subuser::query()->where('user_id', $b->id)->exists());

        $statuses = collect($this->actingAs($owner)->getJson('/api/client/invites')->json('data'))
            ->mapWithKeys(fn ($i) => [$i['attributes']['uuid'] => $i['attributes']['status']]);
        $this->assertSame('used', $statuses[$once->uuid]);
        $this->assertSame('expired', $statuses[$late->uuid]);
        $this->assertSame('revoked', $statuses[$revoked->uuid]);
    }

    public function testEmailInvitesAreSentAndOnlyWorkForThatAddress(): void
    {
        Notification::fake();
        [$owner, $server] = $this->generateTestAccount();
        [$invite, $token] = $this->createInvite($owner, [
            'type' => 'server', 'server' => $server->uuidShort, 'preset' => 'viewer', 'email' => 'Friend@Example.com', 'max_uses' => 10,
        ]);
        $this->assertSame('friend@example.com', $invite->email);
        $this->assertSame(1, $invite->max_uses);
        Notification::assertSentTo(new AnonymousNotifiable(), InviteReceived::class, function (InviteReceived $n, $channels, $notifiable) use ($token) {
            return $notifiable->routes['mail'] === 'friend@example.com' && str_ends_with($n->url, '/invite/' . $token)
                && str_contains($n->toMail()->actionUrl, $token);
        });

        $stranger = User::factory()->create();
        $this->actingAs($stranger)->postJson('/api/client/invites/redeem', ['token' => $token])
            ->assertStatus(400)->assertJsonPath('errors.0.detail', 'This invite was sent to a different email address.');
        $friend = User::factory()->create(['email' => 'friend@example.com']);
        $this->actingAs($friend)->postJson('/api/client/invites/redeem', ['token' => $token])->assertOk();
    }

    public function testUsersOnlySeeAndRevokeInvitesTheyManage(): void
    {
        [$alice, $aliceServer] = $this->generateTestAccount();
        [$bob] = $this->generateTestAccount();
        [$invite] = $this->createInvite($alice, ['type' => 'server', 'server' => $aliceServer->uuidShort, 'preset' => 'viewer']);

        $this->actingAs($bob)->getJson('/api/client/invites')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($bob)->deleteJson('/api/client/invites/' . $invite->uuid)->assertNotFound();
        $this->assertNull($invite->refresh()->revoked_at);

        $admin = User::factory()->create(['root_admin' => true]);
        $this->actingAs($admin)->getJson('/api/client/invites')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('meta.can_invite_to_panel', true);
    }

    public function testSigningUpThroughAServerInvite(): void
    {
        [$owner, $server] = $this->generateTestAccount();
        [$invite, $token] = $this->createInvite($owner, ['type' => 'server', 'server' => $server->uuidShort, 'preset' => 'coowner']);
        $this->signOut();

        $this->getJson('/auth/invites/' . $token)->assertOk()
            ->assertJsonPath('type', 'server')
            ->assertJsonPath('server', $server->name)
            ->assertJsonPath('preset', 'coowner')
            ->assertJsonPath('status', 'active')
            ->assertSessionHas('url.intended', '/invite/' . $token);
        $this->getJson('/auth/invites/doesnotexist')->assertNotFound();

        $this->postJson('/auth/invites/' . $token . '/register', [
            'username' => 'newfriend', 'email' => 'newfriend@example.com', 'name_first' => 'New', 'name_last' => 'Friend',
            'password' => 'correct horse', 'password_confirmation' => 'wrong horse',
        ])->assertStatus(422);

        $this->postJson('/auth/invites/' . $token . '/register', [
            'username' => 'newfriend', 'email' => 'newfriend@example.com', 'name_first' => 'New', 'name_last' => 'Friend',
            'password' => 'correct horse', 'password_confirmation' => 'correct horse',
        ])->assertOk()->assertJsonPath('intended', '/server/' . $server->uuidShort);

        $user = User::query()->where('username', 'newfriend')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertFalse($user->root_admin);
        $this->assertTrue(password_verify('correct horse', $user->password));
        $this->assertEqualsCanonicalizing(Invite::presets()['coowner'], Subuser::query()->where('user_id', $user->id)->firstOrFail()->permissions);
        $this->assertSame(1, $invite->refresh()->uses);
    }

    public function testSigningUpThroughAPanelInviteGivesItsRole(): void
    {
        $admin = User::factory()->create(['root_admin' => true]);
        [, $token] = $this->createInvite($admin, ['type' => 'panel', 'role' => 'admin', 'max_uses' => 1, 'email' => 'boss@example.com']);
        $this->signOut();

        $body = ['username' => 'boss', 'name_first' => 'B', 'name_last' => 'Oss', 'password' => 'long enough', 'password_confirmation' => 'long enough'];
        $this->postJson('/auth/invites/' . $token . '/register', $body + ['email' => 'other@example.com'])
            ->assertStatus(400)->assertJsonPath('errors.0.detail', 'This invite was sent to a different email address.');
        $this->assertFalse(User::query()->where('username', 'boss')->exists());

        $this->postJson('/auth/invites/' . $token . '/register', $body + ['email' => 'boss@example.com'])
            ->assertOk()->assertJsonPath('intended', '/');
        $this->assertTrue(User::query()->where('username', 'boss')->firstOrFail()->root_admin);

        $this->signOut();
        $this->postJson('/auth/invites/' . $token . '/register', array_merge($body, ['username' => 'boss2', 'email' => 'boss@example.com']))
            ->assertStatus(422); // email already taken; and the invite is used up anyway
        $this->postJson('/auth/invites/notatoken/register', array_merge($body, ['username' => 'boss3', 'email' => 'b3@example.com']))
            ->assertStatus(400)->assertJsonPath('errors.0.detail', 'This invite link is not valid.');
    }
}
