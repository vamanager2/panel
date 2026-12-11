<?php

namespace Pterodactyl\Http\Controllers\Api\Client;

use Pterodactyl\Models\Node;
use Illuminate\Validation\Rule;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Services\Servers\QuickCreateService;
use Pterodactyl\Http\Requests\Api\Client\ClientApiRequest;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The "Quick create" wizard on a node the user owns (or any node, for administrators).
 */
class NodeQuickCreateController extends ClientApiController
{
    public function __construct(private QuickCreateService $service)
    {
        parent::__construct();
    }

    /**
     * GET /api/client/nodes/{uuid}/quick-create: the types, versions and memory to choose from.
     */
    public function show(ClientApiRequest $request, string $uuid): array
    {
        $node = $this->node($request, $uuid);
        $capacity = $this->service->capacity($node);

        return [
            'types' => $this->service->types(),
            'memory' => [
                'min' => QuickCreateService::MIN_MEMORY,
                'max' => $capacity['memory'],
                'default' => max(QuickCreateService::MIN_MEMORY, min(4096, $capacity['memory'])),
            ],
            'disk' => min(QuickCreateService::DEFAULT_DISK, $capacity['disk']),
        ];
    }

    /**
     * POST /api/client/nodes/{uuid}/servers: create the server and start it when it is installed.
     */
    public function store(ClientApiRequest $request, string $uuid): array
    {
        $node = $this->node($request, $uuid);
        $data = $request->validate([
            'type' => ['required', 'string', Rule::in(array_keys(QuickCreateService::TYPES))],
            'version' => ['required', 'string', 'regex:/^[0-9A-Za-z][0-9A-Za-z._+-]{0,31}$/'],
            'memory' => 'required|integer|min:' . QuickCreateService::MIN_MEMORY . '|max:1048576',
            'name' => ['required', 'string', 'regex:/^[\w .\'-]{1,100}$/u'],
        ]);

        $server = $this->service->handle($request->user(), $node, $data['type'], $data['version'], (int) $data['memory'], trim($data['name']));

        Activity::event('user:server.quick-create')
            ->subject($server)
            ->property(['node' => $node->uuid, 'type' => $data['type'], 'version' => $data['version'], 'memory' => (int) $data['memory']])
            ->log();

        return [
            'identifier' => $server->uuidShort,
            'uuid' => $server->uuid,
            'name' => $server->name,
        ];
    }

    private function node(ClientApiRequest $request, string $uuid): Node
    {
        $user = $request->user();
        /** @var Node|null $node */
        $node = Node::query()->where('uuid', $uuid)->whereNull('revoked_at')->first();
        if (is_null($node) || (!$user->root_admin && $node->owner_id !== $user->id)) {
            throw new NotFoundHttpException();
        }

        return $node;
    }
}
