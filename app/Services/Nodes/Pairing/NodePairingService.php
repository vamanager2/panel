<?php

namespace Pterodactyl\Services\Nodes\Pairing;

use Ramsey\Uuid\Uuid;
use Illuminate\Support\Str;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;
use Pterodactyl\Models\Location;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\NodePairingCode;
use Pterodactyl\Services\Nodes\NodeCreationService;

/**
 * Pairing: a node asks for a code (requestCode), shows it, and waits (poll). Someone
 * types the code into the Panel (claim), which creates the node record; the next poll
 * hands the node its configuration.
 */
class NodePairingService
{
    public function __construct(
        private SignatureVerifier $verifier,
        private NodeCreationService $creationService,
    ) {
    }

    /**
     * @return array{0: NodePairingCode, 1: string} the code and its plain poll token
     *
     * @throws PairingException
     */
    public function requestCode(string $publicKey, int $timestamp, string $signature, array $system, ?string $ip): array
    {
        if (!config('vamanager.pairing.enabled')) {
            throw new PairingException('This Panel does not accept new nodes right now.', 403);
        }
        if (is_null(SignatureVerifier::decodeKey($publicKey))) {
            throw new PairingException('The node key is not a valid Ed25519 public key.');
        }
        if (!$this->verifier->verify($publicKey, 'pair', $publicKey, $timestamp, $signature)) {
            throw new PairingException('The pairing request signature is invalid or too old. Check the node clock.', 401);
        }
        if (Node::query()->where('public_key', $publicKey)->whereNull('revoked_at')->exists()) {
            throw new PairingException('This node is already paired. Run `vamanager2-node reset` on it to pair it again.', 409);
        }

        $token = Str::random(48);

        $code = DB::transaction(function () use ($publicKey, $system, $ip, $token) {
            // One live code per node key: asking again replaces the old code.
            NodePairingCode::query()->where('public_key', $publicKey)->whereNull('claimed_at')->delete();

            do {
                $value = NodePairingCode::generateCode();
            } while (NodePairingCode::query()->claimable()->where('code', $value)->exists());

            return NodePairingCode::query()->create([
                'uuid' => Uuid::uuid4()->toString(),
                'code' => $value,
                'poll_token_hash' => hash('sha256', $token),
                'public_key' => $publicKey,
                'system' => $this->cleanSystem($system),
                'ip' => $ip,
                'expires_at' => now()->addMinutes((int) config('vamanager.pairing.code_ttl', 15)),
            ]);
        });

        return [$code, $token];
    }

    /**
     * Find a code for a node's poll, checking its poll token.
     */
    public function findForPoll(string $uuid, string $token): ?NodePairingCode
    {
        /** @var NodePairingCode|null $code */
        $code = NodePairingCode::query()->where('uuid', $uuid)->first();
        if (is_null($code) || !hash_equals($code->poll_token_hash, hash('sha256', $token))) {
            return null;
        }

        return $code;
    }

    /**
     * The poll answer for a code: pending, expired, or claimed with the configuration.
     */
    public function pollState(NodePairingCode $code): array
    {
        if ($code->isClaimed()) {
            $node = $code->node;
            if (is_null($node) || $node->isRevoked()) {
                return ['status' => 'expired'];
            }

            return [
                'status' => 'claimed',
                'node_uuid' => $node->uuid,
                'configuration' => $node->getYamlConfiguration(),
            ];
        }

        return ['status' => $code->isExpired() ? 'expired' : 'pending'];
    }

