# Installing VAManager 2.0

This guide sets up a Panel on Ubuntu 24.04 and adds nodes to it. The Panel runs in Docker: MariaDB, Redis, the
Panel itself (web server, queue worker, scheduler) and `vamanager2-gateway`, which holds the nodes' tunnels.

- [Requirements](#requirements)
- [Install the Panel](#install-the-panel)
  - [Option A: Cloudflare Tunnel](#option-a-cloudflare-tunnel) (no open ports)
  - [Option B: Caddy](#option-b-caddy) (ports 80 and 443)
- [First login and email](#first-login-and-email)
- [Add nodes](#add-nodes)
- [Firewall](#firewall)
- [Upgrading](#upgrading)
- [Backups](#backups)
- [Troubleshooting](#troubleshooting)

## Requirements

- Ubuntu 24.04 (other Linux distributions with Docker work too), 2 GB RAM, 10 GB disk for the Panel.
- A domain, for example `panel.example.com`.
- Nodes need nothing open to the internet: they connect out to the Panel.

Install Docker Engine with the compose plugin:

```sh
curl -fsSL https://get.docker.com | sudo sh
sudo usermod -aG docker "$USER"    # log out and in again afterwards
```

## Install the Panel

```sh
git clone --depth 1 https://github.com/vamanager2/panel.git /tmp/vamanager2-src
mkdir -p ~/vamanager2
cp /tmp/vamanager2-src/docker/{docker-compose.yml,docker-compose.caddy.yml,Caddyfile,.env.example} ~/vamanager2/
cd ~/vamanager2
cp .env.example .env
```

Set `APP_URL` in `.env` to the Panel's address (`https://panel.example.com`), then generate the three secrets:

```sh
for k in DB_PASSWORD DB_ROOT_PASSWORD GATEWAY_SECRET; do
  sed -i "s/^$k=.*/$k=$(openssl rand -hex 32)/" .env
done
chmod 600 .env
```

`VAMANAGER_EDITION` stays `selfhosted` (see [EDITIONS.md](EDITIONS.md)).

### Option A: Cloudflare Tunnel

Use this when the domain is on Cloudflare. Nothing is opened on the server.

1. Cloudflare dashboard > Zero Trust > Networks > Tunnels > **Create a tunnel** (Cloudflared). Copy the token into
   `CLOUDFLARE_TUNNEL_TOKEN` in `.env`.
2. In the tunnel, add a **public hostname**: your `APP_URL` host, service `http://panel:80`.
3. Nodes are programs, not browsers, so bot protection must let them through. Security > WAF > Custom rules: add a
   rule that **skips** the managed rules, Bot Fight Mode and Super Bot Fight Mode for
   `URI Path starts with /api/node/`. If Cloudflare Access protects the domain, add a **Bypass** policy for
   `/api/node/` and `/api/node-proxy/`.
4. Start:

   ```sh
   docker compose up -d
   ```

If the server already runs a Cloudflare tunnel, you can use it instead: publish the Panel on a local port with a
`docker-compose.override.yml`, point the existing tunnel's hostname at that port, and turn the bundled `cloudflared`
off:

```yaml
services:
  panel:
    ports:
      - "127.0.0.1:8470:80"
  cloudflared:
    profiles: ["own-tunnel"]
```

### Option B: Caddy

Use this without Cloudflare. Caddy gets a Let's Encrypt certificate automatically.

1. Point the domain's A (and AAAA) record at the server.
2. Set `PANEL_DOMAIN=panel.example.com` in `.env`.
3. Open ports 80 and 443 (see [Firewall](#firewall)) and start:

   ```sh
   docker compose -f docker-compose.yml -f docker-compose.caddy.yml up -d
   ```

   Use the same `-f` options for every `docker compose` command below.

## First login and email

Create the first administrator:

```sh
docker compose exec panel php artisan p:user:make
```

Then open `APP_URL` and log in.

Email is needed for password resets and email invites. Any SMTP service works; set these in `.env` and run
`docker compose up -d`:

```sh
MAIL_DRIVER=smtp
MAIL_HOST=smtp.resend.com     # or smtp-relay.brevo.com, smtp.zoho.com, ...
MAIL_PORT=465                 # 465 with MAIL_ENCRYPTION=ssl, 587 with tls
MAIL_ENCRYPTION=ssl
MAIL_USERNAME=resend
MAIL_PASSWORD=re_...
MAIL_FROM=noreply@example.com
```

Send a test from **Admin > Settings > Mail**. Until mail is set up, use `MAIL_DRIVER=log`: messages are written to
the Panel log instead.

## Add nodes

A node is a machine that runs game servers. It needs Docker (the installer adds it) and an outbound internet
connection; no port forwarding.

1. In the Panel: **Nodes > Add node**. The page shows the install command for your Panel.
2. **Linux** (Debian 12+, Ubuntu 22.04+, amd64 or arm64):

   ```sh
   curl -sSL https://panel.example.com/install-node.sh | sudo bash
   ```

   **Windows 10 22H2+ / 11**: download the installer from the same page and run it. See
   [WINDOWS-NODE.md](WINDOWS-NODE.md).
3. The node prints a **pairing code** such as `BXKS-7Q4M`. Enter it on the Add node page. The code is valid for
   15 minutes; the node shows a new one when it runs out.
4. The node appears as connected. Pick how players reach it under **Public address** (see [RELAY.md](RELAY.md)).

Useful commands on a Linux node:

| Command | |
|---|---|
| `vamanager2-node status` | Paired and connected? Shows the pairing code while unpaired. |
| `journalctl -u vamanager2-node -f` | Node log. |
| `vamanager2-node reset` | Unpair, to pair with another Panel. |
| `curl -sSL https://panel.example.com/install-node.sh \| sudo bash` | Run again to upgrade. |
| `... \| sudo bash -s -- --uninstall` | Remove the node (`--purge` also deletes server data). |

A self-hosted node that was installed without a Panel address shows a setup page at `http://<node>:8099/setup`, or
can be pointed at a Panel with `vamanager2-node setup --panel https://panel.example.com`.

## Firewall

Panel server:

| Setup | Open inbound |
|---|---|
| Cloudflare Tunnel | nothing (SSH for yourself) |
| Caddy | 80/tcp, 443/tcp, 443/udp |

```sh
sudo ufw allow OpenSSH
sudo ufw allow 80,443/tcp && sudo ufw allow 443/udp     # Caddy only
sudo ufw enable
```

Docker publishes ports past ufw's rules, so the compose files only publish what is listed above.

Nodes: nothing inbound when a relay (playit or Pangolin) is used. In direct mode, forward the game ports on the
router; the node opens them in its own firewall.

## Upgrading

```sh
cd ~/vamanager2
docker compose pull
docker compose up -d
```

Database migrations run when the Panel container starts. Read the release notes first; take a backup before
upgrading across major versions.

Nodes: run the install command again (Linux) or the new installer (Windows). Pairing, configuration and servers are
kept.

## Backups

Everything the Panel needs is in `~/vamanager2/data` and `~/vamanager2/.env`:

| Path | What |
|---|---|
| `.env` | Database and gateway secrets |
| `data/var/.env` | The application key. Without it, stored secrets (node keys, API keys) cannot be read. |
| `data/database` | MariaDB |

A nightly dump:

```sh
cd ~/vamanager2
mkdir -p backups
docker compose exec -T database sh -c 'mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" --single-transaction panel' \
  | gzip > backups/panel-$(date +%F).sql.gz
tar -czf backups/keys-$(date +%F).tar.gz .env data/var/.env
```

Copy `backups/` off the machine. To restore, recreate the stack with the same `.env` and `data/var/.env`, then:

```sh
gunzip -c backups/panel-2026-01-01.sql.gz | docker compose exec -T database sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" panel'
```

Game server files live on the nodes. Use the server Backups page (or **Back up now** on the Minecraft page) for
those.

## Troubleshooting

| Problem | Check |
|---|---|
| Page does not load | `docker compose ps`, `docker compose logs panel` |
| Node stays "Waiting for connection" | `vamanager2-node status` on the node. "blocked" means Cloudflare's bot protection: add the WAF rule above. |
| Console does not connect | `/api/node-proxy/` must reach the Panel (Cloudflare Access bypass, or a proxy in front that strips WebSockets). |
| Uploads fail on large files | They are sent in 50 MB chunks; a proxy in front of the Panel must allow at least 60 MB bodies. |
| Emails do not arrive | `docker compose logs panel \| grep -i mail`; send a test from Admin > Settings > Mail. |
