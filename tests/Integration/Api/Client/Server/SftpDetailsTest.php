<?php

namespace Pterodactyl\Tests\Integration\Api\Client\Server;

use Pterodactyl\Models\Node;
use Pterodactyl\Tests\Integration\Api\Client\ClientApiIntegrationTestCase;

/**
 * Tunnel nodes open no inbound ports and run without an SFTP server, so the Panel does
 * not offer SFTP details for their servers.
 */
class SftpDetailsTest extends ClientApiIntegrationTestCase
{
    public function testSftpIsOfferedOnlyOnDirectNodes(): void
    {
        [$user, $server] = $this->generateTestAccount();

        $this->actingAs($user)->getJson($this->link($server))
            ->assertOk()
            ->assertJsonPath('attributes.sftp_details.enabled', true);

        $server->node->forceFill(['connection_mode' => Node::MODE_TUNNEL])->save();

        $this->actingAs($user)->getJson($this->link($server))
            ->assertOk()
            ->assertJsonPath('attributes.sftp_details.enabled', false);
    }
}
