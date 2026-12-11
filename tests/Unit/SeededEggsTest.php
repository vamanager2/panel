<?php

namespace Pterodactyl\Tests\Unit;

use Pterodactyl\Models\Egg;
use Pterodactyl\Tests\TestCase;

class SeededEggsTest extends TestCase
{
    /**
     * The seeded Minecraft eggs are valid eggs, name an installer Windows nodes have
     * and keep the upstream egg format.
     */
    public function testSeededMinecraftEggs(): void
    {
        $expected = [
            'egg-paper.json' => 'paper', 'egg-purpur.json' => 'purpur', 'egg-fabric.json' => 'fabric',
            'egg-forge-minecraft.json' => 'forge', 'egg-neoforge.json' => 'neoforge',
            'egg-vanilla-minecraft.json' => 'vanilla', 'egg-velocity.json' => 'velocity',
            'egg-bedrock.json' => 'bedrock',
        ];
        foreach ($expected as $file => $installer) {
            $egg = json_decode(file_get_contents(database_path('Seeders/eggs/minecraft/' . $file)), true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame('PTDL_v2', $egg['meta']['version'], $file);
            $this->assertSame($installer, $egg['native_installer'], $file);
            $this->assertContains($egg['native_installer'], Egg::NATIVE_INSTALLERS, $file);
            $this->assertNotEmpty($egg['docker_images'], $file);
            $this->assertNotEmpty($egg['scripts']['installation']['script'], $file);
            $this->assertNotEmpty($egg['config']['stop'], $file);
            json_decode($egg['config']['files'], true, 512, JSON_THROW_ON_ERROR);
            json_decode($egg['config']['startup'], true, 512, JSON_THROW_ON_ERROR);
        }
    }

    public function testValidationRuleListsEveryInstaller(): void
    {
        $this->assertSame(
            'sometimes|nullable|string|in:' . implode(',', Egg::NATIVE_INSTALLERS),
            Egg::$validationRules['native_installer']
        );
    }
}
