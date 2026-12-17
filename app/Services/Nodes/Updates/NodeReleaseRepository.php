<?php

namespace Pterodactyl\Services\Nodes\Updates;

/**
 * Node releases the Panel can send to its Windows nodes. Each release is a folder named
 * after its version, holding release.json (the signed manifest, made with
 * cmd/vamanager2-release in the node's repository) and the installers it names:
 *
 *   var/node-releases/2.1.1/release.json
 *   var/node-releases/2.1.1/VAManager2-Node-Setup-SelfHosted-2.1.1.exe
 *
 * The Panel cannot check the signature (nodes do, with a key the Panel never has), so it
 * only reads the manifest to know the version and which files a node may download.
 */
class NodeReleaseRepository
{
    public const VERSION = '/^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.]+)?$/';
    public const FILE = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,127}\.exe$/';

    public function __construct(private ?string $root = null)
    {
        $this->root ??= (string) config('vamanager.node_releases.path');
    }

    /**
     * The newest release for a platform: {version, platform, signed: {payload, signature},
     * files: {edition: {name, sha256, size}}}, or null.
     */
    public function latest(string $platform = 'windows-amd64'): ?array
    {
        $best = null;
        foreach ($this->versions() as $version) {
            $release = $this->find($version);
            if (is_null($release) || $release['platform'] !== $platform) {
                continue;
            }
            if (is_null($best) || self::newer($release['version'], $best['version'])) {
                $best = $release;
            }
        }

        return $best;
    }

    public function find(string $version): ?array
    {
        if (!preg_match(self::VERSION, $version)) {
            return null;
        }
        $raw = @file_get_contents($this->root . DIRECTORY_SEPARATOR . $version . DIRECTORY_SEPARATOR . 'release.json');
        $signed = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($signed) || !is_string($signed['payload'] ?? null) || !is_string($signed['signature'] ?? null)) {
            return null;
        }
        $manifest = json_decode((string) base64_decode($signed['payload'], true), true);
        if (!is_array($manifest) || ($manifest['product'] ?? null) !== 'vamanager2-node'
            || ($manifest['version'] ?? null) !== $version || !is_array($manifest['files'] ?? null)) {
            return null;
        }
        $files = [];
        foreach ($manifest['files'] as $edition => $file) {
            if (is_array($file) && preg_match(self::FILE, (string) ($file['name'] ?? ''))) {
                $files[$edition] = ['name' => $file['name'], 'sha256' => $file['sha256'] ?? '', 'size' => (int) ($file['size'] ?? 0)];
            }
        }

        return [
            'version' => $version,
            'platform' => (string) ($manifest['platform'] ?? ''),
            'signed' => ['payload' => $signed['payload'], 'signature' => $signed['signature']],
            'files' => $files,
        ];
    }

    /**
     * The path of an installer a release names, or null.
     */
    public function file(string $version, string $name): ?string
    {
        $release = $this->find($version);
        if (is_null($release) || !preg_match(self::FILE, $name)) {
            return null;
        }
        if (!in_array($name, array_column($release['files'], 'name'), true)) {
            return null;
        }
        $path = $this->root . DIRECTORY_SEPARATOR . $version . DIRECTORY_SEPARATOR . $name;

        return is_file($path) ? $path : null;
    }

    /**
     * Whether version a is newer than b (a pre-release is older than its release; a
     * build that is not a release, such as "develop" or "canary", is older than all).
     */
    public static function newer(?string $a, ?string $b): bool
    {
        $a = ltrim((string) $a, 'v');
        $b = ltrim((string) $b, 'v');
        if (!preg_match(self::VERSION, $a)) {
            return false;
        }
        if (!preg_match(self::VERSION, $b)) {
            return true;
        }
        [$ac, $ap] = array_pad(explode('-', $a, 2), 2, '');
        [$bc, $bp] = array_pad(explode('-', $b, 2), 2, '');
        $cmp = version_compare($ac, $bc);
        if ($cmp !== 0) {
            return $cmp > 0;
        }
        if ($ap === $bp) {
            return false;
        }
        if ($ap === '' || $bp === '') {
            return $ap === '';
        }

        return strcmp($ap, $bp) > 0;
    }

    /**
     * @return string[]
     */
    private function versions(): array
    {
        $entries = @scandir($this->root);

        return is_array($entries) ? array_values(array_filter($entries, fn ($e) => preg_match(self::VERSION, $e))) : [];
    }
}
