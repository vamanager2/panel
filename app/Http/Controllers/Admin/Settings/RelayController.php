<?php

namespace Pterodactyl\Http\Controllers\Admin\Settings;

use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use Prologue\Alerts\AlertsMessageBag;
use Illuminate\Contracts\Console\Kernel;
use Pterodactyl\Http\Controllers\Controller;
use Illuminate\Contracts\Encryption\Encrypter;
use Pterodactyl\Services\Relay\PangolinClient;
use Pterodactyl\Services\Relay\RelayDnsService;
use Pterodactyl\Providers\SettingsServiceProvider;
use Pterodactyl\Contracts\Repository\SettingsRepositoryInterface;
use Pterodactyl\Http\Requests\Admin\Settings\RelaySettingsFormRequest;

/**
 * Admin > Settings > Relay: Pangolin server and Cloudflare DNS for public game addresses.
 */
class RelayController extends Controller
{
    public const SECRETS = ['vamanager:relay:pangolin:api_key', 'vamanager:relay:dns:cloudflare_token'];

    public function __construct(
        private AlertsMessageBag $alert,
        private Encrypter $encrypter,
        private Kernel $kernel,
        private SettingsRepositoryInterface $settings,
    ) {
    }

    public function index(): View
    {
        return view('admin.settings.relay', [
            'pangolinConfigured' => PangolinClient::configured(),
            'dnsConfigured' => RelayDnsService::configured(),
            'hasPangolinKey' => !empty(config('vamanager.relay.pangolin.api_key')),
            'hasCloudflareToken' => !empty(config('vamanager.relay.dns.cloudflare_token')),
        ]);
    }

    public function update(RelaySettingsFormRequest $request): RedirectResponse
    {
        foreach ($request->normalize() as $key => $value) {
            if (in_array($key, self::SECRETS, true)) {
                // Secrets are never shown: blank keeps the stored value.
                if ($request->boolean('clear:' . $key)) {
                    $value = '';
                } elseif (blank($value)) {
                    continue;
                }
            }
            if (in_array($key, SettingsServiceProvider::getEncryptedKeys(), true) && !empty($value)) {
                $value = $this->encrypter->encrypt($value);
            }
            $this->settings->set('settings::' . $key, $value ?? '');
        }

        $this->kernel->call('queue:restart');
        $this->alert->success('Relay settings were saved. Nodes pick them up within five minutes.')->flash();

        return redirect()->route('admin.settings.relay');
    }
}
