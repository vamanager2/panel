<?php

namespace Pterodactyl\Http\Controllers\Base;

use Illuminate\Http\Response;
use Pterodactyl\Http\Controllers\Controller;

/**
 * GET /install-node.sh: the Linux node installer, set up for this Panel.
 *
 *   curl -sSL https://<panel>/install-node.sh | sudo bash
 *
 * A cloud Panel installs the cloud edition (its address is built into the binary); a
 * self-hosted Panel installs the self-hosted edition with its own address filled in, so
 * the node goes straight to pairing.
 */
class InstallScriptController extends Controller
{
    public function __invoke(): Response
    {
        $edition = config('vamanager.edition') === 'cloud' ? 'cloud' : 'selfhosted';
        $panel = rtrim((string) config('app.url'), '/');

        $script = strtr(file_get_contents(resource_path('installer/install-node.sh')), [
            '__PANEL_URL_HINT__' => $panel,
            '__PANEL_URL__' => $edition === 'selfhosted' ? self::quoteSafe($panel) : '',
            '__EDITION__' => $edition,
            '__DOWNLOAD_BASE__' => self::quoteSafe(rtrim((string) config('vamanager.installer.download_base'), '/')),
        ]);

        return response($script, 200, [
            'Content-Type' => 'text/x-shellscript; charset=utf-8',
            'Cache-Control' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Values go inside single quotes in the script; only plain URL characters are allowed.
     */
    private static function quoteSafe(string $value): string
    {
        if (!preg_match('#^[A-Za-z0-9:/._~%+@-]*$#', $value)) {
            throw new \RuntimeException('Refusing to put an unexpected value into the install script.');
        }

        return $value;
    }
}
