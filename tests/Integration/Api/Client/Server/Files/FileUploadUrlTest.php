<?php

namespace Pterodactyl\Tests\Integration\Api\Client\Server\Files;

use Pterodactyl\Models\Node;
use Pterodactyl\Models\Permission;
use Pterodactyl\Tests\Integration\Api\Client\ClientApiIntegrationTestCase;

class FileUploadUrlTest extends ClientApiIntegrationTestCase
{
    public function testDirectNodeGetsUploadAndSessionUrls(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_CREATE]);

        $response = $this->actingAs($user)->getJson($this->link($server, '/files/upload'))->assertOk();

        $base = $server->node->getConnectionAddress();
        $this->assertStringStartsWith($base . '/upload/file?token=', $response->json('attributes.url'));
        $this->assertStringStartsWith($base . '/upload/session?token=', $response->json('attributes.session_url'));
        // Both carry the same single-use token.
        $this->assertSame(
            explode('?', $response->json('attributes.url'))[1],
            explode('?', $response->json('attributes.session_url'))[1],
        );
    }

    public function testTunnelNodeUploadsGoThroughThePanelDomain(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_CREATE]);
        $server->node->forceFill(['connection_mode' => Node::MODE_TUNNEL])->save();
        config()->set('app.url', 'https://manager.example.com');

        $this->actingAs($user)->getJson($this->link($server, '/files/upload'))
            ->assertOk()
            ->assertJsonPath('attributes.session_url', fn (string $url) => str_starts_with(
                $url,
                'https://manager.example.com/api/node-proxy/' . $server->node->uuid . '/upload/session?token='
            ));
    }
}
