<?php

namespace Pterodactyl\Http\Controllers\Api\Remote;

use Pterodactyl\Http\Controllers\Controller;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Pterodactyl\Services\Nodes\Updates\NodeReleaseRepository;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * GET /api/remote/node-releases/{version}/{name}: an installer for a node that is
 * updating itself. Only files a release names are served; the node checks the
 * installer against the signed release before it runs it.
 */
class NodeReleaseController extends Controller
{
    public function __construct(private NodeReleaseRepository $releases)
    {
    }

    public function __invoke(string $version, string $name): BinaryFileResponse
    {
        $path = $this->releases->file($version, $name);
        if (is_null($path)) {
            throw new NotFoundHttpException();
        }

        return response()->download($path, $name, ['Content-Type' => 'application/octet-stream']);
    }
}
