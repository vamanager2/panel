<?php

namespace Pterodactyl\Tests\Integration\Http;

use Pterodactyl\Tests\Integration\IntegrationTestCase;

class InstallScriptTest extends IntegrationTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        config()->set('app.url', 'https://panel.example.com/');
        config()->set('vamanager.installer.download_base', 'https://downloads.example.com/node/');
    }

    public function testSelfHostedPanelFillsInItsOwnAddress(): void
    {
        config()->set('vamanager.edition', 'selfhosted');

        $response = $this->get('/install-node.sh');

        $response->assertOk();
        $this->assertStringStartsWith('text/x-shellscript', $response->headers->get('Content-Type'));
        $script = $response->getContent();
        $this->assertStringStartsWith('#!/bin/sh', $script);
        $this->assertStringContainsString("PANEL_URL='https://panel.example.com'", $script);
        $this->assertStringContainsString("EDITION='selfhosted'", $script);
        $this->assertStringContainsString("DOWNLOAD_BASE='https://downloads.example.com/node'", $script);
        $this->assertStringContainsString('curl -sSL https://panel.example.com/install-node.sh | sudo bash', $script);
        $this->assertStringNotContainsString('__', preg_replace('/^#.*$/m', '', $script));
    }

    public function testCloudPanelLeavesTheAddressToTheBinary(): void
    {
        config()->set('vamanager.edition', 'cloud');

        $script = $this->get('/install-node.sh')->assertOk()->getContent();

        $this->assertStringContainsString("PANEL_URL=''", $script);
        $this->assertStringContainsString("EDITION='cloud'", $script);
    }

    public function testUnsafeValuesAreNeverWrittenIntoTheScript(): void
    {
        config()->set('vamanager.edition', 'selfhosted');
        config()->set('app.url', "https://panel.example.com/'; rm -rf / #");

        $this->get('/install-node.sh')->assertStatus(500);
    }

    public function testNoLoginIsNeeded(): void
    {
        $this->get('/install-node.sh')->assertOk();
    }

    public function testWindowsDownloadMatchesTheEdition(): void
    {
        config()->set('vamanager.edition', 'selfhosted');
        $this->get('/download/node-windows')
            ->assertRedirect('https://downloads.example.com/node/VAManager2-Node-Setup-SelfHosted.exe');

        config()->set('vamanager.edition', 'cloud');
        $this->get('/download/node-windows')
            ->assertRedirect('https://downloads.example.com/node/VAManager2-Node-Setup.exe');
    }
}