    /**
     * Claim a code: creates the node, owned by $user in the cloud edition.
     *
     * @throws PairingException
     * @throws \Throwable
     */
    public function claim(User $user, string $input, string $name, ?int $locationId = null): Node
    {
        $value = NodePairingCode::normalize($input);
        if (is_null($value)) {
            throw new PairingException('That is not a pairing code. Codes look like BXKS-7Q4M.');
        }
        $this->assertCanPair($user);

        return DB::transaction(function () use ($user, $value, $name, $locationId) {
            /** @var NodePairingCode|null $code */
            $code = NodePairingCode::query()->claimable()->where('code', $value)->lockForUpdate()->first();
            if (is_null($code)) {
                throw new PairingException('That pairing code is not valid or has expired. Check the code shown on the node.', 404);
            }
            if (Node::query()->where('public_key', $code->public_key)->whereNull('revoked_at')->exists()) {
                throw new PairingException('This node is already paired.', 409);
            }

            $system = $code->system ?? [];
            $node = $this->creationService->handle([
                'name' => $name,
                'description' => null,
                'location_id' => $locationId ?? $this->defaultLocation()->id,
                'public' => $user->root_admin,
                'fqdn' => $this->hostname($system['hostname'] ?? null),
                'scheme' => 'https',
                'behind_proxy' => false,
                'memory' => max(1, (int) ($system['memory_mb'] ?? 1024)),
                'memory_overallocate' => 0,
                'disk' => max(1, (int) ($system['disk_mb'] ?? 10240)),
                'disk_overallocate' => 0,
                'upload_size' => 100,
                'daemonSFTP' => 2022,
                'daemonListen' => 8080,
                'connection_mode' => Node::MODE_TUNNEL,
                'relay_provider' => in_array(config('vamanager.relay.default_provider'), Node::RELAY_PROVIDERS, true)
                    ? config('vamanager.relay.default_provider') : Node::RELAY_PLAYIT,
                'public_key' => $code->public_key,
                'owner_id' => $user->root_admin && config('vamanager.edition') !== 'cloud' ? null : $user->id,
                'edition' => $system['edition'] ?? null,
                'os' => $system['os'] ?? null,
                'node_version' => $system['version'] ?? null,
                'hostname' => $system['hostname'] ?? null,
            ]);

            $code->forceFill(['claimed_at' => now(), 'claimed_by' => $user->id, 'node_id' => $node->id])->save();

            return $node;
        });
    }

    /**
     * Self-hosted: only administrators pair nodes. Cloud: any user, up to the limit.
     *
     * @throws PairingException
     */
    public function assertCanPair(User $user): void
    {
        if ($user->root_admin) {
            return;
        }
        if (config('vamanager.edition') !== 'cloud') {
            throw new PairingException('Only administrators can add nodes to this Panel.', 403);
        }
        $max = (int) config('vamanager.nodes.max_per_user', 3);
        $owned = Node::query()->where('owner_id', $user->id)->whereNull('revoked_at')->count();
        if ($owned >= $max) {
            throw new PairingException("You can have at most {$max} nodes. Remove one before adding another.", 403);
        }
    }

    private function defaultLocation(): Location
    {
        /** @var Location|null $location */
        $location = Location::query()->orderBy('id')->first();

        return $location ?? Location::query()->create(['short' => 'home', 'long' => 'Paired nodes']);
    }

    private function hostname(?string $hostname): string
    {
        $clean = strtolower(preg_replace('/[^A-Za-z0-9.-]/', '', (string) $hostname) ?? '');

        return $clean !== '' ? substr($clean, 0, 191) : 'node.tunnel';
    }

    private function cleanSystem(array $system): array
    {
        return [
            'hostname' => substr((string) ($system['hostname'] ?? ''), 0, 191),
            'os' => in_array($system['os'] ?? null, Node::OPERATING_SYSTEMS, true) ? $system['os'] : Node::OS_LINUX,
            'arch' => substr((string) ($system['arch'] ?? ''), 0, 16),
            'version' => substr((string) ($system['version'] ?? ''), 0, 32),
            'edition' => in_array($system['edition'] ?? null, ['cloud', 'selfhosted'], true) ? $system['edition'] : null,
            'cpu_threads' => max(0, (int) ($system['cpu_threads'] ?? 0)),
            'memory_mb' => max(0, (int) ($system['memory_mb'] ?? 0)),
            'disk_mb' => max(0, (int) ($system['disk_mb'] ?? 0)),
        ];
    }
}
