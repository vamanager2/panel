# Editions: cloud and self-hosted

VAManager 2.0 comes in two editions. They share all code; the edition is chosen when the Panel is configured and when
the node is built.

| | Cloud | Self-hosted |
|---|---|---|
| Panel | The hosted Panel (https://manager.shiftytech.dev) | Your own Panel (see [INSTALL.md](INSTALL.md)) |
| Who pairs nodes | Any user, up to a limit per user | Administrators |
| Node knows its Panel | Built into the node | Chosen when the node is installed |
| Linux installer | `vamanager2-node-cloud-linux-*` | `vamanager2-node-selfhosted-linux-*` |
| Windows installer | `VAManager2-Node-Setup.exe` | `VAManager2-Node-Setup-SelfHosted.exe` |

## Panel

The Panel's edition is the `VAMANAGER_EDITION` setting (`.env`, or the compose `.env`):

- `selfhosted` (default): only administrators see **Add node** and pair nodes.
- `cloud`: every user can pair their own nodes, up to `VAMANAGER_MAX_NODES_PER_USER` (default 3). Administrators have
  no limit. Users only see their own nodes.

The Panel serves `/install-node.sh` with its edition and address filled in, so the right node binary is installed.

## Node

The node's edition is set at build time:

```sh
# cloud: always pairs with the baked-in Panel
go build -ldflags "-X github.com/pterodactyl/wings/config.Edition=cloud \
  -X github.com/pterodactyl/wings/config.BackendURL=https://manager.shiftytech.dev" -o vamanager2-node wings.go

# self-hosted: asks for the Panel
go build -ldflags "-X github.com/pterodactyl/wings/config.Edition=selfhosted" -o vamanager2-node wings.go
```

`installer/build-release.sh VERSION [CLOUD_BACKEND]` in the wings repository builds both editions for amd64 and
arm64; the Windows installers are built from the same binaries with `/DEdition=cloud` or `/DEdition=selfhosted` (see
`installer/README.md` there). The release workflow reads the cloud Panel's address from the repository variable
`CLOUD_BACKEND` (default `https://manager.shiftytech.dev`).

A cloud node refuses `vamanager2-node setup --panel`, since its Panel is fixed.

## Pointing a self-hosted node at a Panel

A self-hosted node needs to know which Panel to pair with. Any of these works:

1. **Install command from the Panel** (Linux): `curl -sSL https://panel.example.com/install-node.sh | sudo bash`
   already contains the address.
2. **Windows installer**: Setup asks for the address, or pass `/PANEL=https://panel.example.com`.
3. **Command**: `vamanager2-node setup --panel https://panel.example.com`. It prints the pairing code.
4. **Setup Mode**: an unpaired node without a Panel address serves a page at `http://<node>:8099/setup` on the local
   network. Enter the address there; the page then shows the pairing code. Setup Mode turns itself off once the node is
   paired.

Then enter the pairing code on the Panel's **Nodes > Add node** page.

To move a node to another Panel, unpair it first: `vamanager2-node reset` (Linux), or uninstall without keeping the
data and install again (Windows). Its servers stay on disk but are not known to the new Panel.

## Changing the Panel's address

Nodes remember the address they paired with. When the Panel moves to a new domain:

1. Make the Panel answer on both the old and the new address (for example two public hostnames on the same
   Cloudflare tunnel), and set `APP_URL` to the new one.
2. Cloud edition: release nodes built with the new `CLOUD_BACKEND`; nodes pick it up when they are upgraded.
   Self-hosted: re-pair each node with the new address.
3. Remove the old address once no node uses it (the Nodes page shows when each node last connected).
