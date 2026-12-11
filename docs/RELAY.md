# Public game addresses (relay)

Players need an address to join a game server. Nodes often sit behind a home router or
CGNAT and cannot forward ports, so each node picks a **relay provider** on the Nodes
page (Public address):

| Provider | How it works | What you do |
|----------|--------------|-------------|
| **playit.gg** (default for new nodes) | The node runs the official playit agent (`playitd`). | Link your playit account once, then add a tunnel in playit for each server. |
| **Pangolin** | The node runs the Pangolin site connector; the Panel creates TCP/UDP resources on your Pangolin VPS. | Nothing per server: addresses appear automatically. An admin sets Pangolin up once. |
| **Direct** | Classic port forwarding. | Forward the game ports on the node's router and enter its public address. |

The server's Console page shows the **Join address** with a Copy button. When the relay
is down it shows a warning instead of an address that does not work.

Ports: a server's main port is published over TCP (Minecraft Java) or UDP (Bedrock).
Extra ports are UDP (Geyser, Simple Voice Chat).

## playit.gg

1. Nodes > your node > Public address > **playit.gg** > Save.
2. **Link playit account**, then **Open playit to approve this node**, and approve it in
   your playit account. The node stores the agent secret encrypted with its identity key.
3. For each server, the Join address box lists the tunnel to create in playit (tunnel
   type, agent, local address and port). Paste the address playit shows, with its port.

playit documents no API for creating tunnels, so this step stays manual. Tunnels live
in your playit account; delete them there when you delete a server.

## Pangolin (self-hosted relay on a VPS)

On the VPS, run Pangolin with its Integration API enabled and raw resources allowed
(`allow_raw_resources: true`). Open in the VPS firewall:

- 80/443 TCP (dashboard), 51820 and 21820 UDP (WireGuard tunnels),
- the public game ports (each server's port, or the port range below) for TCP and UDP,
  and map them on the `gerbil` container like the Pangolin docs describe.

In the Panel: **Admin > Settings > Relay**:

- Dashboard URL (nodes connect here), Integration API URL (`.../v1`), API key with
  access to sites and resources, organization ID.
- Public host: the name players connect to (defaults to the dashboard's host).
- Public port range (optional): when several nodes share the VPS, they all use 25565;
  with a range such as `30000-30999` each server gets its own public port.

When a node switches to Pangolin the Panel creates a site for it and sends the node its
connector credentials. Resources are created and removed as servers come and go. If a
node is reinstalled it gets its credentials again when it connects.

## Friendly names (Cloudflare DNS)

Optional. With a Cloudflare API token (Zone > DNS > Edit), zone ID and a game domain
(e.g. `play.shiftytech.dev`), each server gets:

- `<name>.play.shiftytech.dev`: CNAME to the relay host (A/AAAA for an IP),
- `_minecraft._tcp.<name>.play.shiftytech.dev`: SRV record with the port, so Java
  players type only the name.

Records are not proxied (game traffic cannot go through Cloudflare's proxy) and are
removed when the server is deleted.

## Troubleshooting

- `vamanager2-node status` and the node log show the relay agent's output.
- "Relay agent not installed": the node installer downloads `playit`, `playitd` and `pangolin`
  from their official releases, checked against pinned sha256 digests.
  - Linux puts them in `/usr/local/lib/vamanager2/bin`. Run `vamanager2-fetch-agents` to retry.
  - Windows puts them in the install folder's `agents\`. The service retries every hour, or run
    `vamanager2-node-svc.exe fetch-agents` as administrator.

  Paths can be set under `relay:` in the node's config.yml.
- Relay addresses are checked every five minutes (`php artisan p:relay:sync` runs it now).
