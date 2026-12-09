# Running the VAManager 2.0 Panel with Docker

Two ways to put the Panel on the internet:

| File | Use when | Open ports |
|------|----------|-----------|
| `docker-compose.yml` | the domain is on Cloudflare | none |
| `docker-compose.yml` + `docker-compose.caddy.yml` | no Cloudflare | 80, 443 |

Both start MariaDB, Redis, the Panel (web server, queue worker and scheduler) and
`vamanager2-gateway`, which holds the nodes' outbound tunnels. Nodes connect to the
Panel's own address, so they never need open ports either.

## Setup

```sh
cp .env.example .env        # fill in APP_URL, the passwords and GATEWAY_SECRET
docker compose up -d        # or: docker compose -f docker-compose.yml -f docker-compose.caddy.yml up -d
docker compose exec panel php artisan p:user:make
```

Data is kept in `./data`. Back up `./data/var/.env` (the application key) together with
the database.

## Cloudflare

1. Zero Trust > Networks > Tunnels: create a tunnel and copy its token into
   `CLOUDFLARE_TUNNEL_TOKEN`.
2. Add a public hostname for the domain in `APP_URL` with the service `http://panel:80`.
3. Nodes are programs, not browsers, so Cloudflare's bot protection must let them
   through:
   - Security > WAF: add a custom rule that **skips** managed rules, Bot Fight Mode and
     Super Bot Fight Mode for `URI Path starts with /api/node/`.
   - If Cloudflare Access protects the domain, add a **Bypass** policy for `/api/node/`
     and `/api/node-proxy/`.

   A node that is blocked says so in `vamanager2-node status`.

Cloudflare rejects request bodies over 100 MB and requests that take longer than 100 s.
The Panel works within both: file uploads are sent in chunks of up to 50 MB, and long
file operations run in the queue while the page checks on them.
