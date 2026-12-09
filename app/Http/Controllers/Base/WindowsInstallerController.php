<?php

namespace Pterodactyl\Http\Controllers\Base;

use Illuminate\Http\RedirectResponse;
use Pterodactyl\Http\Controllers\Controller;

/**
 * GET /download/node-windows: the Windows node installer for this Panel's edition
 * (the latest release; the self-hosted installer asks for the Panel address).
 */
class WindowsInstallerController extends Controller
{
    public function __invoke(): RedirectResponse
    {
        $asset = config('vamanager.edition') === 'cloud'
            ? 'VAManager2-Node-Setup.exe'
            : 'VAManager2-Node-Setup-SelfHosted.exe';

        return redirect()->away(rtrim((string) config('vamanager.installer.download_base'), '/') . '/' . $asset);
    }
}
