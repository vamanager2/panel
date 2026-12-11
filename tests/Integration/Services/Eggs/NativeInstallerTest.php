<?php

namespace Pterodactyl\Tests\Integration\Services\Eggs;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Nest;
use Pterodactyl\Models\Node;
use Illuminate\Http\UploadedFile;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Tests\Integration\IntegrationTestCase;
use Pterodactyl\Services\Servers\ServerCreationService;
use Pterodactyl\Services\Eggs\Sharing\EggExporterService;
use Pterodactyl\Services\Eggs\Sharing\EggImporterService;
use Pterodactyl\Services\Servers\StartupModificationService;
use Pterodactyl\Services\Eggs\Sharing\EggUpdateImporterService;
use Pterodactyl\Services\Servers\ServerConfigurationStructureService;

class NativeInstallerTest extends IntegrationTestCase
{
    private function eggFile(array $override = [], array $without = []): UploadedFile
    {
        $egg = array_merge([
            'meta' => ['version' => 'PTDL_v2', 'update_url' => null],
            'name' => 'Native Test ' . uniqid(),
            'author' => 'test@example.com',
            'description' => null,
            'features' => [],
            'docker_images' => ['Java 21' => 'ghcr.io/pterodactyl/yolks:java_21'],
            'file_denylist' => [],
            'startup' => 'java -jar server.jar',
            'config' => ['files' => '{}', 'startup' => '{"done": "Done"}', 'logs' => '{}', 'stop' => 'stop'],
            'scripts' => ['installation' => ['script' => 'echo hi', 'container' => 'alpine', 'entrypoint' => 'ash']],
            'native_installer' => 'paper',
            'variables' => [],
        ], $override);
        foreach ($without as $key) {
            unset($egg[$key]);
        }
        $path = tempnam(sys_get_temp_dir(), 'egg');
        file_put_contents($path, json_encode($egg));

        return new UploadedFile($path, 'egg.json', 'application/json', null, true);
    }

    public function testImportAndExportKeepTheNativeInstaller(): void
    {
        $nest = Nest::query()->firstOrFail();
        $egg = $this->app->make(EggImporterService::class)->handle($this->eggFile(), $nest->id);
        $this->assertSame('paper', $egg->native_installer);

        $exported = json_decode($this->app->make(EggExporterService::class)->handle($egg->id), true);
        $this->assertSame('paper', $exported['native_installer']);

        // An upstream egg has no native_installer: importing it over this one keeps it.
        $this->app->make(EggUpdateImporterService::class)->handle($egg, $this->eggFile(['name' => $egg->name], ['native_installer']));
        $this->assertSame('paper', $egg->refresh()->native_installer);

        // An installer this Panel does not know is dropped.
        $this->app->make(EggUpdateImporterService::class)->handle($egg, $this->eggFile(['name' => $egg->name, 'native_installer' => '../../evil']));
        $this->assertNull($egg->refresh()->native_installer);
    }

    public function testTheNodeIsToldTheNativeInstaller(): void
    {
        $server = $this->createServerModel();
        $server->egg->forceFill(['native_installer' => 'forge'])->save();

        $data = $this->app->make(ServerConfigurationStructureService::class)->handle($server->refresh());
        $this->assertSame('forge', $data['egg']['native_installer']);
    }

    public function testWindowsNodesOnlyTakeEggsWithAnInstaller(): void
    {
        $server = $this->createServerModel();
        $server->node->forceFill(['os' => Node::OS_WINDOWS])->save();
        $egg = $this->cloneEggAndVariables($server->egg);
        $egg->forceFill(['native_installer' => null])->save();

        try {
            $this->app->make(ServerCreationService::class)->handle([
                'name' => 'windows test',
                'owner_id' => $server->owner_id,
                'allocation_id' => $server->allocation_id,
                'node_id' => $server->node_id,
                'egg_id' => $egg->id,
                'memory' => 1024,
                'swap' => 0,
                'disk' => 1024,
                'io' => 500,
                'cpu' => 0,
                'startup' => 'java -jar server.jar',
                'image' => 'ghcr.io/pterodactyl/yolks:java_21',
                'environment' => [],
            ]);
            $this->fail('a Windows node took an egg it cannot install');
        } catch (DisplayException $e) {
            $this->assertStringContainsString('Windows node', $e->getMessage());
        }

        // Switching an existing server to such an egg is refused as well.
        $this->expectException(DisplayException::class);
        $this->app->make(StartupModificationService::class)
            ->setUserLevel(\Pterodactyl\Models\User::USER_LEVEL_ADMIN)
            ->handle($server->refresh(), ['egg_id' => $egg->id]);
    }

    public function testLinuxNodesTakeEveryEgg(): void
    {
        $node = Node::factory()->make(['os' => Node::OS_LINUX]);
        $this->assertTrue($node->supportsEgg(new Egg()));
        $node->os = Node::OS_WINDOWS_WSL2;
        $this->assertTrue($node->supportsEgg(new Egg()));
        $node->os = Node::OS_WINDOWS;
        $this->assertFalse($node->supportsEgg(new Egg()));
        $this->assertTrue($node->supportsEgg(new Egg(['native_installer' => 'bedrock'])));
    }
}
